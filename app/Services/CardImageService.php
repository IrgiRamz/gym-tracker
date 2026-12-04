<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Schedule;

/**
 * Mesin kartu PNG di server (GD): kartu progres putih ala Strava 1080x1920
 * untuk dibagikan ke IG Story. Menggantikan kartu HTML + html2canvas yang
 * hasilnya tidak konsisten dan gagal diunduh di iPhone; gambar dari server
 * tinggal ditampilkan sebagai <img> (tahan + simpan di iOS) atau diunduh.
 *
 * Tata letak dibuat LEGA (jarak antar bagian besar, baris gerakan lapang).
 * Karena isi kartu berubah-ubah, ada aturan adaptif agar tidak menabrak
 * footer: jumlah baris highlight menyusut bila grafik + blok pengukuran
 * sama-sama tampil atau nama klien panjang; blok pengukuran jatuh ke bentuk
 * ringkas satu baris bila ruang tidak cukup; catatan coach dilewati bila
 * tidak muat (tetap ada di History dan laporan WA).
 *
 * Isi grafik kenaikan (chartSeries): prioritas tren BERAT BADAN dari
 * pengukuran komposisi tubuh (butuh >= 2 pengukuran); bila belum ada, tren
 * beban top set gerakan yang kenaikannya paling terasa (butuh >= 2 sesi);
 * bila dua-duanya belum ada, kartu tampil tanpa grafik.
 *
 * Tipografi memakai Plus Jakarta Sans (font aplikasi) dari resources/fonts;
 * bila berkasnya hilang, jatuh ke DejaVu Sans bawaan server. "Logo" Neil
 * sementara tipografis (teks GYM TRACKER by Neil) sampai ada berkas logo.
 */
class CardImageService
{
    private const W = 1080;
    private const H = 1920;
    private const M = 84;          // margin kiri/kanan
    private const FOOTER_Y = 1752; // garis footer; isi tidak boleh melewati ini

    private array $fonts;

    public function __construct()
    {
        $dir = resource_path('fonts');
        $dejavu = '/usr/share/fonts/truetype/dejavu';
        $this->fonts = [
            'regular' => is_file("$dir/PlusJakartaSans-Regular.ttf") ? "$dir/PlusJakartaSans-Regular.ttf" : "$dejavu/DejaVuSans.ttf",
            'semibold' => is_file("$dir/PlusJakartaSans-SemiBold.ttf") ? "$dir/PlusJakartaSans-SemiBold.ttf" : "$dejavu/DejaVuSans-Bold.ttf",
            'bold' => is_file("$dir/PlusJakartaSans-Bold.ttf") ? "$dir/PlusJakartaSans-Bold.ttf" : "$dejavu/DejaVuSans-Bold.ttf",
            'xbold' => is_file("$dir/PlusJakartaSans-ExtraBold.ttf") ? "$dir/PlusJakartaSans-ExtraBold.ttf" : "$dejavu/DejaVuSans-Bold.ttf",
        ];
    }

