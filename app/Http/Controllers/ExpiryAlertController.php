<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientExpiryAlert;
use App\Models\Isp;
use App\Services\BackgroundArtisan;
use App\Services\ExpiryAlerts;
use App\Services\ExpiryAlertSettings;
use App\Services\HotspotSettings;
use App\Services\SmsGateway;
use App\Support\ScheduleMonitor;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Settings → Expiry alerts: the automatic SMS to ISP clients before / on / after their expiry date. */
class ExpiryAlertController extends Controller
{
    private const TODAY_ROWS = 60;

    private $settings;
    private $alerts;

    public function __construct(ExpiryAlertSettings $settings, ExpiryAlerts $alerts)
    {
        $this->settings = $settings;
        $this->alerts = $alerts;
    }

    public function index()
    {
        $ready = $this->alerts->ready();

        $rules = [];
        $today = collect();
        foreach (ExpiryAlertSettings::RULES as $key => $meta) {
            $rules[$key] = $this->settings->rule($key) + ['meta' => $meta, 'per_day' => $this->alerts->perDay($key)];
        }
        foreach ($this->settings->activeRules() as $key) {
            foreach ($this->alerts->clientsFor($key) as $client) {
                $today->push(['rule' => $key, 'client' => $client]);
            }
        }
        $done = $ready
            ? ClientExpiryAlert::whereIn('client_id', $today->pluck('client.id')->unique())->get()
                ->keyBy(fn ($a) => $a->client_id . '|' . $a->rule . '|' . $a->expires_on->toDateString())
            : collect();
        $today = $today->map(fn ($r) => $r + ['alert' => $done->get($r['client']->id . '|' . $r['rule'] . '|' . $r['client']->expiration->toDateString())]);
        $due = $today->filter(fn ($r) => !$r['alert'] || $r['alert']->status === 'waiting')->count();

        $sample = new Client(['name' => 'রহিম উদ্দিন', 'username' => 'rahim01', 'package' => '30 Mbps', 'isp_code' => optional(Isp::getDefault())->isp_code]);
        $values = [];
        foreach (ExpiryAlertSettings::RULES as $key => $meta) {
            $days = $rules[$key]['days'];
            $sample->expiration = now()->startOfDay()->addDays($key === 'after' ? -$days : $days);
            foreach (array_keys(ExpiryAlertSettings::PLACEHOLDERS) as $tag) {
                $values[$key][$tag] = $this->alerts->render($tag, $sample, 500);
            }
        }

        return view('expiry_alerts.index', [
            'settings'  => $this->settings,
            'ready'     => $ready,
            'rules'     => $rules,
            'values'    => $values,
            'isps'      => $this->isps(),
            'fresh'     => $this->alerts->listUpdatedOn(),
            'today'     => $today->sortBy(fn ($r) => $r['alert'] ? 1 : 0)->take(self::TODAY_ROWS)->values(),
            'todayAll'  => $today->count(),
            'due'       => $due,
            'sentToday' => $this->alerts->sentToday(),
            'log'       => $ready
                ? ClientExpiryAlert::with('client')->orderByDesc('updated_at')->orderByDesc('id')->paginate(15, ['*'], 'log_page')->fragment('log')
                : null,
            'state'     => $this->settings->state(),
            'alive'     => ScheduleMonitor::schedulerAlive(),
            'smsReady'  => trim((string) config('services.mram.api_key')) !== '' && trim((string) config('services.mram.sender_id')) !== '',
            'telegramReady' => trim((string) config('services.telegram.bot_token')) !== '' && trim((string) config('services.telegram.chat_id')) !== '',
            'hotspotOn' => app(HotspotSettings::class)->smsOn('expiring'),
        ]);
    }

