<?php

namespace App\Console\Commands;

use App\Models\DueBill;
use App\Models\IspSetting;
use Illuminate\Console\Command;

class SendDueBillRemindersCommand extends Command
{
    /** isp_settings key of the switch on Settings → Scheduled tasks. Off until an admin switches it on. */
    public const SETTING = 'due_bill_auto_reminders';

    protected $signature = 'due-bills:send-reminders';

    protected $description = 'Send daily SMS reminders for unpaid and overdue bills';

    public static function enabled(): bool
    {
        return (string) IspSetting::get(self::SETTING, '0') === '1';
    }

    /** Bills that get a reminder: not fully paid and the due date has come. */
    public static function bills()
    {
        return DueBill::query()
            ->whereIn('status', ['unpaid', 'partially_paid', 'overdue'])
            ->where('due_date', '<=', today());
    }

    public function handle(): int
    {
        if (!self::enabled()) {
            $this->info('Switched off in Settings → Scheduled tasks. Nothing sent.');

            return self::SUCCESS;
        }

        $sent = 0;

        self::bills()->with('client')
            ->chunkById(100, function ($bills) use (&$sent) {
                foreach ($bills as $bill) {
                    if ($bill->sendReminder()) {
                        $sent++;
                    }
                }
            });

        $this->info("Sent {$sent} due bill reminder(s).");
        return self::SUCCESS;
    }
}