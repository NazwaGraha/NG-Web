<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class SiteSetting extends Model
{
    protected $fillable = ['key', 'value', 'group'];

    public static function get(string $key, $default = null)
    {
        try {
            return Cache::remember("site_setting_{$key}", 86400, function () use ($key, $default) {
                $setting = static::where('key', $key)->first();

                return $setting ? $setting->value : $default;
            });
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public static function set(string $key, mixed $value, string $group = 'general'): void
    {
        $stored = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value;
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $stored, 'group' => $group]
        );
        Cache::forget("site_setting_{$key}");
        Cache::forget('site_settings_all');
    }

    public static function allKeyed(): array
    {
        try {
            return Cache::remember('site_settings_all', 86400, function () {
                return static::all()->pluck('value', 'key')->toArray();
            });
        } catch (\Throwable $e) {
            return [];
        }
    }
}
