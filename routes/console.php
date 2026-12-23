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
| NGP Agent Production Schedule — Setiap 2 Hari Sekali (Timezone: Asia/Jakarta)
|--------------------------------------------------------------------------
|
| Menjalankan NGP Agent secara otomatis setiap 2 hari sekali berdasarkan jam
| yang dikonfigurasi di Backoffice (default 08:00 WIB / Asia/Jakarta).
| DRAFT-ONLY POLICY: Seluruh artikel tersimpan sebagai Draft / Pending Review.
|
*/
$ngpScheduleTime = '08:00';
$ngpTimezone = 'Asia/Jakarta';
try {
    $ngpCfg = app(NgpAgentConfig::class);
    $ngpScheduleTime = $ngpCfg->dailyTime();
    $ngpTimezone = $ngpCfg->timezone();
} catch (\Throwable $e) {
    // Fallback aman sebelum tabel site_settings tersedia
}

[$ngpHour, $ngpMinute] = array_pad(explode(':', $ngpScheduleTime), 2, '00');
$ngpHour = (int) $ngpHour;
$ngpMinute = (int) $ngpMinute;

Schedule::command('ngp:audit-content --refresh-keywords')
    ->weeklyOn(1, '07:00')
    ->timezone($ngpTimezone)
    ->withoutOverlapping(20)
    ->appendOutputTo(storage_path('logs/ngp-agent.log'));

Schedule::command('ngp:refresh-knowledge')
    ->dailyAt('07:30')
    ->timezone($ngpTimezone)
    ->withoutOverlapping(15)
    ->appendOutputTo(storage_path('logs/ngp-agent.log'));

Schedule::command('ngp:run-agent --mode=draft --source=scheduler')
    ->cron("{$ngpMinute} {$ngpHour} */2 * *")
    ->timezone($ngpTimezone)
    ->withoutOverlapping(30)
    ->appendOutputTo(storage_path('logs/ngp-agent.log'));
