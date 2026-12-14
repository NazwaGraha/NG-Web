<?php

namespace App\Services\NgpAgent;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;

class NgpAgentConfig
{
    /**
     * Baca konfigurasi NGP Agent terpadu (override dari tabel site_settings + fallback config/ngp_agent.php).
     * API Key TIDAK pernah dimasukkan ke payload konfigurasi UI.
     */
    public function all(): array
    {
        $db = $this->readDbSettings();

        $enabled = array_key_exists('ngp_agent_enabled', $db)
            ? filter_var($db['ngp_agent_enabled'], FILTER_VALIDATE_BOOLEAN)
            : (bool) config('ngp_agent.enabled', true);

        $rawMinWords = (int) ($db['ngp_agent_min_words'] ?? config('ngp_agent.content.min_words', 1100));
        // Normalisasi otomatis nilai legacy V1 (>= 2000 kata) ke standar padat V2 (1.100-1.400 kata)
        $normalizedMinWords = $rawMinWords >= 2000 ? 1100 : max(1000, $rawMinWords);

        return [
            'enabled' => $enabled,
            // Draft-Only Policy: dikunci keras sebagai 'draft'
            'publish_mode' => 'draft',
            'ai_provider' => $db['ngp_agent_ai_provider'] ?? 'google_gemini',
            'ai_model' => $db['ngp_agent_ai_model'] ?? config('ngp_agent.gemini.model', 'gemini-flash-latest'),
            'image_provider' => $db['ngp_agent_image_provider'] ?? config('ngp_agent.image.provider', 'gemini_imagen'),
            'image_model' => $db['ngp_agent_image_model'] ?? 'gemini-3.1-flash-image',
            'daily_time' => $this->sanitizeTime($db['ngp_agent_daily_time'] ?? '06:00'),
            'timezone' => $db['ngp_agent_timezone'] ?? 'Asia/Jakarta',
            'min_words' => $normalizedMinWords,
            'language' => $db['ngp_agent_language'] ?? 'id',
            'writing_style' => $db['ngp_agent_writing_style'] ?? 'Profesional, Edukatif, Bahasa Manusia Indonesia, Solutif & Transparan',
            'target_regions' => $this->parseCsv($db['ngp_agent_target_regions'] ?? 'Kabupaten Bogor, Kota Bogor, Ciawi, Sentul, Cibinong, Citeureup, Gunung Putri, Depok, Jabodetabek'),
            'service_focus' => $this->parseCsv($db['ngp_agent_service_focus'] ?? 'WEBSITE, SEO & DIGITAL, INFRASTRUKTUR IT, HARDWARE PC, KONSULTAN IT'),
            'blacklist_keywords' => $this->parseCsv($db['ngp_agent_blacklist_keywords'] ?? 'judi online, slot, pinjol ilegal, crack, bajakan, gratis selamanya'),
            'forbidden_topics' => $this->parseCsv($db['ngp_agent_forbidden_topics'] ?? 'politik, sara, perjudian, software ilegal'),
            'max_retries' => max(1, min(5, (int) ($db['ngp_agent_max_retries'] ?? 3))),
        ];
    }

    public function isEnabled(): bool
    {
        // Respect explicit runtime Config::set('ngp_agent.enabled', false) in tests & CLI
        if (config('ngp_agent.enabled', true) === false) {
            return false;
        }

        return (bool) ($this->all()['enabled'] ?? true);
    }

    public function minWords(): int
    {
        return (int) ($this->all()['min_words'] ?? 1100);
    }

    public function dailyTime(): string
    {
        return (string) ($this->all()['daily_time'] ?? '06:00');
    }

    public function timezone(): string
    {
        return (string) ($this->all()['timezone'] ?? 'Asia/Jakarta');
    }

    public function aiModel(): string
    {
        return (string) ($this->all()['ai_model'] ?? 'gemini-flash-latest');
    }

    public function hasGeminiApiKey(): bool
    {
        return ! empty(config('ngp_agent.gemini.api_key'));
    }

    public function save(array $input): void
    {
        $map = [
            'ngp_agent_enabled' => ! empty($input['enabled']) ? '1' : '0',
            'ngp_agent_ai_provider' => (string) ($input['ai_provider'] ?? 'google_gemini'),
            'ngp_agent_ai_model' => (string) ($input['ai_model'] ?? 'gemini-2.0-flash'),
            'ngp_agent_image_provider' => (string) ($input['image_provider'] ?? 'pollinations'),
            'ngp_agent_image_model' => (string) ($input['image_model'] ?? 'flux'),
            'ngp_agent_daily_time' => $this->sanitizeTime((string) ($input['daily_time'] ?? '06:00')),
            'ngp_agent_timezone' => (string) ($input['timezone'] ?? 'Asia/Jakarta'),
            'ngp_agent_min_words' => (string) max(1000, (int) ($input['min_words'] ?? 1100)),
            'ngp_agent_language' => (string) ($input['language'] ?? 'id'),
            'ngp_agent_writing_style' => trim((string) ($input['writing_style'] ?? 'Profesional, Edukatif, Bahasa Manusia Indonesia')),
            'ngp_agent_target_regions' => trim((string) ($input['target_regions'] ?? '')),
            'ngp_agent_service_focus' => trim((string) ($input['service_focus'] ?? '')),
            'ngp_agent_blacklist_keywords' => trim((string) ($input['blacklist_keywords'] ?? '')),
            'ngp_agent_forbidden_topics' => trim((string) ($input['forbidden_topics'] ?? '')),
            'ngp_agent_max_retries' => (string) max(1, min(5, (int) ($input['max_retries'] ?? 3))),
        ];

        foreach ($map as $key => $value) {
            SiteSetting::set($key, $value, 'ngp_agent');
        }
    }

    protected function readDbSettings(): array
    {
        try {
            if (! Schema::hasTable('site_settings')) {
                return [];
            }

            return SiteSetting::where('group', 'ngp_agent')->pluck('value', 'key')->toArray();
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected function parseCsv(string $raw): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    protected function sanitizeTime(string $time): string
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : '06:00';
    }
}
