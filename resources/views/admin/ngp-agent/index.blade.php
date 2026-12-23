@extends('admin.layouts.app')

@section('title', 'NGP AI Agent Control Center')
@section('page-title', 'NGP AI Agent — Pusat Kontrol Otomasi Konten')

@section('content')
@php
  $activeTab = request('tab', 'dashboard');
@endphp

<!-- Navigation Tabs -->
<ul class="nav nav-tabs" style="margin-bottom: 20px; font-weight: 600;">
  <li class="{{ $activeTab === 'dashboard' ? 'active' : '' }}">
    <a href="{{ route('admin.ngp_agent.index', ['tab' => 'dashboard']) }}">
      <i class="fa fa-dashboard fa-fw"></i> Dashboard &amp; Status
    </a>
  </li>
  <li class="{{ $activeTab === 'keywords' ? 'active' : '' }}">
    <a href="{{ route('admin.ngp_agent.index', ['tab' => 'keywords']) }}">
      <i class="fa fa-search fa-fw"></i> Riset &amp; Peluang Keyword ({{ $keywordOpportunities->count() }})
    </a>
  </li>
  <li class="{{ $activeTab === 'review' ? 'active' : '' }}">
    <a href="{{ route('admin.ngp_agent.index', ['tab' => 'review']) }}">
      <i class="fa fa-check-square-o fa-fw"></i> Antrean Review &amp; E-E-A-T ({{ $pendingReviewArticles->count() }})
    </a>
  </li>
  <li class="{{ $activeTab === 'guardrail' ? 'active' : '' }}">
    <a href="{{ route('admin.ngp_agent.index', ['tab' => 'guardrail']) }}">
      <i class="fa fa-shield fa-fw"></i> Guardrail &amp; IndexNow
    </a>
  </li>
  <li class="{{ $activeTab === 'config' ? 'active' : '' }}">
    <a href="{{ route('admin.ngp_agent.index', ['tab' => 'config']) }}">
      <i class="fa fa-sliders fa-fw"></i> Konfigurasi AI
    </a>
  </li>
  <li class="{{ $activeTab === 'kb' ? 'active' : '' }}">
    <a href="{{ route('admin.ngp_agent.index', ['tab' => 'kb']) }}">
      <i class="fa fa-book fa-fw"></i> Knowledge Base
    </a>
  </li>
  <li class="{{ $activeTab === 'logs' ? 'active' : '' }}">
    <a href="{{ route('admin.ngp_agent.index', ['tab' => 'logs']) }}">
      <i class="fa fa-history fa-fw"></i> Logs ({{ $logs->count() }})
    </a>
  </li>
</ul>

@if(!empty($weeklyQuota['warning_active']))
  <div class="alert alert-warning" style="border-left: 4px solid #f59e0b; font-size: 13px;">
    <i class="fa fa-exclamation-triangle fa-fw"></i> <strong>{{ $weeklyQuota['warning_message'] }}</strong>
  </div>
@endif

