<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateHotspotClientRequest;
use App\Http\Requests\UpdateHotspotClientRequest;
use App\Repositories\HotspotClientRepository;
use App\Http\Controllers\AppBaseController;
use Illuminate\Http\Request;
use Flash;
use Response;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;

class HotspotClientController extends AppBaseController
{
    private $hotspotClientRepository;

    public function __construct(HotspotClientRepository $hotspotClientRepo)
    {
        $this->hotspotClientRepository = $hotspotClientRepo;
    }

    // List + Search
    public function index(Request $request)
    {
        $query = $this->hotspotClientRepository->model()::query();

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('contact', 'like', "%{$search}%")
                  ->orWhere('cable', 'like', "%{$search}%")
                  ->orWhere('cable_owner', 'like', "%{$search}%")
                  ->orWhere('onu_mac', 'like', "%{$search}%")
                  ->orWhere('ip_address', 'like', "%{$search}%")
                  ->orWhereHas('devices', fn ($d) => $d->where('mac', 'like', "%{$search}%"))
                  ->orWhere('onu_owner', 'like', "%{$search}%")
                  ->orWhere('adrress', 'like', "%{$search}%");
            });
        }

        $hotspotClients = $query->with('devices')->withCount(['extensions as extensions_recent_count' => fn ($q) => $q->where('created_at', '>=', now()->subDays(30))])->orderBy('id','desc')->paginate(10);

        return view('hotspot_clients.index', compact('hotspotClients'))
               ->with('search', $request->search ?? '');
    }

    // Show single client
    public function show($id)
    {
        $hotspotClient = $this->hotspotClientRepository->find($id);

        if (empty($hotspotClient)) {
            Flash::error('Client not found');
            return redirect(route('hotspotClients.index'));
        }

        $usage = app(\App\Services\MikrotikUsageService::class);
        $macs = $hotspotClient->deviceMacs();
        $hotspotClient->extensions_recent_count = app(\App\Services\HotspotExtensionService::class)->recentCount($hotspotClient);
        $sync = app(\App\Services\MikrotikSyncService::class);
        $monthUsed = (int) ($sync->monthUsageByClient()[$hotspotClient->id] ?? 0);

        return view('hotspot_clients.show')
            ->with('hotspotClient', $hotspotClient)
            ->with('payments', $hotspotClient->payments()->with('receiver')->limit(50)->get())
            ->with('extensions', $hotspotClient->extensions()->with('giver')->limit(20)->get())
            ->with('monthUsed', $monthUsed)
            ->with('overCap', $sync->overDataCap($hotspotClient, $monthUsed))
            ->with('capSpeed', $sync->effectiveSpeed($hotspotClient, $monthUsed))
            ->with('paymentsTotal', (float) $hotspotClient->payments()->sum('amount'))
            ->with('usageDaily', $usage->dailyForClient($hotspotClient->id, 30))
            ->with('usageTotals', $usage->totals($macs))
            ->with('usageMacs', $macs)
            ->with('liveEnabled', $usage->apiConfigured());
    }

    // Create form
    public function create()
    {
        return view('hotspot_clients.create');
    }

    // Store new client
    public function store(CreateHotspotClientRequest $request)
    {
        $input = $request->all();

        if (!empty($input['expires_at'])) {
            $expiry = Carbon::parse($input['expires_at'])->endOfDay();
            $input['expires_at'] = $expiry;
            $input['activated_at'] = now();
            $input['status'] = $input['status'] ?? ($expiry->isFuture() ? 'active' : 'inactive');
        } else {
            $input['package_days'] = $input['package_days'] ?? null;
            $input['activated_at'] = null;
            $input['expires_at'] = null;
            $input['status'] = $input['status'] ?? 'inactive';
        }

        $hotspotClient = $this->hotspotClientRepository->create($input);

        if ($request->has('device_macs')) {
            $hotspotClient->syncDeviceMacs((array) $request->input('device_macs'));
        }

        Flash::success('Hotspot Client saved successfully.');

        return redirect(route('hotspotClients.index'));
    }

    // Edit form
    public function edit($id)
    {
        $hotspotClient = $this->hotspotClientRepository->find($id);

        if (empty($hotspotClient)) {
            Flash::error('Client not found');
            return redirect(route('hotspotClients.index'));
        }

        return view('hotspot_clients.edit')->with('hotspotClient', $hotspotClient);
    }

    // Update client
    public function update($id, UpdateHotspotClientRequest $request)
    {
        $hotspotClient = $this->hotspotClientRepository->find($id);

        if (empty($hotspotClient)) {
            Flash::error('Client not found');
            return redirect(route('hotspotClients.index'));
        }

        $input = $request->all();

        if (!empty($input['expires_at'])) {
            $expiry = Carbon::parse($input['expires_at'])->endOfDay();
            $input['expires_at'] = $expiry;

            if (!$hotspotClient->activated_at) {
                $input['activated_at'] = now();
            }

            // Sync status if not explicitly specified
            if (empty($input['status'])) {
                $input['status'] = $expiry->isFuture() ? 'active' : 'inactive';
            }
        } else {
            $input['expires_at'] = null;
        }

        $hotspotClient = $this->hotspotClientRepository->update($input, $id);

        // the quick "Edit expiry" dialog does not send devices: leave them alone then
        if ($request->has('device_macs')) {
            $hotspotClient->syncDeviceMacs((array) $request->input('device_macs'));
        }

        Flash::success('Hotspot Client updated successfully.');

        return redirect(route('hotspotClients.index'));
    }

    // Delete client
    public function destroy($id)
    {
        $hotspotClient = $this->hotspotClientRepository->find($id);

        if (empty($hotspotClient)) {
            Flash::error('Client not found');
            return redirect(route('hotspotClients.index'));
        }

        $this->hotspotClientRepository->delete($id);

        Flash::success('Hotspot Client deleted successfully.');

        return redirect(route('hotspotClients.index'));
    }

    // Activate package
    public function activatePackage(Request $request, $id)
    {
        $client = $this->hotspotClientRepository->find($id);
        if (!$client) {
            Flash::error('Client not found');
            return redirect()->back();
        }

        $data = $request->validate([
            'days'           => 'required|integer|min:1|max:366',
            'amount'         => 'required|numeric|min:0|max:1000000',
            'payment_method' => 'required|in:' . implode(',', array_keys(\App\Models\HotspotPayment::METHODS)),
            'transaction_id' => 'nullable|string|max:60',
            'note'           => 'nullable|string|max:255',
        ], [
            'amount.required' => 'Write the amount received (0 for a free renewal).',
        ]);

        $payment = app(\App\Services\HotspotRenewalService::class)->renew(
            $client,
            (int) $data['days'],
            (float) $data['amount'],
            $data['payment_method'],
            $data['transaction_id'] ?? null,
            $data['note'] ?? null,
            optional($request->user())->id
        );

        // "renewed, thank you" SMS (Hotspot > Settings), unless unticked in the dialog
        $sms = null;
        if (!$request->boolean('skip_sms')) {
            $sms = app(\App\Services\HotspotNotifier::class)->renewed($payment->setRelation('client', $client));
        }

        Flash::success("Renewed {$client->name} for {$payment->days} days, until " . $payment->expires_after->format('d M Y')
            . ' · received ৳' . number_format((float) $payment->amount) . ' (' . $payment->methodLabel() . ').'
            . ($payment->extension_days_used ? " The {$payment->extension_days_used} extension day(s) already used are counted in." : '')
            . ($client->deviceMacs() ? ' Internet comes back on at the next router sync.' : '')
            . ($sms ? ($sms->status === 'sent' ? ' Thank-you SMS sent.' : ' Thank-you SMS NOT sent: ' . ($sms->error ?: $sms->status) . '.') : ''));

        return redirect()->back();
    }

    // "Pay tomorrow" extension: keep an expired client online for a few days without payment
    public function extend(Request $request, $id)
    {
        $client = $this->hotspotClientRepository->find($id);
        if (!$client) {
            Flash::error('Client not found');
            return redirect()->back();
        }

        $data = $request->validate([
            'days' => 'required|integer|min:1|max:' . \App\Services\HotspotExtensionService::MAX_DAYS,
            'note' => 'nullable|string|max:255',
        ]);

        try {
            $ext = app(\App\Services\HotspotExtensionService::class)
                ->extend($client, (int) $data['days'], $data['note'] ?? null, optional($request->user())->id);
        } catch (\RuntimeException $e) {
            Flash::error($e->getMessage());
            return redirect()->back();
        }

        Flash::success("{$client->name} stays online until " . $ext->ends_at->format('d M Y') . ' without payment.'
            . ($client->deviceMacs() ? ' The router lets the devices through at its next sync.' : '')
            . ' These days are counted in when the client renews.');

        return redirect()->back();
    }

    // Send manual SMS
    public function sendSmsReminder($id)
    {
        $client = $this->hotspotClientRepository->find($id);
        if (!$client) {
            Flash::error('Client not found');
            return redirect()->back();
        }

        $message = "আপনার Hotspot প্যাকেজ " . ($client->expires_at ? $client->expires_at->format('d M, y') : 'N/A') . " তারিখে শেষ হবে। দয়া করে রিচার্জ করুন।";

        // MRAM SMS API Call
        $sent = sms($client->contact, $message);

        if ($sent) {
            Flash::success("SMS sent to {$client->name} ({$client->contact})");
        } else {
            Flash::error("SMS sending failed for {$client->name} ({$client->contact}). Please check the SMS API or contact number.");
        }

        return redirect()->back();
    }
}
