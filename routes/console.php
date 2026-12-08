<?php

use App\Services\NgpAgent\NgpAgentConfig;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| NGP Agent Daily Production Schedule (Timezone: Asia/Jakarta)
|--------------------------------------------------------------------------
|
| Menjalankan NGP Agent secara otomatis 1x setiap hari berdasarkan jadwal
| yang dikonfigurasi di Backoffice (default 06:00 WIB / Asia/Jakarta).
| DRAFT-ONLY POLICY: Seluruh artikel tersimpan sebagai Draft untuk Admin.
|
*/
$ngpDailyTime = '06:00';
$ngpTimezone = 'Asia/Jakarta';
try {
    $ngpCfg = app(NgpAgentConfig::class);
    $ngpDailyTime = $ngpCfg->dailyTime();
    $ngpTimezone = $ngpCfg->timezone();
} catch (\Throwable $e) {
    // Fallback aman sebelum tabel site_settings tersedia
}

Schedule::command('ngp:run-agent --mode=draft --source=scheduler')
    ->dailyAt($ngpDailyTime)
    ->timezone($ngpTimezone)
    ->withoutOverlapping(30)
    ->appendOutputTo(storage_path('logs/ngp-agent.log'));
