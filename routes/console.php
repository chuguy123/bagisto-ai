<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('carts:check-abandoned')->hourly();
Schedule::command('behaviors:prune --days=180')->daily();

// Statistical analyses are free, so they can run often.
Schedule::command('ai:analyze-prices')->dailyAt('03:00');
Schedule::command('ai:analyze-sales')->dailyAt('03:10');

// Copy grading costs money per product, so it runs weekly and inside the run
// budget. Unchanged descriptions are served from cache and cost nothing.
Schedule::command('ai:analyze-products')->weeklyOn(1, '03:30');
