<?php

use Illuminate\Support\Facades\Schedule;

// Lepas hold booking kedaluwarsa setiap menit (butuh `php artisan schedule:run` via cron di produksi).
Schedule::command('bookings:sweep-expired')->everyMinute();
