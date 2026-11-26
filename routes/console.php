<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| NGP Agent Daily Production Schedule
|--------------------------------------------------------------------------
|
| Menjalankan NGP Agent setiap hari pada pukul 06:00 pagi untuk menghasilkan
| 1 artikel bisnis baru berkualitas tinggi (>2.500 kata) lengkap dengan visual,
| SEO & GEO metadata, dan disimpan dalam status DRAFT untuk ditinjau pemilik.
|
*/
Schedule::command('ngp:run-agent --mode=draft')
    ->dailyAt('06:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/ngp-agent.log'));
