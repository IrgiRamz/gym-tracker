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
        $faintText = imagecolorallocate($im, 148, 163, 184);
        $faint = imagecolorallocate($im, 226, 232, 240);
        $accent = $male ? imagecolorallocate($im, 30, 64, 175) : imagecolorallocate($im, 219, 39, 119);
        $soft = $male ? imagecolorallocate($im, 239, 246, 255) : imagecolorallocate($im, 253, 242, 248);
        $cw = self::W - 2 * self::M;
        $x = self::M;

        $perf = $schedule->normalizedPerformance();
        $series = $this->chartSeries($client, $schedule);
        $latest = $client->measurements()->get()->last();
        $nameLines = array_slice($this->wrap($client->name, 'xbold', 76, $cw), 0, 2);
        $tight = count($nameLines) >= 2;

        // ===== Header: brand tipografis + tanggal =====
        $brand = 'GYM TRACKER';
        $bw = $this->text($im, 38, $x, 118, $ink, 'xbold', $brand);
        $this->text($im, 38, $x + $bw + 14, 118, $accent, 'semibold', 'by Neil');
        $this->text($im, 28, self::W - $x, 118, $muted, 'regular', $schedule->scheduled_date->translatedFormat('d F Y'), 'right');
        imagefilledrectangle($im, $x, 146, self::W - $x, 153, $accent);

        // ===== Nama klien + program =====
        $this->text($im, 25, $x, 226, $muted, 'semibold', 'SESI SELESAI');
        $baseline = 322;
        foreach ($nameLines as $line) {
            $this->text($im, 76, $x, $baseline, $ink, 'xbold', $line);
            $baseline += 92;
        }
        $y = $baseline - 92 + 24; // bawah nama
        $program = $schedule->program?->day_label ?? 'Latihan Bersama PT';
        $pSize = 34;
        while ($pSize > 27 && $this->textWidth($pSize, 'semibold', $program) > $cw) {
            $pSize -= 2;
        }
        $this->text($im, $pSize, $x, $y + 40, $accent, 'semibold', $this->fit($program, 'semibold', $pSize, $cw));
        $y += 40 + 18;

        // ===== Statistik: durasi, sesi ke, jumlah gerakan =====
        $stats = [
            [($schedule->duration_minutes ?? 0) . ' Menit', 'DURASI'],
            [$sessionNo . '/' . $sessionTotal, 'SESI KE'],
            [count($perf) . '', 'GERAKAN'],
        ];
        $y += 26;
        $bw3 = intdiv($cw - 40, 3);
        foreach ($stats as $i => [$val, $lab]) {
            $bx = $x + $i * ($bw3 + 20);
            $this->rrect($im, $bx, $y, $bx + $bw3, $y + 148, 26, $soft);
            $this->statValue($im, $bx, $bw3, $y + 78, $ink, $val);
            $this->text($im, 22, $bx + $bw3 / 2, $y + 118, $muted, 'semibold', $lab, 'center');
        }
        $y += 148;

        // ===== Grafik kenaikan =====
        if ($series) {
            $delta = $series['points'][count($series['points']) - 1]['value'] - $series['points'][0]['value'];
            $deltaTxt = ($delta > 0 ? '+' : '') . $this->fmt($delta) . ' ' . $series['unit'];
            $this->text($im, 25, $x, $y + 56, $muted, 'semibold', 'GRAFIK KENAIKAN');
            $this->text($im, 30, self::W - $x, $y + 58, $accent, 'bold', $deltaTxt, 'right');
            $this->text($im, 34, $x, $y + 108, $ink, 'bold', $series['title']);
            $chartH = $tight ? 184 : 216;
            $this->drawChart($im, $x, $y + 132, $cw, $chartH, $series['points'], $accent, $muted, $faint, $ink);
            $y += 132 + $chartH + 38;
        }

        // ===== Highlight gerakan =====
        if ($perf) {
            $cap = 6;
            if ($series && $latest) {
                $cap = 4;
            } elseif ($series || $latest) {
                $cap = 5;
            }
            if ($tight) {
                $cap = max(3, $cap - 1);
            }
            $shown = array_slice($perf, 0, $cap);
            $this->text($im, 25, $x, $y + 56, $muted, 'semibold', 'HIGHLIGHT GERAKAN & BEBAN HARI INI');
            $y += 82;
            foreach ($shown as $i => $p) {
                [$pillTxt, $pillW] = $this->pill($p);
                $nameW = $cw - $pillW - 30;
                $this->text($im, 34, $x, $y + 36, $ink, 'semibold', $this->fit($p['name'], 'semibold', 34, $nameW));
                $this->text($im, 26, $x, $y + 72, $muted, 'regular', $this->fit($p['sets_label'], 'regular', 26, $cw - 8));
                if (($p['detail_label'] ?? null) !== null) {
                    $this->text($im, 25, $x, $y + 102, $faintText, 'regular', $this->fit($p['detail_label'], 'regular', 25, $cw - 8));
                }
                if ($pillTxt !== '') {
                    $this->rrect($im, self::W - $x - $pillW, $y + 2, self::W - $x, $y + 50, 24, $accent);
                    $this->text($im, 27, self::W - $x - $pillW / 2, $y + 37, $white, 'bold', $pillTxt, 'center');
                }
                $y += 128;
                if ($i < count($shown) - 1) {
                    imagefilledrectangle($im, $x, $y - 13, self::W - $x, $y - 12, $faint);
                }
            }
            $y -= 20; // baris terakhir tidak perlu ruang bawah penuh
            if (count($perf) > count($shown)) {
                $this->text($im, 25, $x, $y + 16, $muted, 'regular', '+' . (count($perf) - count($shown)) . ' gerakan lainnya');
                $y += 34;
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
            if ($y + 62 + 44 + 140 <= self::FOOTER_Y - 24) {
                // Bentuk kotak statistik (lega)
                $this->text($im, 25, $x, $y + 62, $muted, 'semibold', 'PENGUKURAN TERAKHIR');
                $this->text($im, 26, self::W - $x, $y + 64, $muted, 'regular', $latest->measured_at->translatedFormat('d M Y'), 'right');
                $y += 62 + 26;
                $mw = intdiv($cw - (count($mStats) - 1) * 20, count($mStats));
                foreach ($mStats as $i => [$val, $lab]) {
                    $bx = $x + $i * ($mw + 20);
                    $this->rrect($im, $bx, $y, $bx + $mw, $y + 140, 26, $soft);
                    $this->statValue($im, $bx, $mw, $y + 74, $ink, $val);
                    $this->text($im, 22, $bx + $mw / 2, $y + 112, $muted, 'semibold', $lab, 'center');
                }
                $y += 140;
            } elseif ($y + 62 + 92 <= self::FOOTER_Y - 16) {
                // Bentuk ringkas: nilai besar berjajar tanpa kotak
                $this->text($im, 25, $x, $y + 62, $muted, 'semibold', 'PENGUKURAN TERAKHIR • ' . strtoupper($latest->measured_at->translatedFormat('d M Y')));
                $y += 62 + 14;
                $mw = intdiv($cw, count($mStats));
                foreach ($mStats as $i => [$val, $lab]) {
                    $cx = $x + $i * $mw;
                    $this->text($im, 38, $cx, $y + 44, $ink, 'xbold', $val);
                    $this->text($im, 20, $cx, $y + 78, $muted, 'semibold', $lab);
                }
                $y += 92;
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
        $this->text($im, 33, self::W / 2, $fy + 62, $ink, 'bold', 'Personal Trainer: Coach Neil', 'center');
        $this->text($im, 25, self::W / 2, $fy + 106, $muted, 'regular', 'Gym Tracker by Neil', 'center');

        ob_start();
        imagepng($im);
        $png = ob_get_clean();
        imagedestroy($im);
        return $png;
    }

    /**
     * Data grafik kenaikan: tren berat badan dari pengukuran (>= 2 titik),
     * atau tren beban top set gerakan yang kenaikannya paling terasa (>= 2 sesi).
     */
    private function chartSeries(Client $client, Schedule $current): ?array
    {
        $measurements = $client->measurements()->get();
        if ($measurements->count() >= 2) {
            return [
                'title' => 'Berat Badan',
                'unit' => 'kg',
                'points' => $measurements->map(fn ($m) => [
                    'label' => $m->measured_at->translatedFormat('d M'),
                    'value' => (float) $m->weight_kg,
                ])->all(),
            ];
        }

        $done = $client->schedules()->where('status', 'completed')
            ->where(fn ($q) => $q->where('finished_at', '<', $current->finished_at)
                ->orWhere(fn ($q2) => $q2->where('finished_at', $current->finished_at)->where('id', '<=', $current->id)))
            ->orderBy('finished_at')->orderBy('id')->limit(30)->get();
        $byKey = [];
        foreach ($done as $s) {
            foreach ($s->normalizedPerformance() as $p) {
                if (($p['kg'] ?? 0) <= 0 || ($p['timed'] ?? false)) {
                    continue;
                }
                $key = \App\Models\ExerciseMedia::keyFor($p['name']);
                $byKey[$key]['name'] = $p['name'];
                $byKey[$key]['points'][] = ['label' => $s->scheduled_date->translatedFormat('d M'), 'value' => (float) $p['kg']];
            }
        }
        // Pilih seri yang paling layak disebut "kenaikan": diutamakan yang bebannya
        // NAIK, lalu persen kenaikan terbesar, lalu jumlah titik terbanyak.
        $best = null;
        $bestScore = null;
        foreach ($byKey as $cand) {
            $pts = $cand['points'];
            if (count($pts) < 2) {
                continue;
            }
            $first = $pts[0]['value'];
            $last = $pts[count($pts) - 1]['value'];
            $score = [$last > $first ? 1 : 0, $first > 0 ? ($last - $first) / $first : 0, count($pts)];
            if ($bestScore === null || $score > $bestScore) {
                $best = $cand;
                $bestScore = $score;
            }
        }
        return $best ? ['title' => 'Beban ' . $best['name'], 'unit' => 'kg', 'points' => $best['points']] : null;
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
                $this->text($im, 29, $vx, $cy - 22, $ink, 'bold', $this->fmt($p['value']), $align);
                $this->text($im, 23, $cx, $bottom + 34, $muted, 'regular', $p['label'], 'center');
            }
        }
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
        return [$t, (int) $this->textWidth(27, 'bold', $t) + 40];
    }

    /** Nilai statistik di tengah kotak; ukuran huruf mengecil otomatis sampai muat. */
    private function statValue($im, int $bx, int $bw, int $baseline, $color, string $val): void
    {
        $size = 48;
        while ($size > 30 && $this->textWidth($size, 'xbold', $val) > $bw - 24) {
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
