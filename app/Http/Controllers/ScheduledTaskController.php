<?php

namespace App\Http\Controllers;

use App\Console\Commands\SendDueBillRemindersCommand;
use App\Models\IspSetting;
use App\Support\ScheduleMonitor;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Settings → Scheduled tasks: what runs on its own, when, whether it really ran,
 * and how to switch the scheduler on (Windows Task Scheduler or cron).
 */
class ScheduledTaskController extends Controller
{
    public const WINDOWS_TASK = 'Carnival panel scheduler';

    public function index()
    {
        $events = $this->events();
        $known = $this->catalog();

        $tasks = [];
        foreach ($events as $event) {
            $command = $this->commandName($event);
            if ($command === null) {
                continue; // the heartbeat closure
            }
            $meta = $known[$command] ?? ['title' => $command, 'what' => $event->description ?: 'Custom task.', 'icon' => 'fa-cog', 'tone' => 'navy', 'needs' => []];
            $tasks[] = $meta + [
                'command'  => $command,
                'cron'     => $event->expression,
                'when'     => $this->humanWhen($event->expression),
                'next'     => Carbon::instance($event->nextRunDate())->timezone(config('app.timezone')),
                'last'     => ScheduleMonitor::get($command),
                'checks'   => $this->checks($command),
                'switch'   => $command === 'due-bills:send-reminders' ? [
                    'on'    => SendDueBillRemindersCommand::enabled(),
                    'bills' => SendDueBillRemindersCommand::bills()->count(),
                ] : null,
            ];
        }

        // started by the app itself (router check-ins / a Windows task), not by the Laravel schedule
        $background = [];
        if (array_key_exists('hotspot:tick', Artisan::all())) {
            $background[] = [
                'command' => 'hotspot:tick',
                'title'   => 'Hotspot SMS and alerts',
                'what'    => 'Sends due hotspot SMS (expiring, expired, renewed) and owner alerts. It starts by itself when the router checks in or a hotspot page is opened, and from the Windows task "Carnival panel hotspot checks" if that is set up in Hotspot → Settings.',
                'icon'    => 'fa-wifi',
                'link'    => \Illuminate\Support\Facades\Route::has('hotspot.settings') ? route('hotspot.settings') : null,
            ];
        }

        $php = $this->phpBinary();
        $vbs = $this->scriptPath();

        return view('scheduled_tasks.index', [
            'tasks'        => $tasks,
            'background'   => $background,
            'alive'        => ScheduleMonitor::schedulerAlive(),
            'heartbeat'    => ScheduleMonitor::lastHeartbeat(),
            'isWindows'    => DIRECTORY_SEPARATOR === '\\',
            'php'          => $php,
            'artisan'      => base_path('artisan'),
            'basePath'     => base_path(),
            'vbs'          => $vbs,
            'vbsReady'     => File::exists($vbs),
            'taskName'     => self::WINDOWS_TASK,
            'timezone'     => config('app.timezone'),
        ]);
    }

    /** Writes the small hidden-window launcher Windows Task Scheduler runs every minute. */
    public function script(Request $request)
    {
        $vbs = $this->scriptPath();
        File::ensureDirectoryExists(dirname($vbs));
        File::put($vbs, $this->scriptBody());

        return redirect()->route('scheduled-tasks.index')
            ->with('schedule_ok', 'Launcher file saved. Now run the setup command below once in PowerShell.');
    }

    /** Switch the daily bill reminder SMS on or off. The reminder buttons on Due bills work either way. */
    public function billReminders(Request $request)
    {
        $on = (bool) $request->validate(['on' => 'required|boolean'])['on'];
        IspSetting::set(SendDueBillRemindersCommand::SETTING, $on ? '1' : '0');
        Log::info('Automatic bill reminders switched ' . ($on ? 'on' : 'off'), ['user_id' => auth()->id()]);

        return redirect()->route('scheduled-tasks.index')->with('schedule_ok', $on
            ? 'Bill reminder SMS is ON. It goes out every day at 9:00 AM.'
            : 'Bill reminder SMS is OFF. Nothing goes out by itself.');
    }

    private function events(): array
    {
        app(ConsoleKernel::class); // defines the schedule
        return app(Schedule::class)->events();
    }