@if($activeTab === 'dashboard')
  <!-- Summary Stat Cards -->
  <div class="row">
    <div class="col-md-3 col-sm-6">
      <div class="panel panel-default" style="border-radius: 10px; border-left: 4px solid {{ $config['enabled'] ? '#10b981' : '#ef4444' }};">
        <div class="panel-body">
          <div class="text-muted small">STATUS NGP AGENT</div>
          <h3 style="margin: 6px 0 4px; font-weight: 800; color: {{ $config['enabled'] ? '#059669' : '#dc2626' }};">
            {{ $config['enabled'] ? 'AKTIF' : 'NONAKTIF' }}
          </h3>
          <small class="text-muted">Mode: <strong>DRAFT-ONLY</strong> (Wajib Review Admin)</small>
        </div>
      </div>
    </div>
    <div class="col-md-3 col-sm-6">
      <div class="panel panel-default" style="border-radius: 10px; border-left: 4px solid #0070c8;">
        <div class="panel-body">
          <div class="text-muted small">ARTIKEL &amp; DRAFT</div>
          <h3 style="margin: 6px 0 4px; font-weight: 800; color: #0f172a;">
            {{ $draftArticles }} Draft <small style="font-size: 13px;">/ {{ $totalArticles }} Total</small>
          </h3>
          <small class="text-muted">Terbit: {{ $publishedArticles }} • Oleh Agent: {{ $agentArticles }}</small>
        </div>
      </div>
    </div>
    <div class="col-md-3 col-sm-6">
      <div class="panel panel-default" style="border-radius: 10px; border-left: 4px solid #0284c7;">
        <div class="panel-body">
          <div class="text-muted small">JADWAL OTOMATIS (2 HARI SEKALI)</div>
          <h3 style="margin: 6px 0 4px; font-weight: 800; color: #0369a1; font-size: 19px;">
            {{ $nextRun->format('d M Y, H:i') }}
          </h3>
          <small class="text-muted">Rotasi Kategori • Timezone: <strong>{{ $config['timezone'] }}</strong></small>
        </div>
      </div>
    </div>
    <div class="col-md-3 col-sm-6">
      <div class="panel panel-default" style="border-radius: 10px; border-left: 4px solid {{ $failedRuns > 0 ? '#ef4444' : '#64748b' }};">
        <div class="panel-body">
          <div class="text-muted small">EKSEKUSI GAGAL</div>
          <h3 style="margin: 6px 0 4px; font-weight: 800; color: {{ $failedRuns > 0 ? '#dc2626' : '#0f172a' }};">
            {{ $failedRuns }}
          </h3>
          <small class="text-muted">
            Terakhir: {{ $lastRun && $lastRun->started_at ? $lastRun->started_at->diffForHumans() : 'Belum ada eksekusi' }}
          </small>
        </div>
      </div>
    </div>
  </div>

  <div class="row">
    <!-- Manual Trigger Panel -->
    <div class="col-md-7">
      <div class="panel panel-default" style="border-radius: 12px;">
        <div class="panel-heading" style="font-weight: 700;">
          <i class="fa fa-magic fa-fw text-warning"></i> Produksi Artikel Baru Sekarang (Draft-Only)
        </div>
        <div class="panel-body">
          <form action="{{ route('admin.ngp_agent.run') }}" method="POST">
            @csrf
            <div class="form-group">
              <label>Judul / Topik Spesifik (Opsional)</label>
              <input type="text" name="topic" class="form-control" placeholder="Kosongkan agar NGP Agent memilih topik & keyword potensial secara otomatis...">
              <small class="text-muted">Jika diisi, NGP Agent mengunci 100% isi artikel, SEO/GEO metadata, FAQ, dan visual pada judul tersebut (minimal {{ $config['min_words'] }} kata).</small>
            </div>
            <button type="submit" class="btn btn-orange" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i> NGP Agent Sedang Bekerja...'; this.disabled=true; this.form.submit();">
              <i class="fa fa-play-circle fa-fw"></i> Jalankan NGP Agent (Simpan sebagai Draft)
            </button>
          </form>
        </div>
      </div>
    </div>

    <!-- System Health Panel -->
    <div class="col-md-5">
      <div class="panel panel-default" style="border-radius: 12px;">
        <div class="panel-heading" style="font-weight: 700;">
          <i class="fa fa-heartbeat fa-fw text-success"></i> Status Infrastruktur &amp; Provider
        </div>
        <div class="panel-body" style="padding: 0;">
          <table class="table table-striped" style="margin-bottom: 0; font-size: 13px;">
            <tbody>
              <tr>
                <td><strong>AI Provider</strong></td>
                <td class="text-right">
                  {{ strtoupper($config['ai_provider']) }} ({{ $config['ai_model'] }})
                  @if($systemHealth['has_gemini_key'])
                    <span class="label label-success">API Key Terpasang</span>
                  @else
                    <span class="label label-warning">Fallback Mode (No Key)</span>
                  @endif
                </td>
              </tr>
              <tr>
                <td><strong>Image Provider</strong></td>
                <td class="text-right">
                  {{ strtoupper($config['image_provider']) }} ({{ $config['image_model'] }})
                  <span class="label {{ $systemHealth['gd_available'] ? 'label-success' : 'label-warning' }}">
                    {{ $systemHealth['gd_available'] ? 'GD WebP Siap' : 'SVG Fallback' }}
                  </span>
                </td>
              </tr>
              <tr>
                <td><strong>Logo Resmi NGP</strong></td>
                <td class="text-right">
                  @if($systemHealth['logo_exists'])
                    <span class="label label-success">Terverifikasi (logo-nazwagraha.webp)</span>
                  @else
                    <span class="label label-danger">File Logo Tidak Ditemukan</span>
                  @endif
                </td>
              </tr>
              <tr>
                <td><strong>Queue Driver</strong></td>
                <td class="text-right"><code>{{ $systemHealth['queue_connection'] }}</code></td>
              </tr>
              <tr>
                <td><strong>Kebijakan Publikasi</strong></td>
                <td class="text-right"><span class="label label-info">STRICT DRAFT-ONLY</span></td>
              </tr>
            </tbody>
          </table>
          <div style="padding: 12px 15px; border-top: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center;">
            <small class="text-muted">Uji koneksi langsung ke Google Gemini API</small>
            <form action="{{ route('admin.ngp_agent.test_connection') }}" method="POST" style="margin:0;">
              @csrf
              <button type="submit" class="btn btn-xs btn-primary">
                <i class="fa fa-plug fa-fw"></i> Test Koneksi AI
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Executive Dashboard: Sebaran Kategori & Status 4 Divisi Otonom -->
  <div class="row" style="margin-top: 10px;">
    <div class="col-md-6">
      <div class="panel panel-default" style="border-radius: 12px;">
        <div class="panel-heading" style="font-weight: 700; display:flex; justify-content:space-between; align-items:center;">
          <span><i class="fa fa-pie-chart fa-fw text-primary"></i> Sebaran Kategori Artikel (Rotasi Otonom)</span>
          <span class="label label-default">{{ count($categoryDistribution ?? []) }} Kategori</span>
        </div>
        <div class="panel-body" style="padding: 14px 16px;">
          @forelse($categoryDistribution ?? [] as $catStat)
            <div style="margin-bottom: 10px;">
              <div style="display:flex; justify-content:space-between; font-size:12.5px; margin-bottom:4px;">
                <strong>{{ $catStat['name'] }}</strong>
                <span class="text-muted">{{ $catStat['count'] }} artikel ({{ $catStat['percent'] }}%)</span>
              </div>
              <div class="progress" style="height: 8px; margin-bottom: 0; background:#e2e8f0; border-radius:99px;">
                <div class="progress-bar progress-bar-info" role="progressbar" style="width: {{ max(4, $catStat['percent']) }}%; background:#0070c8;"></div>
              </div>
            </div>
          @empty
            <p class="text-muted small" style="margin:0;">Belum ada data sebaran kategori artikel.</p>
          @endforelse
        </div>
      </div>
    </div>

    <div class="col-md-6">
      <div class="panel panel-default" style="border-radius: 12px;">
        <div class="panel-heading" style="font-weight: 700;">
          <i class="fa fa-building-o fa-fw text-success"></i> Status 4 Divisi Kantor Digital Otonom
        </div>
        <div class="panel-body" style="padding: 0;">
          <table class="table table-striped" style="margin-bottom: 0; font-size: 12.5px;">
            <tbody>
              <tr>
                <td><strong>Divisi 1 — SEO &amp; GEO Strategist</strong></td>
                <td class="text-right"><span class="label label-success">Rotasi Kategori + Anti-Kanibalisasi</span></td>
              </tr>
              <tr>
                <td><strong>Divisi 2 — Technical Writer (RAG)</strong></td>
                <td class="text-right"><span class="label label-success">Fakta DB Asli &amp; Anti-Halusinasi</span></td>
              </tr>
              <tr>
                <td><strong>Divisi 3 — Visual Director</strong></td>
                <td class="text-right"><span class="label label-success">Foto Realistis 16:9 &lt; 1 MB + 1 Logo</span></td>
              </tr>
              <tr>
                <td><strong>Divisi 4 — Content Maintainer &amp; CRO</strong></td>
                <td class="text-right">
                  @php $maintCount = $maintenanceReport['needs_maintenance_count'] ?? 0; @endphp
                  <span class="label {{ $maintCount > 0 ? 'label-warning' : 'label-success' }}">
                    {{ $maintCount > 0 ? $maintCount.' Artikel Perlu Disegarkan' : 'Semua Artikel Sehat' }}
                  </span>
                </td>
              </tr>
              <tr>
                <td><strong>Antrean Draf Siap Tinjau</strong></td>
                <td class="text-right">
                  <a href="{{ route('admin.ngp_agent.index', ['tab' => 'review']) }}" class="label label-primary">
                    {{ $pendingReviewArticles->count() }} Pending Review &rarr;
                  </a>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <!-- Performa Artikel Terbit & Atribusi Klik WA (Order Attribution Tracking V2) -->
  <div class="panel panel-default" style="border-radius: 12px; margin-top: 10px;">
    <div class="panel-heading" style="font-weight: 700; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
      <span><i class="fa fa-whatsapp fa-fw text-success"></i> Performa Artikel Terbit &amp; Atribusi Klik WA (Banjir Orderan)</span>
      <span class="label label-success" style="font-size: 12px; padding: 5px 10px;">
        Total Klik WA: {{ number_format($totalWaClicks ?? 0) }}
      </span>
    </div>
    <div class="panel-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table table-striped table-hover" style="margin-bottom: 0; font-size: 13px;">
          <thead>
            <tr>
              <th>Judul Artikel Terbit</th>
              <th>Focus Keyword</th>
              <th class="text-center">Skor E-E-A-T</th>
              <th class="text-center">Klik WA</th>
              <th class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @forelse($publishedArticlesList as $pub)
              <tr>
                <td>
                  <a href="{{ route('articles.show', $pub->slug) }}" target="_blank"><strong>{{ Str::limit($pub->title, 70) }}</strong></a>
                  <div class="small text-muted">{{ $pub->published_at ? $pub->published_at->format('d M Y') : '-' }} • {{ $pub->category }}</div>
                </td>
                <td>
                  @if($pub->focus_keyword)
                    <span class="label label-info">{{ $pub->focus_keyword }}</span>
                  @else
                    <span class="text-muted">-</span>
                  @endif
                </td>
                <td class="text-center"><strong>{{ $pub->eeat_score ?? 0 }}</strong>/100</td>
                <td class="text-center">
                  <span class="label {{ ($pub->wa_clicks_count ?? 0) > 0 ? 'label-success' : 'label-default' }}" style="font-size: 12px;">
                    <i class="fa fa-whatsapp"></i> {{ $pub->wa_clicks_count ?? 0 }}
                  </span>
                </td>
                <td class="text-right">
                  <a href="{{ route('admin.articles.edit', $pub->id) }}" class="btn btn-xs btn-default">Edit</a>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="5" class="text-center text-muted" style="padding: 20px;">Belum ada artikel yang diterbitkan.</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Divisi 4: Daftar Artikel yang Butuh Pemeliharaan (Content Maintainer) -->
  <div class="panel panel-default" style="border-radius: 12px; margin-top: 15px;">
    <div class="panel-heading" style="font-weight: 700; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
      <span>
        <i class="fa fa-wrench fa-fw text-warning"></i> Daftar Artikel Butuh Pemeliharaan (Divisi 4 — Content Maintainer)
        <span class="label {{ ($maintenanceReport['needs_maintenance_count'] ?? 0) > 0 ? 'label-warning' : 'label-success' }}" style="margin-left:6px;">
          {{ $maintenanceReport['needs_maintenance_count'] ?? 0 }} Perlu Perhatian
        </span>
      </span>
      <form action="{{ route('admin.ngp_agent.audit_maintenance') }}" method="POST" style="margin:0;">
        @csrf
        <button type="submit" class="btn btn-xs btn-default">
          <i class="fa fa-refresh fa-fw"></i> Audit Ulang Sekarang
        </button>
      </form>
    </div>
    <div class="panel-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table table-striped table-hover" style="margin-bottom: 0; font-size: 12.5px;">
          <thead>
            <tr>
              <th>Artikel &amp; Usia</th>
              <th class="text-center">Prioritas</th>
              <th>Temuan Audit &amp; Rekomendasi Penyegaran</th>
              <th class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @forelse($maintenanceReport['items'] ?? [] as $mItem)
              <tr>
                <td style="max-width: 280px;">
                  <a href="{{ route('articles.show', $mItem['slug']) }}" target="_blank"><strong>{{ Str::limit($mItem['title'], 62) }}</strong></a>
                  <div class="small text-muted">
                    {{ $mItem['category'] }} • Update terakhir: {{ $mItem['updated_at'] }} ({{ $mItem['age_days'] }} hari) • WA: {{ $mItem['wa_clicks_count'] }}
                  </div>
                </td>
                <td class="text-center">
                  @if($mItem['priority'] === 'HIGH')
                    <span class="label label-danger">HIGH</span>
                  @elseif($mItem['priority'] === 'MEDIUM')
                    <span class="label label-warning">MEDIUM</span>
                  @else
                    <span class="label label-info">LOW</span>
                  @endif
                </td>
                <td>
                  <ul style="margin:0; padding-left:16px;">
                    @foreach(array_slice($mItem['reasons'], 0, 2) as $rsn)
                      <li>{{ $rsn }}</li>
                    @endforeach
                  </ul>
                  @if(!empty($mItem['recommendations'][0]))
                    <div class="small text-primary" style="margin-top:3px;"><i class="fa fa-lightbulb-o"></i> {{ $mItem['recommendations'][0] }}</div>
                  @endif
                </td>
                <td class="text-right">
                  <a href="{{ route('admin.articles.edit', $mItem['id']) }}" class="btn btn-xs btn-warning">
                    <i class="fa fa-edit"></i> Segarkan
                  </a>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="4" class="text-center text-muted" style="padding: 18px;">
                  Semua artikel terbit dalam kondisi optimal (usia &lt; 60 hari, meta lengkap, CTA WA &amp; internal link aktif).
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
@endif

