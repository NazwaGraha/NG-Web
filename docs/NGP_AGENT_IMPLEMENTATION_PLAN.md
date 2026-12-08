# NGP AGENT IMPLEMENTATION PLAN
**Project**: NazwaGraha 2027 V4  
**Owner**: PT. Nazwa Graha Pratama  
**Date**: 2026-12-08  

---

## 1. Tujuan Peningkatan
Meningkatkan NGP Agent dari generator artikel dasar menjadi **AI Content Marketing Automation Engine** yang andal, terukur, aman, dan berorientasi kualitas:
- Seluruh artikel otomatis tersimpan sebagai **Draft-Only** (nol risiko auto-publish).
- Konten mendalam **minimal 2.500 kata**, 100% sesuai judul, berbasis Knowledge Base resmi PT. Nazwa Graha Pratama, dan bebas klaim fiktif.
- Metadata SEO & GEO lengkap (24 output terstruktur), termasuk `Meta Title <= 65` karakter dan `Meta Description 150-160` karakter.
- Featured image 16:9 berbasis cerita artikel dengan **logo resmi PT. Nazwa Graha Pratama** terverifikasi.
- **10-Stage Internal Quality Control Engine** dengan status `PASSED` / `NEEDS_REVISION` / `FAILED` / `NEEDS_HUMAN_REVIEW`.
- **Daily Automation** ber-timezone `Asia/Jakarta` dengan Queue Job, Cache Lock anti-duplikasi, retry mechanism, dan Execution Logs.
- **Backoffice Control Center** terintegrasi di Admin Panel existing untuk dashboard, konfigurasi, knowledge base, strategi konten, log eksekusi, serta regenerasi per komponen artikel.

---

## 2. Tahapan Implementasi

### Fase A — Database & Model (Non-Destruktif)
1. Buat migration penambahan kolom QC, referensi, link recommendations, word count, GEO assessment, dan `generated_by_agent` ke tabel `articles` (semua `nullable` / default aman, memakai `Schema::hasColumn` agar idempotent).
2. Buat migration tabel `ngp_agent_logs` dengan index pada `status`, `created_at`, dan FK nullable ke `articles.id` (`nullOnDelete`).
3. Perbarui `App\Models\Article` (`$fillable`, `$casts`, helper QC badge) dan `App\Models\SiteSetting` (helper `set()` + invalidasi cache).
4. Buat model `App\Models\NgpAgentLog`.

### Fase B — Configuration & Company Knowledge Base
1. Buat `App\Services\NgpAgent\NgpAgentConfig`: menggabungkan nilai `config/ngp_agent.php` dengan override dinamis dari tabel `site_settings` (`group = 'ngp_agent'`) tanpa pernah mengekspos `GEMINI_API_KEY`.
2. Buat `App\Services\NgpAgent\CompanyKnowledgeBase`: memuat profil resmi PT. Nazwa Graha Pratama, alamat, kontak, daftar layanan aktif dari tabel `services`, portofolio terverifikasi dari tabel `portfolios`, serta catatan kustom dari `site_settings` (`group = 'knowledge_base'`).

### Fase C — Content Strategy, 2.500+ Word Writer, SEO/GEO, & Image Verification
1. Perbarui `KeywordStrategist`:
   - Anti-duplikasi judul & anti-keyword-cannibalization terhadap `articles.focus_keyword` existing.
   - Dukungan `blacklist_keywords`, `target_regions`, `service_focus` dari `NgpAgentConfig`.
   - Menghasilkan `search_intent`, `topic_cluster`, `outline` terstruktur, dan `content_boundaries`.
2. Perbarui `SeniorContentWriter`:
   - Integrasi `CompanyKnowledgeBase` ke prompt Gemini (larangan keras mengarang statistik/alamat/portofolio/testimoni).
   - Jaminan panjang **≥ 2.500 kata** baik via Gemini (dengan mekanisme perluasan terfokus bila output pertama < 2.500 kata) maupun pada 5 generator fallback terisolasi per kategori layanan (masing-masing ≥ 2.600 kata edukatif, non-repetitif, 100% sesuai judul, menyertakan referensi kredibel & internal link nyata).
3. Perbarui `TechnicalSeoAuditor`:
   - Melengkapi seluruh 24 output wajib: `search_intent`, `semantic_entities`, `image_title`, `references`, `internal_link_recommendations` (berbasis artikel & halaman layanan nyata di DB), `external_link_recommendations` (sumber resmi seperti Google Search Central, W3C, IEEE, BSSN/NIST), `seo_quality_score`, dan `geo_quality_assessment`.
4. Perbarui `CreativeArtDirector`:
   - Tambahkan metode `verifyImageAndLogo(array $imageData)` untuk memverifikasi eksistensi file, keterbacaan gambar (GD/SVG), resolusi minimum 1200x675, dan integrasi logo resmi `public/assets/images/logo-nazwagraha.webp`.

