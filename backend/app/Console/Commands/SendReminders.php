<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ReminderService;
use Illuminate\Console\Command;

/** R18: sends due reminders (scheduled every 15 minutes in routes/console.php). */
class SendReminders extends Command
{
    protected $signature = 'reminders:send {--user= : Only send the reminders of this user id}';

    protected $description = 'Send due trip reminders and daily digests';

    public function handle(ReminderService $reminders): int
    {
        $user = null;

        if ($this->option('user') !== null) {
            $user = User::find($this->option('user'));

            if ($user === null) {
                $this->error('No user with id '.$this->option('user').'.');

                return self::FAILURE;
            }
        }

        $counts = $reminders->scanUpcomingEvents($user);

        foreach ($counts as $type => $count) {
            $this->line(sprintf('%-22s %d', $type, $count));
        }

        $this->info('Sent '.array_sum($counts).' reminders.');

        return self::SUCCESS;
    }
}