    public function update(Request $request)
    {
        $rules = [
            'on'          => 'nullable|boolean',
            'from_hour'   => 'required|integer|min:0|max:23',
            'to_hour'     => 'required|integer|min:1|max:24|gt:from_hour',
            'daily_limit' => 'required|integer|min:1|max:2000',
            'isps'        => 'required|array|min:1',
            'isps.*'      => ['string', Rule::in(array_keys($this->isps()))],
            'skip_paid'   => 'nullable|boolean',
            'telegram'    => 'nullable|boolean',
        ];
        $names = ['to_hour' => 'end hour', 'from_hour' => 'start hour', 'daily_limit' => 'daily limit'];
        foreach (ExpiryAlertSettings::RULES as $key => $meta) {
            $rules["rules.{$key}.on"] = 'nullable|boolean';
            $rules["rules.{$key}.days"] = ($meta['max'] ? 'required' : 'nullable') . "|integer|min:{$meta['min']}|max:{$meta['max']}";
            $rules["rules.{$key}.text"] = 'required|string|max:' . ExpiryAlertSettings::TEXT_MAX;
            $names["rules.{$key}.days"] = 'days of "' . $meta['label'] . '"';
            $names["rules.{$key}.text"] = 'text of "' . $meta['label'] . '"';
        }
        $data = $request->validate($rules, [
            'isps.required' => 'Pick at least one ISP.',
            'to_hour.gt'    => 'The end hour must be after the start hour.',
        ], $names);

        $on = array_filter(array_keys(ExpiryAlertSettings::RULES), fn ($k) => !empty($data['rules'][$k]['on']));
        if (!empty($data['on']) && !$on) {
            return back()->withInput()->withErrors(['on' => 'Switch on at least one message, or switch the alerts off.']);
        }
        if (!empty($data['rules']['before']['on']) && !empty($data['rules']['last']['on'])
            && (int) $data['rules']['last']['days'] >= (int) $data['rules']['before']['days']) {
            return back()->withInput()->withErrors(['rules.last.days' => 'The last reminder must be closer to the expiry date than the first one.']);
        }

        $this->settings->save($data, array_keys($this->isps()));

        return redirect()->route('expiry-alerts.index')->with('ea_ok', $this->settings->enabled()
            ? 'Saved. Expiry alerts are ON.'
            : 'Saved. Expiry alerts are OFF, no SMS goes out.');
    }

    /** One SMS with sample values to a phone of your own. */
    public function test(Request $request, SmsGateway $sms)
    {
        $data = $request->validate([
            'phone' => 'required|string|max:20',
            'rule'  => ['required', Rule::in(array_keys(ExpiryAlertSettings::RULES))],
        ]);
        $back = redirect()->to(route('expiry-alerts.index') . '#test')->withInput();
        if (!SmsGateway::normalize($data['phone'])) {
            return $back->withErrors(['phone' => 'Write a mobile number like 01XXXXXXXXX.']);
        }

        $rule = $this->settings->rule($data['rule']);
        $client = new Client(['name' => 'রহিম উদ্দিন', 'username' => 'rahim01', 'package' => '30 Mbps', 'isp_code' => optional(Isp::getDefault())->isp_code]);
        $client->expiration = now()->startOfDay()->addDays($data['rule'] === 'after' ? -$rule['days'] : $rule['days']);
        $result = $sms->sendAndLog($data['phone'], $this->alerts->render($rule['text'], $client, 500), null, 'test', 'expiry');

        return $result['ok']
            ? $back->with('ea_ok', 'Test SMS sent to ' . $data['phone'] . '.')
            : $back->withErrors(['phone' => 'Test SMS failed: ' . $result['error']]);
    }

    /** "Send now": the same run as the scheduler, in the background, at any hour. */
    public function run()
    {
        $back = redirect()->to(route('expiry-alerts.index') . '#today');
        if (!$this->alerts->ready() || !$this->settings->enabled()) {
            return $back->withErrors(['run' => 'Switch the expiry alerts on first.']);
        }

        return BackgroundArtisan::start('clients:expiry-sms --now')
            ? $back->with('ea_ok', 'Sending started in the background. Refresh this page in a minute to see the result.')
            : $back->withErrors(['run' => 'Could not start it from here. The SMS go out with the next scheduled run.']);
    }

    /** isp_code => name: the ISP profiles plus any code clients have. */
    private function isps(): array
    {
        $isps = Isp::getAllCached()->pluck('isp_name', 'isp_code')->all();
        foreach (Client::query()->notClosed()->whereNotNull('isp_code')->distinct()->pluck('isp_code') as $code) {
            $isps[$code] = $isps[$code] ?? ucfirst($code);
        }
        ksort($isps);

        return $isps;
    }
}
