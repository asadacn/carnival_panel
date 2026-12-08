<?php

namespace App\Http\Controllers;

use App\Models\HotspotClient;
use App\Models\HotspotNotification;
use App\Services\BackgroundArtisan;
use App\Services\HotspotNotifier;
use App\Services\HotspotSettings;
use App\Services\SmsGateway;
use Flash;
use Illuminate\Http\Request;

/**
 * Hotspot > Settings: package prices, automatic client SMS, owner alerts, background checks, message log.
 */
class HotspotSettingsController extends AppBaseController
{
    private $settings;
    private $notifier;

    public function __construct(HotspotSettings $settings, HotspotNotifier $notifier)
    {
        $this->settings = $settings;
        $this->notifier = $notifier;
    }

    public function index()
    {
        $ready = $this->notifier->ready();
        $sample = HotspotClient::query()->whereNotNull('expires_at')->orderByDesc('expires_at')->first()
            ?: new HotspotClient(['name' => 'Rahim', 'expires_at' => now()->addDays(2), 'monthly_fee' => 500]);

        $previews = [];
        foreach (HotspotSettings::SMS_KINDS as $kind) {
            $previews[$kind] = $this->notifier->render($kind, $sample, ['amount' => '500', 'date' => $kind === 'renewed' ? now()->addDays(30)->format('d-m-Y') : null]);
        }

        return view('hotspot.settings', [
            'settings'   => $this->settings,
            'ready'      => $ready,
            'sample'     => $sample,
            'previews'   => $previews,
            'values'     => [
                '{name}' => $sample->name,
                '{date}' => $sample->expires_at ? $sample->expires_at->format('d-m-Y') : '',
                '{fee}' => $sample->effectiveFee() !== null ? number_format($sample->effectiveFee()) . ' টাকা' : 'বিল',
                '{amount}' => '500',
                '{methods}' => (string) isp_setting('payment_methods', config('sms.payment_methods', '')),
                '{number}' => (string) isp_setting('payment_number', config('sms.payment_number', '')),
                '{isp}' => (string) isp_name(),
            ],
            // 15 a page; "log_page" so other page links never clash, #log keeps the list in view
            'log'        => $ready
                ? HotspotNotification::with('client')->orderByDesc('id')->paginate(15, ['*'], 'log_page')->fragment('log')
                : collect(),
            'lastTick'   => $this->notifier->lastTick(),
            'lastFrom'   => \App\Models\IspSetting::get(HotspotNotifier::KEY_LAST_TICK_FROM),
            'taskFile'   => $this->taskFile(),
            'envChat'    => (string) config('services.telegram.chat_id', ''),
            'botSet'     => trim((string) config('services.telegram.bot_token', '')) !== '',
        ]);
    }

    public function savePrices(Request $request)
    {
        $rules = [];
        foreach (array_merge(HotspotClient::SPEED_OPTIONS, [0]) as $speed) {
            $rules["price.{$speed}"] = 'nullable|integer|min:0|max:100000';
        }
        $data = $request->validate($rules);
        $this->settings->savePrices($data['price'] ?? []);
        Flash::success('Package prices saved. Clients without their own monthly fee use these in the Renew dialog and in SMS.');

        return redirect()->to(route('hotspot.settings') . '#prices');
    }

    public function saveSms(Request $request)
    {
        $rules = ['days_before' => 'required|integer|min:1|max:7', 'from_hour' => 'required|integer|min:0|max:23', 'to_hour' => 'required|integer|min:1|max:24'];
        foreach (HotspotSettings::SMS_KINDS as $kind) {
            $rules["{$kind}_on"] = 'nullable|boolean';
            $rules["{$kind}_text"] = 'required|string|max:480';
        }
        $data = $request->validate($rules);
        if ((int) $data['to_hour'] <= (int) $data['from_hour']) {
            return back()->withErrors(['to_hour' => 'The end hour must be after the start hour.'])->withInput();
        }
        $this->settings->saveSms($data);

        $on = array_filter(HotspotSettings::SMS_KINDS, fn ($k) => $this->settings->smsOn($k));
        Flash::success('Client SMS saved. ' . ($on ? 'ON: ' . implode(', ', $on) . '.' : 'All client SMS are OFF.'));

        return redirect()->to(route('hotspot.settings') . '#sms');
    }