    private function commandName($event): ?string
    {
        if (!$event->command) {
            return null;
        }
        // '"C:\...\php.exe" "artisan" due-bills:send-reminders' -> 'due-bills:send-reminders'
        if (preg_match('/artisan["\']?\s+([a-z0-9:\-_]+)/i', $event->command, $m)) {
            return $m[1];
        }

        return trim($event->command);
    }

    private function catalog(): array
    {
        return [
            'due-bills:send-reminders' => [
                'title' => 'Bill reminder SMS',
                'title_bn' => 'বকেয়া বিলের এসএমএস',
                'what'  => 'Sends an SMS to every client whose bill is unpaid and past its due date. A bill gets at most one reminder a day, so clients who still have not paid get one again the next day. The reminder buttons on the Due bills page work even when this is off.',
                'icon'  => 'fa-sms', 'tone' => 'brand',
                'needs' => ['SMS gateway key and sender ID (.env MRAM_API_KEY, MRAM_SENDER_ID)'],
            ],
            'clients:expiry-sms' => [
                'title' => 'Client expiry SMS',
                'title_bn' => 'মেয়াদ শেষের এসএমএস',
                'what'  => 'Sends ISP clients an SMS before, on or after their expiry date, as set in Settings → Expiry alerts. It looks every 15 minutes, sends only between the hours set there, and each message goes out once.',
                'icon'  => 'fa-bell', 'tone' => 'brand',
                'needs' => ['Expiry alerts switched on in Settings → Expiry alerts'],
            ],
            'chat:task-reminders' => [
                'title' => 'Chat task reminders',
                'title_bn' => 'চ্যাটের কাজের রিমাইন্ডার',
                'what'  => 'When the time of a task given in Team Chat has come and it is not marked as done, the person who has it gets one notification.',
                'icon'  => 'fa-tasks', 'tone' => 'sky',
                'needs' => ['Phone notifications switched on in Team Chat, for whoever should get them'],
            ],
            'panel:notices' => [
                'title' => 'Daily notices',
                'title_bn' => 'সকালের সারাংশ ও টাকা দেওয়ার কথা',
                'what'  => 'Once a day each: the morning summary for the owner, and a reminder about clients who promised to pay today (notification to the collectors, SMS to the client). Times and switches are in Settings → Daily notices.',
                'icon'  => 'fa-sun', 'tone' => 'sky',
                'needs' => ['Phone notifications switched on in Team Chat, for whoever should get them'],
            ],
            'clients:notify-expired' => [
                'title' => 'Hotspot expiry alert (Telegram)',
                'title_bn' => 'হটস্পট মেয়াদ শেষের টেলিগ্রাম',
                'what'  => 'Posts one Telegram message to the office chat for each active hotspot client whose time has run out, and for each one that runs out tomorrow. It does not message the clients.',
                'icon'  => 'fa-paper-plane', 'tone' => 'sky',
                'needs' => ['Telegram bot token and chat ID (.env TELEGRAM_BOT_TOKEN, TELEGRAM_CHAT_ID)'],
            ],
            'ai:monthly-summary' => [
                'title' => 'Monthly business summary (AI)',
                'title_bn' => 'মাসিক ব্যবসার সারাংশ',
                'what'  => "On the 1st of every month, sends last month's numbers to the owner's Telegram chat: collection, dues, new / closed / expired clients, tickets, expenses and hotspot, written in Bangla by AI with a few suggestions. Without an AI key it sends the plain numbers.",
                'icon'  => 'fa-magic', 'tone' => 'brand',
                'needs' => ['Telegram bot token and chat ID (.env TELEGRAM_BOT_TOKEN, TELEGRAM_CHAT_ID)', 'AI key (.env GEMINI_API_KEY) for the written summary'],
            ],
            'db:backup' => [
                'title' => 'Database backup',
                'title_bn' => 'ডাটাবেজ ব্যাকআপ',
                'what'  => 'Saves a copy of the whole database on this machine. Files and the last result are in Settings → Database backup. A failure goes to Telegram.',
                'icon'  => 'fa-database', 'tone' => 'navy',
                'needs' => [],
            ],
            'mikrotik:backup' => [
                'title' => 'Router backup',
                'title_bn' => 'রাউটার ব্যাকআপ',
                'what'  => 'Saves the MikroTik configuration on this PC over SSH. If the scheduler is off it is also started when the router checks in and the last backup is old.',
                'icon'  => 'fa-server', 'tone' => 'navy',
                'needs' => ['Router API and SSH set up in Hotspot → Router'],
            ],
        ];
    }