### Fase D — 10-Stage Internal Quality Control Engine & Strict Draft Policy
1. Buat `App\Services\NgpAgent\Staff\QualityControlAuditor` menjalankan QC 1 s/d QC 10:
   - QC 1: Title Relevance
   - QC 2: Word Count (≥ `min_words`, default 2.500 kata pada body murni)
   - QC 3: Human Readability (deteksi klise AI & panjang paragraf)
   - QC 4: SEO Validation (Meta Title ≤ 65, Meta Desc 150–160, H2/H3, Focus Keyword, Slug)
   - QC 5: GEO Validation (Direct Answer, Semantic Entities, FAQ ≥ 3)
   - QC 6: Fact Verification (deteksi klaim absolut tanpa bukti / jaminan palsu)
   - QC 7: Business Accuracy (konsistensi nama PT. Nazwa Graha Pratama & kontak sesuai KB)
   - QC 8: Duplicate Content & Keyword Cannibalization
   - QC 9: Image & Official Logo Validation
   - QC 10: Final Field Completeness Validation
2. Perbarui `PublishingManager`:
   - Kunci mutlak `is_published = false` (Draft-Only Policy). Parameter `--mode=published` ditolak/diabaikan secara aman.
   - Simpan seluruh kolom metadata baru, `quality_status`, `quality_report`, dan `generated_by_agent = true`.

### Fase E — Daily Automation, Queue Job, Locking & Logging
1. Buat `App\Jobs\RunNgpAgentJob` (`ShouldQueue`, `ShouldBeUnique`, `$tries = 3`, `$backoff = [60, 300, 900]`).
2. Perbarui `NgpAgentManager`:
   - Gunakan `Cache::lock('ngp_agent_execution_lock', 600)` untuk mencegah double execution.
   - Rekam setiap tahap ke `ngp_agent_logs` (`started_at`, `finished_at`, `duration_ms`, `stage`, `status`, `error_message`, `retry_count`, `article_id`).
   - Sediakan helper `regenerateContent(Article)`, `regenerateMetadata(Article)`, dan `regenerateImage(Article)` untuk backoffice.
3. Perbarui `routes/console.php`:
   - Jadwal harian dinamis membaca `NgpAgentConfig::dailyTime()` pada timezone **`Asia/Jakarta`**, `withoutOverlapping()`, mendispatch `RunNgpAgentJob` atau mengeksekusi aman sesuai queue driver.

### Fase F — Backoffice Control Center & Article Editor Upgrades
1. Buat `App\Http\Controllers\Admin\NgpAgentController` + view `resources/views/admin/ngp-agent/index.blade.php` dengan tab terpadu:
   - **Dashboard**: Status Agent, statistik artikel (Total, Draft, Published, Gagal), jadwal berikutnya (`Asia/Jakarta`), status AI/Image/Queue provider, pemicu manual (dengan input topik opsional).
   - **Konfigurasi & Strategi Konten**: Enable/Disable, AI model, jadwal harian, min words, target wilayah, fokus layanan, blacklist keyword, retry config (tanpa pernah menampilkan API key).
   - **Knowledge Base Perusahaan**: Editor profil, keunggulan, kebijakan, dan catatan harga resmi PT. Nazwa Graha Pratama.
   - **Execution Logs**: Riwayat lengkap dengan tombol **Retry** pada eksekusi gagal.
2. Perbarui `resources/views/admin/articles/edit.blade.php`:
   - Tampilkan kartu **Quality Control Report (QC 1–QC 10)**, `seo_quality_score`, `search_intent`, `references`, dan `internal/external link recommendations`.
   - Tambahkan tombol **Regenerate Konten**, **Regenerate Metadata SEO/GEO**, dan **Regenerate Gambar + Logo** (khusus untuk artikel Draft atau atas permintaan eksplisit Admin tanpa mengubah status publikasi).
3. Tambahkan menu **NGP AI Agent** di sidebar `resources/views/admin/layouts/app.blade.php`.

### Fase G — Automated Testing & Final Report
1. Jalankan migration pada environment test & local.
2. Perluas `tests/Feature/NgpAgentTest.php` dan tambahkan `tests/Unit/NgpAgentQualityControlTest.php` mencakup 24 acceptance criteria.
3. Jalankan seluruh test suite (`php artisan test`) hingga 100% hijau.
4. Buat `docs/NGP_AGENT_FINAL_IMPLEMENTATION_REPORT.md`.

---

## 3. Kriteria Keberhasilan
- Seluruh 64 test existing + seluruh test baru **100% PASS**.
- Artikel yang dihasilkan memiliki **≥ 2.500 kata** pada isi utama, 100% relevan dengan judul, dan berstatus **Draft**.
- `Meta Title` ≤ 65 karakter dan `Meta Description` 150–160 karakter terverifikasi otomatis.
- Logo resmi `public/assets/images/logo-nazwagraha.webp` terintegrasi & terverifikasi pada featured image.
- Scheduler terjadwal pada timezone `Asia/Jakarta` tanpa overlap.
- Tidak ada kebocoran API key di frontend maupun perubahan destruktif pada database.
