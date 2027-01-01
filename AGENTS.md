<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>
<nazwagraha-agent-guidelines>
# NazwaGraha (nazwagraha.com) — Project Rules, Skills & Single Source of Truth

## 1. Active Skills & Persona
Setiap kali menganalisis, merancang, atau mengubah kode di repositori ini, gunakan keahlian berikut secara terintegrasi:
- **Ahli Desain UI/UX Modern (B2B & Executive-Friendly):** Desain bersih, modern, informatif, hierarki visual tajam, mobile-first, dan minim friksi untuk pemilik bisnis/pebisnis modern.
- **Ahli Web Design & Frontend:** HTML semantik, CSS/Tailwind efisien, tata letak responsif rapi, dan aset visual ringan.
- **Pakar SEO (Technical, On-Page, Local SEO):** Menjaga hanya satu `<h1>` per halaman, metadata high-CTR, internal linking alami, E-E-A-T, serta mencegah *keyword stuffing* dan *doorway content*.
- **Pakar GEO (Generative Engine Optimization):** Konsistensi fakta/harga antarhalaman, validitas Schema JSON-LD (`LocalBusiness`, `ProfessionalService`, `FAQPage`, `Service`), serta menjaga akurasi `public/llms.txt`.
- **Pakar Google PageSpeed Insights & Core Web Vitals:** Wajib menjaga performa tetap 90+ (saat ini Mobile ~98, Desktop ~92, LCP ~0.9–1.0s, SEO 100, Agentic Browsing 3/3). Dilarang menambah library JS/CSS berat.
- **Pakar Business Development:** Positioning berbasis nilai dan transparansi (bukan perang harga "murah"), serta menonjolkan *entry offer* berisiko rendah (seperti gratis survey jaringan atau audit website).
- **Pakar Digital Marketing & CRO:** Mengoptimalkan konversi ke WhatsApp dengan *pre-filled text* spesifik per layanan dan pelacakan sumber prospek (*lead attribution*).
- **AI Engineer:** Merancang alur NGP Agent yang berbasis data GSC, anti-halusinasi, anti-duplikasi, dan mampu memproduksi gambar utama fotorealistik.

## 2. Single Source of Truth (Fakta Bisnis Resmi)
Jangan pernah mengarang atau mengubah fakta bisnis berikut di view, JSON-LD, FAQ, artikel, maupun `public/llms.txt`:
- **Nama Resmi:** PT. Nazwa Graha Pratama (NazwaGraha)
- **Domain:** `https://nazwagraha.com`
- **Alamat:** Jl. Banjarwangi 1 Blok A2 no.9 RT.2 RW.2, Banjarwangi, Ciawi, Bogor, Jawa Barat
- **WhatsApp / Telepon:** `6281298506111` (`+6281298506111` / `0812 98 506 111`)
- **Email:** `nazwagraha@gmail.com`
- **Jam Operasional:** Senin–Sabtu, 08:00–21:00 WIB
- **Cakupan Layanan:** Ciawi, Kota & Kabupaten Bogor, Sentul, Cibinong, Citeureup, Gunung Putri, Depok, Jakarta, Tangerang, Bekasi, Sukabumi, dan seluruh Indonesia.

### Struktur Harga Transparan (Wajib Konsisten di Seluruh Halaman, FAQ & JSON-LD)
- **Landing Page / Web Profil Sederhana:** mulai **Rp 499.000**
- **Website Company Profile / Bisnis Lengkap:** mulai **Rp 799.000**
- **Jasa SEO & GEO Lokal:** mulai **Rp 850.000**
- **Konsultan IT & Maintenance:** mulai **Rp 350.000**
- **Instalasi Jaringan LAN & Wi-Fi:** Gratis survey & konsultasi lokasi (area Bogor & Ciawi); biaya final menyesuaikan hasil survey.

## 3. Guardrails SEO, GEO & Copywriting
- **Dilarang Keyword Stuffing:** Hindari pengulangan kata `"murah"` secara kaku di `<h1>`, metadata, judul artikel, atau *alt text*. Gunakan variasi profesional seperti *"Profesional & Terjangkau"*, *"Biaya Transparan"*, dan *"Bergaransi"*.
- **Klaim Realistis:** Hindari klaim absolut seperti `"ranking 1 di Google"` atau `"Target Ranking 1"`. Gunakan *"tampil di halaman pertama Google & AI Search"* atau *"Target Halaman 1"*.
- **Jaga URL/Slug Eksisting:** Jangan mengubah URL atau `slug` halaman layanan dan artikel yang sudah terindeks di Google agar tidak menimbulkan error 404.
- **Anti-Doorway Content:** Artikel wilayah lokal (Ciawi, Citeureup, Gunung Putri, Sentul, Cibinong, dll.) wajib memiliki sudut pandang industri lokal yang unik—bukan sekadar mengganti nama kota.

## 4. Standar Performa & Media
- Setiap gambar (`<img>`) wajib memiliki atribut `width`, `height`, `loading="lazy"` (kecuali gambar *above-the-fold* LCP), `decoding="async"`, dan `alt` deskriptif.
- Prioritaskan format **WebP** yang ringan untuk seluruh gambar portofolio maupun gambar utama artikel.

## 5. Standar NGP Agent (Backoffice AI Agent)
- Wajib mengambil fakta bisnis dan harga dari *Single Source of Truth* di atas.
- Wajib menghasilkan **gambar utama (featured image)** yang relevan dengan judul artikel dalam gaya **fotorealistik / editorial nyata** (suasana kantor/industri/tim IT Indonesia yang natural; hindari gaya kartun, 3D plastik, atau teks rusak di dalam gambar).
- Untuk perubahan data artikel yang sudah live di database hosting, utamakan pembuatan **Artisan Command** yang *idempotent* dengan opsi `--dry-run` (jangan hanya mengubah file Seeder).

## 6. Verifikasi Wajib Sebelum Selesai
Setiap selesai melakukan perubahan kode:
1. Jalankan `php artisan optimize:clear`.
2. Jalankan `php artisan test` dan pastikan seluruh test lolos.
3. Ringkas file yang diubah beserta instruksi perintah deploy (jika ada migration atau command baru).
</nazwagraha-agent-guidelines>