<?php

namespace App\Services;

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
 * Blok progres per otot (progressByMuscle di AiWorkoutService): grafik garis
 * per bagian otot, satu garis per area dari beban terberat gerakan wakilnya
 * sesi ke sesi, legenda berisi area + gerakan wakil + beban awal ke akhir.
 * Hanya area yang naik yang tampil; bloknya hilang bila belum ada data
 * kenaikan (klien baru). Blok pengukuran terakhir tetap menampilkan angka
 * komposisi tubuh terbaru.
 *
 * Tipografi memakai Plus Jakarta Sans (font aplikasi) dari resources/fonts;
 * bila berkasnya hilang, jatuh ke DejaVu Sans bawaan server. "Logo" Neil
 * sementara tipografis (teks GYM Tracker by Coach Neil) sampai ada berkas logo.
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
            'script' => is_file("$dir/Allura-Regular.ttf") ? "$dir/Allura-Regular.ttf" : "$dejavu/DejaVuSans-Bold.ttf",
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
        $progress = app(AiWorkoutService::class)->progressByMuscle($client, $schedule);
        $bars = $progress['areas'];
        $latest = $client->measurements()->get()->last();
        $nameLines = array_slice($this->wrap($client->name, 'xbold', 56, $cw), 0, 2);
        $tight = count($nameLines) >= 2;

        // ===== Header: brand tipografis + tanggal =====
        $brand = 'GYM TRACKER';
        $bw = $this->text($im, 36, $x, 118, $ink, 'xbold', $brand);
        $this->text($im, 36, $x + $bw + 14, 118, $accent, 'semibold', 'by Coach Neil');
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

        // ===== Progres per bagian otot: grafik garis per area + legenda =====
        if ($bars) {
            $shownAreas = array_slice($bars, 0, 4);
            $this->text($im, 23, $x, $y + 52, $muted, 'semibold', 'PROGRES PER OTOT');
            $this->text($im, 30, $x, $y + 100, $ink, 'bold', 'Kenaikan per Bagian Otot');
            $chartH = $tight ? 176 : 208;
            $palette = $male
                ? ['#1e40af', '#db2777', '#16a34a', '#d97706']
                : ['#db2777', '#2563eb', '#16a34a', '#d97706'];
            $colors = array_map(fn ($hex) => $this->rgb($im, $hex), $palette);
            $this->drawChartMulti($im, $x, $y + 122, $cw, $chartH,
                ['axis' => $progress['axis'], 'first_label' => $progress['first_label'],
                 'last_label' => $progress['last_label'], 'series' => $shownAreas],
                $colors, $muted, $faint);
            $ly = $y + 122 + $chartH + 18;
            foreach ($shownAreas as $si => $a) {
                $col = $colors[$si % count($colors)];
                imagefilledellipse($im, $x + 10, $ly - 8, 18, 18, $col);
                $nameTxt = $this->fit($a['area'] . ' · ' . $a['exercise'], 'semibold', 24, 520);
                $nx = $x + 36;
                $this->text($im, 24, $nx, $ly, $ink, 'semibold', $nameTxt);
                $nx += $this->textWidth(24, 'semibold', $nameTxt) + 16;
                $valTxt = $this->fmt($a['first']) . ' → ' . $this->fmt($a['last']) . ' kg';
                $this->text($im, 24, $nx, $ly, $muted, 'regular', $valTxt);
                $nx += $this->textWidth(24, 'regular', $valTxt) + 14;
                $this->text($im, 24, $nx, $ly, $col, 'bold', '(+' . $this->fmt($a['delta']) . ')');
                $ly += 36;
            }
            $y = $ly + 12;
        }

        // ===== Highlight gerakan: nama + beban TERBERAT saja (tanpa rincian set) =====
        // Sesuai permintaan: kartu cukup menampilkan beban top set per gerakan agar
        // kenaikan/stabilnya terbaca sekilas; rincian per set hidup di History & aplikasi.
        // Baris yang ringkas membuat SEMUA gerakan hari itu bisa tampil.
        if ($perf) {
            $cap = 8;
            if ($bars && $latest) {
                $cap = 6;
            } elseif ($bars || $latest) {
                $cap = 7;
            }
            if ($bars && count($bars) <= 2 && $cap < 8) {
                $cap++; // blok bar pendek, satu baris highlight ekstra masih muat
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
            // Tiga kotak utama: berat badan, lemak tubuh, lemak visceral
            // (lingkar perut & otot rangka jadi cadangan bila visceral belum diukur).
            $mStats = [[$this->fmt((float) $latest->weight_kg) . ' kg', 'BERAT BADAN']];
            if ($latest->fat_percent !== null) {
                $mStats[] = [$this->fmt((float) $latest->fat_percent) . '%', 'LEMAK TUBUH'];
            }
            if ($latest->visceral_fat !== null) {
                $mStats[] = [$this->fmt((float) $latest->visceral_fat), 'LEMAK VISCERAL'];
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
        $this->text($im, 21, self::W / 2, $fy + 96, $muted, 'regular', 'GYM Tracker by Coach Neil', 'center');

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

        $progress = app(AiWorkoutService::class)->progressByMuscle($client, $schedule);
        $gainer = $progress['best'];
        $weightDelta = null;
        if (! $gainer) {
            $measures = $client->measurements()->get();
            if ($measures->count() >= 2) {
                $weightDelta = (float) $measures->last()->weight_kg - (float) $measures->first()->weight_kg;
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
        $this->text($im, 36, $x + $bw + 14, 118, $accent, 'semibold', 'by Coach Neil');
        $this->text($im, 26, self::W - $x, 118, $muted, 'regular', $schedule->scheduled_date->translatedFormat('d F Y'), 'right');
        imagefilledrectangle($im, $x, 146, self::W - $x, 153, $accent);

        // ===== Ucapan =====
        $this->text($im, 23, $x, 252, $muted, 'semibold', 'PAKET LATIHAN SELESAI');
        // Tulisan selamat huruf sambung (script) agar terasa perayaan; huruf besar-kecil
        // karena font script memang dirancang untuk itu.
        $this->text($im, 118, $x, 372, $accent, 'script', 'Selamat!');
        $y = 372;
        // Nama klien di dalam pil kotak aksen, senada pil indikator progres di bawah.
        $nameSize = 42;
        while ($nameSize > 26 && $this->textWidth($nameSize, 'xbold', $client->name) > $cw - 120) {
            $nameSize -= 2;
        }
        $namePillW = (int) min($cw, $this->textWidth($nameSize, 'xbold', $client->name) + 96);
        $namePillX = (int) ((self::W - $namePillW) / 2);
        $this->rrect($im, $namePillX, $y + 30, $namePillX + $namePillW, $y + 108, 39, $accent);
        $this->text($im, $nameSize, self::W / 2, $y + 69 + $nameSize * 0.36, $white, 'xbold', $client->name, 'center');
        $y += 108;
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
                $this->fit("Pencapaian terbaik: {$gainer['name']} {$this->fmt($gainer['first'])} → {$this->fmt($gainer['last'])} kg", 'semibold', 28, $cw));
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

        // ===== Transformasi tubuh: pengukuran awal -> akhir + ucapan (pengganti grafik
        // di kartu ini; grafik kenaikan per otot hanya di kartu akhir sesi) =====
        $measures = $client->measurements()
            ->where('measured_at', '<=', $schedule->scheduled_date->toDateString())->get();
        if ($measures->count() >= 2) {
            $firstM = $measures->first();
            $lastM = $measures->last();
            $goalNaik = str_contains(strtolower((string) $client->goal), 'naik massa');
            // [label, field, satuan, arah membaik: -1 turun bagus, +1 naik bagus]
            $defs = [
                ['Berat Badan', 'weight_kg', 'kg', $goalNaik ? 1 : -1],
                ['Lemak Tubuh', 'fat_percent', '%', -1],
                ['Lemak Visceral', 'visceral_fat', '', -1],
                ['Otot Rangka', 'muscle_whole', '%', 1],
                ['Lingkar Perut', 'waist_cm', 'cm', -1],
            ];
            $rows = [];
            foreach ($defs as [$label, $field, $unit, $goodDir]) {
                if ($firstM->$field === null || $lastM->$field === null) {
                    continue;
                }
                $delta = (float) $lastM->$field - (float) $firstM->$field;
                $rows[] = [
                    'label' => $label, 'field' => $field, 'unit' => $unit,
                    'from' => (float) $firstM->$field, 'to' => (float) $lastM->$field,
                    'delta' => $delta, 'improved' => $delta * $goodDir > 0.001,
                ];
            }
            if ($rows) {
                // Ucapan otomatis dari yang benar-benar membaik (maks 3 hal).
                $praise = [];
                $byField = collect($rows)->keyBy('field');
                if (($byField['fat_percent']['improved'] ?? false)) {
                    $praise[] = 'body fat kamu turun';
                }
                if (($byField['muscle_whole']['improved'] ?? false)) {
                    $praise[] = 'otot kamu naik';
                }
                if (($byField['waist_cm']['improved'] ?? false)) {
                    $praise[] = 'lingkar perut menyusut';
                }
                if (($byField['weight_kg']['improved'] ?? false)) {
                    $praise[] = $goalNaik ? 'berat badanmu naik sehat' : 'berat badanmu turun';
                }
                if (($byField['visceral_fat']['improved'] ?? false)) {
                    $praise[] = 'lemak visceral berkurang';
                }
                $praise = array_slice($praise, 0, 3);
                if ($praise) {
                    $joined = count($praise) > 1
                        ? implode(', ', array_slice($praise, 0, -1)) . ' dan ' . end($praise)
                        : $praise[0];
                    $ucapan = ucfirst($joined) . '. Kerja kerasmu terbayar!';
                } else {
                    $ucapan = 'Konsistensimu menyelesaikan paket ini adalah pencapaian tersendiri. Terus lanjutkan!';
                }
                $analysis = $client->compositionAnalysis($schedule->scheduled_date->toDateString());
                if ($analysis) {
                    $ucapan = match ($analysis['scenario']) {
                        7 => 'Lemakmu turun dan bobot murnimu naik, hasil paling ideal. Kerja kerasmu terbayar!',
                        8 => 'Lemakmu turun tanpa mengorbankan ototmu. Kerja kerasmu terbayar!',
                        4 => 'Bobot murnimu naik dengan lemak terkendali. Kerja kerasmu terbayar!',
                        default => $ucapan . ' Coach Neil sudah siapkan penyesuaian buat langkah berikutnya.',
                    };
                }
                $ucapanLines = $this->wrap($ucapan, 'semibold', 27, $cw);

                $base = $y + 82 + 14; // tepat di bawah pil indikator
                $avail = self::FOOTER_Y - 36 - $base;
                while (count($rows) > 3 && 122 + count($rows) * 46 + 18 + count($ucapanLines) * 38 > $avail) {
                    array_pop($rows);
                }
                if (122 + count($rows) * 46 + 18 + count($ucapanLines) * 38 > $avail) {
                    $ucapanLines = [];
                }
                if (122 + count($rows) * 46 <= $avail) {
                    $green = $this->rgb($im, $variant === 2 ? '#4ade80' : '#16a34a');
                    $this->text($im, 23, $x, $base + 52, $muted, 'semibold', 'TRANSFORMASI TUBUH');
                    $this->text($im, 30, $x, $base + 100, $ink, 'bold',
                        'Pengukuran ' . $firstM->measured_at->translatedFormat('d M') . ' → ' . $lastM->measured_at->translatedFormat('d M Y'));
                    $ry = $base + 122;
                    foreach ($rows as $r) {
                        $this->text($im, 26, $x, $ry + 32, $ink, 'semibold', $r['label']);
                        $valTxt = $this->fmt($r['from']) . ' → ' . $this->fmt($r['to']) . ($r['unit'] !== '' ? ' ' . $r['unit'] : '');
                        $this->text($im, 26, $x + 400, $ry + 32, $muted, 'regular', $valTxt);
                        if (abs($r['delta']) < 0.001) {
                            $deltaTxt = '(tetap)';
                        } else {
                            $deltaTxt = '(' . ($r['delta'] < 0 ? 'turun ' : 'naik ') . $this->fmt(abs($r['delta'])) . ($r['unit'] !== '' ? ' ' . $r['unit'] : '') . ')';
                        }
                        $this->text($im, 26, self::W - $x, $ry + 32, $r['improved'] ? $green : $muted, 'bold', $deltaTxt, 'right');
                        $ry += 46;
                    }
                    $ry += 18;
                    foreach ($ucapanLines as $line) {
                        $this->text($im, 27, $x, $ry + 30, $accent, 'semibold', $line);
                        $ry += 38;
                    }
                }
            }
        }

        // ===== Footer =====
        $fy = self::FOOTER_Y;
        imagefilledrectangle($im, $x, $fy, self::W - $x, $fy + 1, $faint);
        $this->text($im, 27, self::W / 2, $fy + 58, $ink, 'bold', 'Personal Trainer: Coach Neil', 'center');
        $this->text($im, 21, self::W / 2, $fy + 96, $muted, 'regular', 'GYM Tracker by Coach Neil', 'center');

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
    public function overlayPng(Schedule $schedule, string $warna = 'putih', int $sessionNo = 1, int $sessionTotal = 1, string $gaya = 'klasik', bool $akhir = false): string
    {
        return match ($gaya) {
            'besar' => $this->overlayBesar($schedule, $warna, $sessionNo, $sessionTotal, $akhir),
            'strip' => $this->overlayStrip($schedule, $warna, $sessionNo, $sessionTotal, $akhir),
            'daftar' => $this->overlayDaftar($schedule, $warna, $sessionNo, $sessionTotal, $akhir),
            'story' => $this->overlayStory($schedule, $warna, $sessionNo, $sessionTotal, $akhir),
            'penuh' => $this->overlayPenuh($schedule, $warna),
            default => $this->overlayKlasik($schedule, $warna, $sessionNo, $sessionTotal, $akhir),
        };
    }

    /** Total perjalanan sampai sesi ini untuk stiker khusus akhir paket. */
    private function overlayTotals(Schedule $schedule): array
    {
        $done = $schedule->client->schedules()->where('status', 'completed')
            ->where(fn ($q) => $q->where('finished_at', '<', $schedule->finished_at)
                ->orWhere(fn ($q2) => $q2->where('finished_at', $schedule->finished_at)->where('id', '<=', $schedule->id)))
            ->orderBy('finished_at')->orderBy('id')->limit(60)->get();
        $progress = app(AiWorkoutService::class)->progressByMuscle($schedule->client, $schedule);

        return [
            'sessions' => max(1, $done->count()),
            'minutes' => (int) $done->sum('duration_minutes'),
            'gainer' => $progress['best'],
            'areas' => $progress['areas'],
        ];
    }

    /** Baris pencapaian terbaik untuk stiker akhir paket. */
    private function overlayBestLine(?array $gainer): string
    {
        return $gainer
            ? $gainer['name'] . ' ' . $this->fmt($gainer['first']) . ' → ' . $this->fmt($gainer['last']) . ' kg'
            : 'Indikator progres: penuh';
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
        $t(34, $x + $bw + 12, 86, 'semibold', 'by Coach Neil');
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

    /**
     * Gaya KARTU PENUH (1080x1920): seluruh kartu selamat versi stiker transparan,
     * khusus akhir paket. Teks mengikuti pilihan warna, elemen aksen tetap aksen.
     */
    private function overlayPenuh(Schedule $schedule, string $warna): string
    {
        $client = $schedule->client;
        $male = $client->gender === 'Pria';
        $W = self::W;
        $H = self::H;
        $x = self::M;
        $cw = $W - 2 * $x;
        [$im, $col, $shadow] = $this->overlayBase($W, $H, $warna, $male);
        $t = $this->overlayText($im, $col, $shadow);
        $accent = $this->rgb($im, $male ? '#2563eb' : '#db2777');
        $white = imagecolorallocate($im, 255, 255, 255);
        $green = $this->rgb($im, '#22c55e');
        $tot = $this->overlayTotals($schedule);
        $gainer = $tot['gainer'];

        // Kepala brand
        $bw = $t(36, $x, 118, 'xbold', 'GYM TRACKER');
        $this->text($im, 36, $x + $bw + 14, 118, $accent, 'semibold', 'by Coach Neil');
        $t(26, $W - $x, 118, 'regular', $schedule->scheduled_date->translatedFormat('d F Y'), 'right');
        imagefilledrectangle($im, $x, 146, $W - $x, 153, $accent);

        // Ucapan + nama dalam pil
        $t(23, $x, 252, 'semibold', 'PAKET LATIHAN SELESAI');
        $this->text($im, 118, $x, 372, $accent, 'script', 'Selamat!');
        $y = 372;
        $nameSize = 42;
        while ($nameSize > 26 && $this->textWidth($nameSize, 'xbold', $client->name) > $cw - 120) {
            $nameSize -= 2;
        }
        $namePillW = (int) min($cw, $this->textWidth($nameSize, 'xbold', $client->name) + 96);
        $namePillX = (int) (($W - $namePillW) / 2);
        $this->rrect($im, $namePillX, $y + 30, $namePillX + $namePillW, $y + 108, 39, $accent);
        $this->text($im, $nameSize, $W / 2, $y + 69 + $nameSize * 0.36, $white, 'xbold', $client->name, 'center');
        $y += 108;

        $y += 44;
        $pesan = "Kamu telah menyelesaikan {$tot['sessions']} sesi latihan bersama Coach Neil dan berhasil melampaui progresmu sebelumnya. Coach Neil sangat bangga padamu!";
        foreach ($this->wrap($pesan, 'regular', 30, $cw) as $line) {
            $y += 47;
            $t(30, $x, $y, 'regular', $line);
        }
        $y += 10;
        foreach ($this->wrap('Terus pertahankan semangat dan konsistensinya ya. Perjalanan sehatmu baru saja dimulai.', 'regular', 30, $cw) as $line) {
            $y += 47;
            $t(30, $x, $y, 'regular', $line);
        }

        // Statistik pencapaian (tanpa kotak agar foto tetap terlihat)
        $y += 40;
        $stats = [
            [$tot['sessions'] . '', 'TOTAL SESI'],
            [$tot['minutes'] . ' Menit', 'TOTAL LATIHAN'],
            [$gainer ? '+' . $this->fmt($gainer['delta']) . ' kg' : $tot['sessions'] . ' Sesi', $gainer ? 'KENAIKAN TERBAIK' : 'SELESAI'],
        ];
        $bw3 = intdiv($cw - 40, 3);
        foreach ($stats as $i => [$val, $lab]) {
            $bx = $x + $i * ($bw3 + 20);
            $size = 52;
            while ($size > 30 && $this->textWidth($size, 'xbold', $val) > $bw3 - 8) {
                $size -= 2;
            }
            $t($size, $bx + $bw3 / 2, $y + 56, 'xbold', $val, 'center');
            $t(21, $bx + $bw3 / 2, $y + 98, 'semibold', $lab, 'center');
        }
        $y += 126;

        if ($gainer) {
            $y += 44;
            $t(28, $x, $y, 'semibold', $this->fit('Pencapaian terbaik: ' . $this->overlayBestLine($gainer), 'semibold', 28, $cw));
        }
        $done = $client->schedules()->where('status', 'completed')
            ->where(fn ($q) => $q->where('finished_at', '<', $schedule->finished_at)
                ->orWhere(fn ($q2) => $q2->where('finished_at', $schedule->finished_at)->where('id', '<=', $schedule->id)))
            ->orderBy('finished_at')->orderBy('id')->limit(60)->get();
        $firstDate = $done->first()?->scheduled_date ?? $schedule->scheduled_date;
        $y += 44;
        $t(25, $x, $y, 'regular', 'Perjalananmu: ' . $firstDate->translatedFormat('d M Y') . ' sampai ' . $schedule->scheduled_date->translatedFormat('d M Y'));
        $y += 30;

        // Pil indikator penuh
        $pillTxt = 'INDIKATOR PROGRES: PENUH';
        $pillW = (int) $this->textWidth(24, 'bold', $pillTxt) + 64;
        $pillX = (int) (($W - $pillW) / 2);
        $this->rrect($im, $pillX, $y + 26, $pillX + $pillW, $y + 82, 28, $accent);
        $this->text($im, 24, $W / 2, $y + 65, $white, 'bold', $pillTxt, 'center');
        $y += 82;

        // Transformasi tubuh + ucapan
        $measures = $client->measurements()
            ->where('measured_at', '<=', $schedule->scheduled_date->toDateString())->get();
        if ($measures->count() >= 2) {
            $firstM = $measures->first();
            $lastM = $measures->last();
            $goalNaik = str_contains(strtolower((string) $client->goal), 'naik massa');
            $defs = [
                ['Berat Badan', 'weight_kg', 'kg', $goalNaik ? 1 : -1],
                ['Lemak Tubuh', 'fat_percent', '%', -1],
                ['Lemak Visceral', 'visceral_fat', '', -1],
                ['Otot Rangka', 'muscle_whole', '%', 1],
                ['Lingkar Perut', 'waist_cm', 'cm', -1],
            ];
            $rows = [];
            foreach ($defs as [$label, $field, $unit, $goodDir]) {
                if ($firstM->$field === null || $lastM->$field === null) {
                    continue;
                }
                $delta = (float) $lastM->$field - (float) $firstM->$field;
                $rows[] = ['label' => $label, 'field' => $field, 'unit' => $unit,
                    'from' => (float) $firstM->$field, 'to' => (float) $lastM->$field,
                    'delta' => $delta, 'improved' => $delta * $goodDir > 0.001];
            }
            if ($rows) {
                $praise = [];
                $byField = collect($rows)->keyBy('field');
                if (($byField['fat_percent']['improved'] ?? false)) {
                    $praise[] = 'body fat kamu turun';
                }
                if (($byField['muscle_whole']['improved'] ?? false)) {
                    $praise[] = 'otot kamu naik';
                }
                if (($byField['waist_cm']['improved'] ?? false)) {
                    $praise[] = 'lingkar perut menyusut';
                }
                if (($byField['weight_kg']['improved'] ?? false)) {
                    $praise[] = $goalNaik ? 'berat badanmu naik sehat' : 'berat badanmu turun';
                }
                if (($byField['visceral_fat']['improved'] ?? false)) {
                    $praise[] = 'lemak visceral berkurang';
                }
                $praise = array_slice($praise, 0, 3);
                $ucapan = $praise
                    ? ucfirst(count($praise) > 1 ? implode(', ', array_slice($praise, 0, -1)) . ' dan ' . end($praise) : $praise[0]) . '. Kerja kerasmu terbayar!'
                    : 'Konsistensimu menyelesaikan paket ini adalah pencapaian tersendiri. Terus lanjutkan!';
                // Analisis 9 skenario komposisi (Ade Rai) mempertajam ucapan bila datanya ada.
                $analysis = $client->compositionAnalysis($schedule->scheduled_date->toDateString());
                if ($analysis) {
                    $ucapan = match ($analysis['scenario']) {
                        7 => 'Lemakmu turun dan bobot murnimu naik, hasil paling ideal. Kerja kerasmu terbayar!',
                        8 => 'Lemakmu turun tanpa mengorbankan ototmu. Kerja kerasmu terbayar!',
                        4 => 'Bobot murnimu naik dengan lemak terkendali. Kerja kerasmu terbayar!',
                        default => $ucapan . ' Coach Neil sudah siapkan penyesuaian buat langkah berikutnya.',
                    };
                }
                $ucapanLines = $this->wrap($ucapan, 'semibold', 27, $cw);
                $base = $y + 14;
                $avail = self::FOOTER_Y - 12 - $base;
                while (count($rows) > 3 && 122 + count($rows) * 46 + 18 + count($ucapanLines) * 38 > $avail) {
                    array_pop($rows);
                }
                if (122 + count($rows) * 46 + 18 + count($ucapanLines) * 38 > $avail) {
                    $ucapanLines = [];
                }
                if (122 + count($rows) * 46 <= $avail) {
                    $t(23, $x, $base + 52, 'semibold', 'TRANSFORMASI TUBUH');
                    $t(30, $x, $base + 100, 'bold', 'Pengukuran ' . $firstM->measured_at->translatedFormat('d M') . ' → ' . $lastM->measured_at->translatedFormat('d M Y'));
                    $ry = $base + 122;
                    foreach ($rows as $r) {
                        $t(26, $x, $ry + 32, 'semibold', $r['label']);
                        $t(26, $x + 400, $ry + 32, 'regular', $this->fmt($r['from']) . ' → ' . $this->fmt($r['to']) . ($r['unit'] !== '' ? ' ' . $r['unit'] : ''));
                        $deltaTxt = abs($r['delta']) < 0.001 ? '(tetap)'
                            : '(' . ($r['delta'] < 0 ? 'turun ' : 'naik ') . $this->fmt(abs($r['delta'])) . ($r['unit'] !== '' ? ' ' . $r['unit'] : '') . ')';
                        $this->text($im, 26, $W - $x, $ry + 32, $r['improved'] ? $green : $col, 'bold', $deltaTxt, 'right');
                        $ry += 46;
                    }
                    $ry += 18;
                    foreach ($ucapanLines as $line) {
                        $this->text($im, 27, $x, $ry + 30, $accent, 'semibold', $line);
                        $ry += 38;
                    }
                }
            }
        }

        // Footer
        $t(28, $W / 2, self::FOOTER_Y + 66, 'bold', 'Personal Trainer: Coach Neil', 'center');
        $t(24, $W / 2, self::FOOTER_Y + 108, 'regular', 'GYM Tracker by Coach Neil', 'center');

        return $this->pngOut($im);
    }

    /** Gaya KLASIK (1080x720): kepala, nama + program, 3 statistik sebaris, beban terberat. */
    private function overlayKlasik(Schedule $schedule, string $warna, int $sessionNo, int $sessionTotal, bool $akhir = false): string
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
        $perf = $schedule->normalizedPerformance();
        if ($akhir) {
            $tot = $this->overlayTotals($schedule);
            $t(29, $x, 262, 'semibold', 'PAKET LATIHAN SELESAI');
            $stats = [
                [$tot['sessions'] . '', 'TOTAL SESI'],
                [$tot['minutes'] . ' Menit', 'TOTAL LATIHAN'],
                [$tot['gainer'] ? '+' . $this->fmt($tot['gainer']['delta']) . ' kg' : count($perf) . '', $tot['gainer'] ? 'KENAIKAN TERBAIK' : 'GERAKAN'],
            ];
        } else {
            $program = $schedule->program?->day_label ?? 'Latihan Bersama PT';
            $t(29, $x, 262, 'semibold', $this->fit($program, 'semibold', 29, $cw));
            $stats = [
                [($schedule->duration_minutes ?? 0) . ' Menit', 'DURASI'],
                [$sessionNo . '/' . $sessionTotal, 'SESI KE'],
                [count($perf) . '', 'GERAKAN'],
            ];
        }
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
        if ($akhir) {
            $t(25, $x, 560, 'semibold', 'PENCAPAIAN TERBAIK');
            $t(40, $x, 618, 'xbold', $this->fit($this->overlayBestLine($tot['gainer']), 'xbold', 40, $cw));
        } elseif ($top) {
            $t(25, $x, 560, 'semibold', 'BEBAN TERBERAT HARI INI');
            $t(40, $x, 618, 'xbold', $this->fit($top['name'] . ' ' . $this->fmt((float) $top['kg']) . ' kg', 'xbold', 40, $cw));
        } else {
            $t(25, $x, 560, 'semibold', 'SESI LATIHAN SELESAI');
            $t(40, $x, 618, 'xbold', $this->fit($client->name . ' bersama Coach Neil', 'xbold', 40, $cw));
        }
        return $this->pngOut($im);
    }

    /** Gaya STATISTIK BESAR (1080x1080): durasi raksasa di tengah, statistik lain di bawahnya. */
    private function overlayBesar(Schedule $schedule, string $warna, int $sessionNo, int $sessionTotal, bool $akhir = false): string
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
        $tot = $akhir ? $this->overlayTotals($schedule) : null;
        $program = $akhir ? 'PAKET LATIHAN SELESAI' : ($schedule->program?->day_label ?? 'Latihan Bersama PT');
        $t(28, $x, 268, 'semibold', $this->fit($program, 'semibold', 28, $cw));

        $dur = $akhir ? $tot['sessions'] . ' Sesi' : ($schedule->duration_minutes ?? 0) . ' Menit';
        $size = 190;
        while ($size > 60 && $this->textWidth($size, 'xbold', $dur) > $cw) {
            $size -= 6;
        }
        $t($size, $W / 2, 590, 'xbold', $dur, 'center');
        $t(24, $W / 2, 652, 'semibold', $akhir ? 'TOTAL SESI SELESAI' : 'DURASI LATIHAN', 'center');

        $perf = $schedule->normalizedPerformance();
        $half = intdiv($cw, 2);
        $pair = $akhir
            ? [[$tot['minutes'] . ' Menit', 'TOTAL LATIHAN'], [$tot['gainer'] ? '+' . $this->fmt($tot['gainer']['delta']) . ' kg' : count($perf) . '', $tot['gainer'] ? 'KENAIKAN TERBAIK' : 'GERAKAN']]
            : [[$sessionNo . '/' . $sessionTotal, 'SESI KE'], [count($perf) . '', 'GERAKAN']];
        foreach ($pair as $i => [$v, $l]) {
            $cx = $x + $half * $i + $half / 2;
            $t(64, $cx, 812, 'xbold', $v, 'center');
            $t(22, $cx, 860, 'semibold', $l, 'center');
        }

        $top = $this->overlayTopLoad($schedule);
        if ($akhir) {
            $t(22, $W / 2, 962, 'semibold', 'PENCAPAIAN TERBAIK', 'center');
            $t(46, $W / 2, 1026, 'xbold', $this->fit($this->overlayBestLine($tot['gainer']), 'xbold', 46, $cw), 'center');
        } elseif ($top) {
            $t(22, $W / 2, 962, 'semibold', 'BEBAN TERBERAT HARI INI', 'center');
            $t(46, $W / 2, 1026, 'xbold', $this->fit($top['name'] . ' ' . $this->fmt((float) $top['kg']) . ' kg', 'xbold', 46, $cw), 'center');
        }
        return $this->pngOut($im);
    }

    /** Gaya STRIP RINGKAS (1080x360): satu strip lebar untuk pojok foto. */
    private function overlayStrip(Schedule $schedule, string $warna, int $sessionNo, int $sessionTotal, bool $akhir = false): string
    {
        $client = $schedule->client;
        $W = 1080;
        $H = 360;
        $x = 64;
        $cw = $W - 2 * $x;
        [$im, $col, $shadow] = $this->overlayBase($W, $H, $warna, $client->gender === 'Pria');
        $t = $this->overlayText($im, $col, $shadow);

        $bw = $t(30, $x, 82, 'xbold', 'GYM TRACKER');
        $t(30, $x + $bw + 10, 82, 'semibold', 'by Coach Neil');
        $t(24, $W - $x, 82, 'regular', $schedule->scheduled_date->translatedFormat('d F Y'), 'right');
        imagefilledrectangle($im, $x, 102, $W - $x, 106, $col);

        $perf = $schedule->normalizedPerformance();
        $tot = $akhir ? $this->overlayTotals($schedule) : null;
        $line2 = $akhir
            ? $client->name . ' • ' . $tot['sessions'] . ' Sesi • ' . $tot['minutes'] . ' Menit • Paket Selesai'
            : $client->name . ' • ' . ($schedule->duration_minutes ?? 0) . ' Menit • ' . count($perf) . ' Gerakan • Sesi ' . $sessionNo . '/' . $sessionTotal;
        $size = 44;
        while ($size > 24 && $this->textWidth($size, 'xbold', $line2) > $cw) {
            $size -= 2;
        }
        $t($size, $W / 2, 208, 'xbold', $line2, 'center');

        $top = $this->overlayTopLoad($schedule);
        $line3 = $akhir
            ? 'Pencapaian terbaik: ' . $this->overlayBestLine($tot['gainer'])
            : ($top
                ? 'Beban terberat: ' . $top['name'] . ' ' . $this->fmt((float) $top['kg']) . ' kg'
                : 'Sesi selesai bersama Coach Neil');
        $t(33, $W / 2, 292, 'semibold', $this->fit($line3, 'semibold', 33, $cw), 'center');
        return $this->pngOut($im);
    }

    /** Gaya DAFTAR GERAKAN (1080 x dinamis): semua gerakan hari itu + beban terberatnya, ala struk. */
    private function overlayDaftar(Schedule $schedule, string $warna, int $sessionNo, int $sessionTotal, bool $akhir = false): string
    {
        $client = $schedule->client;
        $perf = $schedule->normalizedPerformance();
        $tot = $akhir ? $this->overlayTotals($schedule) : null;
        if ($akhir && $tot['areas']) {
            // Daftar akhir paket: kenaikan per bagian otot.
            $rows = array_map(fn ($a) => [
                'name' => preg_replace('/\s*\(.*\)$/', '', $a['area']) . ' · ' . $a['exercise'],
                'kg' => 0,
                'sets_label' => $this->fmt($a['first']) . ' → ' . $this->fmt($a['last']) . ' kg',
            ], array_slice($tot['areas'], 0, 5));
            $extra = 0;
        } else {
            $rows = array_slice($perf, 0, 8);
            $extra = count($perf) - count($rows);
        }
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
        $program = $akhir ? 'PAKET LATIHAN SELESAI · KENAIKAN PER OTOT' : ($schedule->program?->day_label ?? 'Latihan Bersama PT');
        $t(28, $x, 260, 'semibold', $this->fit($program, 'semibold', 28, $cw));

        $y = $rowsY;
        foreach ($rows as $i => $p) {
            $val = ($p['kg'] ?? 0) > 0 ? $this->fmt((float) $p['kg']) . ' kg' : ($p['sets_label'] ?? 'Selesai');
            $t(34, $x, $y + 42, 'semibold', $this->fit($p['name'], 'semibold', 34, 660));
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
        $foot = $akhir
            ? 'Total ' . $tot['sessions'] . ' sesi • ' . $tot['minutes'] . ' menit bersama Coach Neil'
            : 'Total ' . count($perf) . ' gerakan • ' . ($schedule->duration_minutes ?? 0) . ' menit • Sesi ' . $sessionNo . '/' . $sessionTotal;
        $t(28, $W / 2, $y + 66, 'semibold', $foot, 'center');
        return $this->pngOut($im);
    }

    /** Gaya VERTIKAL (1080x1350): statistik menumpuk ke bawah, pas untuk Story. */
    private function overlayStory(Schedule $schedule, string $warna, int $sessionNo, int $sessionTotal, bool $akhir = false): string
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
        $tot = $akhir ? $this->overlayTotals($schedule) : null;
        $program = $akhir ? 'PAKET LATIHAN SELESAI' : ($schedule->program?->day_label ?? 'Latihan Bersama PT');
        $t(30, $x, 290, 'semibold', $this->fit($program, 'semibold', 30, $cw));

        $perf = $schedule->normalizedPerformance();
        $stats = $akhir ? [
            [$tot['sessions'] . ' Sesi', 'TOTAL SESI'],
            [$tot['minutes'] . ' Menit', 'TOTAL LATIHAN'],
            [$tot['gainer'] ? '+' . $this->fmt($tot['gainer']['delta']) . ' kg' : count($perf) . '', $tot['gainer'] ? 'KENAIKAN TERBAIK' : 'GERAKAN'],
        ] : [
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
        if ($akhir) {
            $t(22, $W / 2, 1170, 'semibold', 'PENCAPAIAN TERBAIK', 'center');
            $t(46, $W / 2, 1236, 'xbold', $this->fit($this->overlayBestLine($tot['gainer']), 'xbold', 46, $cw), 'center');
        } elseif ($top) {
            $t(22, $W / 2, 1170, 'semibold', 'BEBAN TERBERAT HARI INI', 'center');
            $t(46, $W / 2, 1236, 'xbold', $this->fit($top['name'] . ' ' . $this->fmt((float) $top['kg']) . ' kg', 'xbold', 46, $cw), 'center');
        } else {
            $t(40, $W / 2, 1220, 'xbold', 'SESI SELESAI', 'center');
        }
        return $this->pngOut($im);
    }

    /**
     * Grafik multi-garis: satu garis per bagian otot (beban terberat gerakan wakilnya
     * sesi ke sesi), warna berbeda per area. Tiap garis diskalakan ke rentang nilainya
     * sendiri agar tren area berbeban kecil tetap terbaca; angka asli ada di legenda.
     * Posisi x mengikuti urutan sesi selesai bersama (xi), label tanggal di bawah.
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
            // Kurva halus Catmull-Rom melewati semua titik data (bukan garis patah-patah);
            // titik ujung digandakan agar kurva mulai dan berakhir tepat di data.
            $pxPts = array_map(fn ($pt) => [(float) $px($pt['xi']), (float) $py($pt['value'])], $pts);
            imagesetthickness($im, 4);
            if (count($pxPts) === 2) {
                imageline($im, (int) $pxPts[0][0], (int) $pxPts[0][1], (int) $pxPts[1][0], (int) $pxPts[1][1], $col);
            } else {
                $ext = array_merge([$pxPts[0]], $pxPts, [$pxPts[count($pxPts) - 1]]);
                for ($i = 1; $i < count($ext) - 2; $i++) {
                    [$x0, $y0] = $ext[$i - 1];
                    [$x1, $y1] = $ext[$i];
                    [$x2, $y2] = $ext[$i + 1];
                    [$x3, $y3] = $ext[$i + 2];
                    $prev = [$x1, $y1];
                    for ($t = 1; $t <= 16; $t++) {
                        $u = $t / 16;
                        $u2 = $u * $u;
                        $u3 = $u2 * $u;
                        $cx = 0.5 * ((2 * $x1) + (-$x0 + $x2) * $u + (2 * $x0 - 5 * $x1 + 4 * $x2 - $x3) * $u2 + (-$x0 + 3 * $x1 - 3 * $x2 + $x3) * $u3);
                        $cy = 0.5 * ((2 * $y1) + (-$y0 + $y2) * $u + (2 * $y0 - 5 * $y1 + 4 * $y2 - $y3) * $u2 + (-$y0 + 3 * $y1 - 3 * $y2 + $y3) * $u3);
                        imageline($im, (int) $prev[0], (int) $prev[1], (int) $cx, (int) $cy, $col);
                        $prev = [$cx, $cy];
                    }
                }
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