    /** Render kartu progres satu sesi selesai menjadi string biner PNG. */
    public function progressCardPng(Schedule $schedule, int $sessionNo, int $sessionTotal): string
    {
        $client = $schedule->client;
        $male = $client->gender === 'Pria';
        $im = imagecreatetruecolor(self::W, self::H);
        $white = imagecolorallocate($im, 255, 255, 255);
        imagefill($im, 0, 0, $white);
        $ink = imagecolorallocate($im, 23, 32, 54);
        $muted = imagecolorallocate($im, 113, 128, 150);
        $faint = imagecolorallocate($im, 226, 232, 240);
        $accent = $male ? imagecolorallocate($im, 30, 64, 175) : imagecolorallocate($im, 219, 39, 119);
        $soft = $male ? imagecolorallocate($im, 239, 246, 255) : imagecolorallocate($im, 253, 242, 248);
        $cw = self::W - 2 * self::M;
        $x = self::M;

        $perf = $schedule->normalizedPerformance();
        $series = $this->chartSeries($client, $schedule);
        $latest = $client->measurements()->get()->last();
        $nameLines = array_slice($this->wrap($client->name, 'xbold', 56, $cw), 0, 2);
        $tight = count($nameLines) >= 2;

        // ===== Header: brand tipografis + tanggal =====
        $brand = 'GYM TRACKER';
        $bw = $this->text($im, 36, $x, 118, $ink, 'xbold', $brand);
        $this->text($im, 36, $x + $bw + 14, 118, $accent, 'semibold', 'by Neil');
        $this->text($im, 26, self::W - $x, 118, $muted, 'regular', $schedule->scheduled_date->translatedFormat('d F Y'), 'right');
        imagefilledrectangle($im, $x, 146, self::W - $x, 153, $accent);

        // ===== Nama klien + program =====
        $this->text($im, 23, $x, 222, $muted, 'semibold', 'SESI SELESAI');
        $baseline = 300;
        foreach ($nameLines as $line) {
            $this->text($im, 56, $x, $baseline, $ink, 'xbold', $line);
            $baseline += 68;
        }
        $y = $baseline - 68 + 20; // bawah nama
        $program = $schedule->program?->day_label ?? 'Latihan Bersama PT';
        $pSize = 30;
        while ($pSize > 24 && $this->textWidth($pSize, 'semibold', $program) > $cw) {
            $pSize -= 2;
        }
        $this->text($im, $pSize, $x, $y + 36, $accent, 'semibold', $this->fit($program, 'semibold', $pSize, $cw));
        $y += 36 + 16;

        // ===== Statistik: durasi, sesi ke, jumlah gerakan =====
        $stats = [
            [($schedule->duration_minutes ?? 0) . ' Menit', 'DURASI'],
            [$sessionNo . '/' . $sessionTotal, 'SESI KE'],
            [count($perf) . '', 'GERAKAN'],
        ];
        $y += 24;
        $bw3 = intdiv($cw - 40, 3);
        foreach ($stats as $i => [$val, $lab]) {
            $bx = $x + $i * ($bw3 + 20);
            $this->rrect($im, $bx, $y, $bx + $bw3, $y + 126, 26, $soft);
            $this->statValue($im, $bx, $bw3, $y + 66, $ink, $val);
            $this->text($im, 20, $bx + $bw3 / 2, $y + 98, $muted, 'semibold', $lab, 'center');
        }
        $y += 126;

        // ===== Grafik kenaikan =====
        if ($series) {
            $this->text($im, 23, $x, $y + 52, $muted, 'semibold', 'GRAFIK KENAIKAN');
            $this->text($im, 30, $x, $y + 100, $ink, 'bold', $series['title']);
            $chartH = $tight ? 176 : 208;
            if ($series['kind'] === 'weight') {
                $pts = $series['series'][0]['points'];
                $delta = $pts[count($pts) - 1]['value'] - $pts[0]['value'];
                $deltaTxt = ($delta > 0 ? '+' : '') . $this->fmt($delta) . ' ' . $series['unit'];
                $this->text($im, 27, self::W - $x, $y + 54, $accent, 'bold', $deltaTxt, 'right');
                $this->drawChart($im, $x, $y + 122, $cw, $chartH, $pts, $accent, $muted, $faint, $ink);
                $y += 122 + $chartH + 34;
            } else {
                // Multi-garis: satu garis per gerakan yang bebannya naik/stabil, warna
                // berbeda per gerakan, plus legenda warna -> gerakan + angka awal/akhir.
                $palette = $male
                    ? ['#1e40af', '#db2777', '#16a34a', '#d97706']
                    : ['#db2777', '#2563eb', '#16a34a', '#d97706'];
                $colors = array_map(fn ($hex) => $this->rgb($im, $hex), $palette);
                $this->drawChartMulti($im, $x, $y + 122, $cw, $chartH, $series, $colors, $muted, $faint);
                $ly = $y + 122 + $chartH + 18;
                foreach ($series['series'] as $si => $sr) {
                    $col = $colors[$si % count($colors)];
                    imagefilledellipse($im, $x + 10, $ly - 8, 18, 18, $col);
                    $nameTxt = $this->fit($sr['name'], 'semibold', 24, 400);
                    $nx = $x + 36;
                    $this->text($im, 24, $nx, $ly, $ink, 'semibold', $nameTxt);
                    $nx += $this->textWidth(24, 'semibold', $nameTxt) + 16;
                    $valTxt = $this->fmt($sr['first']) . ' → ' . $this->fmt($sr['last']) . ' kg';
                    $this->text($im, 24, $nx, $ly, $muted, 'regular', $valTxt);
                    $nx += $this->textWidth(24, 'regular', $valTxt) + 14;
                    $d = $sr['last'] - $sr['first'];
                    $this->text($im, 24, $nx, $ly, $col, 'bold', '(' . ($d > 0 ? '+' : '') . $this->fmt($d) . ')');
                    $ly += 36;
                }
                $y = $ly + 12;
            }
        }

        // ===== Highlight gerakan: nama + beban TERBERAT saja (tanpa rincian set) =====
        // Sesuai permintaan: kartu cukup menampilkan beban top set per gerakan agar
        // kenaikan/stabilnya terbaca sekilas; rincian per set hidup di History & aplikasi.
        // Baris yang ringkas membuat SEMUA gerakan hari itu bisa tampil.
        if ($perf) {
            $cap = 8;
            if ($series && $latest) {
                $cap = 6;
            } elseif ($series || $latest) {
                $cap = 7;
            }
            if ($tight) {
                $cap = max(4, $cap - 1);
            }
            $shown = array_slice($perf, 0, $cap);
            $this->text($im, 23, $x, $y + 52, $muted, 'semibold', 'HIGHLIGHT GERAKAN & BEBAN HARI INI');
            $y += 78;
            foreach ($shown as $i => $p) {
                [$pillTxt, $pillW] = $this->pill($p);
                $nameW = $cw - $pillW - 30;
                $this->text($im, 30, $x, $y + 40, $ink, 'semibold', $this->fit($p['name'], 'semibold', 30, $nameW));
                if ($pillTxt !== '') {
                    $this->rrect($im, self::W - $x - $pillW, $y + 9, self::W - $x, $y + 51, 21, $accent);
                    $this->text($im, 25, self::W - $x - $pillW / 2, $y + 39, $white, 'bold', $pillTxt, 'center');
                }
                $y += 70;
                if ($i < count($shown) - 1) {
                    imagefilledrectangle($im, $x, $y - 11, self::W - $x, $y - 10, $faint);
                }
            }
            $y -= 16; // baris terakhir tidak perlu ruang bawah penuh
            if (count($perf) > count($shown)) {
                $this->text($im, 25, $x, $y + 18, $muted, 'regular', '+' . (count($perf) - count($shown)) . ' gerakan lainnya');
                $y += 36;
            }
        }

        // ===== Pengukuran terakhir (dari form komposisi tubuh) =====
        if ($latest) {
            $mStats = [[$this->fmt((float) $latest->weight_kg) . ' kg', 'BERAT BADAN']];
            if ($latest->fat_percent !== null) {
                $mStats[] = [$this->fmt((float) $latest->fat_percent) . '%', 'LEMAK TUBUH'];
            }
            if ($latest->waist_cm !== null) {
                $mStats[] = [$this->fmt((float) $latest->waist_cm) . ' cm', 'LINGKAR PERUT'];
            }
            if ($latest->muscle_whole !== null) {
                $mStats[] = [$this->fmt((float) $latest->muscle_whole) . '%', 'OTOT RANGKA'];
            }
            $mStats = array_slice($mStats, 0, 3);
            if ($y + 58 + 40 + 124 <= self::FOOTER_Y - 48) {
                // Bentuk kotak statistik (lega)
                $this->text($im, 23, $x, $y + 58, $muted, 'semibold', 'PENGUKURAN TERAKHIR');
                $this->text($im, 23, self::W - $x, $y + 60, $muted, 'regular', $latest->measured_at->translatedFormat('d M Y'), 'right');
                $y += 58 + 24;
                $mw = intdiv($cw - (count($mStats) - 1) * 20, count($mStats));
                foreach ($mStats as $i => [$val, $lab]) {
                    $bx = $x + $i * ($mw + 20);
                    $this->rrect($im, $bx, $y, $bx + $mw, $y + 124, 26, $soft);
                    $this->statValue($im, $bx, $mw, $y + 64, $ink, $val);
                    $this->text($im, 20, $bx + $mw / 2, $y + 96, $muted, 'semibold', $lab, 'center');
                }
                $y += 124;
            } elseif ($y + 58 + 84 <= self::FOOTER_Y - 40) {
                // Bentuk ringkas: nilai besar berjajar tanpa kotak
                $this->text($im, 23, $x, $y + 58, $muted, 'semibold', 'PENGUKURAN TERAKHIR • ' . strtoupper($latest->measured_at->translatedFormat('d M Y')));
                $y += 58 + 14;
                $mw = intdiv($cw, count($mStats));
                foreach ($mStats as $i => [$val, $lab]) {
                    $cx = $x + $i * $mw;
                    $this->text($im, 33, $cx, $y + 40, $ink, 'xbold', $val);
                    $this->text($im, 19, $cx, $y + 70, $muted, 'semibold', $lab);
                }
                $y += 84;
            }
        }

        // ===== Catatan coach (hanya bila masih muat di atas footer) =====
        if (filled($schedule->coach_note)) {
            $lines = array_slice($this->wrap('"' . trim($schedule->coach_note) . '"', 'regular', 29, $cw - 56), 0, 3);
            $boxH = 44 + count($lines) * 40 + 22;
            if ($y + 30 + $boxH <= self::FOOTER_Y - 20) {
                $y += 30;
                $this->rrect($im, $x, $y, self::W - $x, $y + $boxH, 22, $soft);
                $this->text($im, 24, $x + 28, $y + 42, $accent, 'semibold', 'CATATAN COACH');
                $ly = $y + 86;
                foreach ($lines as $line) {
                    $this->text($im, 29, $x + 28, $ly, $ink, 'regular', $line);
                    $ly += 40;
                }
                $y += $boxH;
            }
        }

        // ===== Footer =====
        $fy = self::FOOTER_Y;
        imagefilledrectangle($im, $x, $fy, self::W - $x, $fy + 2, $faint);
        $this->text($im, 27, self::W / 2, $fy + 58, $ink, 'bold', 'Personal Trainer: Coach Neil', 'center');
        $this->text($im, 21, self::W / 2, $fy + 96, $muted, 'regular', 'Gym Tracker by Neil', 'center');

        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        imagedestroy($im);
        return $png;
    }

