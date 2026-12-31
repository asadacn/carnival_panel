<?php

namespace App\Http\Controllers;

use App\Models\BillFollowup;
use App\Models\Client;
use App\Models\FieldCollection;
use App\Models\FieldHandover;
use App\Services\BillCallList;
use App\Services\ClientLocation;
use App\Services\DueBillException;
use App\Services\DueBillService;
use App\Services\FieldCollections;
use App\Services\OutageWatch;
use App\Services\PaymentGuide;
use App\Support\Geo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** A collector's phone page: who to visit, take cash, write down a visit without money. */
class MyCollectionController extends Controller
{
    private $field;

    public function __construct(FieldCollections $field)
    {
        $this->field = $field;
    }

    public function index(Request $request, BillCallList $list, OutageWatch $areas)
    {
        if (!FieldCollections::ready() || !$list->ready()) {
            return view('collection.mine', ['ready' => false]);
        }
        $me = $request->user();
        $all = $list->rows($this->field->clientIds($me->id))->map(function ($r) use ($areas) {
            [$key, $name] = $areas->groupFor($r['client']);

            return $r + ['area' => strpos($key, 'area:') === 0 ? $name : null, 'at' => Geo::parse($r['client']->gps_location)];
        });
        $tab = in_array($request->query('list'), [BillCallList::LATER, BillCallList::NOT_DUE], true) ? $request->query('list') : BillCallList::TODAY;
        $done = FieldCollection::with('client')->where('user_id', $me->id)->whereDate('created_at', today())->latest('id')->get();

        return view('collection.mine', [
            'ready'  => true,
            'tab'    => $tab,
            'tabs'   => collect([BillCallList::TODAY => 'আজ যাবেন', BillCallList::LATER => 'পরে', BillCallList::NOT_DUE => 'সময় হয়নি'])
                ->map(fn ($label, $key) => ['label' => $label, 'count' => $all->where('list', $key)->count()]),
            'rows'   => $all->where('list', $tab)->values(),
            'total'  => $all->where('list', $tab)->sum('due'),
            'done'   => $done,
            // the message can get lost on a bad connection; this one comes from the books, so nobody takes the money in twice
            'saved'  => $done->firstWhere('id', (int) $request->query('done')),
            'hand'   => $this->field->cashOf($me->id),
            'given'  => FieldHandover::with('receiver')->where('user_id', $me->id)->latest('id')->limit(5)->get(),
        ]);
    }

    public function pay(Request $request, $clientId)
    {
        $client = $this->mine($request, $clientId);
        $data = $request->validate([
            'amount' => 'required|numeric|min:1|max:100000',
            'token'  => 'required|string|min:20|max:40',
        ], ['amount.*' => 'কত টাকা নিয়েছেন তা লিখুন।']);
        try {
            $r = $this->field->take($request->user(), $client, (float) $data['amount'], $request->boolean('extra'), $data['token']);
        } catch (DueBillException $e) {
            return $this->back($request)->with('mc_bad', $client->name . ': ' . $e->getMessage());
        }
        if (!$r['new']) {
            return $this->back($request)->with('mc_ok', $client->name . ': এই টাকা আগেই জমা হয়েছে, আবার যোগ হয়নি।');
        }

        return $this->back($request, ['done' => $r['collection']->id])->with('mc_ok', $client->name . ': ৳' . PaymentGuide::money($r['collection']->amount) . ' জমা হয়েছে। '
            . ($r['due'] > 0 ? 'এখনো বাকি ৳' . PaymentGuide::money($r['due']) . '।' : 'আর বাকি নেই।')
            . ($r['sms'] ? ' ক্লায়েন্টকে SMS গেছে।' : ($r['sms'] === null ? ' ক্লায়েন্টের নম্বর নেই, SMS যায়নি।' : ' SMS যায়নি, অফিসকে জানান।')));
    }

    /** No money this time: goes on the same call list the office sees. */
    public function visit(Request $request, $clientId, DueBillService $bills)
    {
        $client = $this->mine($request, $clientId);
        $data = $request->validate([
            'result'  => ['required', Rule::in(array_keys(FieldCollections::ANSWERS))],
            'next_on' => 'required|date_format:Y-m-d|after_or_equal:today|before_or_equal:+90 days',
            'note'    => 'nullable|string|max:255',
        ], ['result.*' => 'কী হয়েছে তা বেছে নিন।', 'next_on.*' => 'আবার কবে যাবেন তা দিন, আজ থেকে ৯০ দিনের মধ্যে।', 'note.max' => 'একটু ছোট করে লিখুন।']);
        BillFollowup::create($data + ['client_id' => $client->id, 'due_then' => round($bills->openBills($client->id)->sum('remaining'), 2), 'user_id' => $request->user()->id]);

        return $this->back($request)->with('mc_ok', $client->name . ': লেখা হয়েছে, আবার যাবেন ' . \Carbon\Carbon::parse($data['next_on'])->locale('bn')->translatedFormat('j F') . '।');
    }

    /** The collector stands at the client's house: keep that place. The page stays as it is, so the answer is JSON. */
    public function location(Request $request, $clientId)
    {
        $client = $this->mine($request, $clientId);
        [$lat, $lng, $accuracy] = [$request->input('lat'), $request->input('lng'), $request->input('accuracy')];
        if ($problem = ClientLocation::problem($lat, $lng, $accuracy)) {
            return response()->json(['message' => $problem === ClientLocation::VAGUE
                ? 'লোকেশন ঠিকমতো পাওয়া যায়নি (প্রায় ' . round($accuracy) . ' মিটার এদিক-ওদিক)। খোলা জায়গায় গিয়ে আবার চাপুন।'
                : 'লোকেশনটি ঠিক মনে হচ্ছে না। আবার চেষ্টা করুন।'], 422);
        }
        ClientLocation::save($client, $lat, $lng);

        return response()->json(['at' => ClientLocation::text($lat, $lng), 'message' => 'বাসার লোকেশন সেভ হয়েছে।']);
    }

    private function mine(Request $request, $clientId): Client
    {
        abort_unless(FieldCollections::ready(), 404);
        abort_unless($this->field->isTheirs((int) $request->user()->id, (int) $clientId), 403);

        return Client::findOrFail($clientId);
    }

    private function back(Request $request, array $more = [])
    {
        $tab = in_array($request->input('list'), [BillCallList::LATER, BillCallList::NOT_DUE], true) ? ['list' => $request->input('list')] : [];

        return redirect()->route('collection.mine', $tab + $more);
    }
}
