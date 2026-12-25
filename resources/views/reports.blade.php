@extends('layouts.app')
@section('title', 'Laporan - GYM Tracker by Coach Neil')

@section('content')
<div class="page-title">Laporan Bulanan 📊</div>
<div class="page-sub">Ringkasan sesi buat atasan, format PDF. Terkirim otomatis ke WA penerima tiap akhir bulan jam 20.00 WIB.</div>

<form method="GET" action="{{ route('laporan.index') }}" class="d-flex gap-2 mb-3">
    <input type="month" name="bulan" value="{{ $period }}" class="form-control" onchange="this.form.submit()">
    <a class="btn btn-soft flex-shrink-0" href="{{ route('laporan.pdf', ['bulan' => $period]) }}"><i class="bi bi-filetype-pdf"></i> Unduh PDF</a>
</form>

<div class="soft-card mb-3">
    <div class="fw-bold mb-2">Ringkasan {{ $data['label'] }}@if(!empty($data['includes_november'])) <span class="small text-secondary fw-normal">(termasuk sesi November 2026)</span>@endif</div>
    <div class="row text-center g-2">
        <div class="col-4"><div class="stat"><b>{{ $data['total_sessions'] }}</b><span>Total sesi</span></div></div>
        <div class="col-4"><div class="stat"><b>{{ $data['total_clients'] }}</b><span>Klien latihan</span></div></div>
        <div class="col-4"><div class="stat"><b>{{ round($data['total_minutes'] / 60) }} jam</b><span>Waktu ngajar</span></div></div>
        <div class="col-4"><div class="stat"><b>{{ $data['new_clients'] }}</b><span>Klien baru</span></div></div>
        <div class="col-4"><div class="stat"><b>{{ number_format($data['total_minutes'], 0, ',', '.') }}</b><span>Total menit</span></div></div>
    </div>
</div>

<div class="soft-card mb-3">
    <div class="fw-bold mb-2">Detail per Klien</div>
    @forelse($data['per_client'] as $c)
        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
            <div>
                <div class="fw-bold">{{ $c['name'] }}@if($c['is_trial']) <span class="badge rounded-pill" style="background:var(--pink)">trial</span>@endif</div>
                <div class="small text-secondary">Terakhir {{ $c['last'] ? \Carbon\Carbon::parse($c['last'])->translatedFormat('d M Y') : '-' }} · sisa paket {{ $c['remaining'] === null ? '-' : $c['remaining'] }}</div>
            </div>
            <div class="text-end">
                <div class="fw-bold">{{ $c['sessions'] }} sesi</div>
                <div class="small text-secondary">{{ $c['minutes'] }} menit</div>
            </div>
        </div>
    @empty
        <div class="text-secondary text-center py-3">Belum ada sesi selesai di bulan ini.</div>
    @endforelse
</div>

<div class="soft-card mb-3">
    <div class="fw-bold mb-1">Penerima Laporan (Data Master)</div>
    <div class="small text-secondary mb-3">Nomor WA atasan yang menerima PDF laporan tiap akhir bulan. Boleh lebih dari satu nomor.</div>
    @forelse($recipients as $r)
        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
            <div>
                <div class="fw-bold">{{ $r->name }} @unless($r->is_active)<span class="badge text-bg-secondary">nonaktif</span>@endunless</div>
                <div class="small text-secondary">{{ $r->phone }}</div>
            </div>
            <div class="d-flex gap-1">
                <form method="POST" action="{{ route('laporan.penerima.toggle', $r) }}">@csrf
                    <button class="btn btn-soft btn-sm" title="{{ $r->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"><i class="bi bi-{{ $r->is_active ? 'pause-circle' : 'play-circle' }}"></i></button>
                </form>
                <form method="POST" action="{{ route('laporan.penerima.destroy', $r) }}" data-confirm="Penerima {{ $r->name }} akan dihapus dari data master." data-confirm-title="Hapus penerima?">@csrf @method('DELETE')
                    <button class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                </form>
            </div>
        </div>
    @empty
        <div class="text-secondary text-center py-2">Belum ada penerima. Tambahkan nomor WA atasan di bawah ini ya.</div>
    @endforelse
    <form method="POST" action="{{ route('laporan.penerima.store') }}" class="mt-3">
        @csrf
        <input type="text" name="name" class="form-control mb-2" placeholder="Nama penerima, contoh: Pak Atasan" required>
        <input type="tel" name="phone" class="form-control mb-2" placeholder="Nomor WA, contoh: 081234567890" required>
        <button class="btn btn-pink w-100"><i class="bi bi-plus-lg"></i> Tambah Penerima</button>
    </form>
    <form method="POST" action="{{ route('laporan.kirim') }}" class="mt-2"
          data-confirm="Laporan {{ $data['label'] }} akan dikirim sekarang ke semua penerima aktif." data-confirm-title="Kirim laporan sekarang?" data-confirm-yes="Ya, kirim" data-confirm-icon="📊" data-confirm-danger="0">
        @csrf
        <input type="hidden" name="bulan" value="{{ $period }}">
        <button class="btn btn-soft w-100"><i class="bi bi-whatsapp"></i> Kirim Laporan Bulan Ini Sekarang</button>
    </form>
</div>

@if($logs->isNotEmpty())
<div class="soft-card mb-3">
    <div class="fw-bold mb-2">Riwayat Kirim</div>
    @foreach($logs as $log)
        <div class="d-flex justify-content-between py-1 small border-bottom">
            <span>{{ $log->period }} · {{ $log->phone }}</span>
            <span class="{{ $log->success ? 'text-success' : 'text-danger' }} fw-bold">{{ $log->success ? 'terkirim' : 'gagal' }}</span>
        </div>
    @endforeach
</div>
@endif
@endsection
