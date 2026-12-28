@extends('layouts.app')
@section('title', 'Klien - GYM Tracker by Coach Neil')

@section('content')
@php
    $nTetap = $clients->filter(fn ($c) => ! $c->isArchived() && ! $c->is_trial)->count();
    $nTrial = $clients->filter(fn ($c) => ! $c->isArchived() && $c->is_trial)->count();
    $nArsip = $clients->filter(fn ($c) => $c->isArchived())->count();
@endphp
<div class="d-flex justify-content-between align-items-start">
    <div>
        <div class="page-title">Klien Kamu 💕</div>
        <div class="page-sub">{{ $nTetap }} klien aktif</div>
    </div>
    <button class="btn btn-pink btn-sm" data-bs-toggle="modal" data-bs-target="#wizardModal" id="openWizard"><i class="bi bi-person-plus-fill"></i> Klien Baru</button>
</div>

@if($clients->isNotEmpty())
    <div class="input-group mb-3">
        <span class="input-group-text" style="background:#fff"><i class="bi bi-search"></i></span>
        <input type="text" id="clientSearch" class="form-control" placeholder="Cari nama" autocomplete="off">
    </div>
    <div id="clientSearchEmpty" class="text-center text-secondary py-4 d-none">Tidak ada klien yang cocok dengan pencarian "<b id="clientSearchTerm"></b>". Coba nama lain ya.</div>
    <div class="chips mb-3" id="clientTabs">
        <span class="chip active" data-tab="tetap">Klien ({{ $nTetap }})</span>
        <span class="chip" data-tab="trial">Trial ({{ $nTrial }})</span>
        <span class="chip" data-tab="arsip">Arsip ({{ $nArsip }})</span>
    </div>
@endif

@forelse($clients as $c)
    <div class="client-card" data-client-card data-group="{{ $c->isArchived() ? 'arsip' : ($c->is_trial ? 'trial' : 'tetap') }}" data-name="{{ mb_strtolower($c->name) }}">
        <button type="button" class="client-head" data-client-toggle aria-expanded="false">
            <span class="avatar">{{ mb_strtoupper(mb_substr($c->name, 0, 1)) }}</span>
            <span class="flex-grow-1" style="min-width:0">
                <span class="fw-bold d-block text-truncate">{{ $c->name }}</span>
                @if($c->isArchived())
                    <span class="tag">ARSIP</span>
                @elseif($c->is_trial)
                    <span class="tag">TRIAL</span>
                @endif
                <span class="small text-secondary d-block"><i class="bi bi-whatsapp"></i> {{ $c->phone }}</span>
            </span>
            <i class="bi bi-chevron-down client-chev"></i>
        </button>
        <div class="client-detail"><div class="client-detail-inner"><div style="padding-top:10px">
            <div class="mb-2">
                <span class="tag">{{ $c->goal }}</span>@foreach($c->body_focus ?? [] as $f)<span class="tag">{{ $f }}</span>@endforeach<span class="tag">{{ $c->pt_frequency_per_week }}x / minggu</span>
                @if($c->age)<span class="tag">Umur {{ $c->age }} th</span>@endif
                @if($c->waist_cm)<span class="tag">Lingkar perut {{ $c->waist_cm }} cm</span>@endif
            </div>
            @if($c->goal_note)<div class="small text-secondary mb-2">🎯 {{ $c->goal_note }}</div>@endif
            @if($c->health_condition)<div class="small text-secondary mb-2">🩺 {{ $c->health_condition }}</div>@endif
            <div class="row g-2 mb-3">
                <div class="col-4"><div class="stat"><b>{{ $c->remaining_sessions }}</b><span>Sisa sesi</span></div></div>
                @php
                    $first = $c->weightLogs->first();
                    $diff = ($first && $c->weight_kg !== null) ? round($c->weight_kg - $first->weight_kg, 1) : 0;
                @endphp
                <div class="col-4"><div class="stat"><b>{{ $c->weight_kg !== null ? rtrim(rtrim(number_format($c->weight_kg, 1), '0'), '.') . ' kg' : 'belum diisi' }}</b>
                    <span>Berat @if($diff != 0)<b class="d-inline" style="font-size:.68rem;color:{{ $diff < 0 ? '#16a34a' : '#db2777' }}">({{ $diff > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format($diff, 1), '0'), '.') }})</b>@endif</span></div></div>
                <div class="col-4"><div class="stat"><b style="font-size:.9rem">{{ $c->daily_protein_min && $c->daily_protein_max ? $c->daily_protein_min . '–' . $c->daily_protein_max . ' g' : '-' }}</b><span>Protein/hari</span></div></div>
            </div>
            @if($pace = $c->packagePace())
            <div class="soft-card small mb-3">
                📦 Paket {{ $pace['total'] }} sesi / {{ $pace['months'] }} bulan, target selesai <b>{{ $pace['target_label'] }}</b>.
                @if($pace['overdue'])
                    <span class="text-warning fw-bold">Sudah lewat target, sesi tetap bisa dipakai (tidak hangus).</span>
                @else
                    Waktu tersisa <b>{{ $pace['months_left'] }} bulan</b>, rekomendasi minimal <b>{{ $pace['recommended'] }} sesi/bulan</b> biar habis tepat waktu.
                    Bulan ini sudah {{ $pace['done_this_month'] }} sesi.
                    @if($pace['behind'])<span class="text-warning fw-bold">Agak tertinggal dari ritme, yuk kejar jadwalnya.</span>@endif
                @endif
            </div>
            @endif
            @if($c->notes)<div class="small text-secondary mb-2">📝 {{ $c->notes }}</div>@endif
            <div class="client-actions">
                <button class="btn btn-soft btn-sm" data-bs-toggle="modal" data-bs-target="#programModal" data-client="{{ json_encode(['id' => $c->id, 'name' => $c->name, 'programs' => $c->activePrograms]) }}"><i class="bi bi-list-check"></i> Lihat Program</button>
                <button class="btn btn-soft btn-sm" data-bs-toggle="modal" data-bs-target="#historyModal" data-id="{{ $c->id }}" data-name="{{ $c->name }}"><i class="bi bi-clock-history"></i> History</button>
                <button class="btn btn-soft btn-sm" data-bs-toggle="modal" data-bs-target="#weightModal" data-id="{{ $c->id }}" data-name="{{ $c->name }}" data-weight="{{ $c->weight_kg + 0 }}" data-logs="{{ json_encode($c->weightLogs->map(fn ($l) => ['d' => $l->recorded_at->format('d M Y'), 'w' => $l->weight_kg + 0])->values()) }}"><i class="bi bi-speedometer2"></i> BB</button>
                <button class="btn btn-soft btn-sm" data-bs-toggle="modal" data-bs-target="#measureModal" data-id="{{ $c->id }}" data-name="{{ $c->name }}"><i class="bi bi-rulers"></i> Ukur</button>
                <button class="btn btn-soft btn-sm" data-bs-toggle="modal" data-bs-target="#sessionModal" data-id="{{ $c->id }}" data-name="{{ $c->name }}"><i class="bi bi-plus-circle"></i> Paket</button>
                <button type="button" class="btn btn-soft btn-sm copy-profile" data-url="{{ $c->profileUrl() }}" data-name="{{ $c->name }}"><i class="bi bi-link-45deg"></i> Link Profil</button>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <button type="button" class="btn btn-soft btn-sm flex-fill" title="Edit data klien" data-bs-toggle="modal" data-bs-target="#editModal"
                    data-client="{{ json_encode(['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'gender' => $c->gender, 'age' => $c->age, 'weight_kg' => $c->weight_kg !== null ? (float) $c->weight_kg : null, 'height_cm' => $c->height_cm, 'waist_cm' => $c->waist_cm, 'goal' => $c->goal, 'goal_note' => $c->goal_note, 'health_condition' => $c->health_condition, 'body_focus' => $c->body_focus ?? [], 'pt_frequency_per_week' => (int) $c->pt_frequency_per_week, 'activity_level' => $c->activity_level ?? 'Cukup Aktif', 'remaining_sessions' => (int) $c->remaining_sessions, 'package_months' => $c->package_months, 'is_trial' => (bool) $c->is_trial, 'notes' => $c->notes]) }}"><i class="bi bi-pencil-fill"></i> Edit Data</button>
                <form method="POST" action="{{ route('klien.destroy', $c) }}" data-confirm="Data {{ $c->name }} beserta seluruh jadwal dan programnya akan dihapus permanen." data-confirm-title="Hapus klien ini?">@csrf @method('DELETE')
                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Hapus</button>
                </form>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-2">
                @if($c->isArchived())
                    <form method="POST" action="{{ route('klien.unarchive', $c) }}" class="flex-fill d-flex">@csrf
                        <button class="btn btn-soft btn-sm flex-fill"><i class="bi bi-box-arrow-up"></i> Keluarkan dari Arsip</button>
                    </form>
                    @if($c->is_trial)
                        <form method="POST" action="{{ route('klien.permanent', $c) }}" class="flex-fill d-flex">@csrf
                            <button class="btn btn-pink btn-sm flex-fill"><i class="bi bi-person-check"></i> Jadikan Klien Tetap</button>
                        </form>
                    @endif
                @else
                    @if($c->is_trial)
                        <form method="POST" action="{{ route('klien.permanent', $c) }}" class="flex-fill d-flex">@csrf
                            <button class="btn btn-pink btn-sm flex-fill"><i class="bi bi-person-check"></i> Jadikan Klien Tetap</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('klien.archive', $c) }}" class="flex-fill d-flex" data-confirm="{{ $c->name }} akan dipindahkan ke Arsip. Jadwal baru tidak bisa dibuat sampai dikeluarkan lagi." data-confirm-title="Arsipkan klien ini?" data-confirm-yes="Ya, arsipkan" data-confirm-icon="📦" data-confirm-danger="0">@csrf
                        <button class="btn btn-soft btn-sm flex-fill"><i class="bi bi-archive"></i> Arsipkan</button>
                    </form>
                @endif
            </div>
        </div></div></div>
    </div>
@empty
    <div class="text-center text-secondary py-5">Belum ada klien. Ketuk <b>Klien Baru</b> untuk mulai ya ✨</div>
@endforelse
@if($clients->isNotEmpty())
    <div id="emptyTetap" class="text-center text-secondary py-4 d-none">Belum ada klien tetap di sini.</div>
    <div id="emptyTrial" class="text-center text-secondary py-4 d-none">Belum ada klien trial. Tambah lewat tombol <b>Klien Baru</b>, lalu aktifkan opsi klien trial ya.</div>
    <div id="emptyArsip" class="text-center text-secondary py-4 d-none">Arsip masih kosong. Klien trial yang sesinya habis akan otomatis masuk ke sini.</div>
