<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\SMS_TEMPALTE;
use App\Models\SMSLOG;
use App\Models\SmsCampaign;
use App\Services\BulkSmsService;
use App\Services\SmsAudience;
use App\Services\SmsGateway;
use App\Services\VoiceLibrary;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Laracasts\Flash\Flash;

/**
 * SMS and voice SMS sending.
 *
 * Talking to the gateway is SmsGateway's job, choosing the people is SmsAudience's, running a campaign in small
 * watchable batches is BulkSmsService's, the saved voice messages are VoiceLibrary's. This controller only turns
 * requests into calls to them and answers with something a person can read (the gateway's real reason, not "failed").
 */
class SmsController extends Controller
{
    /** @var BulkSmsService */
    private $bulk;

    /** @var SmsGateway */
    private $gateway;

    public function __construct(BulkSmsService $bulk, SmsGateway $gateway)
    {
        $this->bulk    = $bulk;
        $this->gateway = $gateway;
    }

    // ── One client ────────────────────────────────────────────────────────────

    public function send_sms(Request $request)
    {
        $request->validate([
            'client_id' => 'required|integer|exists:clients,id',
            'sms'       => 'required|string|max:1000',
        ]);

        $client  = Client::findOrFail($request->client_id);
        $smsText = trim($request->sms);

        $result = $this->gateway->sendAndLog($client->contact, $smsText, $client->id, $client->username, 'single');

        if ($result['ok']) {
            return response()->json(['success' => true, 'message' => 'SMS sent successfully.']);
        }

        return response()->json(['success' => false, 'message' => $result['error'] ?: 'SMS sending failed.', 'reason' => $result['kind']], 200);
    }

    /** "Send me a test first": one message to any number, written to the log like every other one. */
    public function sms_test(Request $request)
    {
        $request->validate([
            'number' => 'required|string|max:30',
            'sms'    => 'required|string|max:1000',
        ]);

        if (SmsGateway::normalize($request->number) === null) {
            return response()->json(['success' => false, 'message' => 'That is not a mobile number (it has to look like 01XXXXXXXXX).'], 422);
        }

        $result = $this->gateway->sendAndLog($request->number, trim($request->sms), null, 'test', 'single');

        if ($result['ok']) {
            return response()->json(['success' => true, 'message' => 'Test SMS sent to ' . $request->number . '.']);
        }

        return response()->json(['success' => false, 'message' => $result['error'] ?: 'The test SMS could not be sent.', 'reason' => $result['kind']]);
    }

    /** SMS balance for the bulk page (and its refresh button). */
    public function sms_balance_json(Request $request)
    {
        $balance = sms_balance($request->boolean('fresh'));
        $number  = is_numeric($balance) ? (float) $balance : null;

        return response()->json([
            'balance' => $balance,
            'low'     => $number !== null && $number < (float) config('sms.low_balance', 50),
        ]);
    }

    // ── Many clients ──────────────────────────────────────────────────────────

    /**
     * Two callers: the clients list (ticked clients, JSON) and the old bulk form (a group, redirect + flash).
     * The bulk page itself now uses the campaign endpoints below, which show progress and can be resumed.
     */
    public function bulk_sms(Request $request)
    {
        if ($request->has('clients')) {
            return $this->sendToSelectedClients($request);
        }

        return $this->sendToGroupFromForm($request);
    }

