@extends('admin.layouts.app')

@section('title', 'Manajemen Artikel')
@section('page-title', 'Semua Artikel')

@section('content')
<!-- Filter & Action Header -->
<div class="row" style="margin-bottom: 20px;">
  <div class="col-md-8">
    <form action="{{ route('admin.articles.index') }}" method="GET" class="form-inline">
      <div class="form-group">
        <input type="text" name="q" value="{{ request('q') }}" class="form-control input-sm" placeholder="Cari judul / keyword..." style="width: 220px;">
      </div>
      <div class="form-group">
        <select name="category" class="form-control input-sm">
          <option value="">-- Semua Kategori --</option>
          @foreach($categories as $cat)
            <option value="{{ $cat->name }}" {{ request('category') == $cat->name ? 'selected' : '' }}>
              {{ $cat->name }}
            </option>
          @endforeach
        </select>
      </div>
      <div class="form-group">
        <select name="status" class="form-control input-sm">
          <option value="">-- Semua Status --</option>
          <option value="published" {{ request('status') == 'published' ? 'selected' : '' }}>Terbit (Live)</option>
          <option value="scheduled" {{ request('status') == 'scheduled' ? 'selected' : '' }}>Terjadwal</option>
          <option value="draft" {{ request('status') == 'draft' ? 'selected' : '' }}>Draft</option>
        </select>
      </div>
      <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-filter"></i> Filter</button>
      @if(request()->hasAny(['q', 'category', 'status']))
        <a href="{{ route('admin.articles.index') }}" class="btn btn-sm btn-link text-danger">Reset</a>
      @endif
    </form>
  </div>
  <div class="col-md-4 text-right">
    <form action="{{ route('admin.articles.generate_agent') }}" method="POST" style="display: inline-block; margin-right: 6px;">
      @csrf
      <button type="submit" class="btn btn-default" style="border-color: #F2801B; color: #EA580C; font-weight: 600;" onclick="this.innerHTML='<i class=\'fa fa-spinner fa-spin\'></i> NGP Agent Bekerja...'; this.disabled=true; this.form.submit();">
        <i class="fa fa-magic fa-fw"></i> Buat Artikel via AI (Draft)
      </button>
    </form>
    <a href="{{ route('admin.articles.create') }}" class="btn btn-orange">
      <i class="fa fa-plus-circle fa-fw"></i> Tulis Manual
    </a>
  </div>
</div>

<!-- Table Panel -->
<div class="panel panel-default" style="border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.04);">
  <div class="panel-heading" style="font-weight: 700; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
    <div>
      <i class="fa fa-list fa-fw"></i> Data Artikel Terdaftar ({{ $articles->total() }})
    </div>
    <!-- Bulk Action Controls -->
    <div id="bulkActionBar" style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
      <span id="selectedCountBadge" class="label label-default" style="font-size: 11.5px; padding: 5px 9px; margin-right: 4px;">
        0 dipilih
      </span>
      <button type="button" class="btn btn-xs btn-success bulk-action-btn" data-action="publish" disabled title="Ubah artikel terpilih menjadi Terbit (Live)">
        <i class="fa fa-check-circle fa-fw"></i> Jadikan Terbit
      </button>
      <button type="button" class="btn btn-xs btn-warning bulk-action-btn" data-action="draft" disabled title="Ubah artikel terpilih menjadi Draft">
        <i class="fa fa-file-o fa-fw"></i> Jadikan Draft
      </button>
      <button type="button" class="btn btn-xs btn-danger bulk-action-btn" data-action="delete" disabled title="Hapus semua artikel terpilih">
        <i class="fa fa-trash fa-fw"></i> Hapus Terpilih
      </button>
    </div>
  </div>
  <div class="panel-body" style="padding: 0;">
    <div class="table-responsive">
      <table class="table table-striped table-hover" style="margin-bottom: 0;">
        <thead>
          <tr>
            <th class="text-center" style="width: 40px; vertical-align: middle;">
              <input type="checkbox" id="selectAllArticles" title="Pilih semua artikel di halaman ini" style="cursor: pointer; width: 15px; height: 15px;">
            </th>
            <th style="width: 112px;">Media</th>
            <th>Judul & Focus Keyword</th>
            <th>Kategori</th>
            <th>Target GEO</th>
            <th class="text-center">Status</th>
            <th>Tanggal Terbit</th>
            <th class="text-right" style="width: 140px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          @forelse($articles as $art)
            <tr data-article-row="{{ $art->id }}">
              <td class="text-center" style="vertical-align: middle;">
                <input type="checkbox" class="article-checkbox" value="{{ $art->id }}" aria-label="Pilih artikel {{ $art->title }}" style="cursor: pointer; width: 15px; height: 15px;">
              </td>
              <td>
                <a href="{{ route('articles.show', $art->slug) }}" target="_blank" title="Lihat gambar penuh">
                  <img src="{{ asset($art->image) }}" alt="Thumbnail {{ $art->title }}" style="width: 96px; height: 54px; object-fit: contain; background: #0f172a; border-radius: 6px; border: 1px solid #e2e8f0; display: block;">
                </a>
              </td>
              <td>
                <strong style="font-size: 14px; color: #0f172a;">{{ $art->title }}</strong>
                <div class="text-muted small">
                  Slug: <code>/{{ $art->slug }}</code>
                </div>
                @if($art->focus_keyword)
                  <span class="label label-info" style="font-size: 10px;">🎯 {{ $art->focus_keyword }}</span>
                @endif
              </td>
              <td>
                <span class="label label-default" style="font-size: 11px;">{{ $art->category }}</span>
              </td>
              <td>
                <span class="text-muted small"><i class="fa fa-map-marker text-danger"></i> {{ $art->geo_target ?? 'Bogor & Ciawi' }}</span>
              </td>
              <td class="text-center">
                @if(!$art->is_published)
                  <span class="label label-default" style="padding: 4px 8px;">Draft</span>
                @elseif($art->isScheduled())
                  <span class="label label-info" style="padding: 4px 8px;"><i class="fa fa-clock-o"></i> Terjadwal</span>
                @else
                  <span class="label label-success" style="padding: 4px 8px;"><i class="fa fa-check"></i> Terbit</span>
                @endif
              </td>
              <td>
                <small class="text-muted">
                  @if($art->isScheduled())
                    <span style="color: #0284c7; font-weight: 700;">{{ $art->published_at->format('d M Y, H:i') }}</span>
                  @elseif($art->published_at)
                    {{ $art->published_at->format('d M Y, H:i') }}
                  @else
                    Belum Terbit
                  @endif
                </small>
              </td>
              <td class="text-right">
                <a href="{{ route('articles.show', $art->slug) }}" target="_blank" class="btn btn-xs btn-default" title="Lihat di Web">
                  <i class="fa fa-eye"></i>
                </a>
                <a href="{{ route('admin.articles.edit', $art->id) }}" class="btn btn-xs btn-primary" title="Edit">
                  <i class="fa fa-pencil"></i>
                </a>
                <form action="{{ route('admin.articles.destroy', $art->id) }}" method="POST" style="display: inline-block;" onsubmit="return confirm('Apakah Anda yakin ingin menghapus artikel ini?');">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="btn btn-xs btn-danger" title="Hapus">
                    <i class="fa fa-trash"></i>
                  </button>
                </form>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="8" class="text-center text-muted" style="padding: 30px;">
                Tidak ada artikel ditemukan yang sesuai kriteria pencarian.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  <!-- Standalone Hidden Form for Bulk Action (avoids nested forms) -->
  <form id="bulkActionForm" action="{{ route('admin.articles.bulk_action') }}" method="POST" style="display: none;">
    @csrf
    <input type="hidden" name="action" id="bulkActionInput" value="">
    <div id="bulkActionIdsContainer"></div>
  </form>

  @if($articles->hasPages())
    <div class="panel-footer" style="background: #ffffff; border-top: 1px solid #f1f5f9; padding: 14px 20px;">
      <div class="row" style="display: flex; align-items: center; flex-wrap: wrap;">
        <div class="col-sm-6 text-muted" style="font-size: 13px;">
          Menampilkan <strong>{{ $articles->firstItem() }}</strong> - <strong>{{ $articles->lastItem() }}</strong> dari total <strong>{{ $articles->total() }}</strong> artikel
        </div>
        <div class="col-sm-6 text-right">
          {{ $articles->links() }}
        </div>
      </div>
    </div>
  @endif
