<?php

namespace App\Console\Commands;

use App\Services\DailyNotices;
use Illuminate\Console\Command;

class PanelNoticesCommand extends Command
{
    protected $signature = 'panel:notices';

    protected $description = 'Morning summary and "promised to pay today" reminders, each once a day at the time set in Settings → Daily notices';

    public function handle(DailyNotices $notices): int
    {
        $sent = $notices->run();
        $this->info($sent ? json_encode($sent) : 'Nothing to send now.');

        return 0;
    }
}