    private function sendToSelectedClients(Request $request)
    {
        $request->validate([
            'sms'       => 'required|string|max:1000',
            'clients'   => 'required|array|min:1|max:200',
            'clients.*' => 'integer|distinct|exists:clients,id',
        ]);

        $rows = Client::whereIn('id', $request->input('clients'))
            ->whereNotNull('contact')
            ->where('contact', '!=', '')
            ->get(['id', 'username', 'name', 'contact']);

        $audience = SmsAudience::summarize($rows);

        if ($audience['unique']->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No valid mobile numbers found for the selected clients.',
            ], 422);
        }

        $campaign = $this->bulk->create($audience['unique'], trim($request->input('sms')), [
            'title'        => 'Selected Clients SMS (' . $audience['unique']->count() . ')',
            'target_group' => 'selected',
            'user_id'      => auth()->id(),
        ]);

        $run = $this->bulk->sendAll($campaign);

        // A dialog has nobody to "resume" it: whatever the gateway refused to take is failed, with its reason.
        if ($run['halted']) {
            $this->bulk->cancel($campaign, $run['error']);
        }

        $summary = $this->bulk->summary($campaign);

        $message = $summary['sent'] > 0
            ? 'SMS sent to ' . $summary['sent'] . ' client(s).'
            : 'No SMS was sent.';

        if ($summary['failed'] > 0) {
            $message .= ' ' . $summary['failed'] . ' failed' . ($run['error'] ? ': ' . $run['error'] : '.');
        }

        $skipped = $audience['duplicates'] + count($audience['invalid']);
        if ($skipped > 0) {
            $message .= ' (' . $skipped . ' skipped: the same number twice, or not a mobile number.)';
        }

        return response()->json(['success' => $summary['sent'] > 0, 'message' => $message]);
    }

    private function sendToGroupFromForm(Request $request)
    {
        if (!isset($request->client_status)) {
            Flash::error("Select a clients group please!");
            return redirect()->back();
        }

        $request->validate([
            'sms_body'      => 'required|string|max:1000',
            'client_status' => 'required|string',
        ]);

        $audience = SmsAudience::resolve($request);

        if ($audience['error']) {
            Flash::error($audience['error']);
            return redirect()->back();
        }

        $summary = SmsAudience::summarize($audience['rows']);

        if ($summary['unique']->isEmpty()) {
            Flash::warning("No contacts found for the selected group or the custom list is empty.");
            return redirect()->back();
        }

        $campaign = $this->bulk->create($summary['unique'], trim($request->sms_body), $this->campaignMeta($request, $summary['unique']->count()));

        @set_time_limit(0);   // this old, single-request path can take long; the bulk page sends in small batches instead
        $run   = $this->bulk->sendAll($campaign, 400);
        $total = $this->bulk->summary($campaign);

        if ($run['halted']) {
            Flash::error('Stopped: ' . $run['error'] . ' ' . $total['sent'] . ' sent, ' . $total['pending'] . ' still waiting. Open Bulk SMS again to resume.');
        } else {
            Flash::success("Bulk SMS processed: {$total['sent']} sent" . ($total['failed'] > 0 ? ", {$total['failed']} failed." : '!'));
        }

        return redirect()->back();
    }

    // ── Bulk campaigns (the bulk page: progress, resume, retry) ───────────────

    /** Start a campaign: work out who gets it, queue every number, send nothing yet. */
    public function bulk_campaign_start(Request $request)
    {
        $request->validate([
            'sms_body'      => 'required|string|max:1000',
            'client_status' => 'required|string',
        ]);

        $audience = SmsAudience::resolve($request);

        if ($audience['error']) {
            return response()->json(['success' => false, 'message' => $audience['error']], 422);
        }

        $summary = SmsAudience::summarize($audience['rows']);

        if ($summary['unique']->isEmpty()) {
            $why = $audience['rows']->isEmpty()
                ? ($request->client_status === 'custom' ? 'No numbers were provided.' : 'No contacts found for the selected group.')
                : 'None of the selected contacts has a valid mobile number (01XXXXXXXXX).';

            return response()->json(['success' => false, 'message' => trim($why . ' ' . $audience['warning'])], 422);
        }

        $campaign = $this->bulk->create($summary['unique'], trim($request->sms_body), $this->campaignMeta($request, $summary['unique']->count()));

        return response()->json([
            'success'    => true,
            'campaign'   => $this->bulk->summary($campaign),
            'batch_size' => BulkSmsService::BATCH_SIZE,
            'skipped'    => [
                'duplicates' => $summary['duplicates'],
                'invalid'    => count($summary['invalid']),
            ],
        ]);
    }

    /** Send the next small batch of a campaign. The page calls this again and again, which is its progress bar. */
    public function bulk_campaign_batch(SmsCampaign $campaign)
    {
        @set_time_limit(90);

        return response()->json(['success' => true] + $this->bulk->sendBatch($campaign));
    }

    public function bulk_campaign_show(SmsCampaign $campaign)
    {
        return response()->json([
            'success'    => true,
            'campaign'   => $this->bulk->summary($campaign),
            'last_error' => SMSLOG::where('campaign_id', $campaign->id)->where('status', BulkSmsService::FAILED)
                ->whereNotNull('error_message')->orderByDesc('id')->value('error_message'),
        ]);
    }

    /** Put the failed numbers of a campaign back in the queue (the page then sends them). */
    public function bulk_campaign_retry(SmsCampaign $campaign)
    {
        $count = $this->bulk->retryFailed($campaign);

        return response()->json(['success' => true, 'requeued' => $count, 'campaign' => $this->bulk->summary($campaign)]);
    }

    /** Give up on what is still waiting. */
    public function bulk_campaign_cancel(SmsCampaign $campaign)
    {
        $count = $this->bulk->cancel($campaign);

        return response()->json(['success' => true, 'cancelled' => $count, 'campaign' => $this->bulk->summary($campaign)]);
    }

    /** The campaign this user left unfinished (closed the tab, ran out of balance), so the page can offer to continue. */
    public function bulk_campaign_unfinished()
    {
        $campaign = $this->bulk->unfinished(auth()->id());

        return response()->json(['campaign' => $campaign ? $this->bulk->summary($campaign) : null]);
    }

    private function campaignMeta(Request $request, int $count): array
    {
        $isp = SmsAudience::ispCodes($request);

        return [
            'title'        => ucfirst(str_replace('_', ' ', $request->client_status)) . ' (' . $count . ')' . (!empty($isp) ? ' - ' . strtoupper(implode(',', $isp)) : ''),
            'target_group' => $request->client_status,
            'isp_code'     => !empty($isp) ? implode(',', $isp) : null,
            'user_id'      => auth()->id(),
        ];
    }

    // ── Voice ─────────────────────────────────────────────────────────────────

    public function bulk_voice_campaign(Request $request)
    {
        $json = $request->expectsJson();
        $fail = function (string $message, int $status = 422) use ($json) {
            if ($json) {
                return response()->json(['success' => false, 'message' => $message], $status);
            }
            Flash::error($message);

            return redirect()->back();
        };

        if (!isset($request->client_status)) {
            return $fail('Select a clients group please!');
        }

        $request->validate([
            'broadcast_id'   => 'required|integer',
            'campaign_title' => 'required|string|max:100',
            'sender'         => 'required|string|max:20',
            'client_status'  => 'required|string',
        ]);

        $audience = SmsAudience::resolve($request);

        if ($audience['error']) {
            return $fail($audience['error']);
        }

        if ($audience['rows']->isEmpty()) {
            return $fail(trim('No clients found for the selected group. Voice campaign not sent. ' . $audience['warning']));
        }

        // The Elit Call API wants 8801XXXXXXXXX, each number once (a number listed twice would ring twice).
        $summary = SmsAudience::summarize($audience['rows']);
        $numbers = $summary['unique']->pluck('number')->all();

        if (empty($numbers)) {
            return $fail('None of the selected contacts has a valid mobile number (01XXXXXXXXX).');
        }

        // Title for the API: letters, digits, spaces and Bengali only, made unique with a timestamp, at most 100 characters.
        $cleanTitle = preg_replace('/[^a-zA-Z0-9\s\p{Bengali}]/u', '', $request->campaign_title);
        $cleanTitle = trim(preg_replace('/\s+/', ' ', $cleanTitle));
        $baseTitle  = substr($cleanTitle, 0, 80);

        $uniqueTitle = $baseTitle . ' ' . now()->format('YmdHis');
        if (empty(trim($baseTitle))) {
            $uniqueTitle = 'Voice Campaign ' . now()->format('YmdHis');
        }
        $finalTitle = substr($uniqueTitle, 0, 100);

        try {
            $result = sendVoiceCampaign($finalTitle, (int) $request->broadcast_id, preg_replace('/\D/', '', $request->sender), $numbers);
        } catch (\Throwable $th) {
            return $fail('An unexpected error occurred during Voice Campaign submission. ' . $th->getMessage(), 500);
        }

        if (!$result['success']) {
            $detail = isset($result['error']['detail']) ? $result['error']['detail'] : json_encode($result['error']);

            return $fail('Voice Campaign sending failed! Error: ' . $detail);
        }

        $ids     = $result['data']['campaign_id'];
        $primary = is_array($ids) ? $ids[0] : $ids;
        $idLabel = is_array($ids) ? implode(', ', $ids) : $ids;
        $count   = count($numbers);
        $isp     = SmsAudience::ispCodes($request);
        $ispNote = !empty($isp) ? ' (ISP: ' . implode(', ', array_map('ucfirst', $isp)) . ')' : '';
        $skipped = $summary['duplicates'] + count($summary['invalid']);

        $message = "Voice Campaign '{$finalTitle}' (ID: {$idLabel}) started for {$count} number(s){$ispNote}."
            . ($skipped > 0 ? " {$skipped} skipped (the same number twice, or not a mobile number)." : '');

        $history = VoiceLibrary::record([
            'campaign_id'  => $primary,
            'title'        => $finalTitle,
            'count'        => $count,
            'broadcast_id' => (int) $request->broadcast_id,
            'by'           => optional(auth()->user())->name,
        ]);

        if ($json) {
            return response()->json([
                'success'     => true,
                'message'     => $message,
                'campaign_id' => $primary,
                'count'       => $count,
                'history'     => $history,
            ]);
        }

        session()->flash('voice_campaign_id', $primary);
        Flash::success($message);

        return redirect()->back();
    }

    /** Live status of a voice campaign, straight from Elit Call. */
    public function get_voice_campaign_status($campaignId)
    {
        $result = getVoiceCampaignDetails($campaignId);

        if ($result['success']) {
            return response()->json([
                'success' => true,
                'data'    => $result['data'],
            ]);
        }

        return response()->json([
            'success' => false,
            'error'   => $result['error'] ?? 'Failed to retrieve campaign details.',
        ], 400);
    }

    /** Save a voice message (an approved Elit Call audio id) so it can be picked next time. */
    public function voice_broadcast_store(Request $request)
    {
        $data = $request->validate([
            'broadcast_id' => 'required|integer|min:1',
            'name'         => 'nullable|string|max:80',
        ]);

        return response()->json([
            'success'    => true,
            'broadcasts' => VoiceLibrary::addBroadcast((int) $data['broadcast_id'], (string) ($data['name'] ?? '')),
        ]);
    }

    public function voice_broadcast_destroy($id)
    {
        return response()->json([
            'success'    => true,
            'broadcasts' => VoiceLibrary::removeBroadcast((int) $id),
        ]);
    }

    // ── Preview ───────────────────────────────────────────────────────────────

    /**
     * DRY RUN: who would get the message. Nothing is ever sent.
     * "count" is the clients (or pasted lines) that match; "unique" is the numbers that would really be messaged.
     */
    public function preview_bulk_contacts(Request $request)
    {
        $audience = SmsAudience::resolve($request);

        if ($audience['error']) {
            return response()->json(['count' => 0, 'label' => '—', 'error' => $audience['error']]);
        }

        $summary = SmsAudience::summarize($audience['rows']);
        $isp     = SmsAudience::ispCodes($request);

        return response()->json([
            'count'      => $audience['rows']->count(),
            'unique'     => $summary['unique']->count(),
            'duplicates' => $summary['duplicates'],
            'invalid'    => count($summary['invalid']),
            'sample'     => $summary['unique']->take(5)->map(function ($row) {
                return ['name' => $row->name ?: ($row->username ?: 'Custom number'), 'contact' => $row->contact];
            })->values(),
            'label'      => $audience['label'],
            'isp'        => !empty($isp) ? implode(', ', array_map('ucfirst', $isp)) : 'All ISPs',
            'months'     => SmsAudience::months($request),
            'years'      => SmsAudience::years($request),
            'areas'      => SmsAudience::areas($request),
            'status'     => $audience['status'],
            'warning'    => $audience['warning'],
        ]);
    }

    // ── Log ───────────────────────────────────────────────────────────────────

    public function sms_log(Request $request)
    {
        $query = SMSLOG::query()->with(['client', 'campaign', 'sender']);

        if ($request->filled('client_search')) {
            $search = $request->client_search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('client', function ($c) use ($search) {
                    $c->where('name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('contact', 'like', "%{$search}%");
                })->orWhere('contact', 'like', "%{$search}%")
                    ->orWhere('client_identifier', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $status = strtolower((string) $request->status);
            if (in_array($status, ['sent', '1'], true)) {
                $query->whereIn('status', ['1', 'sent', 'delivered']);
            } elseif (in_array($status, ['failed', '0'], true)) {
                $query->whereIn('status', ['0', 'failed']);
            } elseif ($status === 'pending') {
                $query->whereIn('status', [BulkSmsService::PENDING, BulkSmsService::SENDING]);
            }
        }

        if ($request->filled('message_type')) {
            $query->where('message_type', $request->message_type);
        }

        $campaign = null;
        if ($request->filled('campaign_id')) {
            $query->where('campaign_id', (int) $request->campaign_id);
            $found    = SmsCampaign::find((int) $request->campaign_id);
            $campaign = $found ? $this->bulk->summary($found) : null;
        }

        if ($request->filled('from_date')) {
            try {
                $query->whereDate('created_at', '>=', Carbon::parse($request->from_date, 'Asia/Dhaka')->startOfDay());
            } catch (\Exception $e) {
            }
        }

        if ($request->filled('to_date')) {
            try {
                $query->whereDate('created_at', '<=', Carbon::parse($request->to_date, 'Asia/Dhaka')->endOfDay());
            } catch (\Exception $e) {
            }
        }

        if (!$request->filled('from_date') && !$request->filled('to_date') && $request->filled('date_range')) {
            $dates = explode(' to ', trim($request->date_range));
            if (count($dates) === 2) {
                try {
                    $query->whereBetween('created_at', [
                        Carbon::parse($dates[0], 'Asia/Dhaka')->startOfDay(),
                        Carbon::parse($dates[1], 'Asia/Dhaka')->endOfDay(),
                    ]);
                } catch (\Exception $e) {
                }
            }
        }

        $SMSLOGS = $query->latest()->paginate(25);

        $successfulStatuses = ['1', 'sent', 'delivered'];
        $failedStatuses     = ['0', 'failed'];
        $stats = [
            'total'  => SMSLOG::query()->count(),
            'sent'   => SMSLOG::query()->whereIn('status', $successfulStatuses)->count(),
            'failed' => SMSLOG::query()->whereIn('status', $failedStatuses)->count(),
            'today'  => SMSLOG::query()->whereDate('created_at', today('Asia/Dhaka'))->count(),
        ];

        return view('s_m_s_l_o_g_s.index', compact('SMSLOGS', 'stats', 'campaign'));
    }

    // ── The bulk page ─────────────────────────────────────────────────────────

    public function create_bulk_sms()
    {
        $templates = SMS_TEMPALTE::all();

        $expiring_soon      = Client::where('expiration', Carbon::tomorrow('Asia/Dhaka'))->count();
        $expired_today      = Client::where('expiration', Carbon::today('Asia/Dhaka'))->count();
        $expired_this_month = Client::where('status', 'expired')->whereYear('expiration', date('Y'))->whereMonth('expiration', date('m'))->count();

        // Expired clients grouped by expiration month, so the month picker can show live counts.
        $expiredMonthCounts = Client::query()
            ->whereRaw('LOWER(status) = ?', ['expired'])
            ->whereNotNull('expiration')
            ->whereDate('expiration', '<=', Carbon::today('Asia/Dhaka'))
            ->selectRaw('MONTH(expiration) as month_no, COUNT(*) as total')
            ->groupBy('month_no')
            ->pluck('total', 'month_no')
            ->map(function ($total) {
                return (int) $total;
            })
            ->all();

        $expiredYears = Client::query()
            ->whereRaw('LOWER(status) = ?', ['expired'])
            ->whereNotNull('expiration')
            ->whereDate('expiration', '<=', Carbon::today('Asia/Dhaka'))
            ->selectRaw('YEAR(expiration) as year_no')
            ->distinct()
            ->orderByDesc('year_no')
            ->limit(8)
            ->pluck('year_no')
            ->map(function ($year) {
                return (int) $year;
            })
            ->values()
            ->all();

        if (empty($expiredYears)) {
            $currentYear  = (int) Carbon::now('Asia/Dhaka')->format('Y');
            $expiredYears = range($currentYear, $currentYear - 2);
        }

        $clientAddresses = Client::query()
            ->whereNotNull('address')
            ->where('address', '!=', '')
            ->distinct()
            ->orderBy('address')
            ->pluck('address')
            ->map(function ($address) {
                return trim((string) $address);
            })
            ->filter()
            ->values()
            ->all();

        $voiceBroadcasts = VoiceLibrary::broadcasts();
        $voiceHistory    = VoiceLibrary::history();
        $voiceCallerId   = VoiceLibrary::callerId();
        $smsBalance      = sms_balance();
        $lowBalance      = (float) config('sms.low_balance', 50);
        $ratePerPart     = config('sms.rate_per_part');

        return view('bulksms.create', compact([
            'templates', 'expiring_soon', 'expired_today', 'expired_this_month', 'clientAddresses', 'expiredMonthCounts', 'expiredYears',
            'voiceBroadcasts', 'voiceHistory', 'voiceCallerId', 'smsBalance', 'lowBalance', 'ratePerPart',
        ]));
    }
}