@if($activeTab === 'keywords')
  @php
    $kwViewCurrent = $keywordView ?? 'active';
    $displayKeywords = match ($kwViewCurrent) {
      'published' => $publishedKeywordOpportunities ?? collect(),
      'archived' => $archivedKeywordOpportunities ?? collect(),
      default => $keywordOpportunities,
    };
  @endphp
  <div class="panel panel-default" style="border-radius: 12px;">
    <div class="panel-heading" style="font-weight: 700; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
      <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
        <span><i class="fa fa-search fa-fw text-primary"></i> Riset &amp; Peluang Keyword Lokal</span>
        <div class="btn-group btn-group-xs" role="group">
          <a href="{{ route('admin.ngp_agent.index', ['tab' => 'keywords', 'kw_view' => 'active']) }}" class="btn {{ $kwViewCurrent === 'active' ? 'btn-primary' : 'btn-default' }}">
            <i class="fa fa-bolt"></i> Aktif ({{ $keywordOpportunities->count() }})
          </a>
          <a href="{{ route('admin.ngp_agent.index', ['tab' => 'keywords', 'kw_view' => 'published']) }}" class="btn {{ $kwViewCurrent === 'published' ? 'btn-success' : 'btn-default' }}">
            <i class="fa fa-check-circle"></i> Sudah Terbit ({{ $publishedKeywordsCount ?? 0 }})
          </a>
          <a href="{{ route('admin.ngp_agent.index', ['tab' => 'keywords', 'kw_view' => 'archived']) }}" class="btn {{ $kwViewCurrent === 'archived' ? 'btn-warning' : 'btn-default' }}">
            <i class="fa fa-archive"></i> Arsip &gt;5 Hari ({{ $archivedKeywordsCount ?? 0 }})
          </a>
        </div>
      </div>
      <form action="{{ route('admin.ngp_agent.keywords.generate') }}" method="POST" style="margin:0;">
        @csrf
        <button type="submit" class="btn btn-xs btn-orange">
          <i class="fa fa-magic fa-fw"></i> Generate 5 Peluang Keyword Baru
        </button>
      </form>
    </div>
    <div style="padding: 8px 15px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; font-size: 12px; color: #64748b;">
      <i class="fa fa-info-circle text-primary"></i> Daftar <strong>Aktif</strong> hanya menampilkan keyword yang belum terbit (terbaru di atas). Keyword yang artikelnya sudah <strong>Terbit</strong> otomatis berpindah ke tab <strong>Sudah Terbit</strong> (tidak tampil berulang &amp; tetap terlindungi anti-kanibalisasi). Keyword <code>SUGGESTED</code> yang tidak digunakan &gt;<strong>5 hari</strong> otomatis masuk <strong>Arsip</strong>.
    </div>
    <div class="panel-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table table-striped table-hover" style="margin-bottom: 0; font-size: 13px;">
          <thead>
            <tr>
              <th>Keyword Target</th>
              <th>Tanggal Dibuat</th>
              <th>Intent</th>
              <th>Lokasi Target</th>
              <th>Catatan Celah Kompetitor</th>
              <th class="text-center">Prioritas</th>
              <th class="text-center">Klik WA</th>
              <th class="text-center">Status</th>
              <th class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @forelse($displayKeywords as $opp)
              @php
                $isFresh = $opp->created_at && $opp->created_at->gt(now()->subHours(24)) && empty($opp->archived_at) && $opp->status !== 'published';
              @endphp
              <tr>
                <td>
                  <strong>{{ $opp->keyword }}</strong>
                  @if($isFresh)
                    <span class="label label-success" style="font-size: 9px; margin-left: 4px;">BARU</span>
                  @endif
                </td>
                <td style="white-space: nowrap;">
                  @if($opp->created_at)
                    <div style="font-weight: 600; color: #0f172a;">{{ $opp->created_at->timezone($config['timezone'] ?? 'Asia/Jakarta')->format('d M Y, H:i') }}</div>
                    <small class="text-muted">{{ $opp->created_at->diffForHumans() }}</small>
                  @else
                    <span class="text-muted">-</span>
                  @endif
                </td>
                <td>
                  <span class="label {{ $opp->intent === 'transactional' ? 'label-success' : ($opp->intent === 'commercial' ? 'label-info' : 'label-default') }}">
                    {{ strtoupper($opp->intent) }}
                  </span>
                </td>
                <td><i class="fa fa-map-marker text-danger"></i> {{ $opp->target_location }}</td>
                <td style="max-width: 280px;"><small class="text-muted">{{ $opp->competitor_gap_note }}</small></td>
                <td class="text-center"><strong>{{ $opp->priority_score }}</strong>/100</td>
                <td class="text-center">
                  <span class="label {{ ($opp->wa_clicks_count ?? 0) > 0 ? 'label-success' : 'label-default' }}">
                    <i class="fa fa-whatsapp"></i> {{ $opp->wa_clicks_count ?? 0 }}
                  </span>
                </td>
                <td class="text-center">
                  @if($opp->status === 'published')
                    <span class="label label-success"><i class="fa fa-check"></i> PUBLISHED</span>
                  @elseif(!empty($opp->archived_at))
                    <span class="label label-default"><i class="fa fa-archive"></i> ARCHIVED</span>
                  @else
                    <span class="label {{ $opp->status === 'drafted' ? 'label-warning' : 'label-default' }}">
                      {{ strtoupper($opp->status) }}
                    </span>
                  @endif
                </td>
                <td class="text-right" style="white-space: nowrap;">
                  @if($opp->status === 'published' && $opp->article)
                    <a href="{{ route('articles.show', $opp->article->slug) }}" target="_blank" class="btn btn-xs btn-success">
                      <i class="fa fa-external-link"></i> Lihat Artikel
                    </a>
                  @elseif(!empty($opp->archived_at))
                    <form action="{{ route('admin.ngp_agent.keywords.restore', $opp->id) }}" method="POST" style="display:inline-block;">
                      @csrf
                      <button type="submit" class="btn btn-xs btn-warning">
                        <i class="fa fa-undo"></i> Pulihkan
                      </button>
                    </form>
                  @elseif($opp->article_id)
                    <a href="{{ route('admin.articles.edit', $opp->article_id) }}" class="btn btn-xs btn-primary">
                      <i class="fa fa-pencil"></i> Lihat Draf
                    </a>
                  @else
                    <form action="{{ route('admin.ngp_agent.keywords.draft', $opp->id) }}" method="POST" style="display:inline-block;">
                      @csrf
                      <button type="submit" class="btn btn-xs btn-success" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i> Membuat...'; this.disabled=true; this.form.submit();">
                        <i class="fa fa-file-text-o"></i> Buat Draf Artikel
                      </button>
                    </form>
                  @endif
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="9" class="text-center text-muted" style="padding: 25px;">
                  @if($kwViewCurrent === 'published')
                    Belum ada keyword yang artikelnya sudah diterbitkan.
                  @elseif($kwViewCurrent === 'archived')
                    Folder Arsip masih kosong. Keyword yang tidak digunakan selama &gt;5 hari akan otomatis masuk ke sini.
                  @else
                    Belum ada peluang keyword aktif. Klik <strong>Generate 5 Peluang Keyword Baru</strong> di pojok kanan atas.
                  @endif
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
@endif

