{{-- Low-Risk Entry Offer: Mini Estimasi & Kuis Cepat Kebutuhan (Zero Library, Instant CRO) --}}
@php
  $estWa = '62'.ltrim($settings['whatsapp'] ?? '081298506111', '0');
  $estDefaultService = $defaultService ?? 'Jaringan LAN';
  $estUid = 'ngpEst'.substr(md5($estDefaultService.request()->path()), 0, 6);
@endphp
<section class="section" id="mini-estimasi" style="padding: 36px 0 12px;">
  <div class="container">
    <div style="background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%); color: #ffffff; border-radius: 18px; padding: 28px 24px; box-shadow: 0 12px 30px rgba(15,23,42,0.14);">
      <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:14px; margin-bottom:20px;">
        <div>
          <span style="display:inline-block; font-size:11.5px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; color:#93c5fd; margin-bottom:6px;">⚡ MINI ESTIMASI &amp; ENTRY OFFER TRANSPARAN</span>
          <h2 style="margin:0; font-size:clamp(20px,3vw,26px); color:#ffffff; line-height:1.25;">Cek Estimasi Awal &amp; Klaim Gratis Survey / Konsultasi dalam 10 Detik</h2>
          <p style="margin:6px 0 0; font-size:13.5px; color:#cbd5e1;">Pilih kebutuhan, lokasi, dan skala usaha Anda untuk melihat estimasi biaya resmi PT. Nazwa Graha Pratama tanpa komitmen.</p>
        </div>
      </div>

      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:14px; margin-bottom:18px;">
        <div>
          <label for="{{ $estUid }}_svc" style="display:block; font-size:12px; font-weight:700; color:#bfdbfe; margin-bottom:6px;">1. Pilih Kebutuhan Layanan</label>
          <select id="{{ $estUid }}_svc" style="width:100%; height:44px; padding:0 12px; border-radius:10px; border:1px solid #3b82f6; background:#ffffff; color:#0f172a; font-weight:600; font-size:13.5px;">
            <option value="Website" {{ $estDefaultService === 'Website' ? 'selected' : '' }}>Pembuatan Website Bisnis</option>
            <option value="Jaringan LAN" {{ $estDefaultService === 'Jaringan LAN' ? 'selected' : '' }}>Instalasi Jaringan LAN &amp; Wi-Fi</option>
            <option value="Maintenance IT" {{ $estDefaultService === 'Maintenance IT' ? 'selected' : '' }}>Konsultan IT &amp; Maintenance</option>
            <option value="SEO/GEO" {{ $estDefaultService === 'SEO/GEO' ? 'selected' : '' }}>Jasa SEO &amp; GEO Lokal</option>
          </select>
        </div>

        <div>
          <label for="{{ $estUid }}_loc" style="display:block; font-size:12px; font-weight:700; color:#bfdbfe; margin-bottom:6px;">2. Lokasi Usaha / Kantor</label>
          <select id="{{ $estUid }}_loc" style="width:100%; height:44px; padding:0 12px; border-radius:10px; border:1px solid #3b82f6; background:#ffffff; color:#0f172a; font-weight:600; font-size:13.5px;">
            <option value="Ciawi">Ciawi (Gratis Survey)</option>
            <option value="Kota & Kab. Bogor" selected>Kota &amp; Kab. Bogor (Gratis Survey)</option>
            <option value="Jabodetabek">Jabodetabek</option>
            <option value="Luar Kota">Luar Kota / Remote</option>
          </select>
        </div>

        <div>
          <label for="{{ $estUid }}_scale" style="display:block; font-size:12px; font-weight:700; color:#bfdbfe; margin-bottom:6px;">3. Skala Kebutuhan</label>
          <select id="{{ $estUid }}_scale" style="width:100%; height:44px; padding:0 12px; border-radius:10px; border:1px solid #3b82f6; background:#ffffff; color:#0f172a; font-weight:600; font-size:13.5px;">
            <option value="Rumah / UMKM">Rumah / UMKM</option>
            <option value="Kantor / Pabrik">Kantor / Perusahaan / Pabrik</option>
          </select>
        </div>
      </div>

      <div style="background:rgba(255,255,255,0.1); border:1px solid rgba(191,219,254,0.3); border-radius:14px; padding:16px 18px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div style="flex:1; min-width:240px;">
          <div style="font-size:11.5px; text-transform:uppercase; letter-spacing:.06em; color:#93c5fd; font-weight:700;">Estimasi Awal Transparan</div>
          <div id="{{ $estUid }}_price" style="font-size:clamp(18px,2.6vw,23px); font-weight:800; color:#ffffff; margin:4px 0;">Mulai Rp 650.000 • Gratis Survey Bogor &amp; Ciawi</div>
          <div id="{{ $estUid }}_note" style="font-size:12.5px; color:#e2e8f0;">Estimasi awal untuk survey &amp; instalasi jaringan LAN/Wi-Fi. Harga final menyesuaikan jumlah titik hasil survey lokasi.</div>
        </div>
        <div>
          <a id="{{ $estUid }}_cta"
             href="https://wa.me/{{ $estWa }}?text={{ rawurlencode('Halo NazwaGraha, saya baru cek Mini Estimasi untuk layanan '.$estDefaultService.' (Lokasi: Kota & Kab. Bogor, Skala: Rumah / UMKM). Saya ingin klaim konsultasi / gratis survey.') }}"
             target="_blank"
             rel="noopener"
             data-lead-service="{{ $estDefaultService === 'Jaringan LAN' ? 'Instalasi Jaringan LAN' : $estDefaultService }}"
             data-lead-cta="mini_estimator_wa"
             style="display:inline-flex; align-items:center; gap:8px; background:#22c55e; color:#ffffff; font-weight:800; font-size:14px; padding:13px 20px; border-radius:10px; text-decoration:none; box-shadow:0 6px 16px rgba(34,197,94,0.35);">
            <span>◉</span> Klaim Konsultasi / Gratis Survey via WhatsApp &rarr;
          </a>
        </div>
      </div>
    </div>
  </div>
