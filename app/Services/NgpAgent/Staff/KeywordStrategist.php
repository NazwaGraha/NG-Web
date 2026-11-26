<?php

namespace App\Services\NgpAgent\Staff;

use App\Models\Article;
use Illuminate\Support\Str;

class KeywordStrategist
{
    /**
     * Prioritas Bank Topik Layanan Utama Nazwa Graha Pratama
     * Berbasis pengalaman lapangan & pencarian bernilai transaksi tinggi di Bogor & Jabodetabek.
     */
    protected array $serviceTopicPillars = [
        [
            'service_slug' => 'jasa-pembuatan-website-murah',
            'category' => 'WEBSITE',
            'focus_keyword' => 'jasa pembuatan website murah di bogor',
            'title_options' => [
                'Jasa Pembuatan Website Murah di Bogor: Panduan Lengkap UMKM & Perusahaan untuk Tembus Pasar Online',
                'Solusi Bikin Website Cepat & Murah di Bogor: Bebas RTO, Skor Speed 95+, dan Teroptimasi SEO Google',
                'Jasa Pembuatan Website Company Profile Pabrik & Usaha di Kawasan Industri Citeureup Bogor',
                'Berapa Biaya Jasa Pembuatan Website Profesional di Sentul & Kota Bogor? Ini Estimasi dan Rinciannya',
                'Jasa Pembuatan Website Custom Laravel di Bogor: Keamanan Tingkat Tinggi dan Tahan Ribuan Pengunjung',
            ],
            'field_problems' => [
                'Pemilik usaha di Bogor sering kecewa karena website murah sebelumnya sering error, lemot, dan tidak muncul sama sekali di Google.',
                'Banyak web developer lepas (freelancer) menghilang setelah proyek selesai tanpa memberi garansi pemeliharaan atau serah terima domain.',
                'Website dibuat dengan CMS bajakan yang rentan disusupi virus judi online dan malware yang merusak reputasi perusahaan.',
            ],
            'geo_targets' => ['Kota Bogor', 'Kabupaten Bogor', 'Ciawi', 'Sentul City', 'Cibinong', 'Citeureup', 'Gunung Putri'],
        ],
        [
            'service_slug' => 'jasa-seo-murah',
            'category' => 'SEO & DIGITAL',
            'focus_keyword' => 'jasa seo murah bogor',
            'title_options' => [
                'Jasa SEO Murah Bogor Bergaransi: Cara Efektif Mendominasi Halaman 1 Google dan Menarik Pelanggan Lokal',
                'Strategi SEO & GEO AI Bogor: Cara Agar Website Bisnis Anda Direkomendasikan oleh Google Gemini dan ChatGPT',
                'Audit SEO Website Bisnis di Bogor: Mengapa Website Anda Sepi Pengunjung dan Cara Memperbaikinya',
                'Rahasia Riset Kata Kunci Lokal Bogor: Tembus Peringkat 1 Google Maps & Hasil Pencarian Tanpa Iklan Mahal',
                'Panduan Optimasi On-Page & Schema Markup untuk Bisnis Jasa dan Toko di Wilayah Bogor dan Jabodetabek',
            ],
            'field_problems' => [
                'Website sudah online bertahun-tahun tapi tidak menghasilkan telepon atau chat WhatsApp masuk sama sekali.',
                'Toko fisik di Bogor tidak terdaftar atau posisinya tenggelam di Google Maps sehingga pelanggan lari ke kompetitor.',
                'Pernah tertipu jasa SEO abal-abal yang memakai teknik spam bot (black-hat) hingga akhirnya website dipenalti oleh Google.',
            ],
            'geo_targets' => ['Kota Bogor', 'Sentul', 'Cibinong', 'Ciawi', 'Bogor Barat', 'Bogor Timur', 'Depok'],
        ],
        [
            'service_slug' => 'instalasi-jaringan-lan',
            'category' => 'INFRASTRUKTUR IT',
            'focus_keyword' => 'jasa instalasi jaringan lan bogor',
            'title_options' => [
                'Jasa Instalasi Jaringan LAN & Wi-Fi Kantor di Bogor: Koneksi Stabil, Cepat, dan Bebas RTO',
                'Panduan Pemasangan Kabel LAN Cat6 dan Router Mikrotik untuk Perkantoran dan Gudang di Bogor',
                'Cara Mengatasi Wi-Fi Kantor Lemot dan Sering Putus: Solusi Manajemen Bandwidth & Pemilihan Access Point',
                'Jasa Perapihan Rack Server & Kabel Jaringan Kantor di Cibinong dan Kawasan Industri Bogor',
                'Solusi Jaringan Komputer Pabrik: Proteksi Kabel Anti Tikus, Fiber Optic, dan Pemisahan Jaringan Tamu',
            ],
            'field_problems' => [
                'Kabel jaringan di kantor atau gudang semrawut tidak bernomor, sering digigit tikus, dan membuat koneksi sering Request Time Out (RTO).',
                'Router bawaan provider internet ISP sering hang atau restart sendiri saat dipakai meeting Zoom oleh lebih dari 15 karyawan.',
                'Satu karyawan download file besar atau streaming membuat seluruh koneksi kantor macet total karena tidak ada bandwidth management.',
            ],
            'geo_targets' => ['Kawasan Industri Citeureup', 'Gunung Putri', 'Cibinong', 'Sentul', 'Ciawi', 'Kota Bogor'],
        ],
        [
            'service_slug' => 'pengadaan-komputer-murah',
            'category' => 'HARDWARE PC',
            'focus_keyword' => 'pengadaan komputer kantor bogor',
            'title_options' => [
                'Jasa Pengadaan Komputer Kantor & Hardware IT di Bogor: Spesifikasi Tepat Sesuai Anggaran Perusahaan',
                'Panduan Memilih PC Rakitan vs PC Built-up (AIO) untuk Kebutuhan Operasional Kantor di Bogor',
                'Pengadaan Server Kantor & Storage NAS di Bogor: Solusi Penyimpanan Data Aman dan Anti Ransomware',
                'Daftar Spesifikasi Komputer Kerja Terbaik Tahun 2026 untuk Admin, Desain Grafis, dan Akuntansi',
                'Tips Membeli Perangkat IT Kantor Tanpa Boncos: Menghindari Sparepart Bekas Berbalut Casing Baru',
            ],
            'field_problems' => [
                'Perusahaan membeli PC kantor dari toko biasa tanpa konsultasi kebutuhan, akibatnya spek terlalu rendah dan lambat saat buka spreadsheet besar.',
                'Membeli komputer dengan komponen rekondisi tanpa kartu garansi resmi distributor yang cepat rusak dalam 6 bulan.',
                'Tidak adanya UPS (Uninterruptible Power Supply) sehingga lonjakan listrik saat hujan petir di Bogor sering membakar power supply dan motherboard.',
            ],
            'geo_targets' => ['Kota Bogor', 'Cibinong', 'Sentul', 'Ciawi', 'Bojonggede', 'Kawasan Industri Bogor'],
        ],
        [
            'service_slug' => 'konsultan-it-murah-maintenance',
            'category' => 'KONSULTAN IT',
            'focus_keyword' => 'jasa maintenance it kantor bogor',
            'title_options' => [
                'Jasa Maintenance IT Kantor & Komputer Panggilan di Bogor: Respons Cepat, Profesional, dan Bergaransi',
                'Pentingnya Kontrak Pemeliharaan IT (SLA Maintenance) untuk Mencegah Down-Time Operasional Perusahaan',
                'Panduan Menyelamatkan Komputer Kantor yang Terkena Virus & Ransomware: Prosedur Backup & Recovery',
                'SOP Pemeliharaan Rutin Komputer & Jaringan Kantor: Rahasia Perangkat IT Awet Bertahun-tahun',
                'Konsultan IT Berpengalaman di Ciawi & Bogor: Solusi Lengkap Tanpa Harus Rekrut Karyawan IT Bergaji Tetap',
            ],
            'field_problems' => [
                'Perusahaan skala kecil-menengah (UMKM) tidak sanggup membayar gaji bulanan staff IT tetap, tapi operasional kacau jika komputer atau printer rusak.',
                'Data laporan keuangan dan database bertahun-tahun hilang seketika karena harddisk server rusak tanpa pernah ada jadwal backup otomatis.',
                'Komputer kantor penuh debu tebal di dalam kipas pendingin hingga processor overheat dan sering mati mendadak di tengah jam kerja.',
            ],
            'geo_targets' => ['Ciawi', 'Bogor Kota', 'Sentul', 'Cibinong', 'Megamendung', 'Cisarua', 'Sukabumi'],
        ],
    ];