@if($activeTab === 'review')
  <div class="panel panel-default" style="border-radius: 12px;">
    <div class="panel-heading" style="font-weight: 700; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
      <span><i class="fa fa-check-square-o fa-fw text-success"></i> Antrean Review &amp; Skor E-E-A-T (Status: pending_review / Draft)</span>
      <span class="label {{ $weeklyQuota['warning_active'] ? 'label-danger' : 'label-info' }}" style="font-size: 12px; padding: 6px 10px;">
        Kuota Mingguan ({{ $weeklyQuota['week'] }}): {{ $weeklyQuota['label'] }}
      </span>
    </div>
    <div class="panel-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table table-striped table-hover" style="margin-bottom: 0; font-size: 13px;">
          <thead>
            <tr>
              <th>Judul &amp; Direct Answer (AI TL;DR)</th>
              <th class="text-center">Skor E-E-A-T</th>
              <th class="text-center">Schema JSON-LD</th>
              <th class="text-center">Kata</th>
              <th class="text-right" style="width: 210px;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @forelse($pendingReviewArticles as $rev)
              @php
                $schemaValid = !empty($rev->schema_json_ld) && json_decode($rev->schema_json_ld, true) !== null;
              @endphp
              <tr>
                <td>
                  <strong>{{ $rev->title }}</strong>
                  <div class="small text-muted" style="margin-top:4px;">
                    <strong>AI TL;DR:</strong> {{ Str::limit($rev->ai_tldr_summary ?: ($rev->ai_summary ?: $rev->excerpt), 160) }}
                  </div>
                  @if($rev->focus_keyword)
                    <span class="label label-info" style="font-size:10px; margin-top:4px; display:inline-block;">🎯 {{ $rev->focus_keyword }} ({{ $rev->focus_keyword_count ?? 0 }}x)</span>
                  @endif
                  @if($rev->keyword_stuffing_warning)
                    <span class="label label-danger" style="font-size:10px; margin-top:4px; display:inline-block;"><i class="fa fa-warning"></i> Peringatan Keyword Stuffing (&gt;6x) — Revisi Dulu</span>
                  @endif
                </td>
                <td class="text-center" style="vertical-align:middle;">
                  <span class="label {{ ($rev->eeat_score ?? 0) >= 80 ? 'label-success' : (($rev->eeat_score ?? 0) >= 60 ? 'label-warning' : 'label-default') }}" style="font-size:12px;">
                    {{ $rev->eeat_score ?? 0 }}/100
                  </span>
                </td>
                <td class="text-center" style="vertical-align:middle;">
                  @if($schemaValid)
                    <span class="label label-success"><i class="fa fa-check"></i> JSON-LD Valid</span>
                  @else
                    <span class="label label-default">Auto-Render</span>
                  @endif
                </td>
                <td class="text-center" style="vertical-align:middle;">
                  <strong>{{ $rev->word_count ?? str_word_count(strip_tags($rev->content)) }}</strong>
                </td>
                <td class="text-right" style="vertical-align:middle;">
                  <a href="{{ route('admin.articles.edit', $rev->id) }}" class="btn btn-xs btn-default">
                    <i class="fa fa-pencil"></i> Edit
                  </a>
                  <form action="{{ route('admin.ngp_agent.articles.approve_publish', $rev->id) }}" method="POST" style="display:inline-block;" onsubmit="return confirm('Approve & Publish artikel ini sekarang dan kirim ping IndexNow?');">
                    @csrf
                    <button type="submit" class="btn btn-xs btn-success">
                      <i class="fa fa-rocket"></i> Approve &amp; Publish
                    </button>
                  </form>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="5" class="text-center text-muted" style="padding: 25px;">
                  Tidak ada artikel dalam antrean review (semua sudah terbit).
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
@endif

