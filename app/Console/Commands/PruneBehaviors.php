<?php

namespace App\Console\Commands;

use App\Models\UserBehavior;
use Illuminate\Console\Command;

class PruneBehaviors extends Command
{
    protected $signature = 'behaviors:prune
                            {--days=180 : Delete behavior events older than this many days}
                            {--chunk=1000 : Delete in chunks of this size}';

    protected $description = 'Delete old user behavior events to keep the database lean';

    public function handle(): void
    {
        $days = (int) $this->option('days');
        $chunk = (int) $this->option('chunk');
        $cutoff = now()->subDays($days);

        $total = UserBehavior::where('created_at', '<', $cutoff)->count();

        if ($total === 0) {
            $this->info("No behavior events older than {$days} days.");

            return;
        }

        $this->info("Pruning {$total} behavior events older than {$cutoff->toDateString()}...");

        $deleted = 0;
        do {
            $batch = UserBehavior::where('created_at', '<', $cutoff)
                ->limit($chunk)
                ->delete();
            $deleted += $batch;

            if ($batch > 0) {
                $this->output->write("\r  Deleted {$deleted} / {$total}");
            }
        } while ($batch > 0);

        $this->newLine();
        $this->info("Done. Deleted {$deleted} behavior events.");
    }
}
