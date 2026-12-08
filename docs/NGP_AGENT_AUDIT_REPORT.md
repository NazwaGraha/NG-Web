# NGP AGENT AUDIT REPORT
**Project**: NazwaGraha 2027 V4 (`https://nazwagraha.com`)  
**Owner**: PT. Nazwa Graha Pratama  
**Audit Date**: 2026-12-08  

---

## 1. Ringkasan Arsitektur Aktual
Project **NazwaGraha 2027 V4** adalah aplikasi web **Laravel 13 (`^13.17`)** berbasis **PHP 8.3 (`8.3.33`)** dengan arsitektur MVC klasik (Blade + Bootstrap 3/Startmin untuk Backoffice Admin; tanpa Filament dan tanpa Livewire).

Modul **NGP Agent** sudah ada di `app/Services/NgpAgent/` dengan pola multi-staff orchestrator:
- `app/Services/NgpAgent/NgpAgentManager.php` — Orkestrator utama siklus produksi artikel.
- `app/Services/NgpAgent/Staff/KeywordStrategist.php` — Pemilihan topik/judul, focus keyword, dan geo target.
- `app/Services/NgpAgent/Staff/SeniorContentWriter.php` — Penulisan konten HTML via Google Gemini API dengan fallback domain-focused.
- `app/Services/NgpAgent/Staff/CreativeArtDirector.php` — Generasi gambar via Pollinations.ai + komposit logo resmi `public/assets/images/logo-nazwagraha.webp` via PHP GD + fallback SVG berlogo base64.
- `app/Services/NgpAgent/Staff/TechnicalSeoAuditor.php` — Generasi & validasi metadata SEO/GEO dan FAQ.
- `app/Services/NgpAgent/Staff/PublishingManager.php` — Penyimpanan artikel ke tabel `articles`.
- `app/Console/Commands/RunNgpAgentCommand.php` — CLI `php artisan ngp:run-agent`.
- `config/ngp_agent.php` — Konfigurasi environment NGP Agent.
- `routes/console.php` — Scheduler harian `ngp:run-agent --mode=draft`.

---

## 2. Teknologi & Dependency Aktual
- **PHP**: `^8.3` (platform `8.3.33`)
- **Framework**: `laravel/framework ^13.17`
- **Database**: MySQL (produksi) / SQLite (testing & local fallback), tabel existing: `users`, `cache`, `jobs`, `failed_jobs`, `site_settings`, `services`, `service_pages`, `portfolios`, `categories`, `articles`, `faqs`, `inquiries`.
- **Testing**: `phpunit/phpunit 12.5.12` (Baseline: **64 tests, 63 passed, 1 failed** pada `NgpAgentTest::test_ngp_agent_produces_draft_article_with_complete_seo_and_image` karena word count fallback 978 < 2.500 kata).
- **Formatting**: `laravel/pint ^1.27`
- **AI Provider**: Google Gemini API (`generativelanguage.googleapis.com/v1beta/models/{model}:generateContent`) via `Illuminate\Support\Facades\Http`.
- **Image Provider**: Pollinations.ai (`image.pollinations.ai/prompt/...`) + PHP GD (`imagewebp` / `imagecreatefromwebp`) untuk komposit logo resmi.
- **Logo Resmi Terverifikasi**: `public/assets/images/logo-nazwagraha.webp` (15 KB, WebP transparan, identik dengan logo resmi PT. Nazwa Graha Pratama).

---

## 3. Audit Status 20 Komponen NGP Agent