@if($activeTab === 'guardrail')
  <div class="row">
    <div class="col-md-7">
      <div class="panel panel-default" style="border-radius: 12px;">
        <div class="panel-heading" style="font-weight: 700;">
          <i class="fa fa-shield fa-fw text-warning"></i> Konfigurasi Anti-Spam Guardrail &amp; WhatsApp Konversi (CRO)
        </div>
        <div class="panel-body">
          <form action="{{ route('admin.ngp_agent.guardrail.update') }}" method="POST">
            @csrf
            <div class="form-group">
              <label>Batas Aman Artikel Terbit per Minggu (Anti Google Scaled Content Abuse)</label>
              <input type="number" name="weekly_quota_limit" class="form-control" min="1" max="14" value="{{ $guardrailSettings['weekly_quota_limit'] }}" required>
              <small class="text-muted">Rekomendasi aman: <strong>3 artikel/minggu</strong>. Saat tercapai, dashboard menampilkan peringatan anti-spam otomatis.</small>
            </div>
            <div class="form-group">
              <label>Nomor WhatsApp Konversi Default (CRO WhatsApp Injector)</label>
              <input type="text" name="conversion_whatsapp" class="form-control" value="{{ $guardrailSettings['conversion_whatsapp'] }}" required placeholder="081298506111">
              <small class="text-muted">Digunakan otomatis pada kotak CTA tengah &amp; akhir artikel dengan pesan pra-isi dinamis.</small>
            </div>
            <button type="submit" class="btn btn-primary">
              <i class="fa fa-save fa-fw"></i> Simpan Pengaturan Guardrail
            </button>
          </form>
        </div>
      </div>
    </div>
    <div class="col-md-5">
      <div class="panel panel-default" style="border-radius: 12px;">
        <div class="panel-heading" style="font-weight: 700;">
          <i class="fa fa-bolt fa-fw text-success"></i> Status IndexNow &amp; AI Crawler (`llms.txt`)
        </div>
        <div class="panel-body" style="padding:0;">
          <table class="table table-striped" style="margin-bottom:0; font-size:13px;">
            <tbody>
              <tr>
                <td><strong>IndexNow API</strong></td>
                <td class="text-right">
                  @if($guardrailSettings['indexnow_configured'])
                    <span class="label label-success">TERKONFIGURASI</span>
                  @else
                    <span class="label label-warning">Belum Diisi (INDEXNOW_KEY di .env)</span>
                  @endif
                </td>
              </tr>
              @if($guardrailSettings['indexnow_verify_url'])
              <tr>
                <td><strong>URL Verifikasi</strong></td>
                <td class="text-right"><a href="{{ $guardrailSettings['indexnow_verify_url'] }}" target="_blank">Cek Key .txt &rarr;</a></td>
              </tr>
              @endif
              <tr>
                <td><strong>Rute Publik <code>/llms.txt</code></strong></td>
                <td class="text-right"><a href="{{ $guardrailSettings['llms_txt_url'] }}" target="_blank" class="btn btn-xs btn-default">Buka /llms.txt &rarr;</a></td>
              </tr>
              <tr>
                <td><strong>Kuota Minggu Ini</strong></td>
                <td class="text-right"><strong>{{ $weeklyQuota['label'] }}</strong> ({{ $weeklyQuota['week'] }})</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