</section>
<script>
(function () {
  var svcEl = document.getElementById('{{ $estUid }}_svc');
  var locEl = document.getElementById('{{ $estUid }}_loc');
  var scaleEl = document.getElementById('{{ $estUid }}_scale');
  var priceEl = document.getElementById('{{ $estUid }}_price');
  var noteEl = document.getElementById('{{ $estUid }}_note');
  var ctaEl = document.getElementById('{{ $estUid }}_cta');
  if (!svcEl || !locEl || !scaleEl || !priceEl || !ctaEl) return;

  var updateEstimate = function () {
    var svc = svcEl.value;
    var loc = locEl.value;
    var scale = scaleEl.value;
    var isLocal = (loc === 'Ciawi' || loc === 'Kota & Kab. Bogor');
    var priceText = '';
    var noteText = '';
    var leadSvc = svc;

    if (svc === 'Website') {
      if (scale === 'Rumah / UMKM') {
        priceText = 'Landing Page mulai Rp 499.000 • Company Profile mulai Rp 799.000';
        noteText = 'Sudah termasuk desain responsif mobile-first, tombol WhatsApp, dan struktur SEO dasar.';
      } else {
        priceText = 'Website Company Profile Bisnis mulai Rp 799.000 (Custom Laravel sesuai kebutuhan)';
        noteText = 'Cocok untuk perusahaan/pabrik dengan katalog B2B, email domain resmi, & performa cepat.';
      }
    } else if (svc === 'Jaringan LAN') {
      leadSvc = 'Instalasi Jaringan LAN';
      priceText = isLocal
        ? 'GRATIS Survey & Audit Jaringan (' + loc + ') • Paket mulai Rp 650.000'
        : 'Paket Instalasi & Perapian LAN mulai Rp 650.000 – Rp 4.500.000+';
      noteText = 'Penarikan kabel Cat6 berlabel, setting MikroTik/UniFi & rack server. Harga final sesuai hasil survey.';
    } else if (svc === 'Maintenance IT') {
      priceText = 'Konsultan IT & Maintenance mulai Rp 350.000';
      noteText = isLocal
        ? 'Tersedia kunjungan On-Site cepat di ' + loc + ' maupun Remote Support & kontrak SLA bulanan.'
        : 'Tersedia dukungan Remote Support cepat & jadwal kunjungan On-Site untuk ' + loc + '.';
    } else {
      leadSvc = 'SEO/GEO';
      priceText = 'Jasa SEO & GEO Lokal mulai Rp 850.000';
      noteText = 'Optimasi White-Hat halaman pertama Google, Google Business Profile & AI Search (GEO) dengan laporan GSC.';
    }

    priceEl.textContent = priceText;
    noteEl.textContent = noteText;
    ctaEl.setAttribute('data-lead-service', leadSvc);
    var msg = 'Halo NazwaGraha, saya baru cek Mini Estimasi di website:\n- Layanan: ' + svc + '\n- Lokasi: ' + loc + '\n- Skala: ' + scale + '\nSaya ingin klaim konsultasi' + (svc === 'Jaringan LAN' && isLocal ? ' & GRATIS survey lokasi' : '') + '.';
    ctaEl.href = 'https://wa.me/{{ $estWa }}?text=' + encodeURIComponent(msg);
  };

  svcEl.addEventListener('change', updateEstimate);
  locEl.addEventListener('change', updateEstimate);
  scaleEl.addEventListener('change', updateEstimate);
  updateEstimate();
})();
</script>
