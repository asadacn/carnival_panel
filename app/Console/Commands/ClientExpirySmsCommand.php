<?php

namespace App\Console\Commands;

use App\Services\ExpiryAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Expiry SMS to ISP clients. Scheduled every 15 minutes; does nothing unless switched on in
 * Settings → Expiry alerts, and every message goes out once.
 */
class ClientExpirySmsCommand extends Command
{
    protected $signature = 'clients:expiry-sms {--now : ignore the sending hours (the "Send now" button)}';

    protected $description = 'Send due expiry SMS to ISP clients (each only once)';

    public function handle(ExpiryAlerts $alerts): int
    {
        $lock = Cache::lock('client_expiry_sms_running', 900);
        if (!$lock->get()) {
            $this->line('Already running.');

            return self::SUCCESS;
        }

        try {
            $r = $alerts->run((bool) $this->option('now'));
            $this->info("Sent {$r['sent']}, failed {$r['failed']}, skipped {$r['skipped']}, left {$r['left']}." . ($r['note'] ? ' ' . $r['note'] . '.' : ''));
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }
}