@endif

@if($activeTab === 'config')
  <div class="panel panel-default" style="border-radius: 12px;">
    <div class="panel-heading" style="font-weight: 700;">
      <i class="fa fa-sliders fa-fw"></i> Konfigurasi NGP Agent &amp; Strategi Konten
    </div>
    <div class="panel-body">
      <div class="alert {{ $systemHealth['has_gemini_key'] ? 'alert-success' : 'alert-warning' }}" style="font-size: 13px;">
        <i class="fa fa-lock fa-fw"></i> <strong>Keamanan &amp; Status API Key:</strong> API Key disimpan aman di file <code>.env</code> server dan tidak pernah ditampilkan di antarmuka web. Status saat ini:
        <strong>{{ $systemHealth['has_gemini_key'] ? 'TERPASANG (Full AI + Foto DSLR Aktif)' : 'BELUM DIISI (Sedang Fallback Mode)' }}</strong>.
        @if(!$systemHealth['has_gemini_key'])
          <div style="margin-top:6px;">
            Untuk mengaktifkan kecerdasan penuh SEO/GEO + Fotografer AI (<code>gemini-2.5-flash-image</code>), tambahkan <code>GEMINI_API_KEY=isi_api_key_anda</code> di file <code>.env</code> hosting lalu jalankan <code>php artisan config:clear</code>.
          </div>
        @endif
      </div>
      <form action="{{ route('admin.ngp_agent.config.update') }}" method="POST">
        @csrf
        <div class="row">
          <div class="col-md-4">
            <div class="form-group">
              <label>Status NGP Agent</label>
              <div class="checkbox">
                <label style="font-weight: 700;">
                  <input type="checkbox" name="enabled" value="1" {{ $config['enabled'] ? 'checked' : '' }}>
                  Aktifkan NGP Agent (Harian &amp; Manual)
                </label>
              </div>
            </div>
          </div>
          <div class="col-md-4">
            <div class="form-group">
              <label>Jadwal Harian (Jam:Menit)</label>
              <input type="time" name="daily_time" class="form-control" value="{{ $config['daily_time'] }}" required>
            </div>
          </div>
          <div class="col-md-4">
            <div class="form-group">
              <label>Timezone Scheduler</label>
              <input type="text" name="timezone" class="form-control" value="{{ $config['timezone'] }}" required>
            </div>
          </div>
        </div>

        <div class="row">
          <div class="col-md-3">
            <div class="form-group">
              <label>AI Provider</label>
              <select name="ai_provider" class="form-control">
                <option value="google_gemini" {{ $config['ai_provider'] === 'google_gemini' ? 'selected' : '' }}>Google Gemini AI</option>
              </select>
            </div>
          </div>
          <div class="col-md-3">
            <div class="form-group">
              <label>AI Model (Artikel SEO/GEO)</label>
              <select name="ai_model" class="form-control">
                <option value="gemini-flash-latest" {{ $config['ai_model'] === 'gemini-flash-latest' ? 'selected' : '' }}>gemini-flash-latest (Direkomendasikan)</option>
                <option value="gemini-3.1-flash-lite" {{ $config['ai_model'] === 'gemini-3.1-flash-lite' ? 'selected' : '' }}>gemini-3.1-flash-lite (Stabil &amp; Cepat)</option>
                <option value="gemini-3-flash-preview" {{ $config['ai_model'] === 'gemini-3-flash-preview' ? 'selected' : '' }}>gemini-3-flash-preview</option>
                <option value="gemini-3.1-pro-preview" {{ $config['ai_model'] === 'gemini-3.1-pro-preview' ? 'selected' : '' }}>gemini-3.1-pro-preview (Mendalam)</option>
              </select>
            </div>
          </div>
          <div class="col-md-3">
            <div class="form-group">
              <label>Image Provider</label>
              <select name="image_provider" class="form-control">
                <option value="gemini_imagen" {{ $config['image_provider'] === 'gemini_imagen' ? 'selected' : '' }}>Google Gemini Image (Foto Riil)</option>
                <option value="pollinations" {{ $config['image_provider'] === 'pollinations' ? 'selected' : '' }}>Pollinations Fallback</option>
              </select>
            </div>
          </div>
          <div class="col-md-3">
            <div class="form-group">
              <label>Image Model (Fotografer AI)</label>
              <select name="image_model" class="form-control">
                <option value="gemini-3.1-flash-image" {{ $config['image_model'] === 'gemini-3.1-flash-image' ? 'selected' : '' }}>gemini-3.1-flash-image (Terbaru)</option>
                <option value="gemini-3.1-flash-lite-image" {{ $config['image_model'] === 'gemini-3.1-flash-lite-image' ? 'selected' : '' }}>gemini-3.1-flash-lite-image</option>
                <option value="gemini-3-pro-image" {{ $config['image_model'] === 'gemini-3-pro-image' ? 'selected' : '' }}>gemini-3-pro-image (Pro)</option>
                <option value="gemini-2.5-flash-image" {{ $config['image_model'] === 'gemini-2.5-flash-image' ? 'selected' : '' }}>gemini-2.5-flash-image</option>
              </select>
            </div>
          </div>
        </div>

        <div class="row">
          <div class="col-md-3">
            <div class="form-group">
              <label>Minimal Jumlah Kata</label>
              <input type="number" name="min_words" class="form-control" min="2500" max="6000" value="{{ $config['min_words'] }}" required>
            </div>
          </div>
          <div class="col-md-3">
            <div class="form-group">
              <label>Bahasa Artikel</label>
              <select name="language" class="form-control">
                <option value="id" {{ $config['language'] === 'id' ? 'selected' : '' }}>Bahasa Indonesia (id)</option>
              </select>
            </div>
          </div>
          <div class="col-md-3">
            <div class="form-group">
              <label>Maksimal Retry Otomatis</label>
              <input type="number" name="max_retries" class="form-control" min="1" max="5" value="{{ $config['max_retries'] }}" required>
            </div>
          </div>
          <div class="col-md-3">
            <div class="form-group">
              <label>Status Output</label>
              <input type="text" class="form-control" value="DRAFT (Terkunci)" disabled>
            </div>
          </div>
        </div>

        <div class="form-group">
          <label>Gaya Penulisan</label>
          <input type="text" name="writing_style" class="form-control" value="{{ $config['writing_style'] }}">
        </div>

        <div class="form-group">
          <label>Fokus Kategori Layanan (pisahkan dengan koma)</label>
          <input type="text" name="service_focus" class="form-control" value="{{ implode(', ', $config['service_focus']) }}">
        </div>

        <div class="form-group">
          <label>Target Wilayah GEO (pisahkan dengan koma)</label>
          <input type="text" name="target_regions" class="form-control" value="{{ implode(', ', $config['target_regions']) }}">
        </div>

        <div class="row">
          <div class="col-md-6">
            <div class="form-group">
              <label>Blacklist Keyword (pisahkan dengan koma)</label>
              <textarea name="blacklist_keywords" class="form-control" rows="2">{{ implode(', ', $config['blacklist_keywords']) }}</textarea>
            </div>
          </div>
          <div class="col-md-6">
            <div class="form-group">
              <label>Topik yang Tidak Boleh Dibahas</label>
              <textarea name="forbidden_topics" class="form-control" rows="2">{{ implode(', ', $config['forbidden_topics']) }}</textarea>
            </div>
          </div>
        </div>

        <button type="submit" class="btn btn-primary">
          <i class="fa fa-save fa-fw"></i> Simpan Konfigurasi NGP Agent
        </button>
      </form>
    </div>
  </div>
