<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Requiere el programador de tareas (`php artisan schedule:run` cada minuto en el cron del servidor)
Schedule::command('equipos:sincronizar')->dailyAt('06:00');
