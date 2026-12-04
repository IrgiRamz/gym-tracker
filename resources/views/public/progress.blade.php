<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Kartu Progres {{ $client->name }} - Gym Tracker by Neil</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --accent: #db2777; --accent-dark: #be185d; --soft: #fdf2f8; --ink: #172034; --muted: #71809a; }
        body.theme-navy { --accent: #1e40af; --accent-dark: #1e3a8a; --soft: #eff6ff; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; background: var(--soft); min-height: 100vh; display: flex; flex-direction: column; align-items: center; padding: 22px 14px 44px; color: var(--ink); }
        .hint { font-size: .85rem; font-weight: 600; color: var(--muted); margin-bottom: 14px; text-align: center; }
        /* Kartu sekarang PNG dari server (1080x1920): tampil persis seperti hasil unduhan di semua HP. */
        .card-img { width: 400px; max-width: 100%; border-radius: 20px; box-shadow: 0 18px 44px rgba(23, 32, 52, .18); display: block; background: #fff; }
        .btn { margin-top: 18px; width: 400px; max-width: 100%; border: none; background: var(--accent); color: #fff; font: 800 1rem 'Plus Jakarta Sans', sans-serif; padding: 15px; border-radius: 16px; cursor: pointer; text-align: center; text-decoration: none; display: block; }
        .btn:active { background: var(--accent-dark); }
        .btn.ghost { background: #fff; color: var(--accent); border: 2px solid var(--accent); margin-top: 10px; }
        .ios-hint { margin-top: 14px; font-size: .78rem; color: var(--muted); text-align: center; max-width: 400px; line-height: 1.5; }
    </style>
</head>
<body class="{{ $client->gender === 'Pria' ? 'theme-navy' : '' }}">
    <div class="hint">Kartu latihanmu siap dibagikan {{ $client->gender === 'Pria' ? '💪' : '💖' }}</div>

    <img class="card-img" src="{{ route('progress.image', $s->share_token) }}" alt="Kartu progres {{ $client->name }}">

    @if($client->remaining_sessions <= 0)
        <a class="btn" href="{{ route('progress.graduation', $s->share_token) }}">🎓 Lihat Kartu Selesai Paketmu</a>
    @endif
    <a class="btn" href="{{ route('progress.image', $s->share_token) }}" download="Progress-{{ \Illuminate\Support\Str::slug($client->name) }}-{{ $s->scheduled_date->format('Y-m-d') }}.png">Unduh Gambar PNG 📸</a>
    <a class="btn ghost" href="{{ route('progress.image', $s->share_token) }}" target="_blank" rel="noopener">Buka Gambar Ukuran Penuh</a>
    <div class="ios-hint">Pengguna iPhone: bila unduhan tidak mulai, tahan gambar kartunya lalu pilih <b>Simpan ke Foto</b>.</div>
</body>
</html>