    /**
     * Kartu ucapan SELESAI PAKET (kelulusan) sebagai PNG 1080x1920. Tiga varian tampang:
     * 1 = Klasik putih, 2 = Gelap elegan, 3 = Ceria (latar soft aksen). Isi: ucapan selamat
     * (dari draf Coach Neil), total sesi selesai, total menit latihan, pencapaian terbaik
     * (kenaikan beban terbesar / perubahan berat), dan pil "Indikator Progres: Penuh".
     */
    public function graduationCardPng(Schedule $schedule, int $variant = 1): string
    {
        $client = $schedule->client;
        $male = $client->gender === 'Pria';
        $variant = in_array($variant, [1, 2, 3], true) ? $variant : 1;
        $palettes = [
            1 => ['bg' => '#ffffff', 'ink' => '#172034', 'muted' => '#71809a', 'accent' => $male ? '#1e40af' : '#db2777', 'soft' => $male ? '#eff6ff' : '#fdf2f8', 'faint' => '#e2e8f0'],
            2 => ['bg' => '#1c2745', 'ink' => '#ffffff', 'muted' => '#a8b6d3', 'accent' => $male ? '#60a5fa' : '#f472b6', 'soft' => '#27335a', 'faint' => '#2e3d66'],
            3 => ['bg' => $male ? '#eff6ff' : '#fdf2f8', 'ink' => '#172034', 'muted' => '#71809a', 'accent' => $male ? '#1e40af' : '#db2777', 'soft' => '#ffffff', 'faint' => $male ? '#bfdbfe' : '#fbcfe8'],
        ];
        $pal = $palettes[$variant];

        $done = $client->schedules()->where('status', 'completed')
            ->where(fn ($q) => $q->where('finished_at', '<', $schedule->finished_at)
                ->orWhere(fn ($q2) => $q2->where('finished_at', $schedule->finished_at)->where('id', '<=', $schedule->id)))
            ->orderBy('finished_at')->orderBy('id')->limit(60)->get();
        $totalSessions = max(1, $done->count());
        $totalMinutes = (int) $done->sum('duration_minutes');
        $firstDate = $done->first()?->scheduled_date ?? $schedule->scheduled_date;

        $series = $this->chartSeries($client, $schedule);
        $gainer = null;
        $weightDelta = null;
        if ($series) {
            if ($series['kind'] === 'loads') {
                $s0 = $series['series'][0];
                if (($s0['delta'] ?? 0) > 0) {
                    $gainer = $s0;
                }
            } else {
                $pts = $series['series'][0]['points'];
                $weightDelta = $pts[count($pts) - 1]['value'] - $pts[0]['value'];
            }
        }

        $im = imagecreatetruecolor(self::W, self::H);
        $bg = $this->rgb($im, $pal['bg']);
        imagefill($im, 0, 0, $bg);
        $ink = $this->rgb($im, $pal['ink']);
        $muted = $this->rgb($im, $pal['muted']);
        $accent = $this->rgb($im, $pal['accent']);
        $soft = $this->rgb($im, $pal['soft']);
        $faint = $this->rgb($im, $pal['faint']);
        $white = imagecolorallocate($im, 255, 255, 255);
        $cw = self::W - 2 * self::M;
        $x = self::M;

        // Konfeti titik halus di zona atas (deterministik per klien + varian agar render stabil).
        mt_srand($client->id * 131 + $variant * 17);
        for ($i = 0; $i < 22; $i++) {
            $col = [$accent, $faint, $soft][$i % 3];
            $r = mt_rand(3, 7);
            imagefilledellipse($im, mt_rand(50, self::W - 50), mt_rand(185, 450), $r * 2, $r * 2, $col);
        }

        // ===== Header brand =====
        $bw = $this->text($im, 36, $x, 118, $ink, 'xbold', 'GYM TRACKER');
        $this->text($im, 36, $x + $bw + 14, 118, $accent, 'semibold', 'by Neil');
        $this->text($im, 26, self::W - $x, 118, $muted, 'regular', $schedule->scheduled_date->translatedFormat('d F Y'), 'right');
        imagefilledrectangle($im, $x, 146, self::W - $x, 153, $accent);

        // ===== Ucapan =====
        $this->text($im, 23, $x, 252, $muted, 'semibold', 'PAKET LATIHAN SELESAI');
        $this->text($im, 92, $x, 366, $ink, 'xbold', 'SELAMAT!');
        $y = 366;
        foreach (array_slice($this->wrap($client->name, 'xbold', 56, $cw), 0, 2) as $line) {
            $y += 76;
            $this->text($im, 56, $x, $y, $accent, 'xbold', $line);
        }
        $y += 44;
        $pesan = "Kamu telah menyelesaikan {$totalSessions} sesi latihan bersama Coach Neil dan berhasil melampaui progresmu sebelumnya. Coach Neil sangat bangga padamu!";
        foreach ($this->wrap($pesan, 'regular', 30, $cw) as $line) {
            $y += 47;
            $this->text($im, 30, $x, $y, $ink, 'regular', $line);
        }
        $y += 10;
        foreach ($this->wrap('Terus pertahankan semangat dan konsistensinya ya. Perjalanan sehatmu baru saja dimulai.', 'regular', 30, $cw) as $line) {
            $y += 47;
            $this->text($im, 30, $x, $y, $muted, 'regular', $line);
        }

        // ===== Statistik pencapaian =====
        if ($gainer) {
            $box3 = ['+' . $this->fmt($gainer['delta']) . ' kg', 'KENAIKAN TERBAIK'];
        } elseif ($weightDelta !== null) {
            $box3 = [($weightDelta > 0 ? '+' : '') . $this->fmt($weightDelta) . ' kg', 'PERUBAHAN BERAT'];
        } else {
            $days = max(1, (int) $firstDate->diffInDays($schedule->scheduled_date) + 1);
            $box3 = [$days . ' Hari', 'MASA PERJALANAN'];
        }
        $stats = [
            [$totalSessions . '', 'TOTAL SESI'],
            [$totalMinutes . ' Menit', 'TOTAL LATIHAN'],
            $box3,
        ];
        $y += 44;
        $bw3 = intdiv($cw - 40, 3);
        foreach ($stats as $i => [$val, $lab]) {
            $bx = $x + $i * ($bw3 + 20);
            $this->rrect($im, $bx, $y, $bx + $bw3, $y + 126, 26, $soft);
            $this->statValue($im, $bx, $bw3, $y + 66, $ink, $val);
            $labFit = $this->fit($lab, 'semibold', 20, $bw3 - 16);
            $this->text($im, 20, $bx + $bw3 / 2, $y + 98, $muted, 'semibold', $labFit, 'center');
        }
        $y += 126;

        // ===== Rincian pencapaian + rentang perjalanan =====
        $y += 58;
        if ($gainer) {
            $this->text($im, 28, $x, $y, $ink, 'semibold',
                $this->fit("Pencapaian terbaik: {$gainer['name']} {$this->fmt($gainer['first'])} \u{2192} {$this->fmt($gainer['last'])} kg", 'semibold', 28, $cw));
            $y += 44;
        }
        $this->text($im, 25, $x, $y, $muted, 'regular',
            'Perjalananmu: ' . $firstDate->translatedFormat('d M Y') . ' sampai ' . $schedule->scheduled_date->translatedFormat('d M Y'));
        $y += 30;

        // ===== Pil indikator penuh (dari draf ucapan Coach Neil) =====
        $pillTxt = 'INDIKATOR PROGRES: PENUH';
        $pillW = (int) $this->textWidth(24, 'bold', $pillTxt) + 64;
        $pillX = (int) ((self::W - $pillW) / 2);
        $this->rrect($im, $pillX, $y + 26, $pillX + $pillW, $y + 82, 28, $accent);
        $this->text($im, 24, self::W / 2, $y + 65, $white, 'bold', $pillTxt, 'center');

        // ===== Grafik perjalanan (mengisi ruang tengah; hanya bila ada seri & ruang cukup) =====
        if ($series) {
            $legendRows = $series['kind'] === 'loads' ? count($series['series']) : 0;
            $base = $y + 82 + 14; // tepat di bawah pil indikator
            $chartH = 184;
            $need = 122 + $chartH + ($legendRows ? 18 + $legendRows * 36 + 12 : 34);
            if ($base + $need > self::FOOTER_Y - 36 && $legendRows > 3) {
                // Ruang hampir habis: legenda dipangkas ke 3 gerakan teratas.
                $series['series'] = array_slice($series['series'], 0, 3);
                $legendRows = 3;
                $need = 122 + $chartH + 18 + $legendRows * 36 + 12;
            }
            if ($base + $need <= self::FOOTER_Y - 36) {
                $this->text($im, 23, $x, $base + 52, $muted, 'semibold', 'GRAFIK KENAIKAN');
                $this->text($im, 30, $x, $base + 100, $ink, 'bold', $series['title']);
                if ($series['kind'] === 'weight') {
                    $pts = $series['series'][0]['points'];
                    $delta = $pts[count($pts) - 1]['value'] - $pts[0]['value'];
                    $deltaTxt = ($delta > 0 ? '+' : '') . $this->fmt($delta) . ' ' . $series['unit'];
                    $this->text($im, 27, self::W - $x, $base + 54, $accent, 'bold', $deltaTxt, 'right');
                    $this->drawChart($im, $x, $base + 122, $cw, $chartH, $pts, $accent, $muted, $faint, $ink);
                } else {
                    $palette = $variant === 2
                        ? [$pal['accent'], '#60a5fa', '#4ade80', '#fbbf24']
                        : [$pal['accent'], '#2563eb', '#16a34a', '#d97706'];
                    $colors = array_map(fn ($hex) => $this->rgb($im, $hex), $palette);
                    $this->drawChartMulti($im, $x, $base + 122, $cw, $chartH, $series, $colors, $muted, $faint);
                    $ly = $base + 122 + $chartH + 18;
                    foreach ($series['series'] as $si => $sr) {
                        $col = $colors[$si % count($colors)];
                        imagefilledellipse($im, $x + 10, $ly - 8, 18, 18, $col);
                        $nameTxt = $this->fit($sr['name'], 'semibold', 24, 400);
                        $nx = $x + 36;
                        $this->text($im, 24, $nx, $ly, $ink, 'semibold', $nameTxt);
                        $nx += $this->textWidth(24, 'semibold', $nameTxt) + 16;
                        $valTxt = $this->fmt($sr['first']) . ' → ' . $this->fmt($sr['last']) . ' kg';
                        $this->text($im, 24, $nx, $ly, $muted, 'regular', $valTxt);
                        $nx += $this->textWidth(24, 'regular', $valTxt) + 14;
                        $d = $sr['last'] - $sr['first'];
                        $this->text($im, 24, $nx, $ly, $col, 'bold', '(' . ($d > 0 ? '+' : '') . $this->fmt($d) . ')');
                        $ly += 36;
                    }
                }
            }
        }

        // ===== Footer =====
        $fy = self::FOOTER_Y;
        imagefilledrectangle($im, $x, $fy, self::W - $x, $fy + 1, $faint);
        $this->text($im, 27, self::W / 2, $fy + 58, $ink, 'bold', 'Personal Trainer: Coach Neil', 'center');
        $this->text($im, 21, self::W / 2, $fy + 96, $muted, 'regular', 'Gym Tracker by Neil', 'center');

        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        imagedestroy($im);
        return $png;
    }