</div>
@endsection

@section('scripts')
<script>
  (function () {
    var selectAll = document.getElementById('selectAllArticles');
    var checkboxes = Array.prototype.slice.call(document.querySelectorAll('.article-checkbox'));
    var countBadge = document.getElementById('selectedCountBadge');
    var actionButtons = Array.prototype.slice.call(document.querySelectorAll('.bulk-action-btn'));
    var bulkForm = document.getElementById('bulkActionForm');
    var bulkActionInput = document.getElementById('bulkActionInput');
    var bulkIdsContainer = document.getElementById('bulkActionIdsContainer');

    function getSelectedIds() {
      return checkboxes.filter(function (cb) { return cb.checked; }).map(function (cb) { return cb.value; });
    }

    function syncBulkUi() {
      var selected = getSelectedIds();
      var total = checkboxes.length;
      var count = selected.length;

      if (countBadge) {
        countBadge.textContent = count + ' dipilih';
        countBadge.className = count > 0 ? 'label label-primary' : 'label label-default';
      }

      actionButtons.forEach(function (btn) {
        btn.disabled = count === 0;
      });

      if (selectAll) {
        selectAll.checked = total > 0 && count === total;
        selectAll.indeterminate = count > 0 && count < total;
      }

      checkboxes.forEach(function (cb) {
        var row = cb.closest('tr');
        if (row) {
          row.style.backgroundColor = cb.checked ? '#fff7ed' : '';
        }
      });
    }

    if (selectAll) {
      selectAll.addEventListener('change', function () {
        var checked = selectAll.checked;
        checkboxes.forEach(function (cb) {
          cb.checked = checked;
        });
        syncBulkUi();
      });
    }

    checkboxes.forEach(function (cb) {
      cb.addEventListener('change', syncBulkUi);
    });

    actionButtons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var selected = getSelectedIds();
        if (selected.length === 0) {
          alert('Silakan centang minimal satu artikel terlebih dahulu.');
          return;
        }

        var action = btn.getAttribute('data-action');
        var confirmMsg = '';
        if (action === 'delete') {
          confirmMsg = 'Apakah Anda yakin ingin MENGHAPUS PERMANEN ' + selected.length + ' artikel terpilih? Tindakan ini tidak dapat dibatalkan.';
        } else if (action === 'publish') {
          confirmMsg = 'Ubah status ' + selected.length + ' artikel terpilih menjadi TERBIT (Live)?';
        } else if (action === 'draft') {
          confirmMsg = 'Ubah status ' + selected.length + ' artikel terpilih menjadi DRAFT?';
        }

        if (!confirm(confirmMsg)) {
          return;
        }

        bulkActionInput.value = action;
        bulkIdsContainer.innerHTML = '';
        selected.forEach(function (id) {
          var input = document.createElement('input');
          input.type = 'hidden';
          input.name = 'article_ids[]';
          input.value = id;
          bulkIdsContainer.appendChild(input);
        });

        bulkForm.submit();
      });
    });

    syncBulkUi();
  })();
</script>
@endsection
