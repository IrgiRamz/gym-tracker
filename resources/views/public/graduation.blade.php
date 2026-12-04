<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Kartu Selesai Paket {{ $client->name }} - Gym Tracker by Neil</title>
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
    <div class="overlay-title">Tempel di Foto Gym Kamu 📸</div>
    <div class="overlay-sub">PNG ini latarnya <b>transparan</b> kayak stiker Strava. Simpan, lalu tempel di atas foto kamu sehabis latihan buat diposting.</div>
    <div class="overlay-preview"><img id="ovPreview" src="{{ route('progress.overlay', ['token' => $s->share_token, 'warna' => 'putih']) }}" alt="PNG transparan statistik sesi"></div>
    <div class="ovariants">
        <button type="button" class="active" data-ov="{{ route('progress.overlay', ['token' => $s->share_token, 'warna' => 'putih']) }}" data-name="Transparan-{{ \Illuminate\Support\Str::slug($client->name) }}-putih.png">Putih</button>
        <button type="button" data-ov="{{ route('progress.overlay', ['token' => $s->share_token, 'warna' => 'ink']) }}" data-name="Transparan-{{ \Illuminate\Support\Str::slug($client->name) }}-ink.png">Gelap</button>
        <button type="button" data-ov="{{ route('progress.overlay', ['token' => $s->share_token, 'warna' => 'aksen']) }}" data-name="Transparan-{{ \Illuminate\Support\Str::slug($client->name) }}-aksen.png">Aksen</button>
    </div>
    <a class="btn" id="ovDownload" href="{{ route('progress.overlay', ['token' => $s->share_token, 'warna' => 'putih']) }}" download="Transparan-{{ \Illuminate\Support\Str::slug($client->name) }}-putih.png">Unduh PNG Transparan</a>
    <div class="ios-hint">Cara pakai: buka foto gym kamu, tambahkan PNG ini sebagai stiker dari galeri (di Instagram Story: stiker &gt; foto), lalu atur posisi &amp; ukurannya bebas.</div>
    <script>
        document.querySelectorAll('[data-ov]').forEach(b => b.addEventListener('click', () => {
            document.querySelectorAll('[data-ov]').forEach(x => x.classList.remove('active'));
            b.classList.add('active');
            document.getElementById('ovPreview').src = b.dataset.ov;
            const dl = document.getElementById('ovDownload');
            dl.href = b.dataset.ov;
            dl.setAttribute('download', b.dataset.name);
        }));
    </script>

</body>
</html>
