<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Tâches planifiées (conteneur « scheduler » : php artisan schedule:work), à l'heure de config('app.timezone').
 */
Schedule::command('loans:remind-overdue')->dailyAt('08:00')->weekdays()->withoutOverlapping();
Schedule::command('documents:verify-integrity')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('retention:notify-due')->weeklyOn(1, '07:30')->withoutOverlapping();
Schedule::command('audit:verify')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('users:review-inactive')->monthlyOn(1, '07:00')->withoutOverlapping();
