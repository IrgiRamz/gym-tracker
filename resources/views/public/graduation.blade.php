<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Kartu Selesai Paket {{ $client->name }} - GYM Tracker by Coach Neil</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --accent: #db2777; --accent-dark: #be185d; --soft: #fdf2f8; --ink: #172034; --muted: #71809a; }
        body.theme-navy { --accent: #1e40af; --accent-dark: #1e3a8a; --soft: #eff6ff; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; background: var(--soft); min-height: 100vh; display: flex; flex-direction: column; align-items: center; padding: 22px 14px 44px; color: var(--ink); }
        .hint { font-size: .85rem; font-weight: 600; color: var(--muted); margin-bottom: 14px; text-align: center; }
        /* Kartu PNG dari server (1080x1920): tampil persis seperti hasil unduhan di semua HP. */
        .card-img { width: 400px; max-width: 100%; border-radius: 20px; box-shadow: 0 18px 44px rgba(23, 32, 52, .18); display: block; background: #fff; }
        .variants { display: flex; gap: 8px; margin-top: 18px; width: 400px; max-width: 100%; }
        .variants a { flex: 1; text-align: center; text-decoration: none; font: 700 .85rem 'Plus Jakarta Sans', sans-serif; padding: 11px 4px; border-radius: 12px; background: #fff; color: var(--accent); border: 2px solid var(--accent); }
        .variants a.active { background: var(--accent); color: #fff; }
        .btn { margin-top: 12px; width: 400px; max-width: 100%; border: none; background: var(--accent); color: #fff; font: 800 1rem 'Plus Jakarta Sans', sans-serif; padding: 15px; border-radius: 16px; cursor: pointer; text-align: center; text-decoration: none; display: block; }
        .btn:active { background: var(--accent-dark); }
        .btn.ghost { background: #fff; color: var(--accent); border: 2px solid var(--accent); margin-top: 10px; }
        .ios-hint { margin-top: 14px; font-size: .78rem; color: var(--muted); text-align: center; max-width: 400px; line-height: 1.5; }
        .overlay-title { margin-top: 30px; font-weight: 800; font-size: 1rem; text-align: center; }
        .overlay-sub { margin-top: 6px; font-size: .82rem; color: var(--muted); text-align: center; max-width: 400px; line-height: 1.5; }
        .overlay-preview { margin-top: 14px; width: 400px; max-width: 100%; border-radius: 20px; padding: 16px 8px; background: linear-gradient(135deg, #475569, #0f172a); box-shadow: 0 18px 44px rgba(23, 32, 52, .18); }
        .overlay-preview img { width: 100%; display: block; }
        .ovariants { display: flex; gap: 8px; margin-top: 14px; width: 400px; max-width: 100%; }
        .ovariants button { flex: 1; font: 700 .85rem 'Plus Jakarta Sans', sans-serif; padding: 11px 4px; border-radius: 12px; background: #fff; color: var(--accent); border: 2px solid var(--accent); cursor: pointer; }
        .ovariants button.active { background: var(--accent); color: #fff; }
        .ov-wrap { display: flex; align-items: center; gap: 8px; width: 400px; max-width: 100%; margin-top: 14px; }
        .ov-nav { flex: 0 0 auto; width: 38px; height: 38px; border-radius: 50%; border: 2px solid var(--accent); background: #fff; color: var(--accent); font-size: 20px; font-weight: 800; cursor: pointer; line-height: 1; padding: 0; }
        .ov-strip { display: flex; gap: 10px; overflow-x: auto; scroll-snap-type: x mandatory; padding: 4px 2px; scrollbar-width: none; flex: 1; }
        .ov-strip::-webkit-scrollbar { display: none; }
        .ov-item { scroll-snap-align: center; flex: 0 0 auto; width: 148px; background: #fff; border: 2px solid #e5e7eb; border-radius: 14px; padding: 8px; cursor: pointer; font: inherit; }
        .ov-item.active { border-color: var(--accent); box-shadow: 0 6px 18px rgba(23, 32, 52, .12); }
        .ov-thumb { display: flex; align-items: center; justify-content: center; height: 108px; border-radius: 9px; background: linear-gradient(135deg, #475569, #0f172a); padding: 6px; overflow: hidden; }
        .ov-thumb img { max-width: 100%; max-height: 100%; display: block; }
        .ov-name { display: block; margin-top: 7px; font-size: .78rem; font-weight: 700; color: var(--ink); }
    </style>
</head>
<body class="{{ $client->gender === 'Pria' ? 'theme-navy' : '' }}">
    <div class="hint">Selamat, paket latihanmu selesai! 🎓 Pilih tampang kartunya ya</div>

    <img class="card-img" src="{{ route('progress.graduation.image', ['token' => $s->share_token, 'varian' => $variant]) }}" alt="Kartu selesai paket {{ $client->name }}">

    <div class="variants">
        <a href="{{ route('progress.graduation', ['token' => $s->share_token, 'varian' => 1]) }}" class="{{ $variant === 1 ? 'active' : '' }}">Klasik</a>
        <a href="{{ route('progress.graduation', ['token' => $s->share_token, 'varian' => 2]) }}" class="{{ $variant === 2 ? 'active' : '' }}">Gelap</a>
        <a href="{{ route('progress.graduation', ['token' => $s->share_token, 'varian' => 3]) }}" class="{{ $variant === 3 ? 'active' : '' }}">Ceria</a>
    </div>

    <a class="btn" href="{{ route('progress.graduation.image', ['token' => $s->share_token, 'varian' => $variant]) }}" download="Selesai-Paket-{{ \Illuminate\Support\Str::slug($client->name) }}-v{{ $variant }}.png">Unduh Gambar PNG 📸</a>
    <a class="btn ghost" href="{{ route('progress.graduation.image', ['token' => $s->share_token, 'varian' => $variant]) }}" target="_blank" rel="noopener">Buka Gambar Ukuran Penuh</a>
    <a class="btn ghost" href="{{ route('progress.show', $s->share_token) }}">Lihat Kartu Progres Sesi Terakhir</a>
    <div class="ios-hint">Pengguna iPhone: bila unduhan tidak mulai, tahan gambar kartunya lalu pilih <b>Simpan ke Foto</b>.</div>
<div class="overlay-title">Stiker Khusus Selesai Paket 🎓</div>
    <div class="overlay-sub">Ini stiker transparan ala Strava <b>khusus akhir paket</b>: isinya total sesi, total latihan, dan pencapaian terbaikmu. Geser buat milih gaya, pilih warna teksnya, lalu unduh &amp; tempel di atas foto kamu buat diposting.</div>
    <div class="ov-wrap">
        <button type="button" class="ov-nav" id="ovPrev" aria-label="Gaya sebelumnya">‹</button>
        <div class="ov-strip" id="ovStrip">
            <button type="button" class="ov-item active" data-gaya="klasik"><span class="ov-thumb"><img src="{{ route('progress.overlay', ['token' => $s->share_token, 'gaya' => 'klasik', 'warna' => 'putih', 'akhir' => 1]) }}" alt="Gaya Klasik"></span><span class="ov-name">Klasik</span></button>
            <button type="button" class="ov-item" data-gaya="penuh"><span class="ov-thumb"><img src="{{ route('progress.overlay', ['token' => $s->share_token, 'gaya' => 'penuh', 'warna' => 'putih', 'akhir' => 1]) }}" alt="Gaya Kartu Penuh"></span><span class="ov-name">Kartu Penuh</span></button>
            <button type="button" class="ov-item" data-gaya="besar"><span class="ov-thumb"><img src="{{ route('progress.overlay', ['token' => $s->share_token, 'gaya' => 'besar', 'warna' => 'putih', 'akhir' => 1]) }}" alt="Gaya Statistik Besar"></span><span class="ov-name">Statistik Besar</span></button>
            <button type="button" class="ov-item" data-gaya="strip"><span class="ov-thumb"><img src="{{ route('progress.overlay', ['token' => $s->share_token, 'gaya' => 'strip', 'warna' => 'putih', 'akhir' => 1]) }}" alt="Gaya Strip Ringkas"></span><span class="ov-name">Strip Ringkas</span></button>
            <button type="button" class="ov-item" data-gaya="daftar"><span class="ov-thumb"><img src="{{ route('progress.overlay', ['token' => $s->share_token, 'gaya' => 'daftar', 'warna' => 'putih', 'akhir' => 1]) }}" alt="Gaya Daftar Gerakan"></span><span class="ov-name">Daftar Gerakan</span></button>
            <button type="button" class="ov-item" data-gaya="story"><span class="ov-thumb"><img src="{{ route('progress.overlay', ['token' => $s->share_token, 'gaya' => 'story', 'warna' => 'putih', 'akhir' => 1]) }}" alt="Gaya Vertikal"></span><span class="ov-name">Vertikal</span></button>
        </div>
        <button type="button" class="ov-nav" id="ovNext" aria-label="Gaya berikutnya">›</button>
    </div>
    <div class="overlay-preview"><img id="ovPreview" src="{{ route('progress.overlay', ['token' => $s->share_token, 'gaya' => 'klasik', 'warna' => 'putih', 'akhir' => 1]) }}" alt="Pratinjau PNG transparan"></div>
    <div class="ovariants">
        <button type="button" class="active" data-warna="putih">Putih</button>
        <button type="button" data-warna="ink">Gelap</button>
        <button type="button" data-warna="aksen">Aksen</button>
    </div>
    <a class="btn" id="ovDownload" href="{{ route('progress.overlay', ['token' => $s->share_token, 'gaya' => 'klasik', 'warna' => 'putih', 'akhir' => 1]) }}" download="Selesai-Paket-{{ \Illuminate\Support\Str::slug($client->name) }}-klasik-putih.png">Unduh Gambar</a>
    <div class="ios-hint">Cara pakai: buka foto gym kamu, tambahkan PNG ini sebagai stiker dari galeri (di Instagram Story: stiker &gt; foto), lalu atur posisi &amp; ukurannya bebas.</div>
    <script>
        const OV_BASE = "{{ route('progress.overlay', ['token' => $s->share_token]) }}";
        const OV_SLUG = "{{ \Illuminate\Support\Str::slug($client->name) }}";
        let ovGaya = 'klasik', ovWarna = 'putih';
        function ovUrl(g, w) { return OV_BASE + '?gaya=' + g + '&warna=' + w + '&akhir=1'; }
        function ovRender() {
            const lightBg = ovWarna === 'ink' ? 'linear-gradient(135deg, #f8fafc, #cbd5e1)' : '';
            document.querySelector('.overlay-preview').style.background = lightBg;
            document.querySelectorAll('.ov-thumb').forEach(th => { th.style.background = lightBg; });
            document.querySelectorAll('.ov-item').forEach(it => {
                it.classList.toggle('active', it.dataset.gaya === ovGaya);
                it.querySelector('img').src = ovUrl(it.dataset.gaya, ovWarna);
            });
            document.getElementById('ovPreview').src = ovUrl(ovGaya, ovWarna);
            const dl = document.getElementById('ovDownload');
            dl.href = ovUrl(ovGaya, ovWarna);
            dl.setAttribute('download', 'Selesai-Paket-' + OV_SLUG + '-' + ovGaya + '-' + ovWarna + '.png');
        }
        document.querySelectorAll('.ov-item').forEach(it => it.addEventListener('click', () => {
            ovGaya = it.dataset.gaya;
            ovRender();
            it.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        }));
        document.querySelectorAll('[data-warna]').forEach(b => b.addEventListener('click', () => {
            document.querySelectorAll('[data-warna]').forEach(x => x.classList.remove('active'));
            b.classList.add('active');
            ovWarna = b.dataset.warna;
            ovRender();
        }));
        const OV_ORDER = ['klasik', 'penuh', 'besar', 'strip', 'daftar', 'story'];
        function ovStep(dir) {
            let i = OV_ORDER.indexOf(ovGaya);
            i = (i + dir + OV_ORDER.length) % OV_ORDER.length;
            ovGaya = OV_ORDER[i];
            ovRender();
            document.querySelector('.ov-item.active').scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        }
        document.getElementById('ovPrev').addEventListener('click', () => ovStep(-1));
        document.getElementById('ovNext').addEventListener('click', () => ovStep(1));
    </script>

</body>
</html>
