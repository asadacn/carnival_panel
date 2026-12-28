<?php

namespace App\Http\Controllers;

use App\Services\DailyNotices;
use App\Services\NoticeSettings;
use App\Services\WebPush;
use App\Support\ScheduleMonitor;
use Illuminate\Http\Request;

/** Settings → Daily notices: morning summary, promised payments, repeat complaints. */
class NoticeController extends Controller
{
    private $settings;
    private $notices;

    public function __construct(NoticeSettings $settings, DailyNotices $notices)
    {
        $this->settings = $settings;
        $this->notices = $notices;
    }

    public function index()
    {
        $people = [];
        foreach (['summary' => 'dashboard.view', 'promise' => 'billing.collect', 'repeat' => 'tickets.handle'] as $key => $permission) {
            $ids = NoticeSettings::usersWith($permission);
            $people[$key] = ['all' => count($ids), 'device' => NoticeSettings::withDevice($ids)];
        }
        $numbers = $this->notices->summary();

        return view('notices.index', [
            's'        => $this->settings->all(),
            'people'   => $people,
            'preview'  => $this->notices->summaryPush($numbers),
            'promised' => $this->notices->promisedToday(),
            'last'     => $this->notices->lastRuns(),
            'alive'    => ScheduleMonitor::schedulerAlive(),
            'aiReady'  => app(\App\Services\AiClient::class)->enabled(),
            'canHear'  => \App\Services\ChatTools::canHear(),
            'smsReady' => trim((string) config('services.mram.api_key')) !== '' && trim((string) config('services.mram.sender_id')) !== '',
            'telegramReady' => trim((string) config('services.telegram.bot_token')) !== '' && trim((string) config('services.telegram.chat_id')) !== '',
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'summary_time' => 'required|date_format:H:i',
            'promise_time' => 'required|date_format:H:i',
            'repeat_count' => 'required|integer|min:2|max:10',
            'repeat_days'  => 'required|integer|min:7|max:90',
        ]);
        $data['repeat_count'] = (int) $data['repeat_count'];
        $data['repeat_days'] = (int) $data['repeat_days'];
        foreach (['summary_push', 'summary_telegram', 'promise_push', 'promise_sms', 'repeat_on', 'rating_sms', 'portal_ai', 'voice_text'] as $switch) {
            $data[$switch] = $request->boolean($switch);
        }
        $this->settings->save($data);

        return redirect()->route('notices.index')->with('nt_ok', 'Saved.');
    }

    /** Today's summary to the devices of whoever pressed the button, nobody else. */
    public function test(Request $request, WebPush $push)
    {
        $sent = $push->toUsers([(int) $request->user()->id], $this->notices->summaryPush($this->notices->summary()));

        return redirect()->route('notices.index')->with($sent ? 'nt_ok' : 'nt_bad', $sent
            ? "Sent to {$sent} of your devices. It should appear in a few seconds."
            : 'None of your devices has notifications switched on. Open Team Chat on your phone and press "Turn on notifications", then try again.');
    }
}
