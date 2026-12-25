@extends('layouts.app')
@section('title', 'Kalender - GYM Tracker by Coach Neil')

@section('content')
<div class="cal-head">
    <button class="cal-nav" id="prevMonth" aria-label="Bulan sebelumnya">&lt;</button>
    <div class="month" id="monthLabel"></div>
    <button class="cal-nav" id="nextMonth" aria-label="Bulan berikutnya">&gt;</button>
</div>
<div class="cal-grid mb-1">
    @foreach(['Sen','Sel','Rab','Kam','Jum','Sab','Min'] as $d)<div class="cal-dow">{{ $d }}</div>@endforeach
</div>
<div class="cal-grid" id="calGrid"></div>

<div class="d-flex justify-content-between align-items-center mt-4 mb-2">
    <div>
        <div class="fw-bold" id="agendaTitle">Agenda</div>
        <div class="small text-secondary" id="agendaSub"></div>
    </div>
    <button class="btn btn-pink btn-sm" id="addBtn"><i class="bi bi-plus-lg"></i> Tambah Jadwal</button>
</div>
<div id="agendaList"></div>

<div id="runningBanner" class="d-none mt-3">
    <div class="soft-card d-flex align-items-center justify-content-between" style="border-color:#fca5a5;background:#fef2f2">
        <div><span class="live-badge">LIVE</span> <span class="fw-bold ms-2" id="runningName"></span></div>
        <button class="btn btn-sm btn-pink" id="resumeBtn">Buka</button>
    </div>
</div>

{{-- Modal tambah jadwal --}}
<div class="modal fade" id="addModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:480px">
        <form class="modal-content" id="addForm">
            <div class="modal-header"><h5 class="modal-title fw-bold">Tambah Jadwal 📅</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label class="form-label">Klien</label>
                    <select class="form-select" id="fClient" required>
                        <option value="">Pilih klien...</option>
                    </select>
                    <div class="form-text">💡 Klien dengan sisa sesi 0 tidak dapat dijadwalkan. Silakan tambah/top-up sisa sesi terlebih dahulu lewat menu Klien -&gt; Edit.</div></div>
                <div class="mb-3"><label class="form-label">Program</label>
                    <select class="form-select" id="fProgram"><option value="">Otomatis (urut Sesi A, B, ...)</option></select></div>
                <div class="row g-2">
                    <div class="col-7"><label class="form-label">Tanggal</label><input type="date" class="form-control" id="fDate" required></div>
                    <div class="col-5"><label class="form-label">Jam</label><input type="time" class="form-control" id="fTime" value="09:00" required></div>
                </div>
                <div class="text-danger small mt-2 d-none" id="addErr"></div>
            </div>
            <div class="modal-footer"><button class="btn btn-pink w-100" id="addSubmit">Simpan Jadwal</button></div>
        </form>
    </div>
</div>

{{-- Panel sesi berjalan --}}
<div class="live-panel" id="livePanel">
    <div class="live-sheet">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <span class="live-badge">Sesi Sedang Berjalan</span>
            <button class="btn btn-sm btn-soft" id="minimizeLive"><i class="bi bi-chevron-down"></i> Kecilkan</button>
        </div>
        <div class="text-center mt-2">
            <div class="fw-bold fs-5" id="liveClient"></div>
            <div class="small text-secondary" id="liveProgram"></div>
        </div>
        <div class="stopwatch my-2" id="stopwatch">00:00:00</div>
        <div id="liveExercises"></div>
        <button type="button" class="btn btn-soft w-100 mt-2" id="addLiveExerciseBtn"><i class="bi bi-plus-circle"></i> Tambah Gerakan Lain</button>
        <div class="small text-secondary text-center mt-1 mb-2">Buat permintaan ekstra klien di luar program. Khusus sesi ini saja, program tidak berubah.</div>
        <div class="mb-3">
            <label class="form-label">Catatan penyemangat dari PT 💌</label>
            <textarea id="liveNote" rows="3" class="form-control" placeholder="Contoh: Postur squat kamu makin bagus! Terus semangat ya."></textarea>
        </div>
        <div class="live-sticky-cta">
            <button class="btn btn-pink w-100 py-3" id="finishBtn">Selesai Sesi &amp; Kirim ke WA 💖</button>
            <button class="btn btn-outline-secondary w-100 mt-2 rounded-4" id="cancelLiveBtn">Batalkan Sesi (salah klik)</button>
        </div>
    </div>
</div>

{{-- Atur gerakan hari ini sebelum sesi dimulai (khusus sesi ini, program tidak berubah) --}}
<div class="modal fade" id="planModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width:540px">
        <div class="modal-content">
            <div class="modal-header"><div><h5 class="modal-title fw-bold" id="planTitle">Latihan Hari Ini</h5><div class="small text-secondary" id="planSub"></div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="small text-secondary mb-2">Atur dulu gerakan yang mau dilakukan hari ini: edit target, ganti, hapus, tambah, atau geser urutannya. Perubahan ini khusus sesi hari ini ya, program latihannya tidak berubah.</div>
                <div id="planDraftNote" class="small text-secondary d-none mb-2"><i class="bi bi-bookmark-check"></i> Rencana yang kamu atur tadi tersimpan otomatis di HP ini, tinggal lanjut atur atau langsung mulai.</div>
                <div id="planList"></div>
                <button type="button" class="btn btn-soft btn-sm w-100 mt-1" id="planAddBtn"><i class="bi bi-plus-circle"></i> Tambah Gerakan</button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-pink w-100" id="planStartBtn"><i class="bi bi-play-fill"></i> Mulai Sesi</button>
            </div>
        </div>
    </div>
</div>

{{-- Edit target satu gerakan di rencana hari ini --}}
<div class="modal fade" id="planEditModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:440px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="planEditTitle">Edit Target</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" id="planEditIndex">
                <div class="mb-3" id="planEditSrWrap"><label class="form-label fw-bold small" for="planEditSetsReps">Target set x repetisi</label>
                    <input type="text" class="form-control" id="planEditSetsReps" maxlength="30" placeholder="mis. 3 x 12"></div>
                <div id="planEditTimedWrap" class="d-none"><div class="row g-2">
                    <div class="col-6 mb-3"><label class="form-label fw-bold small" for="planEditSets">Jumlah set</label>
                        <input type="number" class="form-control" id="planEditSets" min="1" max="10" inputmode="numeric"></div>
                    <div class="col-6 mb-3"><label class="form-label fw-bold small" for="planEditSecs">Durasi per set (detik)</label>
                        <input type="number" class="form-control" id="planEditSecs" min="1" step="5" inputmode="numeric"></div>
                </div></div>
                <div id="planEditKgWrap"><label class="form-label fw-bold small" for="planEditKg">Target beban (kg)</label>
                    <input type="number" class="form-control" id="planEditKg" step="0.5" min="0" inputmode="decimal"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-pink w-100" id="planEditSave">Simpan Target</button></div>
        </div>
    </div>
</div>

{{-- Ganti satu gerakan dengan gerakan lain satu area otot (dari live session) --}}
<div class="modal fade" id="swapExerciseModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width:540px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="swapExerciseTitle">Ganti Gerakan</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="swapExerciseBody"></div>
        </div>
    </div>
</div>

{{-- Tambah gerakan khusus sesi: pilih area otot, pilih dari pustaka atau buat dengan AI --}}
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

{{-- Lihat foto alat (dari live session) --}}
<div class="modal fade" id="equipmentImageModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:540px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="equipmentImageTitle">Foto Alat</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body text-center"><img id="equipmentImageImg" class="img-fluid rounded-4" alt="Foto alat gym"></div>
        </div>
    </div>
</div>

{{-- Kartu akhir sesi: PNG progres dari server, tampil tepat setelah sesi diselesaikan --}}
<div class="modal fade" id="sessionCardModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:460px">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold">Kartu Sesi 🎉</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body text-center">
                <img id="sessionCardImg" class="img-fluid rounded-4 shadow-sm" alt="Kartu progres sesi ini">
                <div class="d-grid gap-2 mt-3">
                    <a id="sessionCardDownload" class="btn btn-pink" href="#" download>Unduh Gambar PNG</a>
                    <a id="sessionCardGrad" class="btn btn-pink d-none" href="#" target="_blank" rel="noopener">🎓 Buka Kartu Selesai Paket</a>
                    <a id="sessionCardOpen" class="btn btn-outline-secondary" href="#" target="_blank" rel="noopener">Buka Halaman Kartu</a>
                </div>
                <div class="small text-secondary mt-2">Di iPhone: tahan gambarnya, lalu pilih Simpan ke Foto.</div>
            </div>
        </div>
    </div>
