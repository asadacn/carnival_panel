<?php

namespace App\Console\Commands;

use App\Services\ChatTools;
use Illuminate\Console\Command;

class ChatTaskRemindersCommand extends Command
{
    protected $signature = 'chat:task-reminders';

    protected $description = 'Notify people whose team chat task is due and not done';

    public function handle(ChatTools $tools): int
    {
        $this->info($tools->remind() . ' reminded.');

        return 0;
    }
}
