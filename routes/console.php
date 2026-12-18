<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('carts:check-abandoned')->hourly();
Schedule::command('behaviors:prune --days=180')->daily();