</div>

{{-- Lihat contoh gerakan (dari live session) --}}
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
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
(function () {
    const CLIENTS = @json($clients);
    // Peta nama alat => URL foto alat (hanya alat yang punya foto).
    const EQUIPMENT_IMAGES = @json($equipmentImages ?? []);
    // Peta kunci nama gerakan => {url, kind} contoh gerakan (hanya gerakan yang punya media).
    const EXERCISE_MEDIA = @json($exerciseMedia ?? []);
    const MUSCLE_MAP = @json($muscleMap ?? []);
    const muscleLine = name => MUSCLE_MAP[mvKey(name)] ? `<div class="small mb-2" style="color:var(--pink-dark)">🎯 Melatih: ${esc(MUSCLE_MAP[mvKey(name)])}</div>` : '';
    const BENCH_MAP = @json($benchMap ?? []);
    const benchLine = name => BENCH_MAP[mvKey(name)] ? `<div class="small mb-2 text-secondary">🪑 Bench: ${esc(BENCH_MAP[mvKey(name)])}</div>` : '';
    // Kunci pencocokan nama gerakan; wajib identik dengan ExerciseMedia::keyFor() di server.
    const mvKey = s => String(s ?? '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim().replace(/\s+/g, ' ');
    const MONTHS = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    const DAYS = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
    const pad = n => String(n).padStart(2, '0');
    const iso = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const esc = s => String(s ?? '').replace(/[&<>"]/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[m]));

    const today = new Date();
    let view = new Date(today.getFullYear(), today.getMonth(), 1);
    let selected = iso(today);
    let items = [];
    let live = null, timer = null;

    // Turbo: hentikan stopwatch saat pindah halaman (sesi tetap berjalan di server;
    // saat kembali ke Kalender, sesi berjalan dilanjutkan otomatis dari /jadwal/berjalan).
    document.addEventListener('turbo:before-render', () => clearInterval(timer), { once: true });

    async function load() {
        const m = `${view.getFullYear()}-${pad(view.getMonth() + 1)}`;
        items = await api('{{ route('jadwal.index') }}?month=' + m);
        render();
    }

    function render() {
        if (!document.getElementById('calGrid')) return; // halaman sudah berpindah (Turbo)
        document.getElementById('monthLabel').textContent = `${MONTHS[view.getMonth()]} ${view.getFullYear()}`;
        const grid = document.getElementById('calGrid');
        const first = new Date(view.getFullYear(), view.getMonth(), 1);
        const total = new Date(view.getFullYear(), view.getMonth() + 1, 0).getDate();
        const offset = (first.getDay() + 6) % 7; // Senin = 0
        let html = '';
        for (let i = 0; i < offset; i++) html += '<div class="cal-day empty"></div>';
        for (let d = 1; d <= total; d++) {
            const key = `${view.getFullYear()}-${pad(view.getMonth() + 1)}-${pad(d)}`;
            const day = items.filter(s => s.date === key && s.status !== 'cancelled');
            const hasPink = day.some(s => s.status !== 'completed'), hasDone = day.some(s => s.status === 'completed');
            html += `<button type="button" class="cal-day ${key === iso(today) ? 'today' : ''} ${key === selected ? 'selected' : ''}" data-date="${key}">${d}
                <span class="dots">${hasPink ? '<i class="dot"></i>' : ''}${hasDone ? '<i class="dot done"></i>' : ''}</span></button>`;
        }
        grid.innerHTML = html;
        renderAgenda();
    }

    function renderAgenda() {
        const d = new Date(selected + 'T00:00:00');
        document.getElementById('agendaTitle').textContent = `${DAYS[d.getDay()]}, ${d.getDate()} ${MONTHS[d.getMonth()]}`;
        const list = items.filter(s => s.date === selected && s.status !== 'cancelled');
        document.getElementById('agendaSub').textContent = list.length ? `${list.length} sesi latihan` : 'Belum ada jadwal';
        document.getElementById('agendaList').innerHTML = list.length ? list.map(s => {
            const done = s.status === 'completed', running = !done && s.started_at;
            return `<div class="agenda-item ${done ? 'done' : ''}">
                <div class="agenda-time">${esc(s.time)}</div>
                <div class="agenda-body"><div class="nm">${esc(s.client_name)}</div>
                    <div class="pg">${esc(s.program_label || 'Tanpa program')}${done ? ' &middot; ' + s.duration_minutes + ' menit' : ''}</div></div>
                ${done ? '<span class="badge bg-success-subtle text-success rounded-pill">Selesai</span>'
                    : `<button class="btn btn-pink btn-sm" data-start="${s.id}">${running ? 'Lanjut' : 'Mulai'}</button>
                       <button class="btn btn-sm text-danger" data-del="${s.id}"><i class="bi bi-trash"></i></button>`}
            </div>`;
        }).join('') : '<div class="text-center text-secondary py-4">Tidak ada jadwal di tanggal ini 🌸</div>';
    }

    document.getElementById('calGrid').addEventListener('click', e => {
        const b = e.target.closest('.cal-day[data-date]'); if (!b) return;
        selected = b.dataset.date; render();
    });
    document.getElementById('prevMonth').onclick = () => { view = new Date(view.getFullYear(), view.getMonth() - 1, 1); load(); };
    document.getElementById('nextMonth').onclick = () => { view = new Date(view.getFullYear(), view.getMonth() + 1, 1); load(); };

    document.getElementById('agendaList').addEventListener('click', async e => {
        const st = e.target.closest('[data-start]'), del = e.target.closest('[data-del]');
        try {
            if (st) {
                // Klik Mulai TIDAK langsung memulai: buka dulu modal rencana gerakan hari ini.
                await openPlan(+st.dataset.start);
            } else if (del && await confirmModal({ title: 'Hapus jadwal ini?', text: 'Jadwal latihan ini akan dihapus dari kalender.', yes: 'Ya, hapus', icon: '🗑️', danger: true })) {
                const gone = items.find(x => x.id == del.dataset.del);
                await api(`/jadwal/${del.dataset.del}`, 'DELETE');
                const cl = gone && CLIENTS.find(x => x.id == gone.client_id); if (cl && cl.booked > 0) cl.booked--;
                await load();
            }
        } catch (err) { toast(err.message, 'danger'); }
    });

    // --- Tambah jadwal ---
    const addModal = new bootstrap.Modal('#addModal');

    // Pilihan klien dengan keterangan sisa sesi. Klien yang sisa sesinya habis, atau yang seluruh
    // sisanya sudah terpakai oleh jadwal 'scheduled', dinonaktifkan (server juga memvalidasi ini).
    function renderClientOptions() {
        const sel = document.getElementById('fClient'), keep = sel.value;
        sel.innerHTML = '<option value="">Pilih klien...</option>' + CLIENTS.map(c => {
            let label, off = false;
            const nm = c.trial ? `${c.name} (Trial)` : c.name;
            if (c.remaining <= 0) { label = `${nm} (Sesi Habis - 0)`; off = true; }
            else if (c.booked >= c.remaining) { label = `${nm} (Sisa ${c.remaining} sesi, semua sudah terjadwal)`; off = true; }
            else label = `${nm} (Sisa ${c.remaining} sesi)`;
            return `<option value="${c.id}"${off ? ' disabled' : ''}>${esc(label)}</option>`;
        }).join('');
        if ([...sel.options].some(o => o.value === keep && !o.disabled)) sel.value = keep;
    }
    renderClientOptions();

    document.getElementById('addBtn').onclick = () => {
        renderClientOptions();
        document.getElementById('fProgram').innerHTML = '<option value="">Otomatis (urut Sesi A, B, ...)</option>';
        document.getElementById('fDate').value = selected;
        // Tanggal hari ini -> jam otomatis jam sekarang; tanggal lain -> default 09:00
        const now = new Date();
        document.getElementById('fTime').value = selected === iso(now) ? `${pad(now.getHours())}:${pad(now.getMinutes())}` : '09:00';
        document.getElementById('addErr').classList.add('d-none');
        addModal.show();
    };
    // Ganti tanggal di form: sesuaikan jam default lagi (hari ini = jam sekarang)
    document.getElementById('fDate').onchange = e => {
        const now = new Date();
        document.getElementById('fTime').value = e.target.value === iso(now) ? `${pad(now.getHours())}:${pad(now.getMinutes())}` : '09:00';
    };
    document.getElementById('fClient').onchange = e => {
        const c = CLIENTS.find(x => x.id == e.target.value);
        document.getElementById('fProgram').innerHTML = '<option value="">Otomatis (urut Sesi A, B, ...)</option>' +
            (c ? c.programs.map(p => `<option value="${p.id}">${esc(p.label)}</option>`).join('') : '');
    };
    document.getElementById('addForm').onsubmit = async e => {
        e.preventDefault();
        const err = document.getElementById('addErr'), btn = document.getElementById('addSubmit');
        btn.disabled = true;
        try {
            const s = await api('{{ route('jadwal.store') }}', 'POST', {
                client_id: document.getElementById('fClient').value,
                workout_program_id: document.getElementById('fProgram').value || null,
                scheduled_date: document.getElementById('fDate').value,
                scheduled_time: document.getElementById('fTime').value,
            });
            addModal.hide();
            const cl = CLIENTS.find(x => x.id == s.client_id); if (cl) cl.booked++;
            const d = new Date(s.date + 'T00:00:00');
            view = new Date(d.getFullYear(), d.getMonth(), 1); selected = s.date;
            await load(); toast('Jadwal tersimpan ✨');
        } catch (ex) { err.textContent = ex.message; err.classList.remove('d-none'); }
        btn.disabled = false;
    };

    // --- Live session ---
    const panel = document.getElementById('livePanel');

    // Satu baris input per set: repetisi & beban aktual khusus set itu.
    // Gerakan berbasis waktu (timed, mis. Plank): yang diisi durasi detiknya, tanpa kolom beban.
    function setRowHtml(repsVal, kgVal, timed = false) {
        if (timed) {
            const secs = String(repsVal ?? '').replace(/[^0-9]/g, '');
            return `<div class="set-row">
            <span class="set-no"></span>
            <div><label>Durasi (detik)</label>
                <input type="number" min="0" inputmode="numeric" autocomplete="off" class="form-control set-reps" value="${esc(secs)}" aria-label="Durasi set dalam detik"></div>
            <div><label>Beban</label>
                <div class="form-control text-secondary" style="background:#f8f0f3">tanpa beban</div>
                <input type="hidden" class="set-kg" value="0"></div>
            <button type="button" class="btn btn-sm btn-outline-danger set-remove" title="Hapus set ini"><i class="bi bi-x-lg"></i></button>
        </div>`;
        }
        return `<div class="set-row">
            <span class="set-no"></span>
            <div><label>Repetisi</label>
                <input type="text" maxlength="20" inputmode="text" autocomplete="off" class="form-control set-reps" value="${esc(repsVal ?? '')}" aria-label="Repetisi set"></div>
            <div><label>Beban (kg)</label>
                <input type="number" step="0.5" min="0" inputmode="decimal" class="form-control set-kg" value="${kgVal || 0}" aria-label="Beban set dalam kg"></div>
            <button type="button" class="btn btn-sm btn-outline-danger set-remove" title="Hapus set ini"><i class="bi bi-x-lg"></i></button>
        </div>`;
    }
    // Beri nomor "Set 1..n"; tombol hapus disembunyikan bila tinggal 1 set.
    function renumberSets(card) {
        const rows = card.querySelectorAll('.set-row');
        rows.forEach((r, i) => {
            r.querySelector('.set-no').textContent = 'Set ' + (i + 1);
            r.querySelector('.set-remove').style.visibility = rows.length > 1 ? '' : 'hidden';
        });
    }

    // Satu kartu gerakan di live session.
    function exCardHtml(x, i) {
        return `
            <div class="ex-row position-relative" data-i="${i}" data-name="${esc(x.name)}" data-equipment="${esc(x.equipment)}" data-variation="${esc(x.variation ?? '')}" data-sets-reps="${esc(x.sets_reps)}" data-timed="${x.timed ? '1' : ''}">
                ${(EXERCISE_MEDIA[mvKey(x.name)] || EQUIPMENT_IMAGES[x.equipment]) ? `<div class="position-absolute top-0 end-0 m-2 d-flex gap-1">${EXERCISE_MEDIA[mvKey(x.name)] ? `<button type="button" class="btn btn-soft btn-sm" title="Lihat contoh gerakan" data-mv-play="${esc(x.name)}"><i class="bi bi-play-circle"></i></button>` : ''}${EQUIPMENT_IMAGES[x.equipment] ? `<button type="button" class="btn btn-soft btn-sm" title="Lihat foto alat" data-eq-photo="${esc(x.equipment)}"><i class="bi bi-eye"></i></button>` : ''}</div>` : ''}
                <div class="fw-bold">${esc(x.name)}${x.extra ? ' <span class="badge rounded-pill" style="background:var(--pink)">Tambahan</span>' : ''}</div>
                <div class="small text-secondary mb-2 ex-target">Target ${esc(x.sets_reps)}${x.target_kg > 0 ? ' &middot; ' + esc(x.target_kg) + ' kg' : ''} &middot; ${esc(x.equipment)}</div>
                ${muscleLine(x.name)}${benchLine(x.name)}
                ${(x.variations && x.variations.length > 1) ? `<div class="d-flex flex-wrap align-items-center gap-1 mb-2"><span class="small text-secondary me-1">Variasi:</span>${x.variations.map(v => `<button type="button" class="btn btn-sm ${v.label === x.variation ? 'btn-pink' : 'btn-soft'}" data-var-pick="${esc(v.label)}">${esc(v.label)}</button>`).join('')}</div>` : ''}
                ${x.last ? `<div class="small text-secondary mb-2"><i class="bi bi-clock-history"></i> Terakhir${x.last.via ? ` (${esc(x.last.via)})` : (x.last.variation ? ` (${esc(x.last.variation)})` : '')} ${esc(x.last.date_label)}${x.last.per_set ? ' (S = Set)' : ''}: ${esc(x.last.label)}</div>` : ''}
                <div class="set-rows">
                    ${Array.from({ length: Math.min(Math.max(x.default_sets || 3, 1), 8) }, () => setRowHtml(x.default_reps ?? '', x.target_kg || 0, !!x.timed)).join('')}
                </div>
                <button type="button" class="btn btn-soft btn-sm w-100 mt-2 add-set-btn"><i class="bi bi-plus-circle"></i> Tambah Set</button>
                ${live && ((x.in_program && live.program_id) || x.extra) ? `<button type="button" class="btn btn-soft btn-sm w-100 mt-2 swap-ex-btn"><i class="bi bi-arrow-repeat"></i> Ganti Gerakan</button>` : ''}
                <button type="button" class="btn btn-sm btn-outline-secondary w-100 mt-2 skip-ex-btn"><i class="bi bi-skip-forward"></i> Lewati Gerakan Ini</button>
                <div class="tip mt-2">💡 ${esc(x.tip)}</div>
            </div>`;
    }

    // Draf sesi live disimpan otomatis di HP ini per jadwal: tataan gerakan dari
    // modal rencana + input repetisi/beban per set + gerakan dilewati + catatan.
    // Refresh kepencet di tengah ngajar tidak lagi mengembalikan sesi ke setelan
    // program awal. Draf hanya dipakai untuk sesi yang sama (started_at sama),
    // terhapus begitu sesi selesai atau dibatalkan.
    const liveStore = {
        key: id => 'gymLiveDraft:' + id,
        load(id) { try { const raw = localStorage.getItem(this.key(id)); return raw ? JSON.parse(raw) : null; } catch (e) { return null; } },
        save() {
            if (!live) return;
            try {
                const cards = [...document.querySelectorAll('#liveExercises .ex-row')].map(r => ({
                    skipped: r.classList.contains('ex-skipped'),
                    detail: [...r.querySelectorAll('.set-row')].map(sr => ({
                        reps: sr.querySelector('.set-reps').value,
                        kg: sr.querySelector('.set-kg').value,
                    })),
                }));
                localStorage.setItem(this.key(live.id), JSON.stringify({
                    started_at: live.started_at, planned: !!live.planned,
                    exercises: live.exercises, cards,
                    note: document.getElementById('liveNote').value,
                }));
            } catch (e) {}
        },
        clear(id) { try { localStorage.removeItem(this.key(id)); } catch (e) {} },
    };
    // Simpan setiap perubahan di panel live (input, tambah/hapus set, lewati,
    // variasi, ganti/tambah gerakan) sesaat setelah handler aslinya jalan.
    document.getElementById('liveExercises').addEventListener('input', () => liveStore.save());
    document.getElementById('liveExercises').addEventListener('click', () => setTimeout(() => liveStore.save(), 0));
    document.getElementById('liveNote').addEventListener('input', () => liveStore.save());

    function openLive(s) {
        s.exercises = (s.exercises || []).map(x => ({ ...x, in_program: true }));
        const draft = liveStore.load(s.id);
        const restored = draft && draft.started_at === s.started_at && Array.isArray(draft.exercises) && draft.exercises.length;
        if (restored) {
            s.exercises = draft.exercises;
            s.planned = !!draft.planned;
        }
        live = s;
        document.getElementById('liveClient').textContent = s.client_name;
        document.getElementById('liveProgram').textContent = s.program_label || 'Latihan bebas';
        document.getElementById('liveNote').value = restored ? (draft.note || '') : '';
        document.getElementById('liveExercises').innerHTML = (s.exercises.length ? s.exercises : []).map((x, i) => exCardHtml(x, i)).join('') || '<div class="text-secondary text-center py-3">Jadwal ini belum punya program gerakan.</div>';
        if (restored && Array.isArray(draft.cards)) {
            document.querySelectorAll('#liveExercises .ex-row').forEach((card, i) => {
                const saved = draft.cards[i];
                if (!saved) return;
                if (Array.isArray(saved.detail) && saved.detail.length) {
                    card.querySelector('.set-rows').innerHTML = saved.detail
                        .map(d => setRowHtml(d.reps ?? '', d.kg ?? 0, card.dataset.timed === '1')).join('');
                }
                if (saved.skipped) {
                    card.classList.add('ex-skipped');
                    card.querySelectorAll('input').forEach(inp => inp.disabled = true);
                    const sk = card.querySelector('.skip-ex-btn');
                    if (sk) sk.innerHTML = '<i class="bi bi-arrow-counterclockwise"></i> Batal Lewati (gerakan tidak disimpan)';
                }
            });
        }
        panel.querySelectorAll('.ex-row').forEach(renumberSets);
        liveStore.save();
        panel.classList.add('show');
        document.body.style.overflow = 'hidden';
        let start = new Date(s.started_at).getTime();
        if (!Number.isFinite(start)) start = Date.now(); // started_at tidak valid: jangan sampai stopwatch menampilkan NaN
        clearInterval(timer);
        const tick = () => {
            const sec = Math.max(0, Math.floor((Date.now() - start) / 1000));
            const sw = document.getElementById('stopwatch'); if (!sw) return clearInterval(timer);
            sw.textContent = `${pad(Math.floor(sec / 3600))}:${pad(Math.floor(sec % 3600 / 60))}:${pad(sec % 60)}`;
        };
        tick(); timer = setInterval(tick, 1000);
        showBanner();
    }
    function closeLive() { panel.classList.remove('show'); document.body.style.overflow = ''; }

    // Lihat foto alat (hanya muncul bila alatnya punya foto). Dipakai sesi live & modal rencana.
    function showEquipmentPhoto(eqName) {
        const url = EQUIPMENT_IMAGES[eqName]; if (!url) return;
        document.getElementById('equipmentImageTitle').textContent = 'Foto ' + eqName;
        document.getElementById('equipmentImageImg').src = url;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('equipmentImageModal')).show();
    }
    document.getElementById('liveExercises').addEventListener('click', e => {
        const b = e.target.closest('[data-eq-photo]'); if (b) showEquipmentPhoto(b.dataset.eqPhoto);
    });

    // Lihat contoh gerakan (hanya muncul bila gerakannya punya media). Dipakai sesi live & modal rencana.
    function showExerciseMedia(exName) {
        const m = EXERCISE_MEDIA[mvKey(exName)]; if (!m) return;
        document.getElementById('exerciseMediaTitle').textContent = 'Gerakan ' + exName;
        const cr = document.getElementById('exerciseMediaCredit');
        if (m.credit) { cr.textContent = m.credit; cr.classList.remove('d-none'); } else { cr.textContent = ''; cr.classList.add('d-none'); }
        const vid = document.getElementById('exerciseMediaVideo'), img = document.getElementById('exerciseMediaImg');
        if (m.kind === 'video') { img.classList.add('d-none'); img.removeAttribute('src'); vid.classList.remove('d-none'); vid.src = m.url; vid.play().catch(() => {}); }
        else { vid.classList.add('d-none'); vid.pause(); vid.removeAttribute('src'); img.classList.remove('d-none'); img.src = m.url; }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('exerciseMediaModal')).show();
    }
    document.getElementById('liveExercises').addEventListener('click', e => {
        const b = e.target.closest('[data-mv-play]'); if (b) showExerciseMedia(b.dataset.mvPlay);
    });
    // Tombol yang sama di modal rencana sebelum mulai.
    document.getElementById('planList').addEventListener('click', e => {
        const eq = e.target.closest('[data-eq-photo]'); if (eq) { showEquipmentPhoto(eq.dataset.eqPhoto); return; }
        const mv = e.target.closest('[data-mv-play]'); if (mv) showExerciseMedia(mv.dataset.mvPlay);
    });

    // Modal contoh gerakan ditutup: hentikan video agar tidak tetap berputar di latar.
    document.getElementById('exerciseMediaModal').addEventListener('hidden.bs.modal', () => {
        const vid = document.getElementById('exerciseMediaVideo');
        vid.pause(); vid.removeAttribute('src'); vid.load();
        document.getElementById('exerciseMediaImg').removeAttribute('src');
    });

    // Tambah/kurang baris set per gerakan, fleksibel mengikuti kekuatan klien hari itu.
    // Baris baru menyalin repetisi & beban baris terakhir; minimal tersisa 1 set.
    document.getElementById('liveExercises').addEventListener('click', e => {
        const sw = e.target.closest('.swap-ex-btn');
        if (sw) {
            // Gerakan dari program: pengganti tersimpan ke program di server.
            // Gerakan tambahan khusus sesi: pengganti hanya berlaku di sesi ini.
            // Keduanya menggambar ulang kartu dengan target baru (baris set mulai dari default lagi).
            const card = sw.closest('.ex-row');
            const idx = +card.dataset.i;
            if (live.exercises[idx]?.extra || live.planned) openSwapLocal(idx);
            else openSwap(live.program_id, idx, (exercise) => replaceLiveCard(idx, exercise));
            return;
        }
        const sk = e.target.closest('.skip-ex-btn');
        if (sk) {
            // Lewati gerakan: kartu meredup, input mati, dan gerakan tidak ikut disimpan saat sesi selesai
            // (mis. klien hanya kuat 4 dari 5-6 gerakan hari itu).
            const card = sk.closest('.ex-row');
            const on = card.classList.toggle('ex-skipped');
            card.querySelectorAll('input').forEach(i => i.disabled = on);
            sk.innerHTML = on
                ? '<i class="bi bi-arrow-counterclockwise"></i> Batal Lewati (gerakan tidak disimpan)'
                : '<i class="bi bi-skip-forward"></i> Lewati Gerakan Ini';
            return;
        }
        const add = e.target.closest('.add-set-btn');
        if (add) {
            const card = add.closest('.ex-row'), rows = card.querySelector('.set-rows');
            const last = rows.lastElementChild;
            rows.insertAdjacentHTML('beforeend', setRowHtml(
                last ? last.querySelector('.set-reps').value : '',
                last ? last.querySelector('.set-kg').value : 0,
                card.dataset.timed === '1'));
            renumberSets(card);
            return;
        }
        const rm = e.target.closest('.set-remove');
        if (rm) {
            const card = rm.closest('.ex-row');
            if (card.querySelectorAll('.set-row').length > 1) {
                rm.closest('.set-row').remove();
                renumberSets(card);
            }
        }
    });

    // --- Pemilih gerakan: daftar ringkas, ketuk gerakan untuk detailnya dulu baru pilih (16 Des 2026) ---
    const pickSearchHtml = () => `<div class="input-group mb-2"><span class="input-group-text" style="background:#fff"><i class="bi bi-search"></i></span><input type="text" class="form-control" placeholder="Cari gerakan atau ototnya..." data-pick-search autocomplete="off"></div>`;
    const pickBadge = a => a.match ? `<span class="badge rounded-pill flex-shrink-0" style="background:${a.match === 'Sangat sesuai' ? '#16a34a' : a.match === 'Sesuai' ? 'var(--pink)' : '#9ca3af'}">${esc(a.match)}</span>` : '';
    const pickItemHtml = (a, attr) => `<button type="button" class="btn btn-soft w-100 text-start mb-2" ${attr}="${esc(a.name)}" data-pick-item>
        <span class="d-flex justify-content-between align-items-center gap-2"><span class="fw-bold">${esc(a.name)}</span>${pickBadge(a)}</span>
        <span class="small text-secondary d-block">${a.area ? esc(a.area) + ' &middot; ' : ''}${esc(a.equipment)}</span>
        ${a.muscle ? `<span class="small d-block" style="color:var(--pink-dark)">🎯 Melatih: ${esc(a.muscle)}</span>` : ''}
        <span class="small text-secondary d-block">Ketuk untuk lihat detailnya &rsaquo;</span></button>`;
    const pickGroupsHtml = (alternatives, attr) => {
        const sesuai = alternatives.filter(a => !a.match || a.match !== 'Satu area');
        const lain = alternatives.filter(a => a.match === 'Satu area');
        let h = sesuai.length ? `<div class="fw-bold small mt-2 mb-1">Paling sesuai, ototnya sama</div>` + sesuai.map(a => pickItemHtml(a, attr)).join('') : '';
        h += lain.length ? `<div class="fw-bold small mt-3 mb-1">Pilihan lain satu area</div>` + lain.map(a => pickItemHtml(a, attr)).join('') : '';
        return h;
    };
    const pickDetailHtml = (a, pickAttr, backKind) => `<div class="ex-row mb-3">
        <div class="d-flex justify-content-between align-items-center gap-2"><div class="fw-bold fs-5">${esc(a.name)}</div>${pickBadge(a)}</div>
        ${a.area ? `<div class="small text-secondary">Area: ${esc(a.area)}</div>` : ''}
        ${a.muscle ? `<div class="mt-2" style="color:var(--pink-dark)">🎯 <b>Melatih:</b> ${esc(a.muscle)}</div>` : ''}
        <div class="small mt-2">Alat: <b>${esc(a.equipment)}</b></div>
        <div class="small">Target: <b>${esc(a.sets_reps)}${a.target_kg > 0 ? ' &middot; ' + esc(a.target_kg) + ' kg' : ''}</b></div>
        ${a.bench ? `<div class="small">🪑 Bench: ${esc(a.bench)}</div>` : ''}
        ${(a.variations && a.variations.length > 1) ? `<div class="small mt-2">Variasi alat: ${a.variations.map(v => `<span class="badge rounded-pill text-bg-light border me-1">${esc(v.label)}</span>`).join('')}</div>` : ''}
        ${a.tip ? `<div class="small mt-2">💡 ${esc(a.tip)}</div>` : ''}
        ${a.last ? `<div class="small text-secondary mt-2">Terakhir ${esc(a.last.date_label)}: ${esc(a.last.label)}</div>` : ''}
        </div>
        <button type="button" class="btn btn-pink w-100 mb-2" ${pickAttr}="${esc(a.name)}">Pilih Gerakan Ini</button>
        <button type="button" class="btn btn-soft w-100" data-pick-back="${backKind}">&lsaquo; Kembali ke Daftar</button>`;
    document.addEventListener('input', e => {
        const inp = e.target.closest('[data-pick-search]'); if (!inp) return;
        const q = inp.value.trim().toLowerCase();
        inp.closest('.modal-body').querySelectorAll('[data-pick-item]').forEach(b => {
            b.style.display = !q || b.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });

    // --- Ganti Gerakan: ganti SATU gerakan dengan gerakan lain satu area otot (bukan generate ulang) ---
    // Dua mode: 'program' (gerakan dari program, pengganti tersimpan ke program di server) dan
    // 'local' (gerakan tambahan khusus sesi, pengganti hanya berlaku di sesi ini).
    let swapCtx = null;
    function replaceLiveCard(idx, exercise) {
        const old = live.exercises[idx] || {};
        const m = String(exercise.sets_reps || '').match(/(\d+)\s*x\s*(.+)/i);
        const nx = { ...exercise, default_sets: m ? +m[1] : 3, default_reps: m ? m[2].trim() : '', in_program: !!old.in_program, extra: !!old.extra };
        live.exercises[idx] = nx;
        const card = document.querySelector(`#liveExercises .ex-row[data-i="${idx}"]`);
        if (!card) return;
        const tmp = document.createElement('div');
        tmp.innerHTML = exCardHtml(nx, idx);
        const fresh = tmp.firstElementChild;
        card.replaceWith(fresh);
        renumberSets(fresh);
    }
    function renderSwapOptions(cur, alternatives) {
        let html = cur ? `<div class="small text-secondary mb-1">Gerakan sekarang:</div><div class="ex-row mb-3"><div class="fw-bold">${esc(cur.name)}</div><div class="small">${esc(cur.sets_reps)} &middot; ${esc(cur.equipment)}</div>${cur.muscle ? `<div class="small" style="color:var(--pink-dark)">\u{1F3AF} Melatih: ${esc(cur.muscle)}</div>` : ''}</div><div class="small text-secondary mb-1">Pilih pengganti (otot yang sama, alat yang tersedia):</div>` : '';
        html += alternatives.length ? pickSearchHtml() + pickGroupsHtml(alternatives, 'data-swap-detail')
            : '<div class="text-center text-secondary py-3">Belum ada gerakan alternatif lain untuk otot ini dengan alat yang tersedia.</div>';
        html += `<div class="mt-3"><div data-swap-ai-list></div>
                <button type="button" class="btn btn-pink w-100" data-swap-ai>✨ Buatkan gerakan baru dengan AI</button>
                <div class="small text-secondary mt-1 text-center">AI membuat satu gerakan baru khusus posisi ini: otot yang sama, alat yang tersedia, beda dari yang sudah ada. Ketuk lagi untuk variasi lain.</div></div>`;
        return html;
    }
    async function openSwap(programId, index, onDone) {
        swapCtx = { mode: 'program', programId, index, onDone, shown: [], aiByName: {}, libraryByName: {} };
        const body = document.getElementById('swapExerciseBody');
        document.getElementById('swapExerciseTitle').textContent = 'Ganti Gerakan';
        body.innerHTML = '<div class="text-center text-secondary py-4"><span class="spinner-border spinner-border-sm"></span> Mencari gerakan pengganti...</div>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('swapExerciseModal')).show();
        try {
            const d = await api(`/program/${programId}/gerakan/${index}/alternatif`);
            if (!swapCtx) return;
            swapCtx.shown = [d.current?.name, ...d.alternatives.map(a => a.name)].filter(Boolean);
            swapCtx.libraryByName = Object.fromEntries(d.alternatives.map(a => [a.name, a]));
            body.innerHTML = renderSwapOptions(d.current, d.alternatives);
        } catch (err) {
            body.innerHTML = '<div class="text-center text-danger py-4">Pengganti belum bisa dimuat. Coba lagi ya.</div>';
        }
    }
    async function openSwapLocal(idx) {
        const cur = live.exercises[idx];
        swapCtx = { mode: 'local', clientId: live.client_id, area: null, shown: [], aiByName: {}, libraryByName: {}, onDone: (exercise) => replaceLiveCard(idx, exercise) };
        const body = document.getElementById('swapExerciseBody');
        document.getElementById('swapExerciseTitle').textContent = 'Ganti Gerakan';
        body.innerHTML = '<div class="text-center text-secondary py-4"><span class="spinner-border spinner-border-sm"></span> Mencari gerakan pengganti...</div>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('swapExerciseModal')).show();
        try {
            const d = await api('/gerakan/alternatif-nama', 'POST', { client_id: live.client_id, name: cur.name, exclude: live.exercises.map(x => x.name) });
            if (!swapCtx) return;
            swapCtx.area = d.area;
            swapCtx.shown = [cur.name, ...d.alternatives.map(a => a.name)];
            swapCtx.libraryByName = Object.fromEntries(d.alternatives.map(a => [a.name, a]));
            body.innerHTML = renderSwapOptions(cur, d.alternatives);
        } catch (err) {
            body.innerHTML = '<div class="text-center text-danger py-4">Pengganti belum bisa dimuat. Coba lagi ya.</div>';
        }
    }
    // --- Variasi alat: satu gerakan dasar, alatnya dipilih saat sesi (chip di kartu live & modal rencana) ---
    document.getElementById('liveExercises').addEventListener('click', e => {
        const chip = e.target.closest('[data-var-pick]');
        if (!chip || !live) return;
        const card = chip.closest('.ex-row');
        const x = live.exercises[+card.dataset.i];
        const v = x?.variations?.find(v => v.label === chip.dataset.varPick);
        if (!x || !v) return;
        x.variation = v.label;
        x.equipment = v.equipment;
        if (v.target_kg > 0) x.target_kg = v.target_kg;
        card.dataset.variation = v.label;
        card.dataset.equipment = v.equipment;
        card.querySelectorAll('[data-var-pick]').forEach(c => {
            c.classList.toggle('btn-pink', c.dataset.varPick === v.label);
            c.classList.toggle('btn-soft', c.dataset.varPick !== v.label);
        });
        const tl = card.querySelector('.ex-target');
        if (tl) tl.innerHTML = `Target ${esc(x.sets_reps)}${x.target_kg > 0 ? ' &middot; ' + esc(x.target_kg) + ' kg' : ''} &middot; ${esc(x.equipment)}`;
        const eqBtn = card.querySelector('[data-eq-photo]');
        if (eqBtn) eqBtn.dataset.eqPhoto = v.equipment;
    });
    document.getElementById('planList').addEventListener('click', e => {
        const chip = e.target.closest('[data-plan-var]');
        if (!chip || !planCtx) return;
        const x = planCtx.exercises[+chip.dataset.planVar];
        const v = x?.variations?.find(v => v.label === chip.dataset.varLabel);
        if (!x || !v) return;
        x.variation = v.label;
        x.equipment = v.equipment;
        if (v.target_kg > 0) x.target_kg = v.target_kg;
        renderPlan();
    });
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
                const d = swapCtx.mode === 'local'
                    ? await api('/gerakan/generate-area', 'POST', { client_id: swapCtx.clientId, area: swapCtx.area, exclude: [...(swapCtx.excludeNames ? swapCtx.excludeNames() : live.exercises.map(x => x.name)), ...(swapCtx.shown || [])] })
                    : await api(`/program/${swapCtx.programId}/gerakan/${swapCtx.index}/alternatif-ai`, 'POST', { exclude: swapCtx.shown || [] });
                const a = d.exercise;
                (swapCtx.aiByName ??= {})[a.name] = a;
                (swapCtx.shown ??= []).push(a.name);
                document.querySelector('#swapExerciseBody [data-swap-ai-list]').insertAdjacentHTML('afterbegin', `
                <button type="button" class="btn btn-soft w-100 text-start mb-2" data-swap-detail-ai="${esc(a.name)}" data-pick-item>
                    <span class="fw-bold d-block">${esc(a.name)} <span class="badge rounded-pill" style="background:var(--pink)">Baru dari AI</span></span>
                    <span class="small text-secondary">${esc(a.sets_reps)}${a.target_kg > 0 ? ' &middot; ' + esc(a.target_kg) + ' kg' : ''} &middot; ${esc(a.equipment)}</span>${a.muscle ? `<span class="small d-block" style="color:var(--pink-dark)">\u{1F3AF} Melatih: ${esc(a.muscle)}</span>` : ''}${a.bench ? `<span class="small d-block text-secondary">🪑 Bench: ${esc(a.bench)}</span>` : ''}
                </button>`);
            } catch (err) { toast(err.message || 'AI belum bisa membuat gerakan baru.', 'danger'); }
            aiBtn.disabled = false; aiBtn.innerHTML = label;
            return;
        }
        const bAi = e.target.closest('[data-swap-pick-ai]');
        const b = e.target.closest('[data-swap-pick]');
        if ((!b && !bAi) || !swapCtx) return;
        const ctx = swapCtx;
        const btn = bAi || b;
        btn.disabled = true;
        if (ctx.mode === 'local') {
            // Khusus sesi: cukup gambar ulang kartunya, tidak ada yang disimpan ke program.
            const exercise = bAi ? ctx.aiByName[bAi.dataset.swapPickAi] : ctx.libraryByName[b.dataset.swapPick];
            if (!exercise) { btn.disabled = false; return; }
            swapCtx = null;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('swapExerciseModal')).hide();
            toast(`Gerakan diganti jadi ${exercise.name} ✨`);
            ctx.onDone(exercise);
            return;
        }
        try {
            const payload = bAi ? { exercise: ctx.aiByName[bAi.dataset.swapPickAi] } : { name: b.dataset.swapPick };
            const res = await api(`/program/${ctx.programId}/gerakan/${ctx.index}`, 'PATCH', payload);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('swapExerciseModal')).hide();
            toast(res.message);
            if (ctx.onDone) ctx.onDone(res.exercise, res.exercises);
        } catch (err) { toast(err.message || 'Gagal mengganti gerakan.', 'danger'); btn.disabled = false; }
        swapCtx = null;
    });

    // --- Rencana gerakan hari ini: klik Mulai membuka modal penataan dulu (khusus sesi ini) ---
    // Daftar kerja di memori saja; program TIDAK berubah. Tombol Mulai Sesi di modal inilah
    // yang memanggil endpoint mulai, lalu panel live dibuka memakai daftar hasil tataan
    // (live.planned = true, sehingga Ganti Gerakan di tengah sesi juga bersifat lokal).
    let planCtx = null;
    let planSortable = null;
    // Draf rencana disimpan otomatis di HP ini per jadwal, jadi tataan tidak hilang
    // saat modal ditutup lalu dibuka lagi. Draf hanya dipakai bila daftar bawaan
    // program belum berubah sejak draf dibuat (sidik jarinya sama); draf terhapus
    // begitu sesinya dimulai, atau bila tataannya dikembalikan persis ke bawaan.
    const planStore = {
        key: id => 'gymPlanDraft:' + id,
        load(id) { try { const raw = localStorage.getItem(this.key(id)); return raw ? JSON.parse(raw) : null; } catch (e) { return null; } },
        save(id, base, exercises) { try { localStorage.setItem(this.key(id), JSON.stringify({ base, exercises })); } catch (e) {} },
        clear(id) { try { localStorage.removeItem(this.key(id)); } catch (e) {} },
    };
    const planFingerprint = exercises => JSON.stringify((exercises || []).map(x => [x.name, x.sets_reps, x.target_kg ?? 0, x.timed ? 1 : 0, x.variation ?? '']));
    async function openPlan(scheduleId) {
        const s = await api(`/jadwal/${scheduleId}/rencana`);
        planCtx = { scheduleId, clientId: s.client_id, exercises: (s.exercises || []).map(x => ({ ...x })), base: planFingerprint(s.exercises || []) };
        let restored = false;
        const draft = planStore.load(scheduleId);
        if (draft && draft.base === planCtx.base && Array.isArray(draft.exercises) && draft.exercises.length) {
            planCtx.exercises = draft.exercises.map(x => ({ ...x }));
            restored = true;
        }
        document.getElementById('planTitle').textContent = 'Latihan ' + s.client_name;
        document.getElementById('planSub').textContent = s.program_label || 'Latihan bebas';
        renderPlan();
        document.getElementById('planDraftNote').classList.toggle('d-none', !restored);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('planModal')).show();
    }
    function renderPlan() {
        const list = document.getElementById('planList');
        list.innerHTML = planCtx.exercises.map((x, i) => `
            <div class="ex-row" data-index="${i}">
                <span class="ex-grip float-start" title="Tahan dan geser untuk mengubah urutan"><i class="bi bi-grip-vertical"></i></span>
                <div class="float-end d-flex gap-1">
                    ${EXERCISE_MEDIA[mvKey(x.name)] ? `<button type="button" class="btn btn-soft btn-sm" title="Lihat contoh gerakan" data-mv-play="${esc(x.name)}"><i class="bi bi-play-circle"></i></button>` : ''}${EQUIPMENT_IMAGES[x.equipment] ? `<button type="button" class="btn btn-soft btn-sm" title="Lihat foto alat" data-eq-photo="${esc(x.equipment)}"><i class="bi bi-eye"></i></button>` : ''}
                    <button type="button" class="btn btn-soft btn-sm" title="Edit target gerakan ini untuk hari ini" data-plan-edit="${i}"><i class="bi bi-pencil"></i></button>
                    <button type="button" class="btn btn-soft btn-sm" title="Ganti gerakan ini untuk hari ini" data-plan-swap="${i}"><i class="bi bi-arrow-repeat"></i></button>
                    <button type="button" class="btn btn-soft btn-sm" title="Hapus gerakan ini dari sesi hari ini" data-plan-del="${i}"><i class="bi bi-trash"></i></button>
                </div>
                <div class="fw-bold">${esc(x.name)}${x.timed ? ' <span class="badge rounded-pill" style="background:var(--pink)">Durasi</span>' : ''}</div>
                <div class="small text-secondary">Target ${esc(x.sets_reps)}${x.target_kg > 0 ? ' &middot; ' + esc(x.target_kg) + ' kg' : ''} &middot; ${esc(x.equipment)}</div>
                ${muscleLine(x.name)}${benchLine(x.name)}
                ${(x.variations && x.variations.length > 1) ? `<div class="d-flex flex-wrap align-items-center gap-1 mt-1"><span class="small text-secondary me-1">Variasi:</span>${x.variations.map(v => `<button type="button" class="btn btn-sm ${v.label === x.variation ? 'btn-pink' : 'btn-soft'}" data-plan-var="${i}" data-var-label="${esc(v.label)}">${esc(v.label)}</button>`).join('')}</div>` : ''}
                ${x.last ? `<div class="small text-secondary"><i class="bi bi-clock-history"></i> Terakhir${x.last.via ? ` (${esc(x.last.via)})` : (x.last.variation ? ` (${esc(x.last.variation)})` : '')} ${esc(x.last.date_label)}${x.last.per_set ? ' (S = Set)' : ''}: ${esc(x.last.label)}</div>` : ''}
                ${x.tip ? `<div class="tip">💡 ${esc(x.tip)}</div>` : ''}
            </div>`).join('') || '<div class="text-center text-secondary py-3">Belum ada gerakan untuk hari ini. Tambah dulu ya lewat tombol di bawah.</div>';
        document.getElementById('planStartBtn').disabled = planCtx.exercises.length === 0;
        if (planSortable) { planSortable.destroy(); planSortable = null; }
        if (window.Sortable && planCtx.exercises.length > 1) {
            planSortable = Sortable.create(list, {
                handle: '.ex-grip', animation: 150, ghostClass: 'ex-ghost',
                onEnd: (evt) => {
                    if (evt.oldIndex === evt.newIndex) return;
                    const [mv] = planCtx.exercises.splice(evt.oldIndex, 1);
                    planCtx.exercises.splice(evt.newIndex, 0, mv);
                    renderPlan();
                }
            });
        }
        // Simpan draf otomatis: tataan yang berbeda dari bawaan program disimpan di HP,
        // tataan yang kembali persis ke bawaan menghapus drafnya.
        if (planFingerprint(planCtx.exercises) === planCtx.base) planStore.clear(planCtx.scheduleId);
        else planStore.save(planCtx.scheduleId, planCtx.base, planCtx.exercises);
    }
    function openPlanEdit(i) {
        const x = planCtx.exercises[i];
        document.getElementById('planEditTitle').textContent = 'Edit Target: ' + x.name;
        document.getElementById('planEditIndex').value = i;
        document.getElementById('planEditSetsReps').value = x.sets_reps || '';
        document.getElementById('planEditKg').value = x.target_kg || 0;
        document.getElementById('planEditKgWrap').style.display = x.timed ? 'none' : '';
        document.getElementById('planEditSrWrap').style.display = x.timed ? 'none' : '';
        document.getElementById('planEditTimedWrap').classList.toggle('d-none', !x.timed);
        if (x.timed) {
            const m = String(x.sets_reps || '').match(/(\d+)\s*x\s*(\d+)/i);
            document.getElementById('planEditSets').value = m ? m[1] : 3;
            document.getElementById('planEditSecs').value = m ? m[2] : 45;
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('planEditModal')).show();
    }
    document.getElementById('planEditSave').addEventListener('click', () => {
        if (!planCtx) return;
        const i = +document.getElementById('planEditIndex').value;
        if (planCtx.exercises[i].timed) {
            // Gerakan berbasis waktu: durasi diatur eksplisit per set dalam detik.
            const sets = Math.min(Math.max(parseInt(document.getElementById('planEditSets').value) || 3, 1), 10);
            const secs = Math.max(parseInt(document.getElementById('planEditSecs').value) || 45, 1);
            planCtx.exercises[i].sets_reps = `${sets} x ${secs} detik`;
        } else {
            const sr = document.getElementById('planEditSetsReps').value.trim();
            if (sr) planCtx.exercises[i].sets_reps = sr;
            planCtx.exercises[i].target_kg = parseFloat(document.getElementById('planEditKg').value) || 0;
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('planEditModal')).hide();
        renderPlan();
    });
    document.getElementById('planList').addEventListener('click', async e => {
        if (!planCtx) return;
        const ed = e.target.closest('[data-plan-edit]');
        if (ed) { openPlanEdit(+ed.dataset.planEdit); return; }
        const sw = e.target.closest('[data-plan-swap]');
        if (sw) { openSwapPlan(+sw.dataset.planSwap); return; }
        const del = e.target.closest('[data-plan-del]');
        if (del) {
            const i = +del.dataset.planDel;
            const x = planCtx.exercises[i];
            if (await confirmModal({ title: 'Hapus dari sesi hari ini?', text: `${x.name} tidak jadi dilakukan hari ini. Program latihannya tidak berubah.`, yes: 'Ya, hapus', icon: '🗑️', danger: true })) {
                planCtx.exercises.splice(i, 1);
                renderPlan();
            }
        }
    });
    // Ganti gerakan di modal rencana: mode lokal (sumber daftar = rencana, bukan sesi live).
    async function openSwapPlan(idx) {
        const cur = planCtx.exercises[idx];
        swapCtx = { mode: 'local', clientId: planCtx.clientId, area: null, shown: [], aiByName: {}, libraryByName: {},
            excludeNames: () => planCtx.exercises.map(x => x.name),
            onDone: (exercise) => { planCtx.exercises[idx] = { ...exercise }; renderPlan(); } };
        const body = document.getElementById('swapExerciseBody');
        document.getElementById('swapExerciseTitle').textContent = 'Ganti Gerakan';
        body.innerHTML = '<div class="text-center text-secondary py-4"><span class="spinner-border spinner-border-sm"></span> Mencari gerakan pengganti...</div>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('swapExerciseModal')).show();
        try {
            const d = await api('/gerakan/alternatif-nama', 'POST', { client_id: planCtx.clientId, name: cur.name, exclude: planCtx.exercises.map(x => x.name) });
            if (!swapCtx) return;
            swapCtx.area = d.area;
            swapCtx.shown = [cur.name, ...d.alternatives.map(a => a.name)];
            swapCtx.libraryByName = Object.fromEntries(d.alternatives.map(a => [a.name, a]));
            body.innerHTML = renderSwapOptions(cur, d.alternatives);
        } catch (err) {
            body.innerHTML = '<div class="text-center text-danger py-4">Pengganti belum bisa dimuat. Coba lagi ya.</div>';
        }
    }
    document.getElementById('planAddBtn').addEventListener('click', () => {
        if (!planCtx) return;
        openAddExercise({
            clientId: planCtx.clientId,
            excludeNames: () => planCtx.exercises.map(x => x.name),
            onPick: async (exercise) => { planCtx.exercises.push({ ...exercise }); renderPlan(); toast(`${exercise.name} ditambahkan untuk hari ini ✨`); }
        });
    });
    document.getElementById('planStartBtn').addEventListener('click', async () => {
        if (!planCtx || !planCtx.exercises.length) return;
        const btn = document.getElementById('planStartBtn');
        btn.disabled = true;
        const label = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Memulai...';
        const beginSession = (s) => {
            s.exercises = planCtx.exercises.map(x => {
                const m = String(x.sets_reps || '').match(/(\d+)\s*x\s*(.+)/i);
                return { ...x, default_sets: m ? +m[1] : 3, default_reps: m ? m[2].trim() : '' };
            });
            s.planned = true;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('planModal')).hide();
            planStore.clear(planCtx.scheduleId);
            planCtx = null;
            openLive(s);
        };
        try {
            // Batas tunggu 30 detik: koneksi yang menggantung tidak boleh membuat
            // tombol muter selamanya (pernah kejadian sesi tidak mulai-mulai).
            const s = await Promise.race([
                api(`/jadwal/${planCtx.scheduleId}/mulai`, 'POST'),
                new Promise((_, reject) => setTimeout(() => reject(new Error('timeout')), 30000)),
            ]);
            beginSession(s);
            await load();
        } catch (err) {
            if (err.message === 'timeout') {
                // Bisa jadi sesi sebenarnya SUDAH dimulai di server, hanya responnya
                // yang tertahan di jalan. Cek sesi berjalan dulu sebelum menyerah.
                try {
                    const run = await api('/jadwal/berjalan');
                    if (run && planCtx && run.id === planCtx.scheduleId) { beginSession(run); await load(); return; }
                } catch (e) { /* abaikan, lanjut ke pesan gagal di bawah */ }
                toast('Koneksi lagi lambat, sesi belum dimulai. Coba tekan Mulai Sesi lagi ya.', 'danger');
            } else {
                toast(err.message, 'danger');
            }
            btn.disabled = false;
            btn.innerHTML = label;
        }
    });

    // --- Tambah Gerakan khusus sesi ini: pilih area otot, lalu pilih dari pustaka atau buat dengan AI ---
    const ADD_AREAS = ['Bokong (Glutes)', 'Kaki & Paha', 'Dada (Chest)', 'Punggung (Back)', 'Lengan & Bahu', 'Perut & Pinggang', 'Seluruh Tubuh'];
    let addCtx = null;
    function openAddExercise({ clientId, excludeNames, onPick }) {
        addCtx = { clientId, excludeNames, onPick, area: null, shown: [], aiByName: {}, libraryByName: {} };
        document.getElementById('addAreaChips').innerHTML = ADD_AREAS.map(a => `<button type="button" class="btn btn-soft btn-sm me-1 mb-1" data-add-area="${esc(a)}">${esc(a === 'Perut & Pinggang' ? 'Perut & Pinggang (Abs)' : a)}</button>`).join('');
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
                <button type="button" class="btn btn-soft w-100 text-start mb-2" data-add-detail-ai="${esc(a.name)}" data-pick-item>
                    <span class="fw-bold d-block">${esc(a.name)} <span class="badge rounded-pill" style="background:var(--pink)">Baru dari AI</span></span>
                    <span class="small text-secondary">${esc(a.sets_reps)}${a.target_kg > 0 ? ' &middot; ' + esc(a.target_kg) + ' kg' : ''} &middot; ${esc(a.equipment)}</span>${a.muscle ? `<span class="small d-block" style="color:var(--pink-dark)">\u{1F3AF} Melatih: ${esc(a.muscle)}</span>` : ''}${a.bench ? `<span class="small d-block text-secondary">🪑 Bench: ${esc(a.bench)}</span>` : ''}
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
    document.getElementById('addLiveExerciseBtn').addEventListener('click', () => {
        if (!live) return;
        openAddExercise({
            clientId: live.client_id,
            excludeNames: () => live.exercises.map(x => x.name),
            onPick: async (exercise) => {
                const m = String(exercise.sets_reps || '').match(/(\d+)\s*x\s*(.+)/i);
                const nx = { ...exercise, default_sets: m ? +m[1] : 3, default_reps: m ? m[2].trim() : '', extra: true };
                const container = document.getElementById('liveExercises');
                if (!container.querySelector('.ex-row')) container.innerHTML = '';
                live.exercises.push(nx);
                const idx = live.exercises.length - 1;
                container.insertAdjacentHTML('beforeend', exCardHtml(nx, idx));
                renumberSets(container.querySelector(`.ex-row[data-i="${idx}"]`));
                toast(`Gerakan ${exercise.name} ditambahkan ke sesi ini ✨`);
            }
        });
    });

    function showBanner() {
        const b = document.getElementById('runningBanner');
        b.classList.toggle('d-none', !live);
        if (live) document.getElementById('runningName').textContent = live.client_name;
    }
    document.getElementById('minimizeLive').onclick = closeLive;
    document.getElementById('resumeBtn').onclick = () => panel.classList.add('show');

    document.getElementById('finishBtn').onclick = async function () {
        if (!live || !(await confirmModal({ title: 'Selesaikan sesi?', text: 'Sesi akan ditutup, paket sesi klien berkurang 1, dan laporan dikirim ke WhatsApp klien.', yes: 'Ya, selesai & kirim', icon: '💖' }))) return;
        const btn = this; btn.disabled = true; btn.textContent = 'Menyimpan...';
        const performance = [...document.querySelectorAll('#liveExercises .ex-row')]
            .filter(r => !r.classList.contains('ex-skipped')) // gerakan yang dilewati tidak disimpan
            .map(r => {
            // Detail per set: tiap baris set menyumbang {reps, kg} sendiri.
            const detail = [...r.querySelectorAll('.set-row')].map(sr => ({
                reps: sr.querySelector('.set-reps').value.trim() || null,
                kg: parseFloat(sr.querySelector('.set-kg').value) || 0,
            }));
            return {
                name: r.dataset.name,
                equipment: r.dataset.equipment,
                variation: r.dataset.variation || null,
                ...(r.dataset.timed === '1' ? { timed: true } : {}),
                sets: detail.length || null,
                reps: detail.find(d => d.reps)?.reps ?? null,
                sets_reps: r.dataset.setsReps, // target program (cadangan)
                actual_kg: detail.reduce((m, d) => Math.max(m, d.kg), 0), // beban terberat (top set)
                sets_detail: detail,
            };
        })
            // Gerakan yang dikosongkan total (semua set tanpa repetisi dan tanpa beban) juga tidak disimpan.
            .filter(p => p.sets_detail.some(d => d.reps || d.kg > 0));
        try {
            const res = await api(`/jadwal/${live.id}/selesai`, 'POST', { performance, coach_note: document.getElementById('liveNote').value });
            const cl = CLIENTS.find(x => x.id == res.schedule.client_id);
            if (cl) { cl.remaining = res.schedule.client_remaining; if (cl.booked > 0) cl.booked--; }
            liveStore.clear(live.id);
            clearInterval(timer); live = null; closeLive(); showBanner();
            toast(res.message, res.wa_sent ? 'success' : 'warning');
            await load();
            // Kartu akhir sesi: PNG dari server langsung ditawarkan untuk disimpan/dibagikan.
            if (res.share_token) {
                const imgUrl = `/progress/${res.share_token}/gambar`;
                document.getElementById('sessionCardImg').src = imgUrl;
                const dl = document.getElementById('sessionCardDownload');
                dl.href = imgUrl; dl.setAttribute('download', 'kartu-sesi.png');
                document.getElementById('sessionCardOpen').href = `/progress/${res.share_token}`;
                const gradBtn = document.getElementById('sessionCardGrad');
                if (res.package_completed) {
                    gradBtn.href = `/progress/${res.share_token}/kelulusan`;
                    gradBtn.classList.remove('d-none');
                } else {
                    gradBtn.classList.add('d-none');
                }
                bootstrap.Modal.getOrCreateInstance(document.getElementById('sessionCardModal')).show();
            }
        } catch (err) { toast(err.message, 'danger'); }
        btn.disabled = false; btn.innerHTML = 'Selesai Sesi &amp; Kirim ke WA 💖';
    };

    document.getElementById('cancelLiveBtn').onclick = async function () {
        if (!live || !(await confirmModal({ title: 'Batalkan sesi ini?', text: 'Stopwatch direset dan beban yang sudah diisi hari ini tidak akan tersimpan. Sesi klien tidak berkurang dan tidak ada pesan WA yang dikirim.', yes: 'Ya, batalkan', no: 'Lanjut latihan', icon: '⚠️', danger: true }))) return;
        try {
            await api(`/jadwal/${live.id}/batal-mulai`, 'POST');
            toast('Sesi dibatalkan. Jadwal kembali seperti semula 🌸');
        } catch (err) {
            // Sesi sudah tidak ada di server (sudah selesai/dihapus): panel tetap ditutup supaya tidak nyangkut.
            toast('Sesi ini sudah tidak tercatat di server, panel ditutup ya 🌸');
        }
        liveStore.clear(live.id);
        clearInterval(timer); live = null; closeLive(); showBanner();
        await load();
    };

    // Lanjutkan sesi yang masih berjalan setelah refresh
    (async () => {
        await load();
        try { const r = await api('{{ route('jadwal.running') }}'); if (r && r.id && r.started_at) { openLive(r); closeLive(); } } catch (e) {}
    })();
})();
</script>
@endpush