    public function saveAlerts(Request $request)
    {
        $rules = [
            'telegram_chat'  => ['nullable', 'string', 'max:40', 'regex:/^-?[0-9]+$|^@[A-Za-z0-9_]{4,}$/'],
            'owner_phone'    => 'nullable|string|max:20',
            'silent_minutes' => 'required|integer|min:10|max:240',
            'summary_hour'   => 'required|integer|min:0|max:23',
        ];
        foreach (array_keys(HotspotSettings::ALERT_KINDS) as $kind) {
            $rules["{$kind}_on"] = 'nullable|boolean';
        }
        $data = $request->validate($rules, ['telegram_chat.regex' => 'A Telegram chat id is a number (groups start with -), or @channelname.']);
        if (!empty($data['owner_phone']) && !SmsGateway::normalize($data['owner_phone'])) {
            return back()->withErrors(['owner_phone' => 'Write a mobile number like 01XXXXXXXXX.'])->withInput();
        }
        $this->settings->saveAlerts($data);
        Flash::success('Owner alerts saved.' . ($this->settings->telegramReady() ? '' : ' Telegram is not set up (bot token / chat id), so alerts can only go by SMS.'));

        return redirect()->to(route('hotspot.settings') . '#alerts');
    }

    public function testSms(Request $request)
    {
        $data = $request->validate(['phone' => 'required|string|max:20', 'kind' => 'required|in:' . implode(',', HotspotSettings::SMS_KINDS)]);
        if (!SmsGateway::normalize($data['phone'])) {
            return back()->withErrors(['phone' => 'Write a mobile number like 01XXXXXXXXX.'])->withInput();
        }
        if (!$this->notifier->ready()) {
            Flash::error('Run the hotspot_notifications migration first.');

            return redirect()->to(route('hotspot.settings') . '#sms');
        }
        $row = $this->notifier->testSms($data['phone'], $data['kind']);
        $row->status === 'sent'
            ? Flash::success("Test SMS sent to {$row->recipient}.")
            : Flash::error('Test SMS failed: ' . ($row->error ?: $row->status));

        return redirect()->to(route('hotspot.settings') . '#sms');
    }

    public function testAlert()
    {
        if (!$this->notifier->ready()) {
            Flash::error('Run the hotspot_notifications migration first.');

            return redirect()->to(route('hotspot.settings') . '#alerts');
        }
        if (!$this->settings->telegramReady()) {
            Flash::error('Telegram is not set up: TELEGRAM_BOT_TOKEN in .env and a chat id are needed.');

            return redirect()->to(route('hotspot.settings') . '#alerts');
        }
        $row = $this->notifier->testAlert();
        $row->status === 'sent'
            ? Flash::success('Test alert sent to Telegram chat ' . $row->recipient . '.')
            : Flash::error('Test alert failed: ' . ($row->error ?: $row->status));

        return redirect()->to(route('hotspot.settings') . '#alerts');
    }

    /** Run the checks now (button): sends whatever is due right away. */
    public function runNow()
    {
        if (!$this->notifier->ready()) {
            Flash::error('Run the hotspot_notifications migration first.');
        } else {
            $done = $this->notifier->tick(null, 'button');
            Flash::success($done ? 'Checked: ' . collect($done)->map(fn ($n, $k) => (HotspotNotification::KINDS[$k] ?? $k) . ' ' . $n)->implode(', ') . '.' : 'Checked: nothing to send right now.');
        }

        return redirect()->to(route('hotspot.settings') . '#log');
    }

    /**
     * A tiny .vbs that runs "hotspot:tick" without a console window, for Windows Task Scheduler.
     * Written into storage/app/scheduler (made / refreshed when the page opens).
     */
    private function taskFile(): ?string
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            return null;
        }
        $dir = storage_path('app' . DIRECTORY_SEPARATOR . 'scheduler');
        $file = $dir . DIRECTORY_SEPARATOR . 'hotspot-tick.vbs';
        $php = BackgroundArtisan::phpBinary();
        $body = "' Carnival panel: hotspot SMS and alerts, run by Windows Task Scheduler every 5 minutes (no window).\r\n"
            . "' Runs only \"php artisan hotspot:tick\", not the whole Laravel schedule.\r\n"
            . 'CreateObject("WScript.Shell").Run """' . $php . '"" ""' . base_path('artisan') . '"" hotspot:tick --from=task", 0, False' . "\r\n";
        try {
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            if (!is_file($file) || file_get_contents($file) !== $body) {
                file_put_contents($file, $body);
            }
        } catch (\Throwable $e) {
            return null;
        }

        return $file;
    }
}