@endif

@if($activeTab === 'kb')
  <div class="panel panel-default" style="border-radius: 12px;">
    <div class="panel-heading" style="font-weight: 700;">
      <i class="fa fa-book fa-fw"></i> Knowledge Base Resmi PT. Nazwa Graha Pratama
    </div>
    <div class="panel-body">
      <p class="text-muted" style="font-size: 13px;">Data di bawah ini digunakan NGP Agent sebagai sumber kebenaran tunggal agar artikel tidak mengarang informasi perusahaan, alamat, kontak, atau harga layanan.</p>
      <form action="{{ route('admin.ngp_agent.kb.update') }}" method="POST">
        @csrf
        <div class="row">
          <div class="col-md-4">
            <div class="form-group">
              <label>Nama Resmi Perusahaan</label>
              <input type="text" name="kb_company_name" class="form-control" value="{{ $kb['company_name'] }}" required>
            </div>
          </div>
          <div class="col-md-4">
            <div class="form-group">
              <label>Nama Brand</label>
              <input type="text" name="kb_brand_name" class="form-control" value="{{ $kb['brand_name'] }}" required>
            </div>
          </div>
          <div class="col-md-4">
            <div class="form-group">
              <label>Website Resmi</label>
              <input type="url" name="kb_website_url" class="form-control" value="{{ $kb['website_url'] }}" required>
            </div>
          </div>
        </div>
        <div class="row">
          <div class="col-md-4">
            <div class="form-group">
              <label>Telepon Tampilan</label>
              <input type="text" name="kb_phone_display" class="form-control" value="{{ $kb['phone_display'] }}" required>
            </div>
          </div>
          <div class="col-md-4">
            <div class="form-group">
              <label>Nomor WhatsApp</label>
              <input type="text" name="kb_whatsapp" class="form-control" value="{{ $kb['whatsapp'] }}" required>
            </div>
          </div>
          <div class="col-md-4">
            <div class="form-group">
              <label>Email Resmi</label>
              <input type="email" name="kb_email" class="form-control" value="{{ $kb['email'] }}" required>
            </div>
          </div>
        </div>
        <div class="form-group">
          <label>Alamat Kantor Resmi</label>
          <input type="text" name="kb_address" class="form-control" value="{{ $kb['address'] }}" required>
        </div>
        <div class="form-group">
          <label>Profil Perusahaan</label>
          <textarea name="kb_company_profile" class="form-control" rows="3" required>{{ $kb['company_profile'] }}</textarea>
        </div>
        <div class="form-group">
          <label>Target Pasar</label>
          <textarea name="kb_target_market" class="form-control" rows="2" required>{{ $kb['target_market'] }}</textarea>
        </div>
        <div class="form-group">
          <label>Keunggulan Terverifikasi</label>
          <textarea name="kb_advantages" class="form-control" rows="3" required>{{ $kb['advantages'] }}</textarea>
        </div>
        <div class="form-group">
          <label>Catatan Harga Layanan yang Disetujui</label>
          <textarea name="kb_pricing_notes" class="form-control" rows="3">{{ $kb['approved_pricing_notes'] }}</textarea>
        </div>
        <div class="form-group">
          <label>Kebijakan Layanan &amp; Garansi</label>
          <textarea name="kb_service_policy" class="form-control" rows="3">{{ $kb['service_policy'] }}</textarea>
        </div>
        <button type="submit" class="btn btn-primary">
          <i class="fa fa-save fa-fw"></i> Simpan Knowledge Base
        </button>
      </form>
    </div>
  </div>
