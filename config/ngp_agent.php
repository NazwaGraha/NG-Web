<?php

return [
    /*
    |--------------------------------------------------------------------------
    | NGP Agent Master Switch (Kill Switch)
    |--------------------------------------------------------------------------
    |
    | Ketika diatur ke false, seluruh eksekusi NGP Agent akan langsung berhenti
    | tanpa mempengaruhi performa atau fungsionalitas website utama.
    |
    */
    'enabled' => env('NGP_AGENT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Mode Penerbitan Default (Opsi A: Review Mode)
    |--------------------------------------------------------------------------
    |
    | Pilihan:
    | - 'draft'     : Artikel disimpan sebagai Draft untuk ditinjau admin di /admin (Default)
    | - 'published' : Artikel langsung dipublikasikan secara otomatis
    |
    */
    'publish_mode' => env('NGP_AGENT_PUBLISH_MODE', 'draft'),

    /*
    |--------------------------------------------------------------------------
    | Konfigurasi AI Provider (Free Tier / Tanpa Biaya Langganan)
    |--------------------------------------------------------------------------
    |
    | Menggunakan Google Gemini API (Gemini 2.0 Flash / 1.5 Flash).
    | API Key dapat diperoleh secara gratis di https://aistudio.google.com
    |
    */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY', env('GOOGLE_API_KEY', '')),
        'model' => env('GEMINI_MODEL', 'gemini-flash-latest'),
        'temperature' => 0.55,
        'max_tokens' => 8192,
    ],

    /*
    |--------------------------------------------------------------------------
    | Standar Kualitas Konten & SEO
    |--------------------------------------------------------------------------
    */
    'content' => [
        'min_words' => env('NGP_AGENT_MIN_WORDS', 1100),
        'max_words' => env('NGP_AGENT_MAX_WORDS', 1400),
        'author_default' => 'Tim Ahli IT Nazwa Graha Pratama',
        'contact_phone' => '081298506111',
        'contact_wa_link' => 'https://wa.me/6281298506111',
        'office_location' => 'Perum Lembah Lingkar Banjarwangi Resort Blok A2 No.9, Ciawi, Bogor',
        'geo_default' => 'Bogor, Jawa Barat, Indonesia',
    ],

    /*
    |--------------------------------------------------------------------------
    | Image Generator Engine (100% Free / Tanpa Biaya)
    |--------------------------------------------------------------------------
    |
    | Menggunakan Pollinations.ai (Flux/SDXL based) langsung mengunduh ke WebP
    | tanpa memerlukan API Key atau biaya langganan bulanan.
    |
    */
    'image' => [
        'provider' => 'gemini_imagen',
        'width' => 2620,
        'height' => 1430, // Dimensi maksimal wajib 2620 x 1430 (300 x 300 DPI)
        'max_width' => 2620,
        'max_height' => 1430,
        'dpi' => 300,
        'save_path' => 'public/assets/images/articles',
    ],

    /*
    |--------------------------------------------------------------------------
    | IndexNow Multi-Search Engine Ping (Bing, Copilot, Yandex, AI Crawlers)
    |--------------------------------------------------------------------------
    */
    'indexnow_key' => env('INDEXNOW_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Batas Aman Publikasi Artikel Mingguan (Anti Google Scaled Content Abuse)
    |--------------------------------------------------------------------------
    */
    'weekly_publish_limit' => (int) env('NGP_WEEKLY_PUBLISH_LIMIT', 3),
];