| # | Komponen | Status | Temuan Aktual |
|---|---|---|---|
| 1 | AI Agent Configuration | **EXISTING BUT NEEDS IMPROVEMENT** | Hanya di `config/ngp_agent.php` (`.env`), belum bisa dikonfigurasi dinamis dari backoffice (`site_settings`). |
| 2 | AI Model/Provider Config | **EXISTING BUT NEEDS IMPROVEMENT** | Terbatas pada env `GEMINI_MODEL`; belum dapat diatur melalui panel admin. |
| 3 | API Key Management | **EXISTING AND WORKING** | Dibaca aman dari `.env` (`GEMINI_API_KEY`), tidak diekspos ke frontend. Perlu jaminan tetap tersembunyi di UI konfigurasi baru. |
| 4 | Keyword Research | **EXISTING BUT NEEDS IMPROVEMENT** | Bank topik & custom topic sudah ada, tetapi belum mendukung blacklist keyword, topic cluster, anti-keyword-cannibalization pada focus keyword existing, dan penyimpanan search intent. |
| 5 | Article Idea Generation | **EXISTING BUT NEEDS IMPROVEMENT** | Memilih dari array statis 25 topik; belum membaca knowledge base dinamis / blacklist topik dari backoffice. |
| 6 | Title Generation | **EXISTING AND WORKING** | Judul terikat focus keyword & intent, namun belum memiliki formal outline pre-check sebelum penulisan. |
| 7 | Content Generation (2.500+ kata) | **EXISTING BUT BUGGY** | **BUG KRITIS**: Fallback writer menghasilkan ~978 kata (< 2.500 kata), menyebabkan `NgpAgentTest` gagal. Mode Gemini juga belum melakukan ekspansi otomatis bila hasil < 2.500 kata. |
| 8 | SEO Optimization | **EXISTING BUT NEEDS IMPROVEMENT** | Meta title (≤65) & meta desc (150–160) sudah ada, tetapi belum menyimpan `search_intent`, `semantic_entities`, `image_title`, `references`, `internal_link_recommendations`, `external_link_recommendations`, dan `seo_quality_score`. |
| 9 | GEO Optimization | **EXISTING BUT NEEDS IMPROVEMENT** | Direct Answer (`ai_summary`) & FAQ sudah ada, namun belum ada `geo_quality_assessment` terstruktur dan rujukan sumber kredibel. |
| 10 | Metadata Generation | **EXISTING BUT NEEDS IMPROVEMENT** | Sudah selaras judul, namun belum ada tombol **Regenerate Metadata** terpisah di halaman edit artikel. |
| 11 | Featured Image Generation | **EXISTING BUT NEEDS IMPROVEMENT** | Sudah berbasis storytelling prompt & fallback SVG, tetapi belum memiliki pemeriksaan integritas gambar (Image Quality Check) dan tombol **Regenerate Image** di backoffice. |
| 12 | Logo Integration | **EXISTING AND WORKING** | Sudah menempelkan logo asli `public/assets/images/logo-nazwagraha.webp` via GD (tanpa menggambar ulang lewat AI) + base64 SVG fallback. Perlu verifikasi eksplisit sebelum simpan. |
| 13 | Article Editor | **EXISTING AND WORKING** | Summernote WYSIWYG + panel SEO/LSI/AI/FAQ di `admin/articles/edit.blade.php` sudah berjalan, perlu penambahan panel QC report, referensi, & tombol Regenerate. |
| 14 | Draft Management | **EXISTING BUT NEEDS IMPROVEMENT** | `PublishingManager` masih menerima `--mode=published`! Harus dikunci keras menjadi **DRAFT-ONLY POLICY** (dilarang auto-publish). |
| 15 | Content Scheduling | **EXISTING AND WORKING** | Admin dapat menjadwalkan tayang artikel secara manual (`published_at` masa depan). |
| 16 | Daily Automation | **EXISTING BUT BUGGY** | `routes/console.php` memakai `->dailyAt('06:00')` tanpa `->timezone('Asia/Jakarta')` (padahal `config/app.php` adalah `UTC` → jalan jam 13:00 WIB) dan belum berbasis Queue Job + retry + jadwal dinamis dari backoffice. |
| 17 | Duplicate Content Detection | **EXISTING BUT NEEDS IMPROVEMENT** | Baru memeriksa kemiripan judul (`similar_text > 75%`); belum memeriksa duplikasi `focus_keyword` (keyword cannibalization) dan `slug`. |
| 18 | Article Quality Checking | **NOT IMPLEMENTED** | Belum ada 10-Stage Internal Quality Control Engine (`QC 1`–`QC 10`) maupun status QC (`PASSED`, `NEEDS_REVISION`, `FAILED`, `NEEDS_HUMAN_REVIEW`). |
| 19 | Error Handling & Retry | **EXISTING BUT NEEDS IMPROVEMENT** | Error hanya dicatat ke file `laravel.log` secara pasif; belum ada Queue Job dengan `$tries`/backoff, Cache Lock anti double-execution, maupun mekanisme retry dari backoffice. |
| 20 | Activity / Execution Logs | **NOT IMPLEMENTED** | Belum ada tabel `ngp_agent_logs` dan belum ada halaman dashboard/log eksekusi NGP Agent di backoffice. |

---

## 4. Audit Database
- Tabel `articles` sudah memiliki kolom inti SEO/GEO (`meta_title`, `focus_keyword`, `secondary_keywords`, `lsi_keywords`, `geo_target`, `meta_description`, `ai_summary`, `faqs`, `image_alt`, `reading_time`).
- **Kekurangan tabel `articles`** (membutuhkan migration baru non-destruktif):
  - `search_intent`, `semantic_entities`, `image_title`, `references`, `internal_link_recommendations`, `external_link_recommendations`, `word_count`, `seo_quality_score`, `geo_quality_assessment`, `quality_status`, `quality_report`, `generated_by_agent`.
- **Tabel baru yang diperlukan (non-destruktif)**:
  - `ngp_agent_logs` untuk mencatat setiap eksekusi, tahapan proses, durasi (ms), status, jumlah retry, pesan error, dan relasi `article_id`.
- **Pemanfaatan tabel existing (tidak perlu tabel baru)**:
  - `site_settings` (group `ngp_agent` & `knowledge_base`) digunakan untuk menyimpan konfigurasi NGP Agent dan Knowledge Base perusahaan agar dapat diedit dari backoffice tanpa mengubah kode sumber.
  - `services`, `portfolios`, dan `categories` dibaca langsung sebagai sumber kebenaran Knowledge Base perusahaan.