    /** [label, ok|warn|bad] lines about what a task needs. */
    private function checks(string $command): array
    {
        switch ($command) {
            case 'due-bills:send-reminders':
                $ok = trim((string) config('services.mram.api_key')) !== '' && trim((string) config('services.mram.sender_id')) !== '';
                return [[$ok ? 'SMS gateway is set' : 'SMS gateway key or sender ID missing', $ok ? 'ok' : 'bad']];
            case 'clients:expiry-sms':
                $on = app(\App\Services\ExpiryAlertSettings::class)->enabled();
                return [[$on ? 'Switched on' : 'Switched off: no expiry SMS goes out', $on ? 'ok' : 'warn']];
            case 'clients:notify-expired':
                $ok = trim((string) config('services.telegram.bot_token')) !== '' && trim((string) config('services.telegram.chat_id')) !== '';
                return [[$ok ? 'Telegram is set' : 'Telegram bot token or chat ID missing', $ok ? 'ok' : 'bad']];
            case 'ai:monthly-summary':
                $tg = trim((string) config('services.telegram.bot_token')) !== '' && trim((string) config('services.telegram.chat_id')) !== '';
                $ai = app(\App\Services\AiClient::class)->enabled();
                return [
                    [$tg ? 'Telegram is set' : 'Telegram bot token or chat ID missing', $tg ? 'ok' : 'bad'],
                    [$ai ? 'AI key is set: the summary is written by AI' : 'No AI key: plain numbers are sent', $ai ? 'ok' : 'warn'],
                ];
            case 'db:backup':
                $late = app(\App\Services\DatabaseBackups::class)->late();
                return [[$late ? 'No good backup in the last two days' : 'A recent backup exists', $late ? 'bad' : 'ok']];
            case 'mikrotik:backup':
                $lastOk = IspSetting::get('mikrotik_backup_last_ok');
                $err = IspSetting::get('mikrotik_backup_last_error');
                $out = [];
                $out[] = $lastOk ? ['Last good backup ' . Carbon::parse($lastOk)->diffForHumans(), Carbon::parse($lastOk)->gt(now()->subDays(2)) ? 'ok' : 'warn'] : ['No backup made yet', 'warn'];
                if ($err) {
                    $out[] = [\Illuminate\Support\Str::limit($err, 120), 'bad'];
                }
                return $out;
        }

        return [];
    }

    private function humanWhen(string $cron): string
    {
        if ($cron === '* * * * *') {
            return 'Every minute';
        }
        if (preg_match('/^\*\/(\d+) \* \* \* \*$/', $cron, $m)) {
            return 'Every ' . $m[1] . ' minutes';
        }
        if (preg_match('/^(\d+) (\d+) \* \* \*$/', $cron, $m)) {
            return 'Every day at ' . Carbon::createFromTime((int) $m[2], (int) $m[1])->format('h:i A');
        }

        return 'Cron ' . $cron;
    }

    public function scriptPath(): string
    {
        return storage_path('app' . DIRECTORY_SEPARATOR . 'scheduler' . DIRECTORY_SEPARATOR . 'schedule-run.vbs');
    }

    public function scriptBody(): string
    {
        return "' Carnival panel: runs \"php artisan schedule:run\" without a console window.\r\n"
            . "' Windows Task Scheduler starts this every minute (task \"" . self::WINDOWS_TASK . "\").\r\n"
            . "Set sh = CreateObject(\"WScript.Shell\")\r\n"
            . 'sh.CurrentDirectory = "' . base_path() . "\"\r\n"
            . 'sh.Run """' . $this->phpBinary() . '"" ""' . base_path('artisan') . '"" schedule:run", 0, False' . "\r\n";
    }

    /** The CLI php.exe (the web server may run php-cgi or a module). */
    public function phpBinary(): string
    {
        $candidates = [];
        if (PHP_BINARY) {
            $candidates[] = preg_replace('/php-cgi(\.exe)?$/i', 'php$1', PHP_BINARY);
        }
        $candidates[] = PHP_BINDIR . DIRECTORY_SEPARATOR . (DIRECTORY_SEPARATOR === '\\' ? 'php.exe' : 'php');
        foreach ($candidates as $c) {
            if ($c && preg_match('/php(\.exe)?$/i', $c) && @is_file($c)) {
                return $c;
            }
        }

        return 'php';
    }
}