@endif

{{-- Wizard klien baru --}}
<div class="modal fade" id="wizardModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down" style="max-width:540px">
        <form class="modal-content" method="POST" action="{{ route('klien.store') }}" id="wizardForm">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Klien Baru ✨</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="wizard-steps"><i class="on"></i><i></i><i></i></div>

                <div class="wstep" data-step="1">
                    <div class="mb-3"><label class="form-label">Nama klien</label>
                        <input name="name" class="form-control" placeholder="Nama lengkap" required></div>
                    <div class="mb-3"><label class="form-label">Nomor WhatsApp</label>
                        <input name="phone" class="form-control" inputmode="tel" placeholder="0812xxxxxxxx" required></div>
                    <div class="mb-3"><label class="form-label">Gender</label>
                        <div class="chips" data-chip-group="gender">
                            <span class="chip active" data-value="Wanita">👩 Wanita</span>
                            <span class="chip" data-value="Pria">👨 Pria</span>
                            <input type="hidden" name="gender" value="Wanita">
                        </div></div>
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label">Berat (kg) <small class="text-secondary fw-normal">opsional, isi pas ketemu</small></label>
                            <input name="weight_kg" type="number" step="0.1" min="20" class="form-control" inputmode="decimal" placeholder="Boleh dikosongkan"></div>
                        <div class="col-6"><label class="form-label">Tinggi (cm) <small class="text-secondary fw-normal">opsional</small></label>
                            <input name="height_cm" type="number" class="form-control" inputmode="numeric"></div>
                    </div>
                    <div class="row g-2 mt-3">
                        <div class="col-6"><label class="form-label">Umur (tahun) <small class="text-secondary fw-normal">opsional</small></label>
                            <input name="age" type="number" min="5" max="100" class="form-control" inputmode="numeric" placeholder="Contoh: 25"></div>
                        <div class="col-6"><label class="form-label">Lingkar perut (cm) <small class="text-secondary fw-normal">opsional</small></label>
                            <input name="waist_cm" type="number" min="40" max="250" class="form-control" inputmode="numeric" placeholder="Boleh dikosongkan"></div>
                    </div>
                    <div class="form-text mt-2">Lingkar perut cuma diisi bila klien nyaman diukur ya 💗</div>
                </div>

                <div class="wstep d-none" data-step="2">
                    <div class="mb-3"><label class="form-label">Tujuan utama</label>
                        <div class="chips" data-chip-group="goal">
                            @foreach($goals as $i => $g)<span class="chip {{ $i === 0 ? 'active' : '' }}" data-value="{{ $g }}">{{ $g }}</span>@endforeach
                            <input type="hidden" name="goal" value="{{ $goals[0] }}">
                        </div></div>
                    <div class="mb-3"><label class="form-label">Alasan / tujuan khusus <small class="text-secondary fw-normal">opsional, bebas ditulis</small></label>
                        <input name="goal_note" class="form-control" maxlength="200" placeholder="Contoh: mau kuat lari jauh, persiapan marathon bulan Oktober"></div>
                    <div class="mb-3"><label class="form-label">Kondisi kesehatan khusus <small class="text-secondary fw-normal">opsional, mis. asma, hipertensi</small></label>
                        <input name="health_condition" class="form-control" maxlength="200" placeholder="Contoh: asma ringan"></div>
                    <div class="mb-3"><label class="form-label">Fokus bagian tubuh <small class="text-secondary fw-normal">bisa pilih lebih dari satu</small></label>
                        <div class="chips" id="focusChips">
                            @foreach($focuses as $f)<span class="chip {{ $f === 'Seluruh Tubuh' ? 'active' : '' }}" data-value="{{ $f }}">{{ $f }}</span>@endforeach
                        </div>
                        <div id="focusInputs"><input type="hidden" name="body_focus[]" value="Seluruh Tubuh"></div>
                        <div class="text-danger small mt-1 d-none" id="focusErr">Pilih minimal satu fokus ya.</div>
                    </div>
                    <div class="mb-3"><label class="form-label">Sesi PT per minggu</label>
                        <div class="chips" data-chip-group="pt_frequency_per_week">
                            <span class="chip" data-value="1">1x</span>
                            <span class="chip active" data-value="2">2x</span>
                            <span class="chip" data-value="3">3x</span>
                            <span class="chip" data-value="4">4x</span>
                            <span class="chip" data-value="5">5x</span>
                            <input type="hidden" name="pt_frequency_per_week" value="2">
                        </div></div>
                    <div class="mb-3"><label class="form-label">Tingkat keaktifan di luar sesi PT</label>
                        <div class="chips" data-chip-group="activity_level">
                            @foreach($activities as $a)<span class="chip {{ $a === 'Cukup Aktif' ? 'active' : '' }}" data-value="{{ $a }}">{{ $a }}</span>@endforeach
                            <input type="hidden" name="activity_level" value="Cukup Aktif">
                        </div>
                        <div class="form-text">Dipakai bersama frekuensi sesi untuk menentukan target protein.</div></div>
                    <div class="row g-2 mb-3">
                        <div class="col-6"><label class="form-label">Paket sesi (jumlah)</label>
                            <input name="remaining_sessions" type="number" min="0" value="3" class="form-control" inputmode="numeric" required></div>
                        <div class="col-6"><label class="form-label">Durasi paket (bulan) <small class="text-secondary fw-normal">opsional</small></label>
                            <input name="package_months" type="number" min="1" max="24" class="form-control" inputmode="numeric" placeholder="Contoh: 4"></div>
                    </div>
                    <div class="form-text mb-3">Contoh 26 sesi 4 bulan: aplikasi kasih rekomendasi minimal sesi per bulan biar habis tepat waktu. Sesi tidak hangus kalau lewat target.</div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="is_trial" value="1" id="wTrial">
                        <label class="form-check-label" for="wTrial"><b>Klien trial</b> <small class="text-secondary">(muncul di tab Trial; sesi habis, otomatis masuk Arsip)</small></label>
                    </div>
                    <div class="mb-1"><label class="form-label">Catatan <small class="text-secondary fw-normal">opsional</small></label>
                        <textarea name="notes" rows="2" class="form-control" placeholder="Cedera, preferensi, dll."></textarea></div>
                </div>

                <div class="wstep d-none" data-step="3">
                    <div class="protein-box mb-3">
                        <div class="small fw-bold text-secondary mb-1">Target protein harian</div>
                        <div><span class="big" id="proteinValue">0g – 0g</span> <span class="fw-bold">/ hari</span></div>
                        <div class="small text-secondary mt-1" id="proteinRate"></div>
                        <hr class="my-2" style="border-color:var(--border)">
                        <div class="small fw-bold mb-1">Panduan porsi makanan</div>
                        <div class="small" id="proteinFood"></div>
                    </div>
                    <div class="soft-card small">
                        <i class="bi bi-stars text-danger"></i> AI akan membuat program latihan <b id="sumFreq">2</b> sesi (1 siklus) memakai <b>{{ $equipmentCount }} alat</b> yang tersedia di gym.
                        <div class="text-secondary mt-1">Prosesnya bisa memakan waktu beberapa detik.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-soft" id="wBack">Kembali</button>
                <button type="button" class="btn btn-pink" id="wNext">Lanjut</button>
                <button type="submit" class="btn btn-pink d-none" id="wSubmit"><span class="label">Buatkan Gerakan & Simpan Klien</span></button>
            </div>
        </form>
    </div>
</div>

