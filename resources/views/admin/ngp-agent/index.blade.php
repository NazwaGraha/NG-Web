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
  <li class="{{ $activeTab === 'config' ? 'active' : '' }}">
    <a href="{{ route('admin.ngp_agent.index', ['tab' => 'config']) }}">
      <i class="fa fa-sliders fa-fw"></i> Konfigurasi &amp; Strategi Konten
    </a>
  </li>
  <li class="{{ $activeTab === 'kb' ? 'active' : '' }}">
    <a href="{{ route('admin.ngp_agent.index', ['tab' => 'kb']) }}">
      <i class="fa fa-book fa-fw"></i> Knowledge Base Perusahaan
    </a>
  </li>
  <li class="{{ $activeTab === 'logs' ? 'active' : '' }}">
    <a href="{{ route('admin.ngp_agent.index', ['tab' => 'logs']) }}">
      <i class="fa fa-history fa-fw"></i> Execution Logs ({{ $logs->count() }})
    </a>
  </li>
</ul>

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
      <div class="panel panel-default" style="border-radius: 10px; border-left: 4px solid #f47712;">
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
          <div class="text-muted small">JADWAL HARIAN BERIKUTNYA</div>
          <h3 style="margin: 6px 0 4px; font-weight: 800; color: #0369a1; font-size: 19px;">
            {{ $nextRun->format('d M Y, H:i') }}
          </h3>
          <small class="text-muted">Timezone: <strong>{{ $config['timezone'] }}</strong></small>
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