    /**
     * Tentukan topik berikutnya yang belum pernah ditulis atau paling mendesak.
     */
    public function determineNextTopic(?string $customTopic = null): array
    {
        if ($customTopic) {
            return $this->buildCustomTopicPayload($customTopic);
        }

        // Ambil semua judul artikel yang sudah ada di database untuk mencegah duplikasi
        $existingTitles = Article::pluck('title')->toArray();

        // Cari opsi judul dari pilar layanan yang belum pernah dipakai
        foreach ($this->serviceTopicPillars as $pillar) {
            foreach ($pillar['title_options'] as $candidateTitle) {
                $isUsed = false;
                foreach ($existingTitles as $usedTitle) {
                    // Gunakan similar_text atau substring check untuk deteksi kesamaan judul
                    similar_text(strtolower($candidateTitle), strtolower($usedTitle), $percent);
                    if ($percent > 75) {
                        $isUsed = true;
                        break;
                    }
                }

                if (! $isUsed) {
                    $randomGeo = $pillar['geo_targets'][array_rand($pillar['geo_targets'])];
                    $randomProblem = $pillar['field_problems'][array_rand($pillar['field_problems'])];

                    return [
                        'title' => $candidateTitle,
                        'service_slug' => $pillar['service_slug'],
                        'category' => $pillar['category'],
                        'focus_keyword' => $pillar['focus_keyword'],
                        'geo_target' => $randomGeo.', Bogor, Jawa Barat',
                        'field_problem_highlight' => $randomProblem,
                        'all_problems' => $pillar['field_problems'],
                    ];
                }
            }
        }

        // Jika semua judul template sudah pernah dipakai, buat variasi turunan solutif baru
        $randomPillar = $this->serviceTopicPillars[array_rand($this->serviceTopicPillars)];
        $randomGeo = $randomPillar['geo_targets'][array_rand($randomPillar['geo_targets'])];
        $freshTitle = 'Solusi Terpercaya '.Str::title($randomPillar['focus_keyword']).' di Area '.$randomGeo.': Solutif, Cepat, dan Bergaransi Resmi';

        return [
            'title' => $freshTitle,
            'service_slug' => $randomPillar['service_slug'],
            'category' => $randomPillar['category'],
            'focus_keyword' => $randomPillar['focus_keyword'],
            'geo_target' => $randomGeo.', Bogor, Jawa Barat',
            'field_problem_highlight' => $randomPillar['field_problems'][0],
            'all_problems' => $randomPillar['field_problems'],
        ];
    }

