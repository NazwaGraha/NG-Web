<?php

namespace App\Services\NgpAgent;

use App\Models\Article;
use App\Models\Category;
use App\Models\NgpAgentKeywordOpportunity;
use App\Models\Service;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class IntentKeywordStrategistService
{
    protected array $localCities = [
        'Bogor',
        'Ciawi',
        'Cibinong',
        'Sentul',
        'Citeureup',
        'Gunung Putri',
        'Sukabumi',
        'Jabodetabek',
    ];

    /**
     * Rotasi Kategori Round-Robin (V3 — Jadwal 2 Hari Sekali):
     * 1. Membaca kategori aktif/tersedia dari tabel `categories` (prioritas utama),
     *    dilengkapi distinct kategori dari `articles` / `services` / default 6 pilar bila kosong.
     * 2. Mengecek kategori artikel terakhir buatan NGP Agent (`generated_by_agent = true`).
     * 3. Memilih kategori berikutnya secara bergantian (round-robin) agar artikel tidak
     *    menumpuk hanya di satu kategori (misal Website saja).
     */
    public function selectNextCategoryRoundRobin(): string
    {
        $pool = [];

        try {
            if (Schema::hasTable('categories')) {
                $catNames = Category::query()->orderBy('id')->pluck('name')
                    ->map(fn ($c) => trim((string) $c))
                    ->filter(fn ($c) => $c !== '' && strtolower($c) !== 'umum')
                    ->values()
                    ->all();
                $pool = array_merge($pool, $catNames);
            }
        } catch (\Throwable $e) {
            // fallback di bawah
        }

        // Jika tabel categories belum terisi >= 2 kategori, gabungkan dari articles / services / 6 pilar default
        if (count($pool) < 2) {
            try {
                if (Schema::hasTable('articles')) {
                    $artCats = Article::query()
                        ->whereNotNull('category')
                        ->distinct()
                        ->pluck('category')
                        ->map(fn ($c) => trim((string) $c))
                        ->filter(fn ($c) => $c !== '' && strtolower($c) !== 'umum')
                        ->all();
                    $pool = array_merge($pool, $artCats);
                }
            } catch (\Throwable $e) {
                // ignore
            }

            $defaults = [
                'Pembuatan Website',
                'SEO & GEO',
                'Jaringan LAN & Server',
                'Troubleshooting Komputer',
                'Konsultan & Maintenance IT',
                'Pengadaan Hardware IT',
            ];
            $pool = array_merge($pool, $defaults);
        }

        // Hilangkan duplikat case-insensitive sambil mempertahankan urutan deterministik
        $uniquePool = [];
        $seenLower = [];
        foreach ($pool as $name) {
            $lower = mb_strtolower($name);
            if (! in_array($lower, $seenLower, true)) {
                $seenLower[] = $lower;
                $uniquePool[] = $name;
            }
        }

        if (count($uniquePool) <= 1) {
            return $uniquePool[0] ?? 'Pembuatan Website';
        }

        // Cek kategori artikel terakhir yang dibuat oleh NGP Agent
        $lastAgentCategory = null;
        try {
            if (Schema::hasTable('articles') && Schema::hasColumn('articles', 'generated_by_agent')) {
                $lastAgentCategory = Article::query()
                    ->where('generated_by_agent', true)
                    ->orderByDesc('id')
                    ->value('category');
            }
        } catch (\Throwable $e) {
            // ignore
        }

        if (empty($lastAgentCategory)) {
            return $uniquePool[0];
        }

        $lastLower = mb_strtolower(trim((string) $lastAgentCategory));
        $lastIndex = array_search($lastLower, $seenLower, true);

        if ($lastIndex !== false) {
            $nextIndex = ($lastIndex + 1) % count($uniquePool);

            return $uniquePool[$nextIndex];
        }

        return $uniquePool[0];
    }

    /**
     * Modul A: Hasilkan 5 usulan kata kunci lokal berorientasi Commercial & Transactional Intent
     * berdasarkan layanan aktif di database nazwagraha.com dengan perlindungan anti-keyword cannibalization.
     */
    public function generateOpportunities(int $count = 5): Collection
    {
        // Auto-Upgrade Knowledge sebelum melakukan riset keyword baru
        try {
            app(NgpAgentLearningMemory::class)->refreshKnowledge('before_keyword_research');
        } catch (\Throwable $e) {
            // fail-safe
        }

        $existingArticleKeywords = Schema::hasTable('articles')
            ? Article::whereNotNull('focus_keyword')->pluck('focus_keyword')->map(fn ($k) => strtolower(trim($k)))->toArray()
            : [];

        $existingOpportunityKeywords = Schema::hasTable('ngp_agent_keyword_opportunities')
            ? NgpAgentKeywordOpportunity::pluck('keyword')->map(fn ($k) => strtolower(trim($k)))->toArray()
            : [];

        $usedKeywords = array_unique(array_merge($existingArticleKeywords, $existingOpportunityKeywords));
        $candidates = $this->buildCandidatePoolFromServices();

        $created = collect();
        foreach ($candidates as $item) {
            if ($created->count() >= $count) {
                break;
            }

            $kwLower = strtolower(trim($item['keyword']));
            if (in_array($kwLower, $usedKeywords, true)) {
                continue;
            }

            // Cegah kemiripan ekstrem (> 85%) DAN cegah pola Doorway Content (base keyword sama persis beda nama kecamatan/kota)
            $tooSimilar = false;
            $kwBase = $this->normalizeKeywordWithoutCity($kwLower);
            foreach ($usedKeywords as $used) {
                similar_text($kwLower, $used, $pct);
                if ($pct > 85) {
                    $tooSimilar = true;
                    break;
                }
                if ($kwBase !== '' && $kwBase === $this->normalizeKeywordWithoutCity($used)) {
                    $tooSimilar = true;
                    break;
                }
            }
            if ($tooSimilar) {
                continue;
            }

            $record = NgpAgentKeywordOpportunity::create([
                'keyword' => $kwLower,
                'intent' => $item['intent'],
                'target_location' => $item['target_location'],
                'competitor_gap_note' => $item['competitor_gap_note'],
                'priority_score' => $item['priority_score'],
                'status' => 'suggested',
            ]);

            $usedKeywords[] = $kwLower;
            $created->push($record);
        }

        return $created;
    }

    /**
     * Cari artikel pilar (cluster_pillar_id) terbaik di kategori yang sama untuk struktur Topic Cluster.
     */
    public function findClusterPillarId(string $category, ?int $excludeArticleId = null): ?int
    {
        if (! Schema::hasTable('articles')) {
            return null;
        }

        $query = Article::published()
            ->where('category', $category)
            ->whereNull('cluster_pillar_id')
            ->orderBy('id');

        if ($excludeArticleId) {
            $query->where('id', '!=', $excludeArticleId);
        }

        return $query->value('id');
    }

    /**
     * Susun pool kata kunci commercial & transactional dari layanan aktif di DB + 5 pilar inti NGP.
     */
    protected function buildCandidatePoolFromServices(): array
    {
        $serviceTemplates = [
            [
                'base' => 'jasa pembuatan website laravel',
                'intent' => 'transactional',
                'gap' => 'Kompetitor lokal mayoritas memakai WordPress template lambat; NGP unggul pada kecepatan Laravel & keamanan anti-malware.',
                'score' => 95,
            ],
            [
                'base' => 'jasa pembuatan website company profile pabrik',
                'intent' => 'transactional',
                'gap' => 'Minim penyedia lokal yang mengemas website B2B lengkap dengan katalog RFQ & email domain .co.id.',
                'score' => 92,
            ],
            [
                'base' => 'jasa seo dan geo ai website bisnis',
                'intent' => 'commercial',
                'gap' => 'Belum banyak agensi lokal Bogor-Sukabumi yang mengoptimasi Google AI Overviews & ChatGPT Search sekaligus.',
                'score' => 94,
            ],
            [
                'base' => 'pengadaan komputer kantor dan server nas resmi',
                'intent' => 'transactional',
                'gap' => 'Banyak kantor kecewa dengan unit rekondisi marketplace; celah besar untuk edukasi garansi distributor resmi.',
                'score' => 89,
            ],
            [
                'base' => 'jasa instalasi jaringan lan cat6 dan mikrotik kantor',
                'intent' => 'transactional',
                'gap' => 'Kantor & gudang sering mengalami RTO karena kabel tanpa pelindung dan ketiadaan QoS bandwidth management.',
                'score' => 91,
            ],
            [
                'base' => 'kontrak sla maintenance it kantor bulanan',
                'intent' => 'commercial',
                'gap' => 'UMKM dan perusahaan menengah mencari alternatif hemat dibanding gaji bulanan staf IT internal.',
                'score' => 90,
            ],
            [
                'base' => 'jasa perapihan rack server dan kabel jaringan pabrik',
                'intent' => 'transactional',
                'gap' => 'Banyak pabrik di Citeureup/Cibinong memiliki rack server semrawut tanpa pelabelan port permanen.',
                'score' => 88,
            ],
            [
                'base' => 'harga jasa pembuatan website umkm terima beres',
                'intent' => 'transactional',
                'gap' => 'Calon pembeli menginginkan rincian biaya transparan tanpa biaya tersembunyi di tahun kedua.',
                'score' => 93,
            ],
        ];

        // Tambahkan variasi dinamis dari layanan aktif di tabel `services` & `products` bila ada
        try {
            if (Schema::hasTable('services')) {
                $activeServices = Service::where('is_active', true)->get(['name', 'price_starting_from']);
                foreach ($activeServices as $svc) {
                    $cleanName = strtolower(trim($svc->name));
                    if ($cleanName !== '') {
                        $serviceTemplates[] = [
                            'base' => $cleanName,
                            'intent' => 'transactional',
                            'gap' => 'Layanan aktif resmi nazwagraha.com'.($svc->price_starting_from ? ' (estimasi '.$svc->price_starting_from.')' : '').' dengan peluang dominasi pencarian lokal.',
                            'score' => 91,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            // fallback ke template inti
        }

        try {
            if (Schema::hasTable('products')) {
                $products = DB::table('products')->take(10)->get();
                foreach ($products as $prod) {
                    $rawName = $prod->name ?? ($prod->title ?? '');
                    $cleanName = strtolower(trim((string) $rawName));
                    if ($cleanName !== '') {
                        $serviceTemplates[] = [
                            'base' => 'jual '.$cleanName,
                            'intent' => 'transactional',
                            'gap' => 'Produk resmi tersedia di katalog nazwagraha.com dengan target pembeli lokal siap transaksi.',
                            'score' => 90,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            // ignore jika tabel products belum tersedia
        }

        $pool = [];
        $cities = $this->localCities;
        shuffle($cities);
        shuffle($serviceTemplates);

        foreach ($serviceTemplates as $idx => $tpl) {
            $city = $cities[$idx % count($cities)];
            $profile = self::getLocalContextProfile($city);
            $kw = Str::contains($tpl['base'], strtolower($city))
                ? $tpl['base']
                : $tpl['base'].' '.$city;

            $pool[] = [
                'keyword' => strtolower($kw),
                'intent' => $tpl['intent'],
                'target_location' => $city === 'Sukabumi' ? 'Sukabumi & Bogor' : ($city === 'Bogor' ? 'Bogor, Jawa Barat' : ($city === 'Jabodetabek' ? 'Jabodetabek & Bogor' : $city.', Bogor')),
                'competitor_gap_note' => $tpl['gap'].' Konteks '.$city.': '.$profile['focus'].'.',
                'priority_score' => $tpl['score'],
            ];
        }

        usort($pool, fn ($a, $b) => $b['priority_score'] <=> $a['priority_score']);

        return $pool;
    }

    /**
     * Profil konteks lokal unik per wilayah agar setiap artikel lokal kaya konteks nyata
     * dan TIDAK menjadi Doorway Content (sekadar ganti nama kota dengan isi seragam).
     */
    public static function getLocalContextProfile(string $location): array
    {
        $lower = mb_strtolower($location);

        return match (true) {
            str_contains($lower, 'citeureup') => [
                'sector' => 'Pabrik Manufaktur, Industri & Gudang Produksi',
                'focus' => 'stabilitas jaringan 24/7, kabel Cat6 berpelindung conduit anti-debu/tikus, dan kontrak SLA pencegahan downtime produksi',
                'title_angle' => 'Solusi Minim Downtime untuk Pabrik & Kawasan Industri Citeureup',
            ],
            str_contains($lower, 'gunung putri') => [
                'sector' => 'Pergudangan Logistik, Supplier B2B & Klaster Bisnis',
                'focus' => 'integrasi VPN site-to-site antar gudang, jaringan CCTV/ERP stabil, serta backup data otomatis untuk operasional distribusi',
                'title_angle' => 'Panduan Infrastruktur & IT Support Gudang Logistik Gunung Putri',
            ],
            str_contains($lower, 'sentul') => [
                'sector' => 'Perkantoran Modern, Properti, Hotel & Bisnis Hospitality',
                'focus' => 'Wi-Fi roaming multi-lantai UniFi/Ruijie, website bisnis performa tinggi, dan optimasi Local SEO Google Maps',
                'title_angle' => 'Strategi Digital & Infrastruktur Kantor Modern Area Sentul',
            ],
            str_contains($lower, 'cibinong') => [
                'sector' => 'Kantor Pemerintahan, Klinik, Sekolah & Perusahaan Jasa',
                'focus' => 'segmentasi keamanan jaringan VLAN, pengadaan komputer bergaransi distributor resmi, dan maintenance IT rutin',
                'title_angle' => 'Standar Keamanan & Efisiensi Operasional Kantor di Cibinong',
            ],
            str_contains($lower, 'ciawi') => [
                'sector' => 'UMKM, Ruko Komersial & Bisnis Koridor Tol Bocimi',
                'focus' => 'biaya transparan ramah UMKM, respon kunjungan teknisi tercepat dari kantor pusat Banjarwangi, dan gratis survey lokasi',
                'title_angle' => 'Dukungan Cepat On-Site & Biaya Transparan untuk Bisnis Ciawi',
            ],
            str_contains($lower, 'sukabumi') => [
                'sector' => 'Agribisnis, Distribusi Regional & Perhotelan',
                'focus' => 'website katalog B2B/pemesanan online, monitoring jaringan jarak jauh, dan dukungan IT remote + jadwal kunjungan',
                'title_angle' => 'Solusi Teknologi Bisnis & Dukungan Remote-OnSite Sukabumi',
            ],
            str_contains($lower, 'jabodetabek') => [
                'sector' => 'Perusahaan Multi-Cabang & Korporasi Regional',
                'focus' => 'skalabilitas sistem web Laravel, standar keamanan siber, dan konektivitas antar kantor cabang Jabodetabek',
                'title_angle' => 'Arsitektur Web & IT Terukur untuk Bisnis Multi-Cabang Jabodetabek',
            ],
            default => [
                'sector' => 'UMKM, Perusahaan Swasta & Instansi Kota/Kabupaten Bogor',
                'focus' => 'solusi digital terintegrasi, gratis konsultasi & survey lokasi, serta garansi resmi PT. Nazwa Graha Pratama',
                'title_angle' => 'Panduan Praktis & Estimasi Transparan untuk Bisnis di Bogor',
            ],
        };
    }

    /**
     * Hasilkan judul unik berbasis konteks wilayah (menghindari judul template seragam / doorway).
     */
    public function buildUniqueLocalTitle(NgpAgentKeywordOpportunity $opportunity): string
    {
        $profile = self::getLocalContextProfile((string) $opportunity->target_location);
        $cleanKw = Str::title(trim((string) $opportunity->keyword));

        return $cleanKw.': '.$profile['title_angle'];
    }

    /**
     * Hapus nama kota/kecamatan dari keyword untuk mendeteksi duplikasi base keyword (anti-doorway).
     */
    protected function normalizeKeywordWithoutCity(string $keyword): string
    {
        $clean = mb_strtolower(trim($keyword));
        $cities = array_map(fn ($c) => preg_quote(mb_strtolower($c), '/'), $this->localCities);
        $pattern = '/\b('.implode('|', $cities).')\b/u';
        $stripped = preg_replace($pattern, '', $clean);

        return trim((string) preg_replace('/\s+/', ' ', (string) $stripped));
    }
}
