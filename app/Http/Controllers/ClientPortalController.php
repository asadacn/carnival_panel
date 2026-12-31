<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ComplainType;
use App\Models\Isp;
use App\Models\PaymentClaim;
use App\Models\Ticket;
use App\Services\ActivityRecorder;
use App\Services\ClientLocation;
use App\Services\ClientPortal;
use App\Services\ClientProfileService;
use App\Services\OutageWatch;
use App\Services\PaymentClaims;
use App\Services\PaymentGuide;
use App\Services\PortalHelper;
use App\Services\RepeatComplaints;
use App\Services\SmsGateway;
use App\Services\TicketNotifier;
use App\Services\TicketRatings;
use App\Support\Geo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Client portal (/portal): a client's own bills, payments, expiry, how to pay, and complaints. */
class ClientPortalController extends Controller
{
    /**
     * What a client can pick: [text, complaint type names to look for (first match wins), priority].
     * The office's own list is long and technical, so it is not shown to clients.
     */
    public const PROBLEMS = [
        'no_internet' => ['ইন্টারনেট নেই', ['No Internet'], 'high'],
        'red_light'   => ['ONU-তে লাল বাতি জ্বলছে', ['Red Light', 'Signal Loss'], 'high'],
        'slow'        => ['ইন্টারনেট স্লো', ['Slow Speed', 'Slow Internet'], 'medium'],
        'drop'        => ['বারবার লাইন কেটে যায়', ['Connection Drop'], 'medium'],
        'wifi'        => ['ওয়াইফাই পাসওয়ার্ড পরিবর্তন', ['Wifi Password'], 'low'],
        'bill'        => ['বিল বা পেমেন্ট সমস্যা', ['Billing'], 'medium'],
        'move'        => ['লাইন অন্য জায়গায় সরাতে চাই', ['স্থান পরিবর্তন', 'Room transfer'], 'low'],
        'other'       => ['অন্য কিছু', ['Customer Request'], 'medium'],
    ];

    public const TICKETS_PER_DAY = 3;

    private $portal;

    public function __construct(ClientPortal $portal)
    {
        $this->portal = $portal;
    }

    public function login(Request $request)
    {
        if ($this->portal->phone($request)) {
            return redirect()->route('portal.home');
        }

        return view('portal.login', ['isp' => Isp::getDefault(), 'waiting' => $request->boolean('change') ? null : $this->portal->waitingPhone($request)]);
    }

    public function sendCode(Request $request)
    {
        $phone = SmsGateway::normalize($request->input('phone'));
        if (!$phone) {
            return redirect()->route('portal.login', ['change' => 1])->withInput()->withErrors(['phone' => 'সঠিক মোবাইল নম্বর দিন, যেমন 01712345678।']);
        }
        if ($problem = $this->portal->start($request, $phone)) {
            $same = $this->portal->waitingPhone($request) === $phone;

            return redirect()->route('portal.login', $same ? [] : ['change' => 1])->withInput()->withErrors(['phone' => $problem]);
        }

        return redirect()->route('portal.login');
    }

    public function verify(Request $request)
    {
        $code = preg_replace('/\D/', '', strtr((string) $request->input('code'), ['০' => 0, '১' => 1, '২' => 2, '৩' => 3, '৪' => 4, '৫' => 5, '৬' => 6, '৭' => 7, '৮' => 8, '৯' => 9]));
        if (!$this->portal->verify($request, $code)) {
            return redirect()->route('portal.login')->withErrors(['code' => 'কোডটি ঠিক নয় অথবা সময় শেষ। আবার দেখুন বা নতুন কোড নিন।']);
        }

        return redirect()->route('portal.home');
    }

    public function logout()
    {
        $this->portal->forget();

        return redirect()->route('portal.login');
    }

    public function home(Request $request, ClientProfileService $profile, PaymentGuide $guide)
    {
        $clients = $request->attributes->get('portal_clients');
        $client = $this->chosen($request);
        $billing = $profile->billing($client);
        $isp = Isp::forCode($client->isp_code);
        $due = (float) $billing['total_due'];
        $amount = $due > 0 ? $due : (float) ($billing['package_price'] ?? 0);

        return view('portal.home', [
            'clients'  => $clients,
            'client'   => $client,
            'isp'      => $isp,
            'billing'  => $billing,
            'due'      => $due,
            'amount'   => $amount,
            'guides'   => $guide->forClient($isp, (string) $client->username, $amount),
            'tickets'  => Ticket::with(['complainType', 'technician'])->where('client_id', $client->id)->latest('id')->limit(5)->get(),
            'openTicket' => $this->openTicket($client),
            'problems' => self::PROBLEMS,
            'claims'   => PaymentClaims::ready()
                ? PaymentClaim::where('client_id', $client->id)->where(fn ($q) => $q->where('status', PaymentClaim::PENDING)
                    ->orWhere(fn ($q) => $q->where('status', PaymentClaim::REJECTED)->where('decided_at', '>=', now()->subDays(14))))->latest('id')->limit(5)->get()
                : null,
            'phone'    => PaymentGuide::cleanNumber($this->portal->phone($request)),
            'toRate'   => app(TicketRatings::class)->toRate($client->id),
            'at'       => Geo::parse($client->gps_location),
        ]);
    }