{{-- Edit data klien --}}
<div class="modal fade" id="editModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down" style="max-width:540px">
        <form class="modal-content" method="POST" id="editForm">
            @csrf @method('PATCH')
            <input type="hidden" name="_form" value="edit">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="editTitle">Edit Klien ✏️</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Nama klien</label>
                    <input name="name" class="form-control" required></div>
                <div class="mb-3"><label class="form-label">Nomor WhatsApp</label>
                    <input name="phone" class="form-control" inputmode="tel" required></div>
                <div class="mb-3"><label class="form-label">Gender</label>
                    <div class="chips" data-chip-group="gender">
                        <span class="chip" data-value="Wanita">👩 Wanita</span>
                        <span class="chip" data-value="Pria">👨 Pria</span>
                        <input type="hidden" name="gender" value="Wanita">
                    </div></div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label">Berat (kg) <small class="text-secondary fw-normal">opsional, isi pas ketemu</small></label>
                        <input name="weight_kg" type="number" step="0.1" min="20" class="form-control" inputmode="decimal" placeholder="Boleh dikosongkan"></div>
                    <div class="col-6"><label class="form-label">Tinggi (cm) <small class="text-secondary fw-normal">opsional</small></label>
                        <input name="height_cm" type="number" class="form-control" inputmode="numeric"></div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label">Umur (tahun) <small class="text-secondary fw-normal">opsional</small></label>
                        <input name="age" type="number" min="5" max="100" class="form-control" inputmode="numeric" placeholder="Contoh: 25"></div>
                    <div class="col-6"><label class="form-label">Lingkar perut (cm) <small class="text-secondary fw-normal">opsional</small></label>
                        <input name="waist_cm" type="number" min="40" max="250" class="form-control" inputmode="numeric" placeholder="Boleh dikosongkan"></div>
                </div>
                <div class="mb-3"><label class="form-label">Tujuan utama</label>
                    <div class="chips" data-chip-group="goal">
                        @foreach($goals as $g)<span class="chip" data-value="{{ $g }}">{{ $g }}</span>@endforeach
                        <input type="hidden" name="goal" value="{{ $goals[0] }}">
                    </div></div>
                <div class="mb-3"><label class="form-label">Alasan / tujuan khusus <small class="text-secondary fw-normal">opsional, bebas ditulis</small></label>
                    <input name="goal_note" class="form-control" maxlength="200" placeholder="Contoh: mau kuat lari jauh, persiapan marathon bulan Oktober"></div>
                    <div class="mb-3"><label class="form-label">Kondisi kesehatan khusus <small class="text-secondary fw-normal">opsional, mis. asma, hipertensi</small></label>
                        <input name="health_condition" class="form-control" maxlength="200" placeholder="Contoh: asma ringan"></div>
                <div class="mb-3"><label class="form-label">Fokus bagian tubuh <small class="text-secondary fw-normal">bisa pilih lebih dari satu</small></label>
                    <div class="chips" id="editFocusChips">
                        @foreach($focuses as $f)<span class="chip" data-value="{{ $f }}">{{ $f }}</span>@endforeach
                    </div>
                    <div id="editFocusInputs"></div>
                    <div class="text-danger small mt-1 d-none" id="editFocusErr">Pilih minimal satu fokus ya.</div>
                </div>
                <div class="mb-3"><label class="form-label">Sesi PT per minggu</label>
                    <div class="chips" data-chip-group="pt_frequency_per_week">
                        <span class="chip" data-value="1">1x</span>
                        <span class="chip" data-value="2">2x</span>
                        <span class="chip" data-value="3">3x</span>
                        <span class="chip" data-value="4">4x</span>
                        <span class="chip" data-value="5">5x</span>
                        <input type="hidden" name="pt_frequency_per_week" value="2">
                    </div></div>
                <div class="mb-3"><label class="form-label">Tingkat keaktifan di luar sesi PT</label>
                    <div class="chips" data-chip-group="activity_level">
                        @foreach($activities as $a)<span class="chip" data-value="{{ $a }}">{{ $a }}</span>@endforeach
                        <input type="hidden" name="activity_level" value="Cukup Aktif">
                    </div></div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label">Sisa paket sesi</label>
                        <input name="remaining_sessions" type="number" min="0" class="form-control" inputmode="numeric" required></div>
                    <div class="col-6"><label class="form-label">Durasi paket (bulan) <small class="text-secondary fw-normal">opsional</small></label>
                        <input name="package_months" type="number" min="1" max="24" class="form-control" inputmode="numeric" placeholder="Contoh: 4"></div>
                </div>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" name="is_trial" value="1" id="eTrial">
                    <label class="form-check-label" for="eTrial"><b>Klien trial</b> <small class="text-secondary">(sesi habis, otomatis masuk Arsip)</small></label>
                </div>
                <div class="mb-3"><label class="form-label">Catatan <small class="text-secondary fw-normal">opsional</small></label>
                    <textarea name="notes" rows="2" class="form-control" placeholder="Cedera, preferensi, dll."></textarea></div>

                <div class="protein-box mb-3">
                    <div class="small fw-bold text-secondary mb-1">Target protein harian</div>
                    <div><span class="big" id="editProteinValue">-</span> <span class="fw-bold">/ hari</span></div>
                    <div class="small text-secondary mt-1" id="editProteinRate"></div>
                    <hr class="my-2" style="border-color:var(--border)">
                    <div class="small fw-bold mb-1">Panduan porsi makanan</div>
                    <div class="small" id="editProteinFood"></div>
                </div>

                <div class="info-warn">
                    ⚠️ <b>Info:</b> Jika kamu mengedit dan memperbarui data (seperti fokus bagian tubuh, tujuan, atau frekuensi latihan), program gerakan AI klien akan dibuat ulang menyesuaikan pengaturan terbaru.
                    <div class="mt-1 small">Program lama dinonaktifkan, riwayat sesi yang sudah selesai tetap aman. Pilih <b>Simpan Data Saja</b> jika hanya memperbaiki hal kecil seperti nama atau nomor HP.</div>
                </div>
            </div>
            <div class="modal-footer flex-column align-items-stretch gap-2">
                <button type="submit" name="regenerate" value="1" class="btn btn-pink py-2" id="editSaveRegen">Simpan Perubahan &amp; Generate Gerakan Baru ✨</button>
                <button type="submit" name="regenerate" value="0" class="btn btn-soft py-2" id="editSaveOnly">Simpan Data Saja</button>
                <button type="button" class="btn btn-link text-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
            </div>
        </form>
    </div>
</div>

{{-- Program klien --}}
<div class="modal fade" id="programModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width:540px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="programTitle">Program</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="programBody"></div>
        </div>
    </div>
</div>

{{-- Ganti satu gerakan dengan gerakan lain satu area otot --}}
<div class="modal fade" id="swapExerciseModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width:540px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="swapExerciseTitle">Ganti Gerakan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="swapExerciseBody"></div>
        </div>
    </div>
</div>

{{-- Tambah gerakan ke program: pilih area otot, pilih dari pustaka atau buat dengan AI --}}
<div class="modal fade" id="addExerciseModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width:540px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold">Tambah Gerakan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="small text-secondary mb-1">Bagian tubuh yang mau dilatih:</div>
                <div id="addAreaChips" class="mb-2"></div>
                <div id="addExerciseBody"></div>
            </div>
        </div>
    </div>
</div>

{{-- Lihat foto alat (dari modal program) --}}
<div class="modal fade" id="equipmentImageModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:540px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="equipmentImageTitle">Foto Alat</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body text-center"><img id="equipmentImageImg" class="img-fluid rounded-4" alt="Foto alat gym"></div>
        </div>
    </div>
</div>

{{-- Lihat contoh gerakan (dari modal program) --}}
<div class="modal fade" id="exerciseMediaModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:540px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="exerciseMediaTitle">Contoh Gerakan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body text-center">
                <video id="exerciseMediaVideo" class="img-fluid rounded-4 d-none" autoplay muted loop playsinline controls></video>
                <img id="exerciseMediaImg" class="img-fluid rounded-4 d-none" alt="Contoh gerakan">
                <div id="exerciseMediaCredit" class="small text-secondary mt-2 d-none"></div>
            </div>
        </div>
    </div>
</div>

{{-- History sesi & progres klien --}}
<div class="modal fade" id="historyModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down" style="max-width:540px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="historyTitle">History</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="historyBody"></div>
        </div>
    </div>
</div>

{{-- Update berat badan --}}
<div class="modal fade" id="weightModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width:420px">
        <form class="modal-content" method="POST" id="weightForm">@csrf @method('PATCH')
            <div class="modal-header"><h5 class="modal-title fw-bold" id="weightTitle">Berat badan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label">Berat badan terbaru (kg)</label>
                <input type="number" name="weight_kg" step="0.1" min="20" class="form-control mb-1" inputmode="decimal" id="weightInput" required>
                <div class="form-text mb-3">Target protein harian otomatis dihitung ulang.</div>
                <div class="fw-bold small mb-2" style="color:var(--muted)">Riwayat</div>
                <div id="weightHistory"></div>
            </div>
            <div class="modal-footer"><button class="btn btn-pink w-100">Simpan Berat Badan</button></div>
        </form>
    </div>
</div>

{{-- Tambah paket --}}
<div class="modal fade" id="sessionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px">
        <form class="modal-content" method="POST" id="sessionForm">@csrf
            <div class="modal-header"><h5 class="modal-title fw-bold" id="sessionTitle">Tambah paket</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body"><label class="form-label">Jumlah sesi ditambahkan</label>
                <input type="number" name="sessions" min="1" value="1" class="form-control mb-3" required>
                <label class="form-label">Durasi paket baru (bulan) <small class="text-secondary fw-normal">opsional</small></label>
                <input type="number" name="package_months" min="1" max="24" class="form-control" inputmode="numeric" placeholder="Contoh: 4">
                <div class="form-text">Diisi kalau paket baru ada target bulannya, ritme dihitung mulai hari ini.</div></div>
            <div class="modal-footer"><button class="btn btn-pink w-100">Tambah</button></div>
        </form>
    </div>
</div>

{{-- Pengukuran komposisi tubuh: riwayat + perbandingan awal vs terakhir --}}
<div class="modal fade" id="measureModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down" style="max-width:540px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="measureTitle">Pengukuran</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div id="measureSummary"></div>
                <div id="measureList"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-pink w-100" id="measureAddBtn"><i class="bi bi-plus-circle"></i> Tambah Pengukuran</button>
            </div>
        </div>
    </div>
</div>

{{-- Form tambah/edit pengukuran (di atas modal Pengukuran, jadi urutan DOM setelahnya) --}}
<div class="modal fade" id="measureFormModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down" style="max-width:540px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="measureFormTitle">Tambah Pengukuran</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label fw-bold small" for="mf_measured_at">Tanggal pengukuran</label>
                    <input type="date" class="form-control" id="mf_measured_at"></div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label fw-bold small" for="mf_weight_kg">Berat badan (kg)</label>
                        <input type="number" class="form-control" id="mf_weight_kg" step="0.1" min="20" max="300" inputmode="decimal" placeholder="mis. 92.3"></div>
                    <div class="col-6"><label class="form-label fw-bold small" for="mf_waist_cm">Lingkar perut (cm)</label>
                        <input type="number" class="form-control" id="mf_waist_cm" step="0.1" min="20" max="300" inputmode="decimal" placeholder="mis. 98"></div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label fw-bold small" for="mf_fat_percent">Lemak tubuh (%)</label>
                        <input type="number" class="form-control" id="mf_fat_percent" step="any" min="0" max="100" inputmode="decimal" placeholder="mis. 41.2"></div>
                    <div class="col-6"><label class="form-label fw-bold small" for="mf_visceral_fat">Visceral fat</label>
                        <input type="number" class="form-control" id="mf_visceral_fat" step="any" min="0" max="100" inputmode="decimal" placeholder="mis. 17.5"></div>
                </div>
                <div class="fw-bold small mb-1">Lemak di bawah kulit (%)</div>
                <div class="row g-2 mb-3">
                    <div class="col-3"><label class="form-label small" for="mf_subq_whole">Seluruh</label><input type="number" class="form-control" id="mf_subq_whole" step="any" min="0" max="100" inputmode="decimal"></div>
                    <div class="col-3"><label class="form-label small" for="mf_subq_trunk">Trunk</label><input type="number" class="form-control" id="mf_subq_trunk" step="any" min="0" max="100" inputmode="decimal"></div>
                    <div class="col-3"><label class="form-label small" for="mf_subq_arms">Lengan</label><input type="number" class="form-control" id="mf_subq_arms" step="any" min="0" max="100" inputmode="decimal"></div>
                    <div class="col-3"><label class="form-label small" for="mf_subq_legs">Kaki</label><input type="number" class="form-control" id="mf_subq_legs" step="any" min="0" max="100" inputmode="decimal"></div>
                </div>
                <div class="fw-bold small mb-1">Otot rangka (%)</div>
                <div class="row g-2 mb-3">
                    <div class="col-3"><label class="form-label small" for="mf_muscle_whole">Seluruh</label><input type="number" class="form-control" id="mf_muscle_whole" step="any" min="0" max="100" inputmode="decimal"></div>
                    <div class="col-3"><label class="form-label small" for="mf_muscle_trunk">Trunk</label><input type="number" class="form-control" id="mf_muscle_trunk" step="any" min="0" max="100" inputmode="decimal"></div>
                    <div class="col-3"><label class="form-label small" for="mf_muscle_arms">Lengan</label><input type="number" class="form-control" id="mf_muscle_arms" step="any" min="0" max="100" inputmode="decimal"></div>
                    <div class="col-3"><label class="form-label small" for="mf_muscle_legs">Kaki</label><input type="number" class="form-control" id="mf_muscle_legs" step="any" min="0" max="100" inputmode="decimal"></div>
                </div>
                <div class="fw-bold small mb-1">Health assessment <small class="text-secondary fw-normal">opsional</small></div>
                <div class="row g-2 mb-3">
                    <div class="col-3"><label class="form-label small" for="mf_hip_cm">Pinggul (cm)</label><input type="number" class="form-control" id="mf_hip_cm" step="0.1" min="20" max="300" inputmode="decimal" placeholder="mis. 102"></div>
                    <div class="col-3"><label class="form-label small" for="mf_bp_systolic">Tensi atas</label><input type="number" class="form-control" id="mf_bp_systolic" min="60" max="260" inputmode="numeric" placeholder="120"></div>
                    <div class="col-3"><label class="form-label small" for="mf_bp_diastolic">Tensi bawah</label><input type="number" class="form-control" id="mf_bp_diastolic" min="30" max="180" inputmode="numeric" placeholder="80"></div>
                    <div class="col-3"><label class="form-label small" for="mf_resting_hr">RHR (BPM)</label><input type="number" class="form-control" id="mf_resting_hr" min="30" max="160" inputmode="numeric" placeholder="mis. 68"></div>
                </div>
                <div><label class="form-label fw-bold small" for="mf_note">Catatan / target</label>
                    <textarea class="form-control" id="mf_note" rows="2" maxlength="1000" placeholder="mis. Target: membentuk dan mengencangkan otot kaki"></textarea></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-pink w-100" id="measureFormSave">Simpan Pengukuran</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