    /**
     * Build payload jika pengguna menginput topik spesifik manual.
     */
    protected function buildCustomTopicPayload(string $customTopic): array
    {
        $category = 'WEBSITE';
        $serviceSlug = 'jasa-pembuatan-website-murah';

        if (Str::contains(strtolower($customTopic), ['seo', 'ranking', 'google', 'maps'])) {
            $category = 'SEO & DIGITAL';
            $serviceSlug = 'jasa-seo-murah';
        } elseif (Str::contains(strtolower($customTopic), ['lan', 'jaringan', 'wifi', 'kabel', 'mikrotik'])) {
            $category = 'INFRASTRUKTUR IT';
            $serviceSlug = 'instalasi-jaringan-lan';
        } elseif (Str::contains(strtolower($customTopic), ['komputer', 'pc', 'hardware', 'server', 'laptop'])) {
            $category = 'HARDWARE PC';
            $serviceSlug = 'pengadaan-komputer-murah';
        } elseif (Str::contains(strtolower($customTopic), ['maintenance', 'rusak', 'troubleshooting', 'perbaikan'])) {
            $category = 'KONSULTAN IT';
            $serviceSlug = 'konsultan-it-murah-maintenance';
        }

        return [
            'title' => $customTopic,
            'service_slug' => $serviceSlug,
            'category' => $category,
            'focus_keyword' => strtolower($customTopic),
            'geo_target' => 'Bogor, Jawa Barat',
            'field_problem_highlight' => 'Banyak bisnis mengalami kendala teknis akibat tidak memiliki partner IT profesional di lapangan.',
            'all_problems' => [
                'Kendala sistem yang sering berhenti saat jam operasional puncak.',
                'Biaya tak terduga yang membengkak karena penanganan coba-coba.',
            ],
        ];
    }
}