    /** "I have paid": the TrxID waits for the office, no bill changes yet. */
    public function paid(Request $request, PaymentGuide $guide, PaymentClaims $claims)
    {
        abort_unless(PaymentClaims::ready(), 404);
        $client = $this->chosen($request);
        $digits = array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9));
        $trx = PaymentClaims::cleanTrx(strtr((string) $request->input('trx_id'), $digits));
        $amount = str_replace([',', '৳', ' '], '', strtr((string) $request->input('amount'), $digits));
        $sender = PaymentGuide::cleanNumber(strtr((string) $request->input('sender'), $digits));
        $methods = array_keys($guide->forClient(Isp::forCode($client->isp_code), (string) $client->username, 0));
        $back = redirect()->to(route('portal.home', ['c' => $client->id]) . '#paid');

        $problem = null;
        if (!in_array($request->input('method'), $methods, true)) {
            $problem = 'বিকাশ নাকি নগদ, তা বেছে নিন।';
        } elseif (!$trx) {
            $problem = 'TrxID ঠিক নেই। বিকাশ বা নগদের এসএমএস থেকে দেখে লিখুন, যেমন 9A7B6C5D4E।';
        } elseif (!is_numeric($amount) || (float) $amount < 1 || (float) $amount > 100000) {
            $problem = 'কত টাকা পাঠিয়েছেন তা লিখুন।';
        }
        $problem = $problem ?: $claims->submit($client, $request->input('method'), $trx, round((float) $amount, 2), $sender ?: null);
        if ($problem) {
            return $back->withInput($request->only('method', 'trx_id', 'amount', 'sender'))->withErrors(['paid' => $problem], 'paid');
        }

        return $back->with('portal_paid', "TrxID {$trx} পেয়েছি। অফিস মিলিয়ে নিলে বিল পরিশোধিত দেখাবে।");
    }

    /** What to look at before sending the complaint. {answer: null} = send it. */
    public function check(Request $request, PortalHelper $helper)
    {
        $client = $this->chosen($request);
        $data = $request->validate(['problem' => 'required|in:' . implode(',', array_keys(self::PROBLEMS)), 'details' => 'nullable|string|max:1000']);
        if ($client->closed_at || $this->openTicket($client)) {
            return response()->json(['answer' => null]);
        }
        $answer = $helper->answer($client, $data['problem'], self::PROBLEMS[$data['problem']][0], (string) ($data['details'] ?? ''));

        return response()->json(['answer' => $answer ? ['message' => $answer['message'], 'checks' => $answer['checks']] : null]);
    }

    /**
     * The client is at home and gives us the place, once. A place that is already there was saved by us at the house
     * or given before: only the office changes it.
     */
    public function location(Request $request)
    {
        $client = $this->chosen($request);
        $back = redirect()->to(route('portal.home', ['c' => $client->id]) . '#place');
        abort_if($client->closed_at, 404);
        if (Geo::parse($client->gps_location)) {
            return $back;
        }
        [$lat, $lng, $accuracy] = [$request->input('lat'), $request->input('lng'), $request->input('accuracy')];
        if ($problem = ClientLocation::problem($lat, $lng, $accuracy)) {
            return $back->withErrors(['place' => $problem === ClientLocation::VAGUE
                ? 'লোকেশন ঠিকমতো পাওয়া যায়নি। জানালার পাশে বা বাইরে গিয়ে আবার চাপুন।'
                : 'লোকেশনটি ঠিক মনে হচ্ছে না। আবার চেষ্টা করুন।'], 'place');
        }
        $before = $client->gps_location;
        ClientLocation::save($client, $lat, $lng);
        // nobody of the panel is signed in, so the change log does not see this by itself
        ActivityRecorder::note('updated', 'client', $client->name . ': location given in the client portal', ['gps_location' => [$before, $client->gps_location]], $client->id);

        return $back->with('portal_place', 1);
    }

    /** From the portal to the same page as the link in the SMS. */
    public function rate(Request $request, TicketRatings $ratings, $ticket)
    {
        abort_unless(TicketRatings::ready(), 404);
        $ticket = Ticket::whereIn('client_id', $request->attributes->get('portal_clients')->pluck('id'))
            ->whereIn('status', Ticket::STATUS_GROUPS['closed'])->findOrFail($ticket);

        return redirect()->route('rating.show', $ratings->row($ticket)->token);
    }

    public function complain(Request $request, TicketNotifier $notifier, OutageWatch $outage)
    {
        $client = $this->chosen($request);
        $back = redirect()->to(route('portal.home', ['c' => $client->id]) . '#help');
        $data = $request->validate([
            'problem' => 'required|in:' . implode(',', array_keys(self::PROBLEMS)),
            'details' => 'nullable|string|max:1000',
        ], ['problem.*' => 'কী সমস্যা তা বেছে নিন।', 'details.max' => 'বিস্তারিত একটু ছোট করে লিখুন।']);

        if ($client->closed_at) {
            return $back->withErrors(['problem' => 'এই সংযোগটি বন্ধ আছে। অফিসে কল করুন।']);
        }
        if ($open = $this->openTicket($client)) {
            return $back->withErrors(['problem' => "আপনার একটি অভিযোগ (#{$open->id}) চলমান আছে। নতুন কিছু জানাতে অফিসে কল করুন।"]);
        }
        if (Ticket::where('client_id', $client->id)->where('created_at', '>=', now()->subDay())->count() >= self::TICKETS_PER_DAY) {
            return $back->withErrors(['problem' => 'আজ আর অনলাইনে অভিযোগ দেওয়া যাবে না। অফিসে কল করুন।']);
        }
        if (!Cache::add('portal-ticket:' . $client->id, 1, 30)) {   // double tap
            return $back;
        }

        [$label, $names, $priority] = self::PROBLEMS[$data['problem']];
        $details = trim((string) ($data['details'] ?? ''));
        $ticket = Ticket::create([
            'client_id'        => $client->id,
            'complain_type_id' => $this->typeId($names),
            'description'      => 'ক্লায়েন্ট পোর্টাল থেকে: ' . $label . ($details !== '' ? "\n" . $details : ''),
            'priority'         => $priority,
            'status'           => 'pending',
            'opened_at'        => now(),
        ]);
        $ticket->timeline()->create(['action' => 'Ticket Created', 'performed_by' => 'Client portal', 'note' => $label]);
        $shown = app(PortalHelper::class)->shown($client);
        if ($shown && $request->boolean('tried')) {
            $ticket->timeline()->create(['action' => 'Client was asked to check first', 'performed_by' => 'Client portal', 'note' => \Illuminate\Support\Str::limit(implode(' / ', $shown), 900)]);
        }
        $ticket->load('complainType')->setRelation('client', $client);

        app(RepeatComplaints::class)->check($ticket);
        // no SMS to the client: the page already says it was received
        app()->terminating(function () use ($ticket, $client, $notifier, $outage) {
            try {
                $notifier->telegramGroup($notifier->groupText($ticket, $client));
                $outage->check($ticket);
            } catch (\Throwable $e) {
                Log::warning('Client portal ticket notice failed: ' . $e->getMessage(), ['ticket_id' => $ticket->id]);
            }
        });

        return $back->with('portal_ok', "আপনার অভিযোগ (#{$ticket->id}) পেয়েছি। শীঘ্রই আমাদের টিম যোগাযোগ করবে।");
    }

    /** The connection picked with ?c=; never one that is not on this phone number. */
    private function chosen(Request $request): Client
    {
        $clients = $request->attributes->get('portal_clients');
        if (!$request->filled('c')) {
            return $clients->first();
        }
        $client = $clients->firstWhere('id', (int) $request->input('c'));
        abort_unless($client, 404);

        return $client;
    }

    private function openTicket(Client $client): ?Ticket
    {
        return Ticket::with(['complainType', 'technician'])->where('client_id', $client->id)->active()->latest('id')->first();
    }

    private function typeId(array $names): ?int
    {
        foreach ($names as $name) {
            // the newer types have a Bangla name too, so the last match is the better one
            $id = ComplainType::where('name', 'like', "%$name%")->orderByDesc('id')->value('id');
            if ($id) {
                return (int) $id;
            }
        }

        return null;
    }
}
