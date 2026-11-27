<?php

namespace App\Console\Commands;

use App\Services\AiInsights;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Sends last month's business summary to the owner's Telegram chat (TELEGRAM_CHAT_ID):
 * written in Bangla by AI from the totals, or plain numbers when the AI is off or fails.
 */
class AiMonthlySummaryCommand extends Command
{
    protected $signature = 'ai:monthly-summary
        {--month= : The month to sum up, YYYY-MM (default: last month)}
        {--dry-run : Print the summary instead of sending it}';

    protected $description = "Send last month's business summary (AI, Bangla) to the owner on Telegram";

    public function handle(AiInsights $ai): int
    {
        $month = now()->subMonthNoOverflow()->startOfMonth();
        if ($this->option('month')) {
            if (!preg_match('/^\d{4}-\d{2}$/', $this->option('month'))) {
                $this->error('Use --month=YYYY-MM, e.g. --month=2026-10');

                return self::FAILURE;
            }
            $month = Carbon::createFromFormat('Y-m-d', $this->option('month') . '-01')->startOfMonth();
        }

        $text = $ai->monthlySummary($month);
        $byAi = $text !== null;
        if (!$byAi) {
            $text = $ai->plainSummary($month);
        }

        if ($this->option('dry-run')) {
            $this->line($text);
            $this->info($byAi ? '(written by AI, not sent)' : '(plain numbers: AI off or failed, not sent)');

            return self::SUCCESS;
        }

        if (!sendTelegram($text)) {
            $this->error('Telegram send failed (check TELEGRAM_BOT_TOKEN and TELEGRAM_CHAT_ID).');

            return self::FAILURE;
        }

        $this->info('Summary for ' . $month->format('F Y') . ' sent' . ($byAi ? ' (AI).' : ' (plain numbers).'));

        return self::SUCCESS;
    }
}
