<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Profil Progres {{ $client->name }} - GYM Tracker by Coach Neil</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --accent: #db2777; --accent-dark: #be185d; --soft: #fdf2f8; --ink: #172034; --muted: #71809a; --green: #16a34a; }
        body.theme-navy { --accent: #1e40af; --accent-dark: #1e3a8a; --soft: #eff6ff; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; background: var(--soft); min-height: 100vh; display: flex; flex-direction: column; align-items: center; padding: 22px 14px 44px; color: var(--ink); }
        .wrap { width: 440px; max-width: 100%; display: flex; flex-direction: column; gap: 14px; }
        .brand { text-align: center; font-size: .78rem; font-weight: 800; letter-spacing: .14em; color: var(--muted); }
        .brand b { color: var(--accent); }
        .hero { background: var(--accent); color: #fff; border-radius: 22px; padding: 22px 20px; text-align: center; box-shadow: 0 16px 38px rgba(23,32,52,.16); }
        .hero .halo { font-size: .85rem; font-weight: 600; opacity: .9; }
        .hero h1 { font-size: 1.7rem; font-weight: 800; margin: 4px 0 6px; }
        .hero .goal { display: inline-block; background: rgba(255,255,255,.22); border-radius: 999px; padding: 5px 14px; font-size: .8rem; font-weight: 700; }
        .stats { display: flex; gap: 10px; }
        .stat { flex: 1; background: #fff; border-radius: 16px; padding: 14px 6px; text-align: center; box-shadow: 0 6px 18px rgba(23,32,52,.07); }
        .stat .num { font-size: 1.35rem; font-weight: 800; color: var(--accent); }
        .stat .lbl { font-size: .72rem; font-weight: 700; color: var(--muted); margin-top: 2px; }
        .card { background: #fff; border-radius: 20px; padding: 18px; box-shadow: 0 6px 18px rgba(23,32,52,.07); }
        .card h2 { font-size: 1rem; font-weight: 800; margin-bottom: 12px; }
        .trow { display: flex; justify-content: space-between; align-items: center; padding: 9px 0; border-bottom: 1px solid #f1f5f9; font-size: .9rem; }
        .trow:last-child { border-bottom: none; }
        .trow .vals { font-weight: 700; }
        .trow .delta { font-weight: 800; font-size: .82rem; margin-left: 8px; }
        .delta.good { color: var(--green); } .delta.bad { color: #dc2626; } .delta.flat { color: var(--muted); }
        .analysis { margin-top: 12px; background: var(--soft); border-radius: 14px; padding: 12px 14px; font-size: .86rem; line-height: 1.55; }
        .legend { display: flex; flex-direction: column; gap: 7px; margin-top: 10px; font-size: .85rem; }
        .legend .li { display: flex; align-items: center; gap: 8px; }
        .dot { width: 11px; height: 11px; border-radius: 50%; flex: 0 0 auto; }
        .legend .pct { margin-left: auto; font-weight: 800; color: var(--green); }
        .target { display: flex; gap: 10px; }
        .target .stat .num { font-size: 1.05rem; }
        .note { font-size: .78rem; color: var(--muted); line-height: 1.55; margin-top: 10px; }
        details.session { border-bottom: 1px solid #f1f5f9; padding: 4px 0; }
        details.session:last-child { border-bottom: none; }
        details.session summary { cursor: pointer; list-style: none; display: flex; justify-content: space-between; align-items: center; padding: 9px 0; font-size: .9rem; }
        details.session summary::-webkit-details-marker { display: none; }
        .sdate { font-weight: 800; } .sprog { color: var(--muted); font-size: .8rem; font-weight: 600; }
        .sdur { font-weight: 700; color: var(--accent); font-size: .82rem; white-space: nowrap; }
        .exlist { padding: 2px 0 10px; font-size: .86rem; }
        .exlist .ex { display: flex; justify-content: space-between; padding: 5px 0; border-bottom: 1px dashed #f1f5f9; }
        .exlist .ex:last-child { border-bottom: none; }
        .exlist .top { font-weight: 700; white-space: nowrap; }
        .btn { border: none; background: var(--accent); color: #fff; font: 800 .95rem 'Plus Jakarta Sans', sans-serif; padding: 14px; border-radius: 16px; text-align: center; text-decoration: none; display: block; }
        .btn.ghost { background: #fff; color: var(--accent); border: 2px solid var(--accent); }
        .empty { font-size: .88rem; color: var(--muted); line-height: 1.6; text-align: center; padding: 8px 0; }
        .footer { text-align: center; font-size: .78rem; color: var(--muted); font-weight: 600; }
    </style>
</head>
<body class="{{ $client->gender === 'Pria' ? 'theme-navy' : '' }}">
<div class="wrap">
    <div class="brand">GYM TRACKER <b>by Coach Neil</b></div>

    <div class="hero">
        <div class="halo">Halo, ini progres latihanmu {{ $client->gender === 'Pria' ? '💪' : '💖' }}</div>
        <h1>{{ $client->name }}</h1>
        @if($client->goal)<span class="goal">🎯 {{ $client->goal }}</span>@endif
    </div>

    <div class="stats">
        <div class="stat"><div class="num">{{ $done->count() }}x</div><div class="lbl">Sesi Selesai</div></div>
        <div class="stat"><div class="num">{{ $client->remaining_sessions }}x</div><div class="lbl">Sisa Paket</div></div>
        <div class="stat"><div class="num">{{ number_format($totalMinutes, 0, ',', '.') }}</div><div class="lbl">Total Menit</div></div>
    </div>

    @if($firstM && $lastM)
    <div class="card">
        <h2>✨ Transformasi Tubuh</h2>
        @php
            $fmt = fn ($v, $d = 1) => rtrim(rtrim(number_format((float) $v, $d, ',', '.'), '0'), ',');
            $rows = [
                ['Berat Badan', $firstM->weight_kg, $lastM->weight_kg, 'kg', str_contains((string) $client->goal, 'Naik Massa') ? 'up' : 'down'],
                ['Lemak Tubuh', $firstM->fat_percent, $lastM->fat_percent, '%', 'down'],
                ['Lemak Visceral', $firstM->visceral_fat, $lastM->visceral_fat, '', 'down'],
                ['Otot Rangka', $firstM->muscle_whole, $lastM->muscle_whole, '%', 'up'],
                ['Lingkar Perut', $firstM->waist_cm, $lastM->waist_cm, 'cm', 'down'],
            ];
        @endphp
        @foreach($rows as [$label, $a, $b, $unit, $goodDir])
            @if($a !== null && $b !== null)
                @php $d = (float) $b - (float) $a; $cls = abs($d) < 0.05 ? 'flat' : ((($d > 0) === ($goodDir === 'up')) ? 'good' : 'bad'); @endphp
                <div class="trow">
                    <span>{{ $label }}</span>
                    <span><span class="vals">{{ $fmt($a) }} → {{ $fmt($b) }}{{ $unit ? ' ' . $unit : '' }}</span><span class="delta {{ $cls }}">{{ $d > 0 ? '+' : '' }}{{ $fmt($d) }}</span></span>
                </div>
            @endif
        @endforeach
        <div class="note">Diukur {{ $firstM->measured_at->translatedFormat('d M Y') }} sampai {{ $lastM->measured_at->translatedFormat('d M Y') }}.</div>
        @if($analysis)
            <div class="analysis"><b>{{ $analysis['title'] }}</b> ({{ $analysis['status'] }}). {{ $analysis['advice'] }}</div>
        @endif
    </div>
    @endif

    @if(!empty($muscle['areas']))
    <div class="card">
        <h2>📈 Kekuatan Naik per Otot</h2>
        @php
            $colors = ['#db2777', '#2563eb', '#16a34a', '#d97706', '#7c3aed'];
            $W = 404; $H = 190; $padL = 8; $padR = 8; $padT = 14; $padB = 22;
            $axis = max(2, $muscle['axis']);
            $paths = [];
            foreach ($muscle['areas'] as $i => $area) {
                $pts = $area['points'];
                $vals = array_column($pts, 'value');
                $min = min($vals); $max = max($vals); $range = max(1, $max - $min);
                $xy = [];
                foreach ($pts as $p) {
                    $x = $padL + ($axis <= 1 ? 0 : $p['xi'] / ($axis - 1)) * ($W - $padL - $padR);
                    $y = $padT + (1 - ($p['value'] - $min) / $range) * ($H - $padT - $padB);
                    $xy[] = [round($x, 1), round($y, 1)];
                }
                if (count($xy) === 2) {
                    $d = "M {$xy[0][0]} {$xy[0][1]} L {$xy[1][0]} {$xy[1][1]}";
                } else {
                    $d = "M {$xy[0][0]} {$xy[0][1]}";
                    for ($k = 0; $k < count($xy) - 1; $k++) {
                        $p0 = $xy[max(0, $k - 1)]; $p1 = $xy[$k]; $p2 = $xy[$k + 1]; $p3 = $xy[min(count($xy) - 1, $k + 2)];
                        $c1x = round($p1[0] + ($p2[0] - $p0[0]) / 6, 1); $c1y = round($p1[1] + ($p2[1] - $p0[1]) / 6, 1);
                        $c2x = round($p2[0] - ($p3[0] - $p1[0]) / 6, 1); $c2y = round($p2[1] - ($p3[1] - $p1[1]) / 6, 1);
                        $d .= " C {$c1x} {$c1y}, {$c2x} {$c2y}, {$p2[0]} {$p2[1]}";
                    }
                }
                $paths[] = ['d' => $d, 'color' => $colors[$i % count($colors)], 'last' => end($xy)];
            }
        @endphp
        <svg viewBox="0 0 {{ $W }} {{ $H }}" width="100%" role="img" aria-label="Grafik progres beban per otot">
            @foreach($paths as $path)
                <path d="{{ $path['d'] }}" fill="none" stroke="{{ $path['color'] }}" stroke-width="3" stroke-linecap="round"/>
                <circle cx="{{ $path['last'][0] }}" cy="{{ $path['last'][1] }}" r="4.5" fill="{{ $path['color'] }}"/>
            @endforeach
            <text x="{{ $padL }}" y="{{ $H - 4 }}" font-size="11" fill="#71809a" font-weight="600">{{ $muscle['first_label'] }}</text>
            <text x="{{ $W - $padR }}" y="{{ $H - 4 }}" font-size="11" fill="#71809a" font-weight="600" text-anchor="end">{{ $muscle['last_label'] }}</text>
        </svg>
        <div class="legend">
            @foreach($muscle['areas'] as $i => $area)
                <div class="li">
                    <span class="dot" style="background: {{ $colors[$i % count($colors)] }}"></span>
                    <span><b>{{ $area['area'] }}</b> · {{ $area['exercise'] }} {{ rtrim(rtrim(number_format($area['first'], 1, ',', '.'), '0'), ',') }} → {{ rtrim(rtrim(number_format($area['last'], 1, ',', '.'), '0'), ',') }} kg</span>
                    <span class="pct">+{{ round($area['pct']) }}%</span>
                </div>
            @endforeach
        </div>
    </div>
    @endif

    @if($calories || $client->daily_protein_min)
    <div class="card">
        <h2>🥗 Target Harianmu</h2>
        <div class="target">
            @if($calories)
                <div class="stat"><div class="num">{{ number_format($calories['target_min'], 0, ',', '.') }}–{{ number_format($calories['target_max'], 0, ',', '.') }}</div><div class="lbl">Kalori / Hari</div></div>
            @endif
            @if($client->daily_protein_min && $client->daily_protein_max)
                <div class="stat"><div class="num">{{ $client->daily_protein_min }}–{{ $client->daily_protein_max }} g</div><div class="lbl">Protein / Hari</div></div>
            @endif
            @if($calories)
                <div class="stat"><div class="num">{{ number_format($calories['tdee'], 0, ',', '.') }}</div><div class="lbl">Kebutuhan Total</div></div>
            @endif
        </div>
        <div class="note">Perkiraan dari berat, tinggi, umur, dan aktivitasmu, disesuaikan dengan goal {{ strtolower((string) $client->goal) }}. Tanya Coach Neil kalau mau disesuaikan lagi ya.</div>
    </div>
    @endif

    <div class="card">
        <h2>🗓️ Riwayat Sesi</h2>
        @forelse($done as $s)
            <details class="session">
                <summary>
                    <span><span class="sdate">{{ $s->scheduled_date->translatedFormat('d M Y') }}</span><br><span class="sprog">{{ $s->program?->day_label ?? 'Latihan Bersama PT' }}</span></span>
                    <span class="sdur">{{ $s->duration_minutes }} menit ▾</span>
                </summary>
                <div class="exlist">
                    @foreach($s->normalizedPerformance() as $perf)
                        @if($perf['summary'] !== '')
                            <div class="ex">
                                <span>{{ $perf['name'] }}{{ !empty($perf['variation']) ? ' · ' . $perf['variation'] : '' }}</span>
                                <span class="top">{{ $perf['summary'] }}</span>
                            </div>
                        @endif
                    @endforeach
                    @if(filled($s->coach_note))
                        <div class="note">📝 {{ $s->coach_note }}</div>
                    @endif
                    @if(filled($s->share_token))
                        <a href="{{ route('progress.show', $s->share_token) }}" style="display:block;margin-top:10px">
                            <img src="{{ route('progress.image', $s->share_token) }}" alt="Kartu progres {{ $s->scheduled_date->translatedFormat('d M Y') }}" loading="lazy" style="width:190px;max-width:100%;border-radius:14px;display:block;margin:0 auto;box-shadow:0 8px 22px rgba(23,32,52,.14)">
                        </a>
                        <a class="btn ghost" style="margin-top:10px;padding:11px" href="{{ route('progress.show', $s->share_token) }}">📸 Lihat Kartu &amp; Stiker Sesi Ini</a>
                    @endif
                </div>
            </details>
        @empty
            <div class="empty">Belum ada sesi selesai. Habis sesi pertamamu, progresnya muncul di sini ya 💖</div>
        @endforelse
    </div>

    @if($latest && filled($latest->share_token))
        <a class="btn" href="{{ route('progress.show', $latest->share_token) }}">📸 Kartu Progres Terakhir &amp; Stiker</a>
        @if($client->remaining_sessions <= 0)
            <a class="btn ghost" href="{{ route('progress.graduation', $latest->share_token) }}">🎓 Kartu Selesai Paketmu</a>
        @endif
    @endif

    <div class="footer">Simpan link ini ya, progresmu selalu terbarui di sini ✨<br>_- GYM Tracker by Coach Neil_</div>
</div>
</body>
</html>
