<?php

namespace App\Services\NgpAgent\Staff;

use App\Models\Article;
use App\Models\Category;
use App\Services\NgpAgent\IntentKeywordStrategistService;
use App\Services\NgpAgent\NgpAgentConfig;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class KeywordStrategist
{
    public function __construct(
        protected NgpAgentConfig $agentConfig,
        protected IntentKeywordStrategistService $intentStrategist
    ) {}
    /**
     * Bank Topik Layanan Utama PT. Nazwa Graha Pratama (NGP).
     * Setiap judul memiliki focus_keyword, sub-fokus (angle), secondary keywords,
     * LSI entities, masalah lapangan spesifik, dan arahan visual yang 100% selaras judul.
     */
    protected array $serviceTopicPillars = [
        [
            'service_slug' => 'jasa-pembuatan-website-murah',
            'category' => 'WEBSITE',
            'geo_targets' => ['Kota Bogor', 'Kabupaten Bogor', 'Ciawi', 'Sentul City', 'Cibinong', 'Citeureup', 'Gunung Putri'],
            'topics' => [
                [
                    'title' => 'Jasa Pembuatan Website Murah di Bogor: Panduan Lengkap UMKM & Perusahaan untuk Tembus Pasar Online',
                    'focus_keyword' => 'jasa pembuatan website murah di bogor',
                    'topic_angle' => 'panduan memilih dan memesan jasa pembuatan website terjangkau namun berkualitas untuk UMKM dan perusahaan di Bogor agar banjir orderan online',
                    'target_audience' => 'Pemilik UMKM, toko lokal, CV, dan perusahaan di Bogor',
                    'secondary_keywords' => [
                        'bikin website umkm bogor',
                        'harga pembuatan website murah bogor',
                        'jasa web perusahaan ciawi bogor',
                        'paket website bisnis terima beres bogor',
                    ],
                    'lsi_entities' => [
                        'domain .com dan .co.id',
                        'cloud hosting SSD',
                        'sertifikat SSL HTTPS',
                        'desain mobile responsive',
                        'Core Web Vitals',
                        'tombol order WhatsApp',
                        'Google Business Profile',
                        'company profile digital',
                    ],
                    'field_problem' => 'Banyak UMKM dan perusahaan di Bogor kecewa setelah memesan website murah karena hasilnya lambat dibuka di HP, tidak muncul di Google, dan tidak menghasilkan chat WhatsApp dari calon pembeli.',
                    'visual_scene' => 'Indonesian UMKM business owner and web consultant in a modern bright Bogor office reviewing a sleek responsive business website on a laptop and smartphone with incoming order notifications and rising sales graph',
                ],
                [
                    'title' => 'Solusi Bikin Website Cepat & Murah di Bogor: Bebas RTO, Skor Speed 95+, dan Teroptimasi SEO Google',
                    'focus_keyword' => 'bikin website cepat dan murah di bogor',
                    'topic_angle' => 'optimasi kecepatan website (PageSpeed 95+), pemilihan server bebas RTO/down, dan struktur SEO teknis sejak hari pertama',
                    'target_audience' => 'Pengusaha yang websitenya lemot atau ingin bikin web super cepat di Bogor',
                    'secondary_keywords' => [
                        'jasa website cepat pagespeed 95 bogor',
                        'bikin web anti lemot bogor',
                        'jasa pembuatan website seo friendly bogor',
                        'website murah bebas down bogor',
                    ],
                    'lsi_entities' => [
                        'Google PageSpeed Insights',
                        'Largest Contentful Paint (LCP)',
                        'kompresi gambar WebP',
                        'LiteSpeed / Cloud NVMe hosting',
                        'caching halaman',
                        'uptime server 99.9%',
                        'struktur HTML semantik',
                        'Core Web Vitals',
                    ],
                    'field_problem' => 'Calon pelanggan di Bogor langsung menutup website dalam 3 detik karena loading halaman berat, server sering error 503/RTO saat promo iklan berjalan, sehingga budget marketing terbuang percuma.',
                    'visual_scene' => 'High-speed modern web performance dashboard on an ultrawide monitor showing 98/100 green PageSpeed score, lightning-fast loading smartphone mockup, and clean cloud server architecture in a sleek studio',
                ],
                [
                    'title' => 'Jasa Pembuatan Website Company Profile Pabrik & Usaha di Kawasan Industri Citeureup Bogor',
                    'focus_keyword' => 'jasa pembuatan website company profile citeureup bogor',
                    'topic_angle' => 'membangun website company profile B2B yang kredibel untuk pabrik, manufaktur, supplier, dan kontraktor di Citeureup agar lolos verifikasi tender dan menarik buyer korporat',
                    'target_audience' => 'Direktur pabrik, manajer marketing B2B, dan kontraktor di Citeureup & Gunung Putri',
                    'secondary_keywords' => [
                        'bikin web company profile pabrik bogor',
                        'jasa website manufaktur kawasan industri bogor',
                        'website b2b perusahaan gunung putri',
                        'harga website company profile profesional',
                    ],
                    'lsi_entities' => [
                        'company profile B2B',
                        'katalog produk industri',
                        'email korporat domain resmi',
                        'sertifikasi ISO & legalitas perusahaan',
                        'formulir permintaan penawaran (RFQ)',
                        'download profil PDF',
                        'domain .co.id',
                        'kredibilitas tender',
                    ],
                    'field_problem' => 'Banyak pabrik dan supplier di Citeureup kehilangan peluang tender dan buyer korporat karena belum punya website company profile resmi atau masih memakai email gratisan saat mengirim penawaran.',
                    'visual_scene' => 'Industrial manufacturing director and IT architect inspecting a professional corporate B2B company profile website on a tablet inside a clean modern factory office in Bogor with industrial facility visible through glass',
                ],
                [
                    'title' => 'Berapa Biaya Jasa Pembuatan Website Profesional di Sentul & Kota Bogor? Ini Estimasi dan Rinciannya',
                    'focus_keyword' => 'biaya jasa pembuatan website di bogor',
                    'topic_angle' => 'transparansi rincian biaya pembuatan website (domain, hosting, desain, fitur, maintenance) dari paket UMKM hingga enterprise di Sentul & Kota Bogor agar tidak tertipu biaya tersembunyi',
                    'target_audience' => 'Pemilik bisnis yang sedang membandingkan harga dan rincian paket website di Sentul & Kota Bogor',
                    'secondary_keywords' => [
                        'harga bikin website sentul bogor',
                        'rincian biaya pembuatan website perusahaan',
                        'tarif jasa web developer kota bogor',
                        'biaya perpanjangan domain dan hosting tahunan',
                    ],
                    'lsi_entities' => [
                        'estimasi biaya pembuatan website',
                        'paket landing page UMKM',
                        'paket website company profile',
                        'biaya perpanjangan tahunan',
                        'biaya domain .com dan .co.id',
                        'kapasitas cloud hosting',
                        'garansi maintenance website',
                        'transparansi RAB website',
                    ],
                    'field_problem' => 'Calon klien di Sentul dan Kota Bogor sering bingung melihat rentang harga website dari Rp 300 ribu hingga puluhan juta, dan takut terjebak biaya perpanjangan atau revisi tersembunyi.',
                    'visual_scene' => 'Clean financial and digital agency planning desk with a laptop displaying transparent website package tiers, cost breakdown charts, and a consultant explaining project ROI to a business owner in Bogor',
                ],
                [
                    'title' => 'Jasa Pembuatan Website Custom Laravel di Bogor: Keamanan Tingkat Tinggi dan Tahan Ribuan Pengunjung',
                    'focus_keyword' => 'jasa pembuatan website custom laravel di bogor',
                    'topic_angle' => 'keunggulan website custom berbasis framework Laravel dibanding CMS pasaran dari sisi keamanan anti-malware/judi online, performa trafik tinggi, dan fleksibilitas fitur bisnis',
                    'target_audience' => 'Perusahaan berkembang, startup, sekolah, klinik, dan instansi yang butuh sistem web custom aman',
                    'secondary_keywords' => [
                        'jasa web developer laravel bogor',
                        'bikin aplikasi web custom laravel',
                        'website aman anti hack dan slot judi online',
                        'jasa pembuatan sistem informasi berbasis web bogor',
                    ],
                    'lsi_entities' => [
                        'framework Laravel',
                        'keamanan CSRF dan SQL Injection',
                        'arsitektur MVC',
                        'database MySQL teroptimasi',
                        'dashboard admin custom',
                        'integrasi REST API dan payment gateway',
                        'anti malware dan deface',
                        'skalabilitas trafik tinggi',
                    ],
                    'field_problem' => 'Banyak website perusahaan berbasis CMS dengan plugin bajakan disusupi skrip judi online dan malware, membuat domain diblokir Google dan merusak reputasi bisnis secara fatal.',
                    'visual_scene' => 'Software engineer coding a custom Laravel web application with glowing security shield icons, clean database architecture diagram, and high-traffic server analytics on dual monitors in a modern tech office',
                ],
            ],
        ],
        [
            'service_slug' => 'jasa-seo-murah',
            'category' => 'SEO & DIGITAL',
            'geo_targets' => ['Kota Bogor', 'Sentul', 'Cibinong', 'Ciawi', 'Bogor Barat', 'Bogor Timur', 'Depok'],
            'topics' => [
                [
                    'title' => 'Jasa SEO Murah Bogor Bergaransi: Cara Efektif Mendominasi Halaman 1 Google dan Menarik Pelanggan Lokal',
                    'focus_keyword' => 'jasa seo murah bogor',
                    'topic_angle' => 'strategi optimasi SEO white-hat bergaransi untuk mendominasi halaman 1 Google pada kata kunci lokal Bogor sehingga mendatangkan prospek WhatsApp organik setiap hari',
                    'target_audience' => 'Pemilik bisnis jasa, klinik, toko, properti, dan perusahaan di Bogor yang ingin banjir orderan dari Google',
                    'secondary_keywords' => [
                        'jasa seo bogor bergaransi halaman 1',
                        'optimasi seo website lokal bogor',
                        'harga jasa seo bulanan murah bogor',
                        'konsultan seo terpercaya ciawi bogor',
                    ],
                    'lsi_entities' => [
                        'SEO On-Page dan Technical SEO',
                        'riset kata kunci transaksional',
                        'Google Search Console',
                        'Local SEO Bogor',
                        'backlink berkualitas white-hat',
                        'Google Business Profile',
                        'organic traffic dan konversi leads',
                        'prinsip E-E-A-T Google',
                    ],
                    'field_problem' => 'Website bisnis di Bogor sudah online bertahun-tahun tetapi tidak pernah masuk halaman 1 Google, sehingga nol telepon dan nol chat WhatsApp sementara kompetitor panen orderan setiap hari.',
                    'visual_scene' => 'Digital marketing strategist showing a laptop screen with #1 Google search ranking results, upward organic traffic graph, Bogor map pins, and incoming WhatsApp customer inquiries',
                ],
                [
                    'title' => 'Strategi SEO & GEO AI Bogor: Cara Agar Website Bisnis Anda Direkomendasikan oleh Google Gemini dan ChatGPT',
                    'focus_keyword' => 'strategi seo dan geo ai bogor',
                    'topic_angle' => 'penerapan Generative Engine Optimization (GEO) bersama SEO modern agar bisnis lokal Bogor dikutip langsung di Google AI Overviews, Gemini, dan SearchGPT/ChatGPT',
                    'target_audience' => 'Pemilik brand, manajer digital marketing, dan pelaku usaha visioner di Bogor & Jabodetabek',
                    'secondary_keywords' => [
                        'cara masuk google ai overviews',
                        'optimasi website untuk chatgpt dan searchgpt',
                        'jasa geo ai optimization bogor',
                        'teknik schema markup untuk ai search',
                    ],
                    'lsi_entities' => [
                        'Generative Engine Optimization (GEO)',
                        'Google AI Overviews',
                        'SearchGPT dan Perplexity',
                        'Structured Data JSON-LD',
                        'Schema FAQPage dan LocalBusiness',
                        'Direct Answer / TL;DR',
                        'Semantic Entities dan topical authority',
                        'kutipan sumber terpercaya',
                    ],
                    'field_problem' => 'Perilaku pencarian pelanggan kini bergeser ke jawaban AI seperti Google AI Overviews dan ChatGPT, tetapi mayoritas website bisnis belum memiliki struktur entitas dan direct answer sehingga dilewati oleh mesin AI.',
                    'visual_scene' => 'Futuristic yet realistic digital analytics workspace showing a business brand card being highlighted inside AI Overview search results, interconnected semantic entity nodes, and structured JSON-LD data visualization',
                ],
                [
                    'title' => 'Audit SEO Website Bisnis di Bogor: Mengapa Website Anda Sepi Pengunjung dan Cara Memperbaikinya',
                    'focus_keyword' => 'audit seo website bisnis di bogor',
                    'topic_angle' => 'diagnosa menyeluruh penyebab website sepi pengunjung (masalah indexing GSC, Core Web Vitals, keyword cannibalization, konten tipis) beserta langkah perbaikan terukur',
                    'target_audience' => 'Pemilik website bisnis yang trafiknya stagnan, turun drastis, atau tidak terindeks Google',
                    'secondary_keywords' => [
                        'penyebab website tidak muncul di google',
                        'jasa audit seo teknis bogor',
                        'cara memperbaiki error google search console',
                        'kenapa website sepi pengunjung dan orderan',
                    ],
                    'lsi_entities' => [
                        'audit Technical SEO',
                        'Google Search Console indexing',
                        'sitemap XML dan robots.txt',
                        'broken links dan redirect 301',
                        'duplicate content dan canonical tag',
                        'optimasi meta title dan meta description',
                        'kecepatan loading mobile',
                        'struktur heading H1 H2 H3',
                    ],
                    'field_problem' => 'Banyak pemilik usaha di Bogor sudah keluar biaya jutaan untuk bikin website, tetapi saat dicek di Google Search Console banyak halaman tidak terindeks, meta tag kosong, dan struktur heading berantakan.',
                    'visual_scene' => 'SEO specialist performing a comprehensive website technical audit on a large monitor displaying Google Search Console health metrics, indexing checklist, and green recovery trend lines',
                ],
                [
                    'title' => 'Rahasia Riset Kata Kunci Lokal Bogor: Tembus Peringkat 1 Google Maps & Hasil Pencarian Tanpa Iklan Mahal',
                    'focus_keyword' => 'riset kata kunci lokal bogor',
                    'topic_angle' => 'metode riset kata kunci lokal berniat beli tinggi (buyer intent) dan optimasi Google Maps (Local Pack) untuk bisnis di Bogor tanpa ketergantungan biaya iklan harian',
                    'target_audience' => 'Pemilik toko fisik, klinik, bengkel, kuliner, jasa lokal, dan UMKM di Bogor',
                    'secondary_keywords' => [
                        'cara tembus peringkat 1 google maps bogor',
                        'optimasi google business profile bogor',
                        'kata kunci lokal buyer intent tinggi',
                        'local seo tanpa iklan google ads',
                    ],
                    'lsi_entities' => [
                        'Google Maps Local Pack',
                        'Google Business Profile (GBP)',
                        'konsistensi NAP (Name Address Phone)',
                        'kata kunci long-tail lokal',
                        'search intent transaksional',
                        'ulasan pelanggan asli',
                        'geotagging lokasi Bogor',
                        'halaman layanan lokal',
                    ],
                    'field_problem' => 'Banyak bisnis lokal di Bogor membakar jutaan rupiah per bulan untuk iklan berbayar, padahal pencarian organik lokal di Google Maps dan Search jauh lebih stabil dan murah jika kata kuncinya tepat.',
                    'visual_scene' => 'Local business map of Bogor displayed on a sleek tablet and desktop showing #1 top-ranked Google Maps pin, 5-star business profile card, and keyword search volume analytics',
                ],
                [
                    'title' => 'Panduan Optimasi On-Page & Schema Markup untuk Bisnis Jasa dan Toko di Wilayah Bogor dan Jabodetabek',
                    'focus_keyword' => 'optimasi on-page dan schema markup',
                    'topic_angle' => 'panduan praktis menyusun struktur On-Page SEO (H1-H3, internal linking, alt text, URL slug) dan penerapan JSON-LD Schema Markup valid di GSC tanpa error kritis',
                    'target_audience' => 'Admin website, pemilik toko online, dan penyedia jasa di Bogor & Jabodetabek',
                    'secondary_keywords' => [
                        'cara pasang schema markup json-ld valid',
                        'checklist seo on-page website jasa',
                        'cara agar artikel muncul rich snippet google',
                        'optimasi struktur heading dan internal link',
                    ],
                    'lsi_entities' => [
                        'JSON-LD Schema Markup',
                        'BlogPosting dan FAQPage Schema',
                        'BreadcrumbList Schema',
                        'Rich Results Test Google',
                        'optimasi tag title dan heading',
                        'internal linking strategis',
                        'alt text gambar SEO',
                        'URL slug SEO friendly',
                    ],
                    'field_problem' => 'Kesalahan pemasangan Schema Markup (seperti menempelkan rating pada tipe yang tidak didukung Google) dan struktur On-Page yang asal-asalan sering memicu error kritis di Google Search Console.',
                    'visual_scene' => 'Web developer screen showing clean structured JSON-LD schema code passing Google Rich Results validation with green checkmarks alongside an organized On-Page SEO hierarchy diagram',
                ],
            ],
        ],
        [
            'service_slug' => 'instalasi-jaringan-lan',
            'category' => 'INFRASTRUKTUR IT',
            'geo_targets' => ['Kawasan Industri Citeureup', 'Gunung Putri', 'Cibinong', 'Sentul', 'Ciawi', 'Kota Bogor'],
            'topics' => [
                [
                    'title' => 'Jasa Instalasi Jaringan LAN & Wi-Fi Kantor di Bogor: Koneksi Stabil, Cepat, dan Bebas RTO',
                    'focus_keyword' => 'jasa instalasi jaringan lan bogor',
                    'topic_angle' => 'layanan instalasi jaringan kabel LAN terstruktur dan Wi-Fi bisnis anti-putus di Bogor mulai dari survei topologi, penarikan kabel rapi, hingga uji konektivitas',
                    'target_audience' => 'Manajer kantor, pemilik ruko, sekolah, klinik, dan perusahaan di Bogor',
                    'secondary_keywords' => [
                        'jasa pasang kabel lan kantor bogor',
                        'instalasi wifi kantor stabil bogor',
                        'teknisi jaringan komputer panggilan bogor',
                        'biaya tarik kabel lan per titik bogor',
                    ],
                    'lsi_entities' => [
                        'kabel UTP Cat6 bersertifikasi',
                        'Access Point bisnis multi-user',
                        'topologi star jaringan kantor',
                        'switch Gigabit managed',
                        'pengujian LAN tester Fluke',
                        'bebas Request Time Out (RTO)',
                        'pipa conduit pelindung kabel',
                        'dokumentasi titik jaringan',
                    ],
                    'field_problem' => 'Koneksi internet kantor di Bogor sering tiba-tiba RTO saat meeting Zoom atau akses software akuntansi karena instalasi kabel asal-asalan dan perangkat jaringan rumahan yang overload.',
                    'visual_scene' => 'Professional network engineer in a modern Bogor office installing neat orange and blue Cat6 LAN cables into a structured wall patch panel and enterprise ceiling Wi-Fi access point with diagnostic tester',
                ],
                [
                    'title' => 'Panduan Pemasangan Kabel LAN Cat6 dan Router Mikrotik untuk Perkantoran dan Gudang di Bogor',
                    'focus_keyword' => 'pemasangan kabel lan cat6 dan router mikrotik bogor',
                    'topic_angle' => 'standar teknis pemasangan kabel LAN Cat6 (crimping, jalur pipa conduit, jarak maksimal 100m) dipadukan dengan konfigurasi router Mikrotik untuk perkantoran dan gudang',
                    'target_audience' => 'IT staff, operasional gudang, dan pemilik perkantoran di Bogor',
                    'secondary_keywords' => [
                        'jasa setting mikrotik kantor bogor',
                        'pasang kabel lan cat6 gudang bogor',
                        'standar instalasi kabel utp cat6',
                        'konfigurasi failover dan load balancing mikrotik',
                    ],
                    'lsi_entities' => [
                        'kabel UTP Cat6 tembaga murni',
                        'konektor RJ45 Cat6',
                        'router Mikrotik RouterOS',
                        'load balancing dual ISP',
                        'segmentasi VLAN kantor',
                        'pipa PVC conduit dan tray kabel',
                        'standar TIA/EIA-568B',
                        'stabilitas throughput Gigabit',
                    ],
                    'field_problem' => 'Banyak gudang dan kantor di Bogor memakai kabel CCA (aluminium lapis tembaga) murah tanpa setting Mikrotik yang benar, sehingga sinyal drop di jarak 40 meter dan jaringan mudah macet.',
                    'visual_scene' => 'Close-up technical installation scene of neatly bundled Cat6 Ethernet cables plugged into a Mikrotik router and Gigabit switch inside a clean corporate network cabinet with glowing green link LEDs',
                ],
                [
                    'title' => 'Cara Mengatasi Wi-Fi Kantor Lemot dan Sering Putus: Solusi Manajemen Bandwidth & Pemilihan Access Point',
                    'focus_keyword' => 'cara mengatasi wifi kantor lemot dan sering putus',
                    'topic_angle' => 'diagnosa penyebab Wi-Fi kantor lemot saat dipakai ramai-ramai serta solusi konkret manajemen bandwidth (QoS/Queue) dan upgrade Access Point kelas bisnis',
                    'target_audience' => 'Pemilik kantor, kafe bisnis, co-working, sekolah, dan instansi di Bogor',
                    'secondary_keywords' => [
                        'solusi wifi kantor sering rto',
                        'setting manajemen bandwidth mikrotik',
                        'rekomendasi access point wifi kantor terbaik',
                        'jasa perbaikan wifi kantor bogor',
                    ],
                    'lsi_entities' => [
                        'manajemen bandwidth (QoS)',
                        'Simple Queue dan Queue Tree Mikrotik',
                        'Access Point dual-band Wi-Fi 6',
                        'interferensi channel 2.4GHz vs 5GHz',
                        'pemisahan Wi-Fi staf dan tamu (Guest VLAN)',
                        'kapasitas concurrent user',
                        'dead zone sinyal Wi-Fi',
                        'seamless roaming kantor',
                    ],
                    'field_problem' => 'Wi-Fi kantor langsung macet total begitu satu karyawan mengunduh file besar atau menonton video HD karena tidak ada pembagian bandwidth (QoS) dan router bawaan ISP kehabisan kapasitas perangkat.',
                    'visual_scene' => 'Modern Indonesian office workspace with employees working smoothly on laptops while a network specialist configures a Wi-Fi 6 ceiling access point and monitors balanced bandwidth allocation graphs on a tablet',
                ],
                [
                    'title' => 'Jasa Perapihan Rack Server & Kabel Jaringan Kantor di Cibinong dan Kawasan Industri Bogor',
                    'focus_keyword' => 'jasa perapihan rack server bogor',
                    'topic_angle' => 'layanan cabling management, perapihan rack server semrawut (spaghetti cable), pelabelan nomor port, dan optimasi sirkulasi udara rack server di Cibinong & kawasan industri Bogor',
                    'target_audience' => 'Manajer IT, bagian umum/GA pabrik, dan perkantoran di Cibinong, Citeureup, & Bogor',
                    'secondary_keywords' => [
                        'jasa cabling management rack server cibinong',
                        'perapihan kabel lan semrawut kantor',
                        'jasa pelabelan kabel jaringan pabrik bogor',
                        'instalasi patch panel dan wire management',
                    ],
                    'lsi_entities' => [
                        'rack server wallmount dan standing',
                        'patch panel 24/48 port',
                        'cable management horizontal dan vertikal',
                        'label nomor port permanen',
                        'patch cord Cat6 pendek',
                        'sirkulasi kipas exhaust rack',
                        'diagram topologi dokumentasi',
                        'downtime minimal saat migrasi',
                    ],
                    'field_problem' => 'Rack server di banyak kantor dan pabrik penuh kabel kusut tanpa label sehingga saat satu titik jaringan mati, teknisi butuh berjam-jam melacak kabel dan berisiko mencabut kabel server yang salah.',
                    'visual_scene' => 'Before-and-after style ultra-clean standing server rack in a corporate IT room with perfectly combed, color-coded, labeled Cat6 patch cables, illuminated switches, and a network technician inspecting port labels',
                ],
                [
                    'title' => 'Solusi Jaringan Komputer Pabrik: Proteksi Kabel Anti Tikus, Fiber Optic, dan Pemisahan Jaringan Tamu',
                    'focus_keyword' => 'solusi jaringan komputer pabrik bogor',
                    'topic_angle' => 'perancangan jaringan industri tahan lingkungan ekstrem pabrik: proteksi pipa conduit besi/PVC anti tikus, backbone Fiber Optic antar gedung, dan keamanan segmentasi VLAN',
                    'target_audience' => 'Manajer pabrik, kepala operasional manufaktur, dan tim IT industri di Bogor',
                    'secondary_keywords' => [
                        'instalasi fiber optic antar gedung pabrik bogor',
                        'proteksi kabel lan anti tikus gudang',
                        'segmentasi jaringan vlan pabrik dan tamu',
                        'jasa jaringan komputer kawasan industri citeureup',
                    ],
                    'lsi_entities' => [
                        'kabel Fiber Optic single-mode / multi-mode',
                        'pipa conduit anti tikus',
                        'interferensi elektromagnetik mesin berat',
                        'segmentasi VLAN produksi dan tamu',
                        'switch industrial grade',
                        'media converter dan SFP transceiver',
                        'firewall keamanan jaringan internal',
                        'redundansi koneksi pabrik',
                    ],
                    'field_problem' => 'Di lingkungan pabrik dan gudang, kabel LAN terbuka di atas plafon sering putus digigit tikus, terganggu induksi mesin produksi, serta rentan kebocoran data karena jaringan produksi tercampur Wi-Fi tamu.',
                    'visual_scene' => 'Clean industrial factory corridor with armored conduit cable trays, glowing fiber optic backbone link connecting production floor to main office, and an IT engineer checking VLAN security on a rugged laptop',
                ],
            ],
        ],
        [
            'service_slug' => 'pengadaan-komputer-murah',
            'category' => 'HARDWARE PC',
            'geo_targets' => ['Kota Bogor', 'Cibinong', 'Sentul', 'Ciawi', 'Bojonggede', 'Kawasan Industri Bogor'],
            'topics' => [
                [
                    'title' => 'Jasa Pengadaan Komputer Kantor & Hardware IT di Bogor: Spesifikasi Tepat Sesuai Anggaran Perusahaan',
                    'focus_keyword' => 'pengadaan komputer kantor bogor',
                    'topic_angle' => 'layanan pengadaan komputer kantor, laptop, printer, dan hardware IT bergaransi resmi distributor di Bogor dengan spesifikasi sesuai beban kerja tiap divisi dan anggaran terukur',
                    'target_audience' => 'Tim purchasing/procurement, HR/GA, dan pemilik perusahaan di Bogor',
                    'secondary_keywords' => [
                        'supplier komputer kantor resmi bogor',
                        'jasa pengadaan pc dan laptop perusahaan bogor',
                        'vendor pengadaan hardware it bergaransi resmi',
                        'harga paket komputer kantor bogor',
                    ],
                    'lsi_entities' => [
                        'garansi resmi distributor Indonesia',
                        'spesifikasi SSD NVMe dan RAM DDR4/DDR5',
                        'penawaran harga dan faktur resmi',
                        'instalasi software siap pakai',
                        'uji burn-in sebelum kirim',
                        'pengadaan PC admin, desain, dan akuntansi',
                        'dukungan after-sales dan klaim garansi',
                        'UPS pelindung daya listrik',
                    ],
                    'field_problem' => 'Banyak perusahaan di Bogor membeli komputer kantor tanpa konsultasi spesifikasi, berakhir dengan PC spek rendah yang lemot saat membuka file Excel besar atau komponen non-resmi yang cepat rusak.',
                    'visual_scene' => 'Modern corporate office desk setup with sleek new business desktop computers, dual monitors, and an IT procurement consultant handing over certified hardware boxes to an office manager in Bogor',
                ],
                [
                    'title' => 'Panduan Memilih PC Rakitan vs PC Built-up (AIO) untuk Kebutuhan Operasional Kantor di Bogor',
                    'focus_keyword' => 'memilih pc rakitan vs pc built-up kantor',
                    'topic_angle' => 'perbandingan objektif PC Rakitan bisnis vs PC Built-up / All-in-One (AIO) dari sisi biaya, kemudahan upgrade, garansi, konsumsi listrik, dan kecocokan tiap divisi kantor',
                    'target_audience' => 'Pemilik usaha, bagian pengadaan (GA), dan manajer operasional di Bogor',
                    'secondary_keywords' => [
                        'perbedaan pc rakitan dan pc built up untuk kantor',
                        'kelebihan kekurangan komputer all in one kantor',
                        'rekomendasi pc kantor awet dan hemat listrik',
                        'pengadaan komputer built up dan rakitan bogor',
                    ],
                    'lsi_entities' => [
                        'PC Rakitan komponen bermerek',
                        'PC Built-up brand Lenovo Dell HP',
                        'komputer All-in-One (AIO)',
                        'kemudahan upgrade RAM dan SSD',
                        'efisiensi daya PSU 80+ Bronze',
                        'garansi per komponen vs garansi unit',
                        'total cost of ownership (TCO)',
                        'ergonomi meja kantor',
                    ],
                    'field_problem' => 'Tim pengadaan sering bimbang memilih antara PC rakitan atau PC Built-up/AIO; salah pilih bisa membuat biaya perawatan membengkak atau ruang meja kerja sempit dan sulit di-upgrade di kemudian hari.',
                    'visual_scene' => 'Side-by-side modern workstation showcase comparing a sleek minimalist All-in-One business PC and a high-airflow custom corporate desktop tower on a clean office desk with spec comparison cards',
                ],
                [
                    'title' => 'Pengadaan Server Kantor & Storage NAS di Bogor: Solusi Penyimpanan Data Aman dan Anti Ransomware',
                    'focus_keyword' => 'pengadaan server kantor dan storage nas bogor',
                    'topic_angle' => 'membangun pusat penyimpanan data terpusat dengan Server Kantor atau Storage NAS (Synology/QNAP) berkonfigurasi RAID dan snapshot otomatis anti ransomware untuk bisnis di Bogor',
                    'target_audience' => 'Direktur perusahaan, akuntansi, klinik, notaris, dan pabrik yang mengelola data sensitif di Bogor',
                    'secondary_keywords' => [
                        'jasa instalasi storage nas synology bogor',
                        'pengadaan server lokal kantor bogor',
                        'solusi penyimpanan data perusahaan anti ransomware',
                        'setting raid dan backup otomatis kantor',
                    ],
                    'lsi_entities' => [
                        'Network Attached Storage (NAS)',
                        'konfigurasi RAID 1 / RAID 5 / RAID 10',
                        'harddisk kelas enterprise / NAS grade',
                        'immutable snapshot anti ransomware',
                        'manajemen hak akses per divisi',
                        'aturan backup 3-2-1',
                        'UPS dengan auto-shutdown server',
                        'file sharing aman jaringan lokal',
                    ],
                    'field_problem' => 'File keuangan, kontrak klien, dan database operasional tersimpan tercecer di laptop masing-masing karyawan tanpa backup terpusat, sehingga satu serangan ransomware atau harddisk rusak melumpuhkan bisnis.',
                    'visual_scene' => 'Sleek corporate server and multi-bay NAS storage unit inside a clean glass-front rack with glowing orange and blue status indicators, holographic shield icon symbolizing RAID and anti-ransomware data protection',
                ],
                [
                    'title' => 'Daftar Spesifikasi Komputer Kerja Terbaik Tahun 2026 untuk Admin, Desain Grafis, dan Akuntansi',
                    'focus_keyword' => 'spesifikasi komputer kerja kantor terbaik 2026',
                    'topic_angle' => 'rekomendasi spesifikasi hardware komputer kerja yang tepat guna dan hemat anggaran tahun 2026 dibagi per divisi: Admin/CS, Akuntansi/ERP, dan Desain Grafis/Video',
                    'target_audience' => 'HR/GA, pemilik bisnis, dan tim purchasing yang sedang menyusun RAB pengadaan komputer 2026',
                    'secondary_keywords' => [
                        'rekomendasi spek pc admin kantor 2026',
                        'spek komputer akuntansi dan excel berat',
                        'spesifikasi pc desain grafis kantor hemat',
                        'jasa rakit dan pengadaan komputer kantor bogor',
                    ],
                    'lsi_entities' => [
                        'prosesor Intel Core / AMD Ryzen terbaru',
                        'RAM minimal 16GB dual-channel',
                        'penyimpanan SSD NVMe M.2',
                        'kartu grafis GPU untuk desain',
                        'monitor IPS Eye-Care Full HD',
                        'Power Supply 80+ bersertifikat',
                        'sistem operasi Windows Pro original',
                        'rasio performa per anggaran',
                    ],
                    'field_problem' => 'Banyak perusahaan membeli spek komputer yang salah kaprah—terlalu rendah untuk divisi desain/akuntansi atau terlalu mahal untuk divisi admin—sehingga anggaran boros tapi produktivitas tetap rendah.',
                    'visual_scene' => 'Three distinct modern office workstations representing Admin, Accounting spreadsheets, and Graphic Design dual-monitor setups in a bright Indonesian corporate workspace with clean hardware specification accents',
                ],
                [
                    'title' => 'Tips Membeli Perangkat IT Kantor Tanpa Boncos: Menghindari Sparepart Bekas Berbalut Casing Baru',
                    'focus_keyword' => 'tips membeli perangkat it kantor bergaransi resmi',
                    'topic_angle' => 'edukasi cara mengenali sparepart rekondisi/bekas yang dijual berkedok baru serta checklist verifikasi keaslian garansi resmi distributor saat pengadaan komputer kantor',
                    'target_audience' => 'Tim purchasing, pemilik UMKM, dan kepala sekolah/yayasan yang akan belanja perangkat IT',
                    'secondary_keywords' => [
                        'cara cek komputer baru atau rekondisi',
                        'hindari sparepart pc bekas berkedok baru',
                        'tips pengadaan komputer kantor anti boncos',
                        'vendor komputer garansi resmi bogor',
                    ],
                    'lsi_entities' => [
                        'kartu garansi distributor resmi',
                        'cek SMART health SSD dan HDD',
                        'serial number resmi pabrikan',
                        'bahaya power supply abal-abal',
                        'prosesor tray rekondisi vs box resmi',
                        'nota dan faktur pajak resmi',
                        'uji stres komponen (burn-in test)',
                        'layanan purna jual (after-sales)',
                    ],
                    'field_problem' => 'Banyak pembeli tergiur harga komputer super miring di marketplace, padahal isinya harddisk bekas pakai ribuan jam dan motherboard rekondisi tanpa garansi resmi yang mati total dalam 6 bulan.',
                    'visual_scene' => 'IT hardware specialist inspecting authentic sealed computer components, SSD NVMe drives, and official warranty stickers on a clean workbench with a verification checklist tablet',
                ],
            ],
        ],
        [
            'service_slug' => 'konsultan-it-murah-maintenance',
            'category' => 'KONSULTAN IT',
            'geo_targets' => ['Ciawi', 'Bogor Kota', 'Sentul', 'Cibinong', 'Megamendung', 'Cisarua', 'Sukabumi'],
            'topics' => [
                [
                    'title' => 'Jasa Maintenance IT Kantor & Komputer Panggilan di Bogor: Respons Cepat, Profesional, dan Bergaransi',
                    'focus_keyword' => 'jasa maintenance it kantor bogor',
                    'topic_angle' => 'layanan maintenance IT kantor berkala dan teknisi panggilan cepat di Bogor untuk menjaga komputer, printer, server, dan jaringan kantor tetap prima tanpa downtime',
                    'target_audience' => 'Pemilik kantor, klinik, hotel, sekolah, dan perusahaan di Ciawi & Bogor',
                    'secondary_keywords' => [
                        'teknisi komputer kantor panggilan bogor',
                        'jasa perawatan komputer perusahaan ciawi bogor',
                        'service it kantor cepat dan bergaransi',
                        'paket maintenance it bulanan bogor',
                    ],
                    'lsi_entities' => [
                        'preventive maintenance bulanan',
                        'corrective troubleshooting panggilan',
                        'Service Level Agreement (SLA)',
                        'pembersihan hardware dan thermal paste',
                        'update keamanan OS dan antivirus',
                        'audit kesehatan harddisk/SSD',
                        'dukungan remote dan on-site',
                        'laporan kesehatan perangkat IT',
                    ],
                    'field_problem' => 'Saat komputer akuntansi, printer faktur, atau jaringan kantor mendadak error di jam sibuk, operasional langsung lumpuh karena tidak ada teknisi IT siaga yang memahami sistem kantor.',
                    'visual_scene' => 'Friendly certified IT maintenance technician in a neat corporate polo shirt diagnosing and servicing an office workstation in a bright Bogor office with diagnostic tools and system health checklist',
                ],
                [
                    'title' => 'Pentingnya Kontrak Pemeliharaan IT (SLA Maintenance) untuk Mencegah Down-Time Operasional Perusahaan',
                    'focus_keyword' => 'kontrak pemeliharaan it sla maintenance',
                    'topic_angle' => 'mengapa perusahaan membutuhkan kontrak SLA Maintenance IT dibanding sistem panggil saat rusak saja, lengkap dengan perhitungan efisiensi biaya dan pencegahan downtime',
                    'target_audience' => 'Direktur operasional, manajer keuangan, dan pimpinan perusahaan skala UMKM hingga menengah',
                    'secondary_keywords' => [
                        'manfaat kontrak maintenance it bulanan',
                        'cara mencegah downtime sistem it kantor',
                        'biaya sla maintenance it perusahaan bogor',
                        'perbandingan it support panggilan vs kontrak sla',
                    ],
                    'lsi_entities' => [
                        'Service Level Agreement (SLA)',
                        'waktu respons (Response Time)',
                        'preventive vs reactive maintenance',
                        'perhitungan biaya downtime',
                        'jadwal inspeksi rutin bulanan',
                        'inventarisasi aset IT',
                        'monitoring kesehatan server dan jaringan',
                        'kontinuitas bisnis (Business Continuity)',
                    ],
                    'field_problem' => 'Perusahaan yang baru memanggil teknisi setelah sistem ambruk selalu membayar jauh lebih mahal—bukan hanya biaya perbaikan darurat, tetapi juga kerugian jam kerja karyawan yang terhenti.',
                    'visual_scene' => 'Corporate operations director and IT consultant reviewing a clear SLA Maintenance dashboard showing 99.9% uptime metrics, scheduled maintenance calendar, and zero-downtime green indicators',
                ],
                [
                    'title' => 'Panduan Menyelamatkan Komputer Kantor yang Terkena Virus & Ransomware: Prosedur Backup & Recovery',
                    'focus_keyword' => 'menyelamatkan komputer kantor terkena virus ransomware',
                    'topic_angle' => 'langkah darurat penanganan komputer kantor terinfeksi virus/ransomware (isolasi jaringan, identifikasi, pemulihan data) serta pembangunan sistem backup 3-2-1 agar kebal serangan',
                    'target_audience' => 'Pemilik perusahaan, staf admin/keuangan, dan pengelola data kantor di Bogor',
                    'secondary_keywords' => [
                        'cara mengatasi ransomware di komputer kantor',
                        'prosedur darurat komputer terkena virus',
                        'jasa recovery dan backup data kantor bogor',
                        'sistem keamanan komputer anti ransomware',
                    ],
                    'lsi_entities' => [
                        'isolasi jaringan LAN dan Wi-Fi',
                        'enkripsi file ransomware',
                        'strategi backup 3-2-1',
                        'offline dan cloud immutable backup',
                        'pembersihan malware tingkat sistem',
                        'patch keamanan Windows',
                        'endpoint protection bisnis',
                        'edukasi anti-phishing karyawan',
                    ],
                    'field_problem' => 'Satu klik lampiran email palsu oleh karyawan bisa mengenkripsi seluruh file pembukuan dan data klien dalam hitungan menit jika komputer tidak punya proteksi endpoint dan backup terpisah.',
                    'visual_scene' => 'Cybersecurity IT specialist restoring encrypted office files from a secure cloud and NAS backup system onto a clean workstation with protective firewall shield graphics',
                ],
                [
                    'title' => 'SOP Pemeliharaan Rutin Komputer & Jaringan Kantor: Rahasia Perangkat IT Awet Bertahun-tahun',
                    'focus_keyword' => 'sop pemeliharaan rutin komputer dan jaringan kantor',
                    'topic_angle' => 'panduan SOP pemeliharaan rutin mingguan, bulanan, dan triwulanan untuk komputer, UPS, dan perangkat jaringan kantor agar usia pakai perangkat meningkat 2-3 kali lipat',
                    'target_audience' => 'Manajer GA, staf IT internal, dan pemilik kantor di Bogor',
                    'secondary_keywords' => [
                        'checklist perawatan komputer kantor bulanan',
                        'cara merawat pc kantor agar tidak cepat rusak',
                        'sop maintenance hardware dan jaringan perusahaan',
                        'jadwal pembersihan debu dan thermal paste komputer',
                    ],
                    'lsi_entities' => [
                        'SOP preventive maintenance',
                        'pembersihan debu heatsink dan fan',
                        'penggantian thermal paste berkala',
                        'pengecekan kesehatan SSD (SMART)',
                        'uji baterai UPS dan grounding listrik',
                        'pembaruan firmware router dan OS',
                        'log inventaris perangkat IT',
                        'optimasi startup dan registry',
                    ],
                    'field_problem' => 'Di iklim lembap Bogor, debu yang menumpuk di kipas prosesor dan power supply membuat komputer cepat overheat, berisik, dan mati mendadak padahal usianya baru 1-2 tahun.',
                    'visual_scene' => 'Clean IT maintenance SOP checklist board beside an open desktop PC being carefully cleaned and inspected with thermal monitoring gauges and neat maintenance logbook',
                ],
                [
                    'title' => 'Konsultan IT Berpengalaman di Ciawi & Bogor: Solusi Lengkap Tanpa Harus Rekrut Karyawan IT Bergaji Tetap',
                    'focus_keyword' => 'konsultan it di ciawi dan bogor',
                    'topic_angle' => 'keuntungan strategis menggunakan jasa Konsultan IT outsourcing profesional di Ciawi & Bogor dibandingkan merekrut staf IT tetap (hemat gaji UMK, dapat tim lintas keahlian)',
                    'target_audience' => 'Pemilik UMKM, CV, PT, yayasan, hotel, dan klinik di Ciawi, Puncak, dan Bogor',
                    'secondary_keywords' => [
                        'jasa konsultan it murah ciawi bogor',
                        'it outsourcing untuk umkm dan perusahaan bogor',
                        'hemat biaya it tanpa rekrut karyawan tetap',
                        'partner it profesional bogor dan puncak',
                    ],
                    'lsi_entities' => [
                        'IT Managed Services / outsourcing IT',
                        'efisiensi biaya operasional (OPEX)',
                        'tim spesialis Web, SEO, Jaringan, Hardware',
                        'bebas risiko turnover karyawan',
                        'konsultasi strategis transformasi digital',
                        'dukungan on-site cepat area Ciawi Bogor',
                        'dokumentasi sistem terstandar',
                        'kontrak kerja sama badan usaha resmi',
                    ],
                    'field_problem' => 'Banyak bisnis skala UMKM dan menengah di Ciawi & Bogor merasa berat membayar gaji bulanan staf IT tetap Rp 5 jutaan, padahal satu orang pun jarang menguasai website, SEO, jaringan, dan hardware sekaligus.',
                    'visual_scene' => 'Senior IT consultant from PT. Nazwa Graha Pratama presenting a unified IT roadmap on a tablet to a smiling Indonesian business owner in a modern meeting room in Ciawi Bogor',
                ],
            ],
        ],
    ];

    /**
     * Petakan nama kategori bebas dari tabel `categories` (misal "Pembuatan Website",
     * "Jaringan LAN & Server", "Pengadaan Hardware IT") ke domain kunci internal.
     */
    public static function resolveDomainKey(string $categoryName): string
    {
        $lower = strtolower(trim($categoryName));

        $hasWord = static fn (array $words): bool => (bool) preg_match(
            '/\b(?:'.implode('|', array_map(static fn ($w) => preg_quote($w, '/'), $words)).')\b/iu',
            $lower
        );

        if ($hasWord(['seo', 'digital', 'marketing', 'google', 'maps', 'geo', 'sosial', 'ranking', 'backlink'])) {
            return 'SEO & DIGITAL';
        }
        if ($hasWord(['memperbaiki', 'perbaikan', 'servis', 'service', 'troubleshooting', 'maintenance', 'perawatan', 'konsultan', 'support', 'keamanan', 'cyber', 'backup', 'ransomware', 'blank', 'blue screen', 'bsod', 'mati total'])) {
            return 'KONSULTAN IT';
        }
        if ($hasWord(['hardware', 'komputer', 'pc', 'laptop', 'pengadaan', 'perangkat', 'nas', 'intel', 'amd', 'ram', 'ssd', 'motherboard', 'workstation', 'printer', 'ups'])) {
            return 'HARDWARE PC';
        }
        if ($hasWord(['lan', 'jaringan', 'network', 'wifi', 'wi-fi', 'infrastruktur', 'kabel', 'mikrotik', 'rack', 'fiber', 'router', 'switch', 'utp', 'cat6'])) {
            return 'INFRASTRUKTUR IT';
        }
        if ($hasWord(['web', 'website', 'laravel', 'aplikasi', 'toko online', 'company profile', 'landing page', 'domain', 'hosting'])) {
            return 'WEBSITE';
        }

        return 'WEBSITE';
    }

    /**
     * Tentukan topik berikutnya secara RANDOM BERGANTIAN berdasarkan tabel Kategori Artikel (`categories`),
     * mencegah kategori yang sama muncul berturut-turut, bebas kanibalisasi keyword, mematuhi blacklist,
     * serta dilengkapi search_intent & outline terstruktur.
     */
    public function determineNextTopic(?string $customTopic = null): array
    {
        if ($customTopic) {
            return $this->enrichTopicBrief($this->buildCustomTopicPayload($customTopic));
        }

        $config = $this->agentConfig->all();
        $blacklist = array_map('strtolower', $config['blacklist_keywords'] ?? []);

        // Ambil judul & focus_keyword existing untuk mencegah duplikasi & keyword cannibalization
        $existingArticles = Article::query()->orderByDesc('id')->get(['title', 'focus_keyword', 'category']);
        $existingTitles = $existingArticles->pluck('title')->filter()->toArray();
        $existingKeywords = $existingArticles->pluck('focus_keyword')->filter()->map(fn ($k) => strtolower(trim($k)))->toArray();

        // 1. Pilih kategori berikutnya secara ROUND-ROBIN (V3) via IntentKeywordStrategistService
        $selectedCategoryName = $this->intentStrategist->selectNextCategoryRoundRobin();
        $domainKey = self::resolveDomainKey($selectedCategoryName);

        // 2. Cari pilar layanan yang cocok dengan domainKey kategori terpilih
        $matchingPillar = null;
        foreach ($this->serviceTopicPillars as $pillar) {
            if (strtoupper($pillar['category']) === $domainKey) {
                $matchingPillar = $pillar;
                break;
            }
        }

        if ($matchingPillar !== null) {
            // Acak urutan topik dalam kategori terpilih agar variatif
            $candidateTopics = $matchingPillar['topics'];
            shuffle($candidateTopics);

            foreach ($candidateTopics as $topic) {
                $candidateTitle = $topic['title'];
                $candidateKw = strtolower(trim($topic['focus_keyword']));

                if ($this->hitsBlacklist($candidateTitle.' '.$candidateKw, $blacklist)) {
                    continue;
                }

                $isDuplicate = false;
                foreach ($existingTitles as $usedTitle) {
                    similar_text(strtolower($candidateTitle), strtolower($usedTitle), $percent);
                    if ($percent > 75) {
                        $isDuplicate = true;
                        break;
                    }
                }
                if (! $isDuplicate && in_array($candidateKw, $existingKeywords, true)) {
                    $isDuplicate = true;
                }

                if (! $isDuplicate) {
                    $randomGeo = $matchingPillar['geo_targets'][array_rand($matchingPillar['geo_targets'])];

                    return $this->enrichTopicBrief([
                        'title' => $candidateTitle,
                        'service_slug' => $matchingPillar['service_slug'],
                        'category' => $selectedCategoryName,
                        'domain_key' => $domainKey,
                        'focus_keyword' => $topic['focus_keyword'],
                        'topic_angle' => $topic['topic_angle'],
                        'target_audience' => $topic['target_audience'],
                        'secondary_keywords_seed' => $topic['secondary_keywords'],
                        'lsi_entities_seed' => $topic['lsi_entities'],
                        'geo_target' => $randomGeo.', Bogor, Jawa Barat',
                        'field_problem_highlight' => $topic['field_problem'],
                        'visual_scene_hint' => $topic['visual_scene'],
                    ]);
                }
            }

            // Jika seluruh preset di kategori ini sudah terpakai, buat variasi judul segar khusus untuk kategori ini
            $baseTopic = $matchingPillar['topics'][array_rand($matchingPillar['topics'])];
            $randomGeo = $matchingPillar['geo_targets'][array_rand($matchingPillar['geo_targets'])];
            $year = date('Y');
            $freshTitle = 'Panduan '.Str::title($selectedCategoryName).' di '.$randomGeo.' '.$year.': Strategi Tepat, Biaya Transparan & Bergaransi';

            return $this->enrichTopicBrief([
                'title' => $freshTitle,
                'service_slug' => $matchingPillar['service_slug'],
                'category' => $selectedCategoryName,
                'domain_key' => $domainKey,
                'focus_keyword' => strtolower($baseTopic['focus_keyword'].' '.$randomGeo),
                'topic_angle' => $baseTopic['topic_angle'].' khusus untuk kategori '.$selectedCategoryName.' di wilayah '.$randomGeo,
                'target_audience' => $baseTopic['target_audience'],
                'secondary_keywords_seed' => $baseTopic['secondary_keywords'],
                'lsi_entities_seed' => $baseTopic['lsi_entities'],
                'geo_target' => $randomGeo.', Bogor, Jawa Barat',
                'field_problem_highlight' => $baseTopic['field_problem'],
                'visual_scene_hint' => null,
            ]);
        }

        // 3. Jika Admin menambahkan kategori kustom baru di tabel `categories`, buat topik fokus untuk kategori tersebut
        return $this->enrichTopicBrief($this->buildCustomTopicPayload(
            'Panduan Lengkap '.$selectedCategoryName.' untuk Bisnis di Bogor '.date('Y').': Solusi Profesional & Transparan',
            $selectedCategoryName
        ));
    }

    /**
     * Pilih kategori berikutnya dari tabel `categories` secara RANDOM BERGANTIAN:
     * - Tidak pernah memilih kategori yang sama dengan artikel terakhir (jika kategori >= 2).
     * - Memprioritaskan kategori yang belum dipakai dalam siklus rotasi terbaru.
     */
    protected function pickNextRotatingCategory($existingArticles): array
    {
        $categories = [];

        try {
            if (Schema::hasTable('categories')) {
                $rows = Category::query()->orderBy('id')->get(['id', 'name', 'slug', 'description']);
                foreach ($rows as $row) {
                    $categories[] = [
                        'name' => trim($row->name),
                        'slug' => $row->slug,
                        'description' => $row->description,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // fallback ke daftar pilar
        }

        if (empty($categories)) {
            foreach ($this->serviceTopicPillars as $pillar) {
                $categories[] = ['name' => $pillar['category'], 'slug' => Str::slug($pillar['category']), 'description' => null];
            }
        }

        // Jika ada lebih dari 1 kategori, sisihkan kategori generik "Umum" agar fokus ke kategori bisnis spesifik
        if (count($categories) > 1) {
            $specific = array_values(array_filter(
                $categories,
                fn ($c) => strtolower($c['name']) !== 'umum'
            ));
            if (! empty($specific)) {
                $categories = $specific;
            }
        }

        $totalCats = count($categories);
        if ($totalCats === 1) {
            return $categories[0];
        }

        // Ambil riwayat kategori terbaru untuk mencegah pengulangan dalam satu siklus rotasi
        $recentCategories = $existingArticles
            ->pluck('category')
            ->filter()
            ->map(fn ($c) => strtolower(trim((string) $c)))
            ->values();

        $lastCategory = $recentCategories->first();

        // Kumpulkan kategori yang belum muncul dalam (totalCats - 1) artikel terakhir
        $recentCycle = $recentCategories->take($totalCats - 1)->unique()->toArray();
        $unvisitedInCycle = array_values(array_filter(
            $categories,
            fn ($c) => ! in_array(strtolower($c['name']), $recentCycle, true)
        ));

        if (! empty($unvisitedInCycle)) {
            return $unvisitedInCycle[array_rand($unvisitedInCycle)];
        }

        // Jika semua sudah terpakai dalam siklus, pilih random selain kategori artikel terakhir
        $notLast = array_values(array_filter(
            $categories,
            fn ($c) => strtolower($c['name']) !== $lastCategory
        ));

        return ! empty($notLast)
            ? $notLast[array_rand($notLast)]
            : $categories[array_rand($categories)];
    }

    /**
     * Lengkapi payload topik dengan Search Intent, Topic Cluster, Batasan Pembahasan, dan Outline.
     */
    protected function enrichTopicBrief(array $topic): array
    {
        $lower = strtolower($topic['title'].' '.$topic['focus_keyword']);
        $intent = 'informational';
        if (Str::contains($lower, ['jasa', 'harga', 'biaya', 'paket', 'pengadaan', 'supplier', 'vendor', 'tarif'])) {
            $intent = 'transactional';
        } elseif (Str::contains($lower, ['terbaik', 'perbandingan', 'vs', 'rekomendasi', 'audit', 'strategi', 'solusi', 'memilih'])) {
            $intent = 'commercial';
        }

        $topic['search_intent'] = $intent;
        $topic['topic_cluster'] = $topic['category'];
        $topic['content_boundaries'] = 'Fokus penuh pada ruang lingkup judul "'.$topic['title'].'" (kategori '.$topic['category'].'). Dilarang melebar ke layanan lain yang tidak relevan.';
        $topic['outline'] = [
            'Ringkasan Inti & Jawaban Langsung (Direct Answer / TL;DR)',
            'Pendahuluan & Tantangan Nyata Terkait '.$topic['focus_keyword'],
            'Analisis Teknis & Prinsip Utama Sesuai Judul',
            'Panduan Evaluasi, Standar Kualitas & Checklist Praktis',
            'Perbandingan Opsi, Faktor Biaya & Pertimbangan Investasi',
            'Alur Implementasi & Manajemen Risiko',
            'Peran Layanan PT. Nazwa Graha Pratama & Langkah Konsultasi',
            'Kesimpulan & Ringkasan Aksi',
        ];

        return $topic;
    }

    protected function hitsBlacklist(string $text, array $blacklist): bool
    {
        $lower = strtolower($text);
        foreach ($blacklist as $term) {
            if ($term !== '' && str_contains($lower, $term)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build payload yang ketat dan terfokus jika pengguna menginput judul/topik spesifik manual.
     */
    protected function buildCustomTopicPayload(string $customTopic, ?string $forcedCategory = null): array
    {
        $cleanTitle = trim($customTopic);
        $lower = strtolower($cleanTitle);

        // Deteksi domain dan pilar terdekat untuk referensi layanan internal
        $domainKey = self::resolveDomainKey($forcedCategory ?: $cleanTitle);
        $category = $forcedCategory ?: $domainKey;
        $serviceSlug = match ($domainKey) {
            'SEO & DIGITAL' => 'jasa-seo-murah',
            'INFRASTRUKTUR IT' => 'instalasi-jaringan-lan',
            'HARDWARE PC' => 'pengadaan-komputer-murah',
            'KONSULTAN IT' => 'konsultan-it-murah-maintenance',
            default => 'jasa-pembuatan-website-murah',
        };

        // Ekstrak focus keyword bersih dari bagian utama judul (sebelum titik dua / tanda pisah)
        $primaryClause = preg_split('/[:\-\|\?]/', $cleanTitle)[0] ?? $cleanTitle;
        $focusKeyword = trim(Str::lower(Str::limit(trim($primaryClause), 65, '')));
        if (str_word_count($focusKeyword) < 2) {
            $focusKeyword = trim(Str::lower(Str::limit($cleanTitle, 65, '')));
        }

        // Deteksi target wilayah dari judul jika disebut
        $geoTarget = 'Bogor, Ciawi, Jawa Barat';
        $knownAreas = ['Ciawi', 'Sentul', 'Cibinong', 'Citeureup', 'Gunung Putri', 'Depok', 'Sukabumi', 'Jakarta', 'Bekasi', 'Tangerang', 'Jabodetabek', 'Bogor'];
        $matchedAreas = [];
        foreach ($knownAreas as $area) {
            if (Str::contains($lower, strtolower($area))) {
                $matchedAreas[] = $area;
            }
        }
        if (! empty($matchedAreas)) {
            $geoTarget = implode(', ', array_unique($matchedAreas)).(in_array('Bogor', $matchedAreas) ? ', Jawa Barat' : ', Bogor, Jawa Barat');
        }

        $cleanBase = preg_replace('/^jasa\s+/i', '', $focusKeyword);

        return [
            'title' => $cleanTitle,
            'service_slug' => $serviceSlug,
            'category' => $category,
            'focus_keyword' => $focusKeyword,
            'topic_angle' => 'pembahasan mendalam, praktis, dan 100% terfokus pada inti judul: "'.$cleanTitle.'" tanpa melebar ke topik lain',
            'target_audience' => 'Pemilik bisnis, UMKM, dan pengambil keputusan perusahaan yang mencari solusi '.$focusKeyword,
            'secondary_keywords_seed' => [
                $focusKeyword.' terbaik',
                'biaya '.$cleanBase,
                'jasa '.$cleanBase.' profesional',
                'panduan '.$cleanBase,
                'rekomendasi '.$cleanBase.' terpercaya',
            ],
            'lsi_entities_seed' => $this->defaultLsiByCategory($category),
            'geo_target' => $geoTarget,
            'field_problem_highlight' => 'Banyak pengguna maupun tim operasional kantor masih sering salah langkah saat menangani kendala teknis ini karena kurangnya panduan diagnostik yang terstruktur dan transparan.',
            'visual_scene_hint' => null,
        ];
    }

    /**
     * Daftar LSI / Semantic Entities awal yang ketat sesuai kategori.
     */
    protected function defaultLsiByCategory(string $category): array
    {
        return match ($category) {
            'SEO & DIGITAL' => [
                'SEO On-Page', 'Technical SEO', 'Google Search Console', 'Google Business Profile',
                'riset kata kunci transaksional', 'Schema Markup JSON-LD', 'Google AI Overviews', 'organic leads',
            ],
            'INFRASTRUKTUR IT' => [
                'kabel UTP Cat6', 'router Mikrotik', 'manajemen bandwidth QoS', 'Access Point bisnis',
                'topologi jaringan LAN', 'rack server & patch panel', 'pipa conduit pelindung', 'bebas RTO',
            ],
            'HARDWARE PC' => [
                'garansi resmi distributor', 'SSD NVMe dan RAM DDR4/DDR5', 'PC Rakitan vs Built-up', 'Storage NAS & RAID',
                'UPS stabilizer daya', 'spesifikasi kerja kantor', 'burn-in test hardware', 'efisiensi anggaran IT',
            ],
            'KONSULTAN IT' => [
                'SLA Maintenance IT', 'preventive maintenance', 'troubleshooting cepat', 'backup data 3-2-1',
                'proteksi anti ransomware', 'audit sistem IT kantor', 'dukungan on-site & remote', 'IT outsourcing hemat',
            ],
            default => [
                'domain .com dan .co.id', 'cloud hosting SSD cepat', 'sertifikat SSL HTTPS', 'desain mobile responsive',
                'Google PageSpeed 95+', 'struktur SEO friendly', 'integrasi tombol WhatsApp', 'garansi maintenance resmi',
            ],
        };
    }
}