(function () {
    // Peta nama alat => URL foto alat (hanya alat yang punya foto).
    const EQUIPMENT_IMAGES = @json($equipmentImages ?? []);
    // Peta kunci nama gerakan => {url, kind} contoh gerakan (hanya gerakan yang punya media).
    const EXERCISE_MEDIA = @json($exerciseMedia ?? []);
    const MUSCLE_MAP = @json($muscleMap ?? []);
    const muscleLine = name => MUSCLE_MAP[mvKey(name)] ? `<div class="small" style="color:var(--pink-dark)">🎯 Melatih: ${escP(MUSCLE_MAP[mvKey(name)])}</div>` : '';
    const BENCH_MAP = @json($benchMap ?? []);
    const benchLine = name => BENCH_MAP[mvKey(name)] ? `<div class="small mb-2 text-secondary">🪑 Bench: ${escP(BENCH_MAP[mvKey(name)])}</div>` : '';
    // Kunci pencocokan nama gerakan; wajib identik dengan ExerciseMedia::keyFor() di server.
    const mvKey = s => String(s ?? '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim().replace(/\s+/g, ' ');

    // --- Kartu klien ringkas: ketuk kepala kartu (nama + WA) untuk membuka detail lengkap ke bawah ---
    document.querySelectorAll('[data-client-toggle]').forEach(head => {
        head.addEventListener('click', () => {
            const card = head.closest('[data-client-card]');
            const open = card.classList.toggle('open');
            head.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    // --- Tab Klien / Trial / Arsip + cari nama: satu penyaring gabungan ---
    const clientSearch = document.getElementById('clientSearch');
    let activeTab = 'tetap';
    function applyClientFilter() {
        const q = clientSearch ? clientSearch.value.trim().toLowerCase() : '';
        let visible = 0;
        document.querySelectorAll('[data-client-card]').forEach(card => {
            const show = card.dataset.group === activeTab && (!q || (card.dataset.name || '').includes(q));
            card.style.display = show ? '' : 'none';
            if (show) visible++;
        });
        const searchEmpty = document.getElementById('clientSearchEmpty');
        if (searchEmpty) {
            document.getElementById('clientSearchTerm').textContent = q;
            searchEmpty.classList.toggle('d-none', !(q !== '' && visible === 0));
        }
        [['Tetap', 'tetap'], ['Trial', 'trial'], ['Arsip', 'arsip']].forEach(([suffix, group]) => {
            const el = document.getElementById('empty' + suffix);
            if (el) el.classList.toggle('d-none', !(activeTab === group && visible === 0 && q === ''));
        });
    }
    if (clientSearch) clientSearch.addEventListener('input', applyClientFilter);
    document.querySelectorAll('#clientTabs .chip').forEach(chip => chip.addEventListener('click', () => {
        document.querySelectorAll('#clientTabs .chip').forEach(c => c.classList.remove('active'));
        chip.classList.add('active');
        activeTab = chip.dataset.tab;
        applyClientFilter();
    }));
    applyClientFilter();

    // --- Saklar trial di wizard: sekali centang, paket sesi langsung diisi 1 ---
    const wTrial = document.getElementById('wTrial');
    if (wTrial) wTrial.addEventListener('change', () => {
        if (wTrial.checked) document.querySelector('#wizardForm [name="remaining_sessions"]').value = 1;
    });

    // --- Choice chips ---
    document.querySelectorAll('[data-chip-group]').forEach(g => g.addEventListener('click', e => {
        const c = e.target.closest('.chip'); if (!c) return;
        g.querySelectorAll('.chip').forEach(x => x.classList.remove('active'));
        c.classList.add('active');
        g.querySelector('input[type=hidden]').value = c.dataset.value;
        recalc(g.closest('form'));
    }));

    // --- Fokus tubuh (multi-select). "Seluruh Tubuh" menggantikan pilihan spesifik, dan sebaliknya ---
    // Dipakai untuk form klien baru dan form edit (id elemen berbeda).
    function bindFocus(boxId, inputsId, errId) {
        const box = document.getElementById(boxId);
        const sync = () => {
            document.getElementById(inputsId).innerHTML = [...box.querySelectorAll('.chip.active')]
                .map(c => { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'body_focus[]'; i.value = c.dataset.value; return i.outerHTML; }).join('');
            document.getElementById(errId).classList.add('d-none');
            recalc(box.closest('form'));
        };
        box.addEventListener('click', e => {
            const c = e.target.closest('.chip'); if (!c) return;
            if (c.dataset.value === 'Seluruh Tubuh') {
                box.querySelectorAll('.chip').forEach(x => x.classList.toggle('active', x === c));
            } else {
                c.classList.toggle('active');
                box.querySelector('[data-value="Seluruh Tubuh"]').classList.remove('active');
            }
            sync();
        });
        return { box, sync };
    }
    const focusBox = bindFocus('focusChips', 'focusInputs', 'focusErr').box;
    const editFocus = bindFocus('editFocusChips', 'editFocusInputs', 'editFocusErr');

    // --- Kalkulator protein (sama dengan backend) ---
    const form = document.getElementById('wizardForm');
    // Matriks & penyesuaian keaktifan dikirim dari PHP (sumber tunggal, sama persis dengan backend)
    const MATRIX = @json(\App\Models\Client::PROTEIN_MATRIX);
    const ACTIVITY_SHIFT = @json(\App\Models\Client::ACTIVITIES);
    const food = g => {
        const ayam = Math.round(g * 0.45 / 31 * 100 / 10) * 10;
        const telur = Math.max(1, Math.round(g * 0.2 / 6));
        const tempe = Math.round(g * 0.15 / 19 * 100 / 10) * 10;
        return `±<b>${ayam} g dada ayam</b> + <b>${telur} butir telur</b> + <b>${tempe} g tempe</b>`;
    };
    // Hitung & tampilkan rentang protein untuk satu form (klien baru atau edit)
    function renderProtein(formEl, ids) {
        const f = formEl.elements;
        const weight = parseFloat(f.weight_kg.value) || 0;
        const freq = Math.max(1, Math.min(3, parseInt(f.pt_frequency_per_week.value) || 1));
        const tier = Math.max(1, Math.min(3, freq + (ACTIVITY_SHIFT[f.activity_level.value] || 0)));
        const [kMin, kMax] = (MATRIX[f.goal.value]?.[f.gender.value] || MATRIX['Bugar & Sehat']['Wanita'])[tier - 1];
        // Aritmetika bilangan bulat (x10) supaya hasilnya identik dengan perhitungan di server
        const w10 = Math.round(weight * 10);
        const calc = k => Math.floor((w10 * Math.round(k * 10)) / 100 + 0.5);
        const gMin = calc(kMin), gMax = calc(kMax);
        document.getElementById(ids.value).textContent = weight ? `${gMin}g – ${gMax}g` : '-';
        document.getElementById(ids.rate).textContent = weight
            ? `Batas minimal aman: ${gMin}g | Target optimal: ${gMax}g  (${kMin} – ${kMax} g/kg)`
            : '';
        document.getElementById(ids.food).innerHTML = weight
            ? `🍗 <b>Minimal (${gMin}g):</b> ${food(gMin)}<br>🍗 <b>Optimal (${gMax}g):</b> ${food(gMax)}<br><span class="text-secondary">Sisanya dari nasi, susu, dan sayur.</span>`
            : 'Isi berat badan dulu ya.';
    }
    const calcProtein = () => {
        renderProtein(form, { value: 'proteinValue', rate: 'proteinRate', food: 'proteinFood' });
        document.getElementById('sumFreq').textContent = form.elements.pt_frequency_per_week.value;
    };
    const editForm = document.getElementById('editForm');
    const calcEdit = () => renderProtein(editForm, { value: 'editProteinValue', rate: 'editProteinRate', food: 'editProteinFood' });
    function recalc(formEl) { if (formEl === form) calcProtein(); else if (formEl === editForm) calcEdit(); }
    form.elements.weight_kg.addEventListener('input', calcProtein);
    editForm.elements.weight_kg.addEventListener('input', calcEdit);

    // --- Wizard ---
    let step = 1;
    const steps = [...form.querySelectorAll('.wstep')], bars = form.querySelectorAll('.wizard-steps i');
    const back = document.getElementById('wBack'), next = document.getElementById('wNext'), submit = document.getElementById('wSubmit');
    function show() {
        steps.forEach(s => s.classList.toggle('d-none', +s.dataset.step !== step));
        bars.forEach((b, i) => b.classList.toggle('on', i < step));
        back.style.visibility = step === 1 ? 'hidden' : 'visible';
        next.classList.toggle('d-none', step === 3);
        submit.classList.toggle('d-none', step !== 3);
        if (step === 3) calcProtein();
    }
    next.addEventListener('click', () => {
        const inputs = steps[step - 1].querySelectorAll('input:not([type=hidden]),textarea');
        for (const i of inputs) if (!i.reportValidity()) return;
        if (step === 2 && !focusBox.querySelector('.chip.active')) { document.getElementById('focusErr').classList.remove('d-none'); return; }
        step++; show();
    });
    back.addEventListener('click', () => { step--; show(); });
    form.addEventListener('submit', () => {
        submit.disabled = true;
        submit.innerHTML = '<span class="spinner-border spinner-border-sm"></span> AI sedang menyusun program...';
    });
    show();

    // --- Modal edit klien: isi otomatis dari data klien ---
    document.getElementById('editModal').addEventListener('show.bs.modal', e => {
        if (!e.relatedTarget || !e.relatedTarget.dataset.client) return;
        const d = JSON.parse(e.relatedTarget.dataset.client), f = editForm.elements;
        editForm.action = '/klien/' + d.id;
        document.getElementById('editTitle').textContent = 'Edit ' + d.name + ' ✏️';
        f.name.value = d.name; f.phone.value = d.phone; f.age.value = d.age ?? ''; f.weight_kg.value = d.weight_kg;
        f.height_cm.value = d.height_cm ?? ''; f.waist_cm.value = d.waist_cm ?? ''; f.goal_note.value = d.goal_note ?? ''; if (f.health_condition) f.health_condition.value = d.health_condition ?? '';
        f.remaining_sessions.value = d.remaining_sessions; f.package_months.value = d.package_months ?? ''; f.notes.value = d.notes ?? '';
        f.is_trial.checked = !!d.is_trial;
        editForm.querySelectorAll('[data-chip-group]').forEach(g => {
            const val = String(d[g.dataset.chipGroup]);
            g.querySelectorAll('.chip').forEach(c => c.classList.toggle('active', c.dataset.value === val));
            g.querySelector('input[type=hidden]').value = val;
        });
        const focus = d.body_focus && d.body_focus.length ? d.body_focus : ['Seluruh Tubuh'];
        editFocus.box.querySelectorAll('.chip').forEach(c => c.classList.toggle('active', focus.includes(c.dataset.value)));
        editFocus.sync();
        document.getElementById('editSaveRegen').disabled = false;
        document.getElementById('editSaveOnly').disabled = false;
        document.getElementById('editSaveRegen').innerHTML = 'Simpan Perubahan &amp; Generate Gerakan Baru ✨';
        calcEdit();
    });
    editForm.addEventListener('submit', e => {
        if (!editFocus.box.querySelector('.chip.active')) {
            e.preventDefault(); document.getElementById('editFocusErr').classList.remove('d-none'); return;
        }
        const regen = e.submitter && e.submitter.value === '1';
        // Ditunda agar nilai tombol yang ditekan sudah terkirim sebelum tombol dinonaktifkan
        setTimeout(() => {
            document.getElementById('editSaveOnly').disabled = true;
            const b = document.getElementById('editSaveRegen'); b.disabled = true;
            if (regen) b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> AI sedang menyusun program...';
        }, 0);
    });

    // --- Modal History: data diambil saat dibuka (ringan, tidak ikut dimuat di halaman daftar) ---
    document.getElementById('historyModal').addEventListener('show.bs.modal', async e => {
        const b = e.relatedTarget; if (!b || !b.dataset.id) return;
        const body = document.getElementById('historyBody');
        document.getElementById('historyTitle').textContent = 'History ' + b.dataset.name;
        body.innerHTML = '<div class="text-center text-secondary py-5"><span class="spinner-border spinner-border-sm"></span> Memuat riwayat...</div>';
        const esc = s => String(s ?? '').replace(/[&<>"]/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[m]));
        const fmtKg = n => (+n).toString().replace(/\.0$/, '');
        try {
            const d = await api('/klien/' + b.dataset.id + '/riwayat');
            if (!document.body.contains(body)) return; // halaman sudah berpindah (Turbo)
            if (!d.total) {
                body.innerHTML = '<div class="text-center text-secondary py-5">Belum ada riwayat sesi selesai untuk klien ini. Yuk mulai sesi pertamanya dari Kalender! 🌸</div>';
                return;
            }
            const summary = `<div class="protein-box mb-3"><div class="row g-2 text-center">
                <div class="col-6"><div class="big">${d.total}</div><div class="small text-secondary fw-bold">Sesi selesai</div></div>
                <div class="col-6"><div class="big">${d.remaining}</div><div class="small text-secondary fw-bold">Sisa paket</div></div></div>
                <hr class="my-2" style="border-color:var(--border)">
                <div class="small text-center"><i class="bi bi-calendar-heart"></i> Latihan pertama <b>${esc(d.first)}</b> &rarr; terakhir <b>${esc(d.last)}</b></div></div>`;
            const items = d.sessions.map(s => `
                <div class="client-card mb-3">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <div><div class="fw-bold">${esc(s.date_label)}</div>
                            <div class="small text-secondary"><i class="bi bi-clock"></i> ${esc(s.time)} &middot; ${s.duration ?? '-'} menit</div></div>
                        <span class="badge bg-success-subtle text-success rounded-pill">Selesai</span>
                    </div>
                    <div class="fw-bold mb-2" style="color:var(--pink-dark)">${esc(s.program)}</div>
                    ${s.exercises.length ? s.exercises.map(x => {
                        const dl = x.delta === null || x.delta === 0 ? '' :
                            `<span style="font-size:.7rem;font-weight:800;color:${x.delta > 0 ? '#16a34a' : '#d97706'}">${x.delta > 0 ? '▲ +' : '▼ '}${fmtKg(x.delta)} kg</span>`;
                        return `<div class="d-flex justify-content-between align-items-center gap-2 py-1 border-bottom small">
                            <div><b>${esc(x.name)}</b>${x.equipment ? ` <span class="text-secondary" style="font-size:.7rem">(${esc(x.equipment)})</span>` : ''}<div class="text-secondary" style="font-size:.74rem">${esc(x.sets_label || '-')}</div>${x.detail_label ? `<div class="text-secondary" style="font-size:.72rem">${esc(x.detail_label)}</div>` : ''}</div>
                            <div class="text-end"><span class="badge rounded-pill" style="background:var(--pink)">${x.kg ? fmtKg(x.kg) + ' kg' : 'Body weight'}</span><div>${dl}</div></div></div>`;
                    }).join('') : '<div class="small text-secondary">Tidak ada rincian gerakan.</div>'}
                    ${s.coach_note ? `<div class="mt-2 small fst-italic p-2 rounded-3" style="background:var(--surface);border-left:3px solid var(--pink)">“${esc(s.coach_note)}”<div class="fst-normal fw-bold" style="color:var(--pink-dark);font-size:.7rem">- Catatan Coach</div></div>` : ''}
                    ${s.share_url ? `<a href="${esc(s.share_url)}" target="_blank" rel="noopener" data-turbo="false" class="btn btn-soft btn-sm w-100 mt-2">Lihat Kartu IG Story 📸</a>` : ''}
                </div>`).join('');
            body.innerHTML = summary + items;
        } catch (err) {
            body.innerHTML = '<div class="text-center text-danger py-5">Riwayat belum bisa dimuat. Coba lagi ya.</div>';
        }
    });

    // --- Modal program ---
    let programData = null, programSourceBtn = null;
    const escP = s => String(s ?? '').replace(/[&<>"]/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[m]));
    function renderPrograms() {
        document.getElementById('programBody').innerHTML = programData.programs.map(p => `
            <div class="mb-3"><div class="fw-bold mb-2" style="color:var(--pink-dark)">${escP(p.day_label)}</div>
            <div class="ex-list" data-program="${p.id}">${p.exercises_json.map((x, xi) => `<div class="ex-row" data-index="${xi}"><span class="ex-grip float-start" title="Tahan dan geser untuk mengubah urutan"><i class="bi bi-grip-vertical"></i></span><button type="button" class="btn btn-soft btn-sm float-end ms-1" title="Ganti gerakan ini dengan gerakan lain satu otot" data-swap-ex data-program="${p.id}" data-index="${xi}"><i class="bi bi-arrow-repeat"></i> Ganti</button><button type="button" class="btn btn-outline-danger btn-sm float-end ms-1" title="Hapus gerakan ini dari program" data-del-ex data-program="${p.id}" data-index="${xi}"><i class="bi bi-trash"></i></button>${EXERCISE_MEDIA[mvKey(x.name)] ? `<button type="button" class="btn btn-soft btn-sm float-end ms-1" title="Lihat contoh gerakan" data-mv-play="${escP(x.name)}"><i class="bi bi-play-circle"></i></button>` : ''}${EQUIPMENT_IMAGES[x.equipment] ? `<button type="button" class="btn btn-soft btn-sm float-end" title="Lihat foto alat" data-eq-photo="${escP(x.equipment)}"><i class="bi bi-eye"></i></button>` : ''}<div class="fw-bold">${escP(x.name)}</div>
                <div class="small">${escP(x.sets_reps)} &middot; ${x.target_kg > 0 ? escP(x.target_kg) + ' kg' : 'berat badan'} &middot; <span class="text-secondary">${escP(x.equipment)}</span></div>
                ${muscleLine(x.name)}${benchLine(x.name)}
                <div class="tip">💡 ${escP(x.tip)}</div></div>`).join('')}</div><button type="button" class="btn btn-soft btn-sm w-100 mt-1" data-add-ex data-program="${p.id}"><i class="bi bi-plus-circle"></i> Tambah Gerakan</button></div>`).join('') || '<div class="text-secondary">Belum ada program.</div>';
        initSortables();
    }
    // --- Seret untuk mengatur urutan gerakan dalam satu sesi (hasilnya tersimpan ke program) ---
    let sortables = [];
    function initSortables() {
        sortables.forEach(s => s.destroy());
        sortables = [];
        if (!window.Sortable) return; // pustaka seret gagal dimuat: daftar tetap tampil, hanya tidak bisa diseret
        document.querySelectorAll('#programBody .ex-list').forEach(list => {
            sortables.push(Sortable.create(list, {
                handle: '.ex-grip',
                animation: 150,
                ghostClass: 'ex-ghost',
                onEnd: async (evt) => {
                    if (evt.oldIndex === evt.newIndex) return;
                    const pid = +list.dataset.program;
                    const order = [...list.querySelectorAll('.ex-row')].map(r => +r.dataset.index);
                    try {
                        const res = await api(`/program/${pid}/urutan-gerakan`, 'PATCH', { order });
                        const p = programData.programs.find(x => +x.id === pid);
                        if (p) p.exercises_json = res.exercises;
                        if (programSourceBtn) programSourceBtn.dataset.client = JSON.stringify(programData);
                        renderPrograms();
                        toast(res.message);
                    } catch (err) { toast(err.message || 'Gagal mengubah urutan.', 'danger'); renderPrograms(); }
                }
            }));
        });
    }
    document.getElementById('programModal').addEventListener('show.bs.modal', e => {
        programSourceBtn = e.relatedTarget;
        programData = JSON.parse(e.relatedTarget.dataset.client);
        document.getElementById('programTitle').textContent = 'Program ' + programData.name;
        renderPrograms();
    });
    document.getElementById('programBody').addEventListener('click', async e => {
        const ab = e.target.closest('[data-add-ex]');
        if (ab) {
            const pid = +ab.dataset.program;
            const p = programData.programs.find(x => +x.id === pid);
            openAddExercise({
                clientId: programData.id,
                excludeNames: () => (p ? p.exercises_json.map(x => x.name) : []),
                onPick: async (exercise) => {
                    const res = await api(`/program/${pid}/gerakan`, 'POST', { exercise });
                    if (p) p.exercises_json = res.exercises;
                    if (programSourceBtn) programSourceBtn.dataset.client = JSON.stringify(programData);
                    renderPrograms();
                    toast(res.message);
                }
            });
            return;
        }
        const db = e.target.closest('[data-del-ex]');
        if (db) {
            const pid = +db.dataset.program, idx = +db.dataset.index;
            const p = programData.programs.find(x => +x.id === pid);
            const nama = p?.exercises_json?.[idx]?.name || 'Gerakan ini';
            const ok = await confirmModal({ title: 'Hapus gerakan ini?', text: `${nama} akan dihapus dari ${p?.day_label || 'program ini'}.`, yes: 'Ya, hapus', danger: true, icon: '🗑️' });
            if (!ok) return;
            try {
                const res = await api(`/program/${pid}/gerakan/${idx}`, 'DELETE');
                if (p) p.exercises_json = res.exercises;
                if (programSourceBtn) programSourceBtn.dataset.client = JSON.stringify(programData);
                renderPrograms();
                toast(res.message);
            } catch (err) { toast(err.message || 'Gagal menghapus gerakan.', 'danger'); }
            return;
        }
        const b = e.target.closest('[data-swap-ex]'); if (!b) return;
        const pid = +b.dataset.program, idx = +b.dataset.index;
        openSwap(pid, idx, (exercise, exercises) => {
            const p = programData.programs.find(x => +x.id === pid);
            if (p) p.exercises_json = exercises;
            if (programSourceBtn) programSourceBtn.dataset.client = JSON.stringify(programData);
            renderPrograms();
        });
    });


    // --- Pemilih gerakan: daftar ringkas, ketuk gerakan untuk detailnya dulu baru pilih (16 Des 2026) ---
    const pickSearchHtml = () => `<div class="input-group mb-2"><span class="input-group-text" style="background:#fff"><i class="bi bi-search"></i></span><input type="text" class="form-control" placeholder="Cari gerakan atau ototnya..." data-pick-search autocomplete="off"></div>`;
    const pickBadge = a => a.match ? `<span class="badge rounded-pill flex-shrink-0" style="background:${a.match === 'Sangat sesuai' ? '#16a34a' : a.match === 'Sesuai' ? 'var(--pink)' : '#9ca3af'}">${escP(a.match)}</span>` : '';
    const pickItemHtml = (a, attr) => `<button type="button" class="btn btn-soft w-100 text-start mb-2" ${attr}="${escP(a.name)}" data-pick-item>
        <span class="d-flex justify-content-between align-items-center gap-2"><span class="fw-bold">${escP(a.name)}</span>${pickBadge(a)}</span>
        <span class="small text-secondary d-block">${a.area ? escP(a.area) + ' &middot; ' : ''}${escP(a.equipment)}</span>
        ${a.muscle ? `<span class="small d-block" style="color:var(--pink-dark)">🎯 Melatih: ${escP(a.muscle)}</span>` : ''}
        <span class="small text-secondary d-block">Ketuk untuk lihat detailnya &rsaquo;</span></button>`;
    const pickGroupsHtml = (alternatives, attr) => {
        const sesuai = alternatives.filter(a => !a.match || a.match !== 'Satu area');
        const lain = alternatives.filter(a => a.match === 'Satu area');
        let h = sesuai.length ? `<div class="fw-bold small mt-2 mb-1">Paling sesuai, ototnya sama</div>` + sesuai.map(a => pickItemHtml(a, attr)).join('') : '';
        h += lain.length ? `<div class="fw-bold small mt-3 mb-1">Pilihan lain satu area</div>` + lain.map(a => pickItemHtml(a, attr)).join('') : '';
        return h;
    };
    const pickDetailHtml = (a, pickAttr, backKind) => `<div class="ex-row mb-3">
        <div class="d-flex justify-content-between align-items-center gap-2"><div class="fw-bold fs-5">${escP(a.name)}</div>${pickBadge(a)}</div>
        ${a.area ? `<div class="small text-secondary">Area: ${escP(a.area)}</div>` : ''}
        ${a.muscle ? `<div class="mt-2" style="color:var(--pink-dark)">🎯 <b>Melatih:</b> ${escP(a.muscle)}</div>` : ''}
        <div class="small mt-2">Alat: <b>${escP(a.equipment)}</b></div>
        <div class="small">Target: <b>${escP(a.sets_reps)}${a.target_kg > 0 ? ' &middot; ' + escP(a.target_kg) + ' kg' : ''}</b></div>
        ${a.bench ? `<div class="small">🪑 Bench: ${escP(a.bench)}</div>` : ''}
        ${(a.variations && a.variations.length > 1) ? `<div class="small mt-2">Variasi alat: ${a.variations.map(v => `<span class="badge rounded-pill text-bg-light border me-1">${escP(v.label)}</span>`).join('')}</div>` : ''}
        ${a.tip ? `<div class="small mt-2">💡 ${escP(a.tip)}</div>` : ''}
        ${a.last ? `<div class="small text-secondary mt-2">Terakhir ${escP(a.last.date_label)}: ${escP(a.last.label)}</div>` : ''}
        </div>
        <button type="button" class="btn btn-pink w-100 mb-2" ${pickAttr}="${escP(a.name)}">Pilih Gerakan Ini</button>
        <button type="button" class="btn btn-soft w-100" data-pick-back="${backKind}">&lsaquo; Kembali ke Daftar</button>`;
    document.addEventListener('input', e => {
        const inp = e.target.closest('[data-pick-search]'); if (!inp) return;
        const q = inp.value.trim().toLowerCase();
        inp.closest('.modal-body').querySelectorAll('[data-pick-item]').forEach(b => {
            b.style.display = !q || b.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });

    // --- Tambah Gerakan: pilih area otot, lalu pilih dari pustaka atau buat 1 gerakan baru dengan AI ---
    const ADD_AREAS = ['Bokong (Glutes)', 'Kaki & Paha', 'Dada (Chest)', 'Punggung (Back)', 'Lengan & Bahu', 'Perut & Pinggang', 'Seluruh Tubuh'];
    let addCtx = null;
    function openAddExercise({ clientId, excludeNames, onPick }) {
        addCtx = { clientId, excludeNames, onPick, area: null, shown: [], aiByName: {}, libraryByName: {} };
        document.getElementById('addAreaChips').innerHTML = ADD_AREAS.map(a => `<button type="button" class="btn btn-soft btn-sm me-1 mb-1" data-add-area="${escP(a)}">${escP(a === 'Perut & Pinggang' ? 'Perut & Pinggang (Abs)' : a)}</button>`).join('');
        document.getElementById('addExerciseBody').innerHTML = '<div class="text-center text-secondary py-3">Pilih dulu bagian tubuhnya di atas ya.</div>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('addExerciseModal')).show();
    }
    async function loadAddArea(area) {
        if (!addCtx) return;
        addCtx.area = area; addCtx.shown = []; addCtx.aiByName = {}; addCtx.libraryByName = {};
        document.querySelectorAll('#addAreaChips [data-add-area]').forEach(c => { const on = c.dataset.addArea === area; c.classList.toggle('btn-pink', on); c.classList.toggle('btn-soft', !on); });
        const body = document.getElementById('addExerciseBody');
        body.innerHTML = '<div class="text-center text-secondary py-4"><span class="spinner-border spinner-border-sm"></span> Memuat gerakan...</div>';
        try {
            const d = await api('/gerakan/alternatif-area', 'POST', { client_id: addCtx.clientId, area, exclude: addCtx.excludeNames() });
            if (!addCtx || addCtx.area !== area) return;
            addCtx.shown = d.alternatives.map(a => a.name);
            addCtx.libraryByName = Object.fromEntries(d.alternatives.map(a => [a.name, a]));
            let html = d.alternatives.length ? pickSearchHtml() + d.alternatives.map(a => pickItemHtml(a, 'data-add-detail')).join('')
                : '<div class="text-center text-secondary py-3">Semua gerakan pustaka untuk area ini sudah ada di sesi, atau alatnya belum tersedia.</div>';
            html += `<div class="mt-3"><div data-add-ai-list></div>
                <button type="button" class="btn btn-pink w-100" data-add-ai>✨ Buatkan gerakan baru dengan AI</button>
                <div class="small text-secondary mt-1 text-center">AI membuat satu gerakan baru khusus area ini, alat yang tersedia, beda dari yang sudah ada. Ketuk lagi untuk variasi lain.</div></div>`;
            body.innerHTML = html;
        } catch (err) {
            body.innerHTML = '<div class="text-center text-danger py-4">Gerakan belum bisa dimuat. Coba lagi ya.</div>';
        }
    }
    document.getElementById('addExerciseModal').addEventListener('click', async e => {
        const backBtn = e.target.closest('[data-pick-back="add"]');
        if (backBtn && addCtx?.listHtml) { document.getElementById('addExerciseBody').innerHTML = addCtx.listHtml; return; }
        const det = e.target.closest('[data-add-detail]');
        const detAi = e.target.closest('[data-add-detail-ai]');
        if ((det || detAi) && addCtx) {
            const a = detAi ? addCtx.aiByName[detAi.dataset.addDetailAi] : addCtx.libraryByName[det.dataset.addDetail];
            if (!a) return;
            const body = document.getElementById('addExerciseBody');
            addCtx.listHtml = body.innerHTML;
            body.innerHTML = pickDetailHtml(a, detAi ? 'data-add-pick-ai' : 'data-add-pick', 'add');
            return;
        }

        const chip = e.target.closest('[data-add-area]');
        if (chip && addCtx) { loadAddArea(chip.dataset.addArea); return; }
        const aiBtn = e.target.closest('[data-add-ai]');
        if (aiBtn && addCtx?.area) {
            aiBtn.disabled = true;
            const label = aiBtn.innerHTML;
            aiBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> AI sedang membuat gerakan...';
            try {
                const d = await api('/gerakan/generate-area', 'POST', { client_id: addCtx.clientId, area: addCtx.area, exclude: [...addCtx.excludeNames(), ...addCtx.shown] });
                const a = d.exercise;
                addCtx.aiByName[a.name] = a;
                addCtx.shown.push(a.name);
                document.querySelector('#addExerciseBody [data-add-ai-list]').insertAdjacentHTML('afterbegin', `
                <button type="button" class="btn btn-soft w-100 text-start mb-2" data-add-detail-ai="${escP(a.name)}" data-pick-item>
                    <span class="fw-bold d-block">${escP(a.name)} <span class="badge rounded-pill" style="background:var(--pink)">Baru dari AI</span></span>
                    <span class="small text-secondary">${escP(a.sets_reps)}${a.target_kg > 0 ? ' &middot; ' + escP(a.target_kg) + ' kg' : ''} &middot; ${escP(a.equipment)}</span>${a.muscle ? `<span class="small d-block" style="color:var(--pink-dark)">\u{1F3AF} Melatih: ${escP(a.muscle)}</span>` : ''}${a.bench ? `<span class="small d-block text-secondary">🪑 Bench: ${escP(a.bench)}</span>` : ''}
                </button>`);
            } catch (err) { toast(err.message || 'AI belum bisa membuat gerakan baru.', 'danger'); }
            aiBtn.disabled = false; aiBtn.innerHTML = label;
            return;
        }
        const bAi = e.target.closest('[data-add-pick-ai]');
        const b = e.target.closest('[data-add-pick]');
        if ((!b && !bAi) || !addCtx) return;
        const btn = bAi || b;
        const exercise = bAi ? addCtx.aiByName[bAi.dataset.addPickAi] : addCtx.libraryByName[b.dataset.addPick];
        if (!exercise) return;
        btn.disabled = true;
        const ctx = addCtx;
        try {
            await ctx.onPick(exercise);
            addCtx = null;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('addExerciseModal')).hide();
        } catch (err) { toast(err.message || 'Gagal menambahkan gerakan.', 'danger'); btn.disabled = false; }
    });

    // --- Ganti Gerakan: ganti SATU gerakan dengan gerakan lain satu area otot (bukan generate ulang) ---
    let swapCtx = null;
    async function openSwap(programId, index, onDone) {
        swapCtx = { programId, index, onDone };
        const body = document.getElementById('swapExerciseBody');
        document.getElementById('swapExerciseTitle').textContent = 'Ganti Gerakan';
        body.innerHTML = '<div class="text-center text-secondary py-4"><span class="spinner-border spinner-border-sm"></span> Mencari gerakan pengganti...</div>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('swapExerciseModal')).show();
        try {
            const d = await api(`/program/${programId}/gerakan/${index}/alternatif`);
            if (!swapCtx) return;
            const cur = d.current;
            let html = cur ? `<div class="small text-secondary mb-1">Gerakan sekarang:</div><div class="ex-row mb-3"><div class="fw-bold">${escP(cur.name)}</div><div class="small">${escP(cur.sets_reps)} &middot; ${escP(cur.equipment)}</div>${cur.muscle ? `<div class="small" style="color:var(--pink-dark)">\u{1F3AF} Melatih: ${escP(cur.muscle)}</div>` : ''}</div><div class="small text-secondary mb-1">Pilih pengganti (otot yang sama, alat yang tersedia):</div>` : '';
            html += d.alternatives.length ? pickSearchHtml() + pickGroupsHtml(d.alternatives, 'data-swap-detail')
                : '<div class="text-center text-secondary py-3">Belum ada gerakan alternatif lain untuk otot ini dengan alat yang tersedia.</div>';
            swapCtx.shown = [cur?.name, ...d.alternatives.map(a => a.name)].filter(Boolean);
            swapCtx.libraryByName = Object.fromEntries(d.alternatives.map(a => [a.name, a]));
            swapCtx.aiByName = {};
            html += `<div class="mt-3"><div data-swap-ai-list></div>
                <button type="button" class="btn btn-pink w-100" data-swap-ai>✨ Buatkan gerakan baru dengan AI</button>
                <div class="small text-secondary mt-1 text-center">AI membuat satu gerakan baru khusus posisi ini: otot yang sama, alat yang tersedia, beda dari yang sudah ada. Ketuk lagi untuk variasi lain.</div></div>`;
            body.innerHTML = html;
        } catch (err) {
            body.innerHTML = '<div class="text-center text-danger py-4">Pengganti belum bisa dimuat. Coba lagi ya.</div>';
        }
    }
    document.getElementById('swapExerciseBody').addEventListener('click', async e => {
        const backBtn = e.target.closest('[data-pick-back="swap"]');
        if (backBtn && swapCtx?.listHtml) { document.getElementById('swapExerciseBody').innerHTML = swapCtx.listHtml; return; }
        const det = e.target.closest('[data-swap-detail]');
        const detAi = e.target.closest('[data-swap-detail-ai]');
        if ((det || detAi) && swapCtx) {
            const a = detAi ? swapCtx.aiByName[detAi.dataset.swapDetailAi] : swapCtx.libraryByName[det.dataset.swapDetail];
            if (!a) return;
            const body = document.getElementById('swapExerciseBody');
            swapCtx.listHtml = body.innerHTML;
            body.innerHTML = pickDetailHtml(a, detAi ? 'data-swap-pick-ai' : 'data-swap-pick', 'swap');
            return;
        }

        const aiBtn = e.target.closest('[data-swap-ai]');
        if (aiBtn && swapCtx) {
            aiBtn.disabled = true;
            const label = aiBtn.innerHTML;
            aiBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> AI sedang membuat gerakan...';
            try {
                const d = await api(`/program/${swapCtx.programId}/gerakan/${swapCtx.index}/alternatif-ai`, 'POST', { exclude: swapCtx.shown || [] });
                const a = d.exercise;
                (swapCtx.aiByName ??= {})[a.name] = a;
                (swapCtx.shown ??= []).push(a.name);
                document.querySelector('#swapExerciseBody [data-swap-ai-list]').insertAdjacentHTML('afterbegin', `
                <button type="button" class="btn btn-soft w-100 text-start mb-2" data-swap-detail-ai="${escP(a.name)}" data-pick-item>
                    <span class="fw-bold d-block">${escP(a.name)} <span class="badge rounded-pill" style="background:var(--pink)">Baru dari AI</span></span>
                    <span class="small text-secondary">${escP(a.sets_reps)}${a.target_kg > 0 ? ' &middot; ' + escP(a.target_kg) + ' kg' : ''} &middot; ${escP(a.equipment)}</span>${a.muscle ? `<span class="small d-block" style="color:var(--pink-dark)">\u{1F3AF} Melatih: ${escP(a.muscle)}</span>` : ''}${a.bench ? `<span class="small d-block text-secondary">🪑 Bench: ${escP(a.bench)}</span>` : ''}
                </button>`);
            } catch (err) { toast(err.message || 'AI belum bisa membuat gerakan baru.', 'danger'); }
            aiBtn.disabled = false; aiBtn.innerHTML = label;
            return;
        }
        const bAi = e.target.closest('[data-swap-pick-ai]');
        const b = e.target.closest('[data-swap-pick]');
        if ((!b && !bAi) || !swapCtx) return;
        const { programId, index, onDone } = swapCtx;
        const btn = bAi || b;
        btn.disabled = true;
        try {
            const payload = bAi ? { exercise: swapCtx.aiByName[bAi.dataset.swapPickAi] } : { name: b.dataset.swapPick };
            const res = await api(`/program/${programId}/gerakan/${index}`, 'PATCH', payload);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('swapExerciseModal')).hide();
            toast(res.message);
            if (onDone) onDone(res.exercise, res.exercises);
        } catch (err) { toast(err.message || 'Gagal mengganti gerakan.', 'danger'); btn.disabled = false; }
        swapCtx = null;
    });

    // --- Lihat foto alat dari modal program (ikon mata; hanya muncul bila alatnya punya foto) ---
    document.getElementById('programBody').addEventListener('click', e => {
        const b = e.target.closest('[data-eq-photo]'); if (!b) return;
        const url = EQUIPMENT_IMAGES[b.dataset.eqPhoto]; if (!url) return;
        document.getElementById('equipmentImageTitle').textContent = 'Foto ' + b.dataset.eqPhoto;
        document.getElementById('equipmentImageImg').src = url;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('equipmentImageModal')).show();
    });

    // --- Lihat contoh gerakan dari modal program (ikon putar; hanya muncul bila gerakannya punya media) ---
    document.getElementById('programBody').addEventListener('click', e => {
        const b = e.target.closest('[data-mv-play]'); if (!b) return;
        const m = EXERCISE_MEDIA[mvKey(b.dataset.mvPlay)]; if (!m) return;
        document.getElementById('exerciseMediaTitle').textContent = 'Gerakan ' + b.dataset.mvPlay;
        const cr = document.getElementById('exerciseMediaCredit');
        if (m.credit) { cr.textContent = m.credit; cr.classList.remove('d-none'); } else { cr.textContent = ''; cr.classList.add('d-none'); }
        const vid = document.getElementById('exerciseMediaVideo'), img = document.getElementById('exerciseMediaImg');
        if (m.kind === 'video') { img.classList.add('d-none'); img.removeAttribute('src'); vid.classList.remove('d-none'); vid.src = m.url; vid.play().catch(() => {}); }
        else { vid.classList.add('d-none'); vid.pause(); vid.removeAttribute('src'); img.classList.remove('d-none'); img.src = m.url; }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('exerciseMediaModal')).show();
    });

    // Modal contoh gerakan ditutup: hentikan video agar tidak tetap berbunyi/berputar di latar.
    document.getElementById('exerciseMediaModal').addEventListener('hidden.bs.modal', () => {
        const vid = document.getElementById('exerciseMediaVideo');
        vid.pause(); vid.removeAttribute('src'); vid.load();
        document.getElementById('exerciseMediaImg').removeAttribute('src');
    });

    // --- Modal berat badan ---
    document.getElementById('weightModal').addEventListener('show.bs.modal', e => {
        const b = e.relatedTarget, logs = JSON.parse(b.dataset.logs || '[]');
        document.getElementById('weightTitle').textContent = 'Berat badan ' + b.dataset.name;
        document.getElementById('weightForm').action = '/klien/' + b.dataset.id + '/berat';
        document.getElementById('weightInput').value = b.dataset.weight;
        const rows = (logs.length ? logs : [{ d: 'Saat daftar', w: b.dataset.weight }]).slice().reverse();
        document.getElementById('weightHistory').innerHTML = rows.map((l, i) => {
            const prev = rows[i + 1], diff = prev ? +(l.w - prev.w).toFixed(1) : null;
            const color = diff === null || diff === 0 ? 'var(--muted)' : (diff < 0 ? '#16a34a' : '#db2777');
            return `<div class="d-flex justify-content-between py-1 border-bottom small"><span class="text-secondary">${l.d}</span>
                <b>${l.w} kg <span style="color:${color}">${diff ? '(' + (diff > 0 ? '+' : '') + diff + ')' : ''}</span></b></div>`;
        }).join('');
    });

    // --- Modal tambah paket ---
    document.getElementById('sessionModal').addEventListener('show.bs.modal', e => {
        const b = e.relatedTarget;
        document.getElementById('sessionTitle').textContent = 'Tambah paket ' + b.dataset.name;
        document.getElementById('sessionForm').action = '/klien/' + b.dataset.id + '/sesi';
    });

    // --- Modal Pengukuran komposisi tubuh: riwayat awal/akhir paket + perbandingannya ---
    const escM = s => String(s ?? '').replace(/[&<>"]/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[m]));
    const fmtN = n => (n === null || n === undefined) ? null : (+n).toString();
    let measureCtx = { clientId: null, items: [] };
    let measureEditId = null;
    const MF_FIELDS = ['measured_at', 'weight_kg', 'fat_percent', 'visceral_fat', 'subq_whole', 'subq_trunk', 'subq_arms', 'subq_legs', 'muscle_whole', 'muscle_trunk', 'muscle_arms', 'muscle_legs', 'waist_cm', 'hip_cm', 'bp_systolic', 'bp_diastolic', 'resting_hr', 'note'];
    function measureSegLine(label, w, t, a, l) {
        const parts = [['Seluruh', w], ['Trunk', t], ['Lengan', a], ['Kaki', l]]
            .filter(([, v]) => v !== null && v !== undefined)
            .map(([k, v]) => `${k} ${fmtN(v)}%`).join(' &middot; ');
        return parts ? `<div class="small text-secondary">${label}: ${parts}</div>` : '';
    }
    function measureDeltaChip(label, val, unit, downGood = true) {
        if (val === null || val === undefined) return '';
        const good = downGood ? val < 0 : val > 0;
        const color = val === 0 ? 'var(--muted)' : (good ? '#16a34a' : '#db2777');
        return `<div class="col-4 mb-1"><div class="small text-secondary fw-bold">${label}</div><b style="color:${color}">${val > 0 ? '+' : ''}${fmtN(val)}${unit}</b></div>`;
    }
    function renderMeasurements(d) {
        const s = d.summary;
        const an = d.analysis, he = d.health || {};
        const analysisHtml = an ? `<div class="protein-box mb-3">
            <div class="fw-bold small mb-1"><i class="bi bi-clipboard2-pulse"></i> Analisis Komposisi Tubuh</div>
            <div class="fw-bold" style="color:${an.healthy ? '#16a34a' : '#db2777'}">${escM(an.title)} &middot; ${escM(an.status)}</div>
            <div class="small">Massa lemak ${an.fat_delta_kg > 0 ? '+' : ''}${fmtN(an.fat_delta_kg)} kg, bobot murni ${an.lean_delta_kg > 0 ? '+' : ''}${fmtN(an.lean_delta_kg)} kg (${escM(an.first_date)} &rarr; ${escM(an.latest_date)}).</div>
            <div class="small mt-1">${escM(an.advice)}</div>
            ${he.whr ? `<div class="small mt-1">Rasio pinggang-pinggul: <b>${fmtN(he.whr)}</b>${he.whr_risk ? ' <span style="color:#db2777">(di atas batas aman, risiko obesitas sentral)</span>' : ' (dalam batas aman)'}</div>` : ''}
            ${he.rhr_warning ? `<div class="small mt-1" style="color:#db2777">⚠️ ${escM(he.rhr_warning)}</div>` : ''}
            </div>` : (he.rhr_warning ? `<div class="protein-box mb-3"><div class="small" style="color:#db2777">⚠️ ${escM(he.rhr_warning)}</div></div>` : '');
        document.getElementById('measureSummary').innerHTML = analysisHtml + (s ? `<div class="protein-box mb-3">
            <div class="fw-bold small mb-1"><i class="bi bi-graph-up-arrow"></i> Perubahan ${escM(s.first_date)} &rarr; ${escM(s.latest_date)}</div>
            <div class="row g-1 text-center">${measureDeltaChip('Berat', s.weight, ' kg')}${measureDeltaChip('Lemak', s.fat, '%')}${measureDeltaChip('Visceral', s.visceral, '')}${measureDeltaChip('Lingkar Perut', s.waist, ' cm')}${measureDeltaChip('Otot', s.muscle, '%', false)}</div></div>` : '');
        document.getElementById('measureList').innerHTML = d.items.length ? d.items.map(m => `
            <div class="client-card mb-2">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div class="fw-bold">${escM(m.date_label)}</div>
                    <div class="d-flex gap-1">
                        <button type="button" class="btn btn-soft btn-sm" title="Edit pengukuran" data-measure-edit="${m.id}"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-soft btn-sm" title="Hapus pengukuran" data-measure-del="${m.id}"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-1 my-1">
                    <span class="small border rounded-pill px-2 py-1">Berat <b>${fmtN(m.weight_kg)} kg</b></span>
                    ${m.fat_percent !== null ? `<span class="small border rounded-pill px-2 py-1">Lemak <b>${fmtN(m.fat_percent)}%</b></span>` : ''}
                    ${m.visceral_fat !== null ? `<span class="small border rounded-pill px-2 py-1">Visceral <b>${fmtN(m.visceral_fat)}</b></span>` : ''}
                    ${m.waist_cm !== null ? `<span class="small border rounded-pill px-2 py-1">Perut <b>${fmtN(m.waist_cm)} cm</b></span>` : ''}
                    ${m.hip_cm !== null && m.hip_cm !== undefined ? `<span class="small border rounded-pill px-2 py-1">Pinggul <b>${fmtN(m.hip_cm)} cm</b></span>` : ''}
                    ${m.bp_systolic ? `<span class="small border rounded-pill px-2 py-1">Tensi <b>${m.bp_systolic}/${m.bp_diastolic ?? '-'}</b></span>` : ''}
                    ${m.resting_hr ? `<span class="small border rounded-pill px-2 py-1">RHR <b>${m.resting_hr} BPM</b></span>` : ''}
                </div>
                ${measureSegLine('Lemak bawah kulit', m.subq_whole, m.subq_trunk, m.subq_arms, m.subq_legs)}
                ${measureSegLine('Otot rangka', m.muscle_whole, m.muscle_trunk, m.muscle_arms, m.muscle_legs)}
                ${m.note ? `<div class="small mt-1">📝 ${escM(m.note)}</div>` : ''}
            </div>`).join('')
            : '<div class="text-center text-secondary py-5">Belum ada pengukuran. Ketuk Tambah Pengukuran buat mencatat hasil timbangan komposisi tubuh, misalnya di awal dan akhir paket 🌸</div>';
    }
    document.getElementById('measureModal').addEventListener('show.bs.modal', async e => {
        const b = e.relatedTarget; if (!b || !b.dataset.id) return;
        measureCtx = { clientId: +b.dataset.id, items: [] };
        document.getElementById('measureTitle').textContent = 'Pengukuran ' + b.dataset.name;
        document.getElementById('measureSummary').innerHTML = '';
        document.getElementById('measureList').innerHTML = '<div class="text-center text-secondary py-5"><span class="spinner-border spinner-border-sm"></span> Memuat pengukuran...</div>';
        try {
            const d = await api('/klien/' + measureCtx.clientId + '/pengukuran');
            measureCtx.items = d.items;
            renderMeasurements(d);
        } catch (err) {
            document.getElementById('measureList').innerHTML = '<div class="text-center text-danger py-5">Pengukuran belum bisa dimuat. Coba lagi ya.</div>';
        }
    });
    function openMeasureForm(item) {
        measureEditId = item ? item.id : null;
        document.getElementById('measureFormTitle').textContent = item ? 'Edit Pengukuran' : 'Tambah Pengukuran';
        MF_FIELDS.forEach(f => { document.getElementById('mf_' + f).value = item ? (item[f] ?? '') : ''; });
        if (!item) document.getElementById('mf_measured_at').value = new Date().toLocaleDateString('en-CA');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('measureFormModal')).show();
    }
    document.getElementById('measureAddBtn').addEventListener('click', () => openMeasureForm(null));
    document.getElementById('measureFormSave').addEventListener('click', async () => {
        const payload = {};
        MF_FIELDS.forEach(f => {
            const v = document.getElementById('mf_' + f).value.trim();
            payload[f] = v === '' ? null : (f === 'note' || f === 'measured_at' ? v : parseFloat(v));
        });
        const wasEdit = !!measureEditId;
        try {
            const d = wasEdit
                ? await api(`/klien/${measureCtx.clientId}/pengukuran/${measureEditId}`, 'PATCH', payload)
                : await api(`/klien/${measureCtx.clientId}/pengukuran`, 'POST', payload);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('measureFormModal')).hide();
            measureCtx.items = d.items;
            renderMeasurements(d);
            toast(wasEdit ? 'Pengukuran diperbarui ✨' : 'Pengukuran tersimpan ✨');
        } catch (err) { toast(err.message, 'danger'); }
    });
    document.getElementById('measureList').addEventListener('click', async e => {
        const ed = e.target.closest('[data-measure-edit]');
        if (ed) {
            const item = measureCtx.items.find(x => x.id === +ed.dataset.measureEdit);
            if (item) openMeasureForm(item);
            return;
        }
        const del = e.target.closest('[data-measure-del]');
        if (del) {
            const item = measureCtx.items.find(x => x.id === +del.dataset.measureDel);
            if (!item) return;
            if (await confirmModal({ title: 'Hapus pengukuran ini?', text: `Pengukuran tanggal ${item.date_label} akan dihapus.`, yes: 'Ya, hapus', icon: '🗑️', danger: true })) {
                try {
                    const d = await api(`/klien/${measureCtx.clientId}/pengukuran/${item.id}`, 'DELETE');
                    measureCtx.items = d.items;
                    renderMeasurements(d);
                    toast('Pengukuran dihapus.');
                } catch (err) { toast(err.message, 'danger'); }
            }
        }
    });

    @if($errors->any() && old('_form') !== 'edit')
        new bootstrap.Modal('#wizardModal').show();
    @endif
})();

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.copy-profile');
        if (!btn) return;
        try {
            await navigator.clipboard.writeText(btn.dataset.url);
            toast('Link profil ' + btn.dataset.name + ' tersalin, tinggal tempel ke WA kliennya ✨');
        } catch (err) {
            prompt('Salin link profil ini:', btn.dataset.url);
        }
    });
</script>
@endpush