    /**
     * PNG TRANSPARAN ala Strava untuk ditempel di atas foto gym klien (tanpa latar).
     * Lima GAYA layout (digeser & dipilih klien di halaman kartu): klasik, besar,
     * strip, daftar, story. Tiga WARNA teks: putih (foto gelap), ink (foto terang),
     * aksen (pink/navy sesuai gender). Semua teks ber-bayangan halus agar tetap
     * terbaca di atas foto apa pun.
     */
    public function overlayPng(Schedule $schedule, string $warna = 'putih', int $sessionNo = 1, int $sessionTotal = 1, string $gaya = 'klasik'): string
    {
        return match ($gaya) {
            'besar' => $this->overlayBesar($schedule, $warna, $sessionNo, $sessionTotal),
            'strip' => $this->overlayStrip($schedule, $warna, $sessionNo, $sessionTotal),
            'daftar' => $this->overlayDaftar($schedule, $warna, $sessionNo, $sessionTotal),
            'story' => $this->overlayStory($schedule, $warna, $sessionNo, $sessionTotal),
            default => $this->overlayKlasik($schedule, $warna, $sessionNo, $sessionTotal),
        };
    }

    private function hexParts(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** Kanvas transparan + palet overlay: [gambar, warna teks, bayangan, garis samar]. */
    private function overlayBase(int $W, int $H, string $warna, bool $male): array
    {
        $main = match ($warna) {
            'ink' => '#172034',
            'aksen' => $male ? '#2563eb' : '#db2777',
            default => '#ffffff',
        };
        $im = imagecreatetruecolor($W, $H);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagealphablending($im, true);
        $col = $this->rgb($im, $main);
        $shadow = $warna === 'ink'
            ? imagecolorallocatealpha($im, 255, 255, 255, 70)
            : imagecolorallocatealpha($im, 0, 0, 0, 70);
        [$r, $g, $b] = $this->hexParts($main);
        $line = imagecolorallocatealpha($im, $r, $g, $b, 84);
        return [$im, $col, $shadow, $line];
    }

    /** Penulis teks overlay (digambar dua kali: bayangan + utama). */
    private function overlayText($im, $col, $shadow): \Closure
    {
        return function (float $size, float $tx, float $ty, string $weight, string $str, string $align = 'left') use ($im, $col, $shadow) {
            $font = $this->fonts[$weight];
            $w = $this->textWidth($size, $weight, $str);
            $dx = $align === 'center' ? $tx - $w / 2 : ($align === 'right' ? $tx - $w : $tx);
            imagettftext($im, $size, 0, (int) ($dx + 3), (int) ($ty + 3), $shadow, $font, $str);
            imagettftext($im, $size, 0, (int) $dx, (int) $ty, $col, $font, $str);
            return $w;
        };
    }

    /** Kepala overlay: brand + tanggal + garis bawah. */
    private function overlayHeader($im, \Closure $t, $col, Schedule $schedule, int $W, int $x): void
    {
        $bw = $t(34, $x, 86, 'xbold', 'GYM TRACKER');
        $t(34, $x + $bw + 12, 86, 'semibold', 'by Neil');
        $t(26, $W - $x, 86, 'regular', $schedule->scheduled_date->translatedFormat('d F Y'), 'right');
        imagefilledrectangle($im, $x, 112, $W - $x, 117, $col);
    }

    /** Gerakan berbeban terberat hari itu (null bila sesi serba timed/kosong). */
    private function overlayTopLoad(Schedule $schedule): ?array
    {
        $top = null;
        foreach ($schedule->normalizedPerformance() as $p) {
            if (($p['kg'] ?? 0) > 0 && ($top === null || $p['kg'] > $top['kg'])) {
                $top = $p;
            }
        }
        return $top;
    }

    private function pngOut($im): string
    {
        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        imagedestroy($im);
        return $png;
    }

    /** Gaya KLASIK (1080x720): kepala, nama + program, 3 statistik sebaris, beban terberat. */
    private function overlayKlasik(Schedule $schedule, string $warna, int $sessionNo, int $sessionTotal): string
    {
        $client = $schedule->client;
        $W = 1080;
        $H = 720;
        $x = 64;
        $cw = $W - 2 * $x;
        [$im, $col, $shadow] = $this->overlayBase($W, $H, $warna, $client->gender === 'Pria');
        $t = $this->overlayText($im, $col, $shadow);
        $this->overlayHeader($im, $t, $col, $schedule, $W, $x);

        $t(54, $x, 208, 'xbold', $this->fit($client->name, 'xbold', 54, $cw));
        $program = $schedule->program?->day_label ?? 'Latihan Bersama PT';
        $t(29, $x, 262, 'semibold', $this->fit($program, 'semibold', 29, $cw));

        $perf = $schedule->normalizedPerformance();
        $stats = [
            [($schedule->duration_minutes ?? 0) . ' Menit', 'DURASI'],
            [$sessionNo . '/' . $sessionTotal, 'SESI KE'],
            [count($perf) . '', 'GERAKAN'],
        ];
        $bw3 = intdiv($cw - 40, 3);
        foreach ($stats as $i => [$val, $lab]) {
            $bx = $x + $i * ($bw3 + 20);
            $size = 58;
            while ($size > 30 && $this->textWidth($size, 'xbold', $val) > $bw3 - 8) {
                $size -= 2;
            }
            $t($size, $bx + $bw3 / 2, 400, 'xbold', $val, 'center');
            $t(22, $bx + $bw3 / 2, 448, 'semibold', $lab, 'center');
        }

        $top = $this->overlayTopLoad($schedule);
        if ($top) {
            $t(25, $x, 560, 'semibold', 'BEBAN TERBERAT HARI INI');
            $t(40, $x, 618, 'xbold', $this->fit($top['name'] . ' ' . $this->fmt((float) $top['kg']) . ' kg', 'xbold', 40, $cw));
        } else {
            $t(25, $x, 560, 'semibold', 'SESI LATIHAN SELESAI');
            $t(40, $x, 618, 'xbold', $this->fit($client->name . ' bersama Coach Neil', 'xbold', 40, $cw));
        }
        return $this->pngOut($im);
    }

    /** Gaya STATISTIK BESAR (1080x1080): durasi raksasa di tengah, statistik lain di bawahnya. */
    private function overlayBesar(Schedule $schedule, string $warna, int $sessionNo, int $sessionTotal): string
    {
        $client = $schedule->client;
        $W = 1080;
        $H = 1080;
        $x = 64;
        $cw = $W - 2 * $x;
        [$im, $col, $shadow] = $this->overlayBase($W, $H, $warna, $client->gender === 'Pria');
        $t = $this->overlayText($im, $col, $shadow);
        $this->overlayHeader($im, $t, $col, $schedule, $W, $x);

        $t(48, $x, 216, 'xbold', $this->fit($client->name, 'xbold', 48, $cw));
        $program = $schedule->program?->day_label ?? 'Latihan Bersama PT';
        $t(28, $x, 268, 'semibold', $this->fit($program, 'semibold', 28, $cw));

        $dur = ($schedule->duration_minutes ?? 0) . ' Menit';
        $size = 190;
        while ($size > 60 && $this->textWidth($size, 'xbold', $dur) > $cw) {
            $size -= 6;
        }
        $t($size, $W / 2, 590, 'xbold', $dur, 'center');
        $t(24, $W / 2, 652, 'semibold', 'DURASI LATIHAN', 'center');

        $perf = $schedule->normalizedPerformance();
        $half = intdiv($cw, 2);
        foreach ([[$sessionNo . '/' . $sessionTotal, 'SESI KE'], [count($perf) . '', 'GERAKAN']] as $i => [$v, $l]) {
            $cx = $x + $half * $i + $half / 2;
            $t(64, $cx, 812, 'xbold', $v, 'center');
            $t(22, $cx, 860, 'semibold', $l, 'center');
        }

        $top = $this->overlayTopLoad($schedule);
        if ($top) {
            $t(22, $W / 2, 962, 'semibold', 'BEBAN TERBERAT HARI INI', 'center');
            $t(46, $W / 2, 1026, 'xbold', $this->fit($top['name'] . ' ' . $this->fmt((float) $top['kg']) . ' kg', 'xbold', 46, $cw), 'center');
        }
        return $this->pngOut($im);
    }

    /** Gaya STRIP RINGKAS (1080x360): satu strip lebar untuk pojok foto. */
    private function overlayStrip(Schedule $schedule, string $warna, int $sessionNo, int $sessionTotal): string
    {
        $client = $schedule->client;
        $W = 1080;
        $H = 360;
        $x = 64;
        $cw = $W - 2 * $x;
        [$im, $col, $shadow] = $this->overlayBase($W, $H, $warna, $client->gender === 'Pria');
        $t = $this->overlayText($im, $col, $shadow);

        $bw = $t(30, $x, 82, 'xbold', 'GYM TRACKER');
        $t(30, $x + $bw + 10, 82, 'semibold', 'by Neil');
        $t(24, $W - $x, 82, 'regular', $schedule->scheduled_date->translatedFormat('d F Y'), 'right');
        imagefilledrectangle($im, $x, 102, $W - $x, 106, $col);

        $perf = $schedule->normalizedPerformance();
        $line2 = $client->name . ' • ' . ($schedule->duration_minutes ?? 0) . ' Menit • ' . count($perf) . ' Gerakan • Sesi ' . $sessionNo . '/' . $sessionTotal;
        $size = 44;
        while ($size > 24 && $this->textWidth($size, 'xbold', $line2) > $cw) {
            $size -= 2;
        }
        $t($size, $W / 2, 208, 'xbold', $line2, 'center');

        $top = $this->overlayTopLoad($schedule);
        $line3 = $top
            ? 'Beban terberat: ' . $top['name'] . ' ' . $this->fmt((float) $top['kg']) . ' kg'
            : 'Sesi selesai bersama Coach Neil';
        $t(33, $W / 2, 292, 'semibold', $this->fit($line3, 'semibold', 33, $cw), 'center');
        return $this->pngOut($im);
    }

    /** Gaya DAFTAR GERAKAN (1080 x dinamis): semua gerakan hari itu + beban terberatnya, ala struk. */
    private function overlayDaftar(Schedule $schedule, string $warna, int $sessionNo, int $sessionTotal): string
    {
        $client = $schedule->client;
        $perf = $schedule->normalizedPerformance();
        $rows = array_slice($perf, 0, 8);
        $extra = count($perf) - count($rows);
        $rowH = 86;
        $rowsY = 336;
        $totalRows = count($rows) + ($extra > 0 ? 1 : 0);
        $W = 1080;
        $H = $rowsY + $totalRows * $rowH + 150;
        $x = 64;
        $cw = $W - 2 * $x;
        [$im, $col, $shadow, $line] = $this->overlayBase($W, $H, $warna, $client->gender === 'Pria');
        $t = $this->overlayText($im, $col, $shadow);
        $this->overlayHeader($im, $t, $col, $schedule, $W, $x);

        $t(50, $x, 208, 'xbold', $this->fit($client->name, 'xbold', 50, $cw));
        $program = $schedule->program?->day_label ?? 'Latihan Bersama PT';
        $t(28, $x, 260, 'semibold', $this->fit($program, 'semibold', 28, $cw));

        $y = $rowsY;
        foreach ($rows as $i => $p) {
            $val = ($p['kg'] ?? 0) > 0 ? $this->fmt((float) $p['kg']) . ' kg' : ($p['sets_label'] ?? 'Selesai');
            $t(34, $x, $y + 42, 'semibold', $this->fit($p['name'], 'semibold', 34, 600));
            $t(34, $W - $x, $y + 42, 'xbold', $this->fit($val, 'xbold', 34, 300), 'right');
            if ($i < count($rows) - 1 || $extra > 0) {
                imagefilledrectangle($im, $x, $y + $rowH - 10, $W - $x, $y + $rowH - 8, $line);
            }
            $y += $rowH;
        }
        if ($extra > 0) {
            $t(30, $x, $y + 42, 'regular', '+' . $extra . ' gerakan lainnya');
            $y += $rowH;
        }
        $foot = 'Total ' . count($perf) . ' gerakan • ' . ($schedule->duration_minutes ?? 0) . ' menit • Sesi ' . $sessionNo . '/' . $sessionTotal;
        $t(28, $W / 2, $y + 66, 'semibold', $foot, 'center');
        return $this->pngOut($im);
    }

    /** Gaya VERTIKAL (1080x1350): statistik menumpuk ke bawah, pas untuk Story. */
    private function overlayStory(Schedule $schedule, string $warna, int $sessionNo, int $sessionTotal): string
    {
        $client = $schedule->client;
        $W = 1080;
        $H = 1350;
        $x = 64;
        $cw = $W - 2 * $x;
        [$im, $col, $shadow] = $this->overlayBase($W, $H, $warna, $client->gender === 'Pria');
        $t = $this->overlayText($im, $col, $shadow);
        $this->overlayHeader($im, $t, $col, $schedule, $W, $x);

        $t(58, $x, 232, 'xbold', $this->fit($client->name, 'xbold', 58, $cw));
        $program = $schedule->program?->day_label ?? 'Latihan Bersama PT';
        $t(30, $x, 290, 'semibold', $this->fit($program, 'semibold', 30, $cw));

        $perf = $schedule->normalizedPerformance();
        $stats = [
            [($schedule->duration_minutes ?? 0) . ' Menit', 'DURASI'],
            [$sessionNo . '/' . $sessionTotal, 'SESI KE'],
            [count($perf) . '', 'GERAKAN'],
        ];
        foreach ($stats as $i => [$v, $l]) {
            $vy = 520 + $i * 215;
            $t(92, $W / 2, $vy, 'xbold', $v, 'center');
            $t(24, $W / 2, $vy + 54, 'semibold', $l, 'center');
        }

        $top = $this->overlayTopLoad($schedule);
        if ($top) {
            $t(22, $W / 2, 1170, 'semibold', 'BEBAN TERBERAT HARI INI', 'center');
            $t(46, $W / 2, 1236, 'xbold', $this->fit($top['name'] . ' ' . $this->fmt((float) $top['kg']) . ' kg', 'xbold', 46, $cw), 'center');
        } else {
            $t(40, $W / 2, 1220, 'xbold', 'SESI SELESAI', 'center');
        }
        return $this->pngOut($im);
    }

    /**
     * Data grafik kenaikan: tren berat badan dari pengukuran (>= 2 titik),
     * atau multi-seri tren beban top set semua gerakan yang naik/stabil (>= 2 sesi).
     */
    private function chartSeries(Client $client, Schedule $current): ?array
    {
        $measurements = $client->measurements()->get();
        if ($measurements->count() >= 2) {
            return [
                'kind' => 'weight',
                'title' => 'Berat Badan',
                'unit' => 'kg',
                'series' => [[
                    'name' => 'Berat Badan',
                    'points' => $measurements->map(fn ($m) => [
                        'label' => $m->measured_at->translatedFormat('d M'),
                        'value' => (float) $m->weight_kg,
                    ])->all(),
                ]],
            ];
        }

        $done = $client->schedules()->where('status', 'completed')
            ->where(fn ($q) => $q->where('finished_at', '<', $current->finished_at)
                ->orWhere(fn ($q2) => $q2->where('finished_at', $current->finished_at)->where('id', '<=', $current->id)))
            ->orderBy('finished_at')->orderBy('id')->limit(30)->get();
        $byKey = [];
        foreach ($done as $xi => $s) {
            foreach ($s->normalizedPerformance() as $p) {
                if (($p['kg'] ?? 0) <= 0 || ($p['timed'] ?? false)) {
                    continue;
                }
                $key = \App\Models\ExerciseMedia::keyFor($p['name']);
                $byKey[$key]['name'] = $p['name'];
                $byKey[$key]['points'][] = ['xi' => $xi, 'label' => $s->scheduled_date->translatedFormat('d M'), 'value' => (float) $p['kg']];
            }
        }
        $cands = [];
        foreach ($byKey as $cand) {
            $pts = $cand['points'];
            if (count($pts) < 2) {
                continue;
            }
            $cand['first'] = $pts[0]['value'];
            $cand['last'] = $pts[count($pts) - 1]['value'];
            $cand['delta'] = $cand['last'] - $cand['first'];
            $cand['pct'] = $cand['first'] > 0 ? $cand['delta'] / $cand['first'] : 0;
            $cands[] = $cand;
        }
        if (! $cands) {
            return null;
        }
        // Urutan tampil: yang bebannya NAIK dulu (persen kenaikan terbesar), lalu yang
        // STABIL, penurunan paling akhir. Maksimal 4 garis agar tetap terbaca.
        $rank = fn ($c) => $c['delta'] > 0 ? 0 : ($c['delta'] == 0 ? 1 : 2);
        usort($cands, fn ($a, $b) => [$rank($a), -$a['pct'], -$a['delta'], -count($a['points'])]
            <=> [$rank($b), -$b['pct'], -$b['delta'], -count($b['points'])]);
        $picked = array_values(array_filter($cands, fn ($c) => $c['delta'] >= 0));
        if (! $picked) {
            $picked = [$cands[0]]; // semua turun: tampilkan satu yang paling mending
        }
        $picked = array_slice($picked, 0, 4);
        return [
            'kind' => 'loads',
            'title' => count($picked) > 1 ? 'Kenaikan Beban Gerakan' : 'Beban ' . $picked[0]['name'],
            'unit' => 'kg',
            'axis' => count($done),
            'first_label' => $done->first()->scheduled_date->translatedFormat('d M'),
            'last_label' => $done->last()->scheduled_date->translatedFormat('d M'),
            'series' => $picked,
        ];
    }

    /** Gambar grafik garis sederhana: garis aksen, titik berlabel nilai pertama & terakhir. */
    private function drawChart($im, int $x, int $y, int $w, int $h, array $points, $accent, $muted, $faint, $ink): void
    {
        $values = array_column($points, 'value');
        $min = min($values);
        $max = max($values);
        if ($max - $min < 0.001) {
            $max += 1;
            $min -= 1;
        }
        $pad = ($max - $min) * 0.18;
        $max += $pad;
        $min = max(0, $min - $pad);
        $top = $y + 44;          // ruang label nilai di atas titik tertinggi
        $bottom = $y + $h - 40;  // ruang label tanggal di bawah
        $n = count($points);
        $px = fn (int $i) => $n === 1 ? $x + $w / 2 : $x + 26 + $i * ($w - 52) / ($n - 1);
        $py = fn (float $v) => $bottom - ($v - $min) / ($max - $min) * ($bottom - $top);

        for ($g = 0; $g <= 3; $g++) {
            $gy = (int) ($top + ($bottom - $top) * $g / 3);
            imagefilledrectangle($im, $x, $gy, $x + $w, $gy + 1, $faint);
        }
        imagesetthickness($im, 5);
        for ($i = 0; $i < $n - 1; $i++) {
            imageline($im, (int) $px($i), (int) $py($points[$i]['value']), (int) $px($i + 1), (int) $py($points[$i + 1]['value']), $accent);
        }
        imagesetthickness($im, 1);
        foreach ($points as $i => $p) {
            $cx = (int) $px($i);
            $cy = (int) $py($p['value']);
            imagefilledellipse($im, $cx, $cy, 22, 22, $accent);
            $white = imagecolorallocate($im, 255, 255, 255);
            imagefilledellipse($im, $cx, $cy, 11, 11, $white);
            if ($i === 0 || $i === $n - 1) {
                $align = $i === 0 ? 'left' : 'right';
                $vx = $i === 0 ? $cx - 6 : $cx + 6;
                $this->text($im, 26, $vx, $cy - 20, $ink, 'bold', $this->fmt($p['value']), $align);
                $this->text($im, 21, $cx, $bottom + 32, $muted, 'regular', $p['label'], 'center');
            }
        }
    }

    /**
     * Grafik multi-garis: beberapa tren beban dalam satu bidang. Tiap seri diskalakan ke
     * rentang nilainya sendiri agar tren gerakan berbeban kecil tetap terbaca (garis datar
     * digambar di tengah); angka asli awal -> akhir ada di legenda di bawah grafik.
     * Posisi x mengikuti urutan sesi selesai klien (sumbu bersama), jadi garis yang
     * titiknya dari sesi berbeda tetap sejajar waktunya.
     */
    private function drawChartMulti($im, int $x, int $y, int $w, int $h, array $chart, array $colors, $muted, $faint): void
    {
        $top = $y + 26;
        $bottom = $y + $h - 40;
        $n = max(2, (int) $chart['axis']);
        $px = fn (int $xi) => $x + 26 + $xi * ($w - 52) / ($n - 1);
        for ($g = 0; $g <= 3; $g++) {
            $gy = (int) ($top + ($bottom - $top) * $g / 3);
            imagefilledrectangle($im, $x, $gy, $x + $w, $gy + 1, $faint);
        }
        $white = imagecolorallocate($im, 255, 255, 255);
        foreach ($chart['series'] as $si => $sr) {
            $col = $colors[$si % count($colors)];
            $vals = array_column($sr['points'], 'value');
            $min = min($vals);
            $max = max($vals);
            $flat = ($max - $min) < 0.001;
            if (! $flat) {
                $pad = ($max - $min) * 0.15;
                $max += $pad;
                $min -= $pad;
            }
            $py = function (float $v) use ($flat, $min, $max, $top, $bottom) {
                if ($flat) {
                    return (int) ($top + ($bottom - $top) * 0.45);
                }
                return (int) ($bottom - ($v - $min) / ($max - $min) * ($bottom - $top));
            };
            $pts = $sr['points'];
            imagesetthickness($im, 4);
            for ($i = 0; $i < count($pts) - 1; $i++) {
                imageline($im, (int) $px($pts[$i]['xi']), $py($pts[$i]['value']), (int) $px($pts[$i + 1]['xi']), $py($pts[$i + 1]['value']), $col);
            }
            imagesetthickness($im, 1);
            foreach ([$pts[0], $pts[count($pts) - 1]] as $pt) {
                $cx = (int) $px($pt['xi']);
                $cy = $py($pt['value']);
                imagefilledellipse($im, $cx, $cy, 20, 20, $col);
                imagefilledellipse($im, $cx, $cy, 10, 10, $white);
            }
        }
        $this->text($im, 21, $x + 20, $bottom + 32, $muted, 'regular', $chart['first_label']);
        $this->text($im, 21, $x + $w - 20, $bottom + 32, $muted, 'regular', $chart['last_label'], 'right');
    }

    /** Alokasi warna GD dari string hex #rrggbb. */
    private function rgb($im, string $hex)
    {
        return imagecolorallocate($im, hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)));
    }

    /** Teks pil beban di kanan baris gerakan: beban top set, atau durasi untuk gerakan timed. */
    private function pill(array $p): array
    {
        if (($p['kg'] ?? 0) > 0) {
            $t = $this->fmt((float) $p['kg']) . ' kg';
        } elseif (($p['timed'] ?? false) && !empty($p['sets_detail'])) {
            $t = max(array_map(fn ($sd) => (float) ($sd['reps'] ?? 0), $p['sets_detail'])) . ' detik';
        } else {
            return ['', 0];
        }
        return [$t, (int) $this->textWidth(25, 'bold', $t) + 36];
    }

    /** Nilai statistik di tengah kotak; ukuran huruf mengecil otomatis sampai muat. */
    private function statValue($im, int $bx, int $bw, int $baseline, $color, string $val): void
    {
        $size = 38;
        while ($size > 26 && $this->textWidth($size, 'xbold', $val) > $bw - 24) {
            $size -= 2;
        }
        $this->text($im, $size, $bx + $bw / 2, $baseline, $color, 'xbold', $val, 'center');
    }

    /** Format angka ala Indonesia: desimal koma, tanpa ,0 di belakang. */
    private function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',');
    }

    private function text($im, float $size, float $x, float $y, $color, string $weight, string $str, string $align = 'left'): float
    {
        $font = $this->fonts[$weight];
        $w = $this->textWidth($size, $weight, $str);
        if ($align === 'center') {
            $x -= $w / 2;
        } elseif ($align === 'right') {
            $x -= $w;
        }
        imagettftext($im, $size, 0, (int) $x, (int) $y, $color, $font, $str);
        return $w;
    }

    private function textWidth(float $size, string $weight, string $str): float
    {
        $bb = imagettfbbox($size, 0, $this->fonts[$weight], $str);
        return $bb[2] - $bb[0];
    }

    /** Potong teks dengan "..." sampai muat lebar maksimum. */
    private function fit(string $str, string $weight, float $size, int $maxW): string
    {
        if ($this->textWidth($size, $weight, $str) <= $maxW) {
            return $str;
        }
        while ($str !== '' && $this->textWidth($size, $weight, $str . '...') > $maxW) {
            $str = mb_substr($str, 0, -1);
        }
        return rtrim($str) . '...';
    }

    /** Bungkus teks per kata mengikuti lebar maksimum. */
    private function wrap(string $text, string $weight, float $size, int $maxW): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/', trim($text)) as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($this->textWidth($size, $weight, $try) > $maxW && $line !== '') {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines ?: [''];
    }

    /** Persegi sudut membulat (kotak + 4 lingkaran sudut). */
    private function rrect($im, int $x1, int $y1, int $x2, int $y2, int $r, $color): void
    {
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        imagefilledellipse($im, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $color);
    }
}
