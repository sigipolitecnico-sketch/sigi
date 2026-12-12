<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Reintenta solas las evidencias de pago que no llegaron a Google Drive (Drive caído, cola apagada...)
Schedule::command('sigi:reintentar-evidencias')
    ->hourly()
    ->withoutOverlapping();

// Blindaje anti llenado de disco: depura colas fallidas y lotes antiguos (los logs rotan solos en canal daily)
Schedule::command('queue:prune-failed --hours=168')->dailyAt('03:00');
Schedule::command('queue:prune-batches --hours=168')->dailyAt('03:05');