---

## 5. Audit Workflow & Integrasi
Alur saat ini:
`Trigger (CLI/Web) → KeywordStrategist → SeniorContentWriter → CreativeArtDirector → TechnicalSeoAuditor → PublishingManager`

Kelemahan alur saat ini:
1. Tidak ada pemuatan **Company Knowledge Base** sebelum menulis.
2. Tidak ada tahap **Outline & Research** terstruktur sebelum penulisan.
3. Tidak ada tahap **10-Stage Internal Quality Control** sebelum simpan Draft.
4. Tidak ada **Job Locking**, **Queue Retry**, dan **Execution Log** ke database.
5. `PublishingManager` belum menegakkan aturan mutlak **Draft-Only Policy**.
6. Website `nazwagraha.com` adalah aplikasi Laravel ini sendiri (CMS terintegrasi langsung ke tabel `articles`), sehingga artikel Draft otomatis tersimpan di backoffice `/admin/articles` dan baru tampil di publik setelah Admin mengubah status menjadi **Terbit (Live)**.

---

## 6. Risiko Utama yang Teridentifikasi
- **Risiko Kualitas & Word Count**: Fallback konten < 2.500 kata menggagalkan standar kualitas & automated test.
- **Risiko Auto-Publish**: Parameter `--mode=published` masih memungkinkan artikel tayang tanpa persetujuan Admin.
- **Risiko Timezone & Double Execution**: Scheduler berjalan di UTC, bukan `Asia/Jakarta`, dan pemicuan bersamaan antara web/CLI belum dilindungi Cache Lock.
- **Risiko Halusinasi / Klaim Bisnis**: Belum ada sumber kebenaran Knowledge Base terpusat yang dapat diaudit dan diperbarui Admin.
- **Risiko Keamanan**: Harus dipastikan API key tidak pernah dirender di form konfigurasi admin.

---

## 7. Daftar File yang Akan Ditambah / Diubah
- **Migration Baru (Non-Destruktif)**:
  - `database/migrations/2026_12_08_180000_add_ngp_agent_qc_and_metadata_fields_to_articles_table.php`
  - `database/migrations/2026_12_08_180100_create_ngp_agent_logs_table.php`
- **Model Baru / Diperbarui**:
  - `app/Models/NgpAgentLog.php` (baru)
  - `app/Models/Article.php`, `app/Models/SiteSetting.php` (diperbarui)
- **Services NGP Agent**:
  - `app/Services/NgpAgent/NgpAgentConfig.php` (baru — pembacaan config terpadu `.env` + DB `site_settings`)
  - `app/Services/NgpAgent/CompanyKnowledgeBase.php` (baru — sumber kebenaran bisnis PT. Nazwa Graha Pratama)
  - `app/Services/NgpAgent/Staff/QualityControlAuditor.php` (baru — 10-Stage Internal QC Engine)
  - `app/Services/NgpAgent/Staff/KeywordStrategist.php` (diperbarui — anti-cannibalization, blacklist, search intent, outline)
  - `app/Services/NgpAgent/Staff/SeniorContentWriter.php` (diperbarui — 2.500+ kata terjamin, berbasis KB, anti-fabrikasi, referensi)
  - `app/Services/NgpAgent/Staff/TechnicalSeoAuditor.php` (diperbarui — 24 output metadata lengkap, internal/external links, GEO assessment)
  - `app/Services/NgpAgent/Staff/CreativeArtDirector.php` (diperbarui — Image Quality Check + Logo Verification)
  - `app/Services/NgpAgent/Staff/PublishingManager.php` (diperbarui — Strict Draft-Only Policy + simpan seluruh metadata & QC report)
  - `app/Services/NgpAgent/NgpAgentManager.php` (diperbarui — orkestrasi penuh dengan Locking, Logging, & Regenerate helpers)
- **Job & Scheduler**:
  - `app/Jobs/RunNgpAgentJob.php` (baru — Queue Job dengan `ShouldBeUnique`, retry & backoff)
  - `app/Console/Commands/RunNgpAgentCommand.php`, `routes/console.php`, `config/ngp_agent.php` (diperbarui — `Asia/Jakarta` + Draft-Only)
- **Backoffice Controller & Views**:
  - `app/Http/Controllers/Admin/NgpAgentController.php` (baru — Dashboard, Config, Knowledge Base, Execution Logs, Manual Run, Retry)
  - `app/Http/Controllers/Admin/ArticleController.php` (diperbarui — Regenerate Content/Metadata/Image pada artikel)
  - `resources/views/admin/ngp-agent/index.blade.php` (baru — Pusat Kontrol NGP Agent di backoffice)
  - `resources/views/admin/articles/edit.blade.php` & `resources/views/admin/layouts/app.blade.php` (diperbarui — panel QC, tombol Regenerate, menu sidebar NGP Agent)
- **Automated Tests**:
  - `tests/Feature/NgpAgentTest.php` (diperluas tanpa menghapus test existing)
  - `tests/Unit/NgpAgentQualityControlTest.php` (baru)