@endif

@if($activeTab === 'logs')
  <div class="panel panel-default" style="border-radius: 12px;">
    <div class="panel-heading" style="font-weight: 700;">
      <i class="fa fa-history fa-fw"></i> Riwayat Eksekusi NGP Agent (25 Terbaru)
    </div>
    <div class="panel-body" style="padding: 0;">
      <div class="table-responsive">
        <table class="table table-striped table-hover" style="margin-bottom: 0; font-size: 13px;">
          <thead>
            <tr>
              <th>Waktu</th>
              <th>Sumber</th>
              <th>Tahap</th>
              <th>Status</th>
              <th>Durasi</th>
              <th>Retry</th>
              <th>Artikel / Error</th>
              <th class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @forelse($logs as $log)
              <tr>
                <td>{{ $log->started_at ? $log->started_at->timezone($config['timezone'])->format('d M Y H:i') : '-' }}</td>
                <td><span class="label label-default">{{ strtoupper($log->trigger_source) }}</span></td>
                <td><code>{{ $log->stage }}</code></td>
                <td>
                  @if($log->status === 'completed')
                    <span class="label label-success">COMPLETED</span>
                  @elseif($log->status === 'needs_review')
                    <span class="label label-warning">NEEDS REVIEW</span>
                  @elseif($log->status === 'failed')
                    <span class="label label-danger">FAILED</span>
                  @else
                    <span class="label label-info">{{ strtoupper($log->status) }}</span>
                  @endif
                </td>
                <td>{{ $log->duration_ms ? number_format($log->duration_ms / 1000, 2).' dtk' : '-' }}</td>
                <td>{{ $log->retry_count }}</td>
                <td>
                  @if($log->article)
                    <a href="{{ route('admin.articles.edit', $log->article->id) }}"><strong>{{ Str::limit($log->article->title, 55) }}</strong></a>
                  @elseif($log->error_message)
                    <span class="text-danger">{{ Str::limit($log->error_message, 90) }}</span>
                  @else
                    {{ Str::limit($log->topic ?? '-', 55) }}
                  @endif
                </td>
                <td class="text-right">
                  @if($log->status === 'failed')
                    <form action="{{ route('admin.ngp_agent.logs.retry', $log->id) }}" method="POST" style="display:inline-block;">
                      @csrf
                      <button type="submit" class="btn btn-xs btn-warning">
                        <i class="fa fa-refresh"></i> Retry
                      </button>
                    </form>
                  @elseif($log->article)
                    <a href="{{ route('admin.articles.edit', $log->article->id) }}" class="btn btn-xs btn-primary">Tinjau</a>
                  @endif
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="8" class="text-center text-muted" style="padding: 25px;">Belum ada riwayat eksekusi NGP Agent.</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
@endif
@endsection
