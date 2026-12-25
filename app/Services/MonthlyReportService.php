<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ReportLog;
use App\Models\ReportRecipient;
use App\Models\Schedule;
use Carbon\Carbon;

/**
 * Laporan bulanan untuk atasan: ringkasan sesi + detail per klien,
 * dibuat sebagai PDF dan dikirim ke WA penerima (data master) tiap
 * akhir bulan. PDF ditulis manual (Helvetica) tanpa library tambahan.
 */
class MonthlyReportService
{
    public function __construct(private GowaWhatsappService $wa) {}

    /** Data laporan satu bulan (format YYYY-MM). */
    public function data(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m', $period)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        // Khusus Desember 2026: Neil baru mulai November dan gaji pertamanya
        // akhir Desember, jadi sesi November ikut masuk laporan Desember ini saja.
        $includesNovember = $period === '2026-12';
        if ($includesNovember) {
            $start = Carbon::create(2026, 11, 1)->startOfDay();
        }

        $done = Schedule::with('client')
            ->where('status', 'completed')
            ->whereBetween('scheduled_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('scheduled_date')->get();

        $perClient = $done->groupBy('client_id')->map(function ($rows) {
            $client = $rows->first()->client;
            return [
                'name' => $client?->name ?? '(klien terhapus)',
                'sessions' => $rows->count(),
                'minutes' => (int) $rows->sum('duration_minutes'),
                'remaining' => $client?->remaining_sessions,
                'is_trial' => (bool) $client?->is_trial,
                'last' => $rows->max('scheduled_date'),
            ];
        })->sortByDesc('sessions')->values();

        return [
            'period' => $period,
            'label' => Carbon::createFromFormat('Y-m', $period)->translatedFormat('F Y'),
            'includes_november' => $includesNovember,
            'total_sessions' => $done->count(),
            'total_clients' => $perClient->count(),
            'total_minutes' => (int) $done->sum('duration_minutes'),
            'trial_sessions' => $done->filter(fn ($s) => $s->client?->is_trial)->count(),
            'new_clients' => Client::whereBetween('created_at', [$start, $end])->count(),
            'per_client' => $perClient,
        ];
    }

    public function fileName(string $period): string
    {
        return 'Laporan-Bulanan-' . $period . '.pdf';
    }

    /** Kirim PDF ke semua penerima aktif. Mengembalikan ringkasan hasil. */
    public function send(string $period): array
    {
        $data = $this->data($period);
        $pdf = $this->pdf($data);
        $hour = (int) now('Asia/Jakarta')->format('H');
        $salam = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 19 ? 'Selamat sore' : 'Selamat malam'));
        $caption = "{$salam}, mohon izin menyampaikan laporan bulanan personal training "
            . "untuk periode {$data['label']}.\n\n"
            . "Pada bulan ini tercatat {$data['total_sessions']} sesi latihan dari {$data['total_clients']} klien. "
            . "Rincian lengkapnya terlampir dalam file PDF berikut.\n\n"
            . "Terima kasih atas perhatiannya.\n\n"
            . "Hormat saya,\nCoach Neil";

        $results = [];
        foreach (ReportRecipient::where('is_active', true)->get() as $r) {
            [$ok, $msg] = $this->wa->sendDocument($r->phone, $pdf, $this->fileName($period), $caption);
            ReportLog::create([
                'period' => $period, 'phone' => $r->phone,
                'success' => $ok, 'message' => $msg,
            ]);
            $results[] = ['name' => $r->name, 'phone' => $r->phone, 'success' => $ok, 'message' => $msg];
        }
        return $results;
    }

    /** PDF A4 hitam putih profesional: kop, ringkasan, tabel bergaris. */
    public function pdf(array $d): string
    {
        $black = [0, 0, 0];
        $gray = [0.35, 0.35, 0.35];
        $pages = [];
        $ops = [];
        $y = 792;
        $text = function (string $t, int $size = 11, bool $bold = false, array $rgb = [0, 0, 0], int $x = 48) use (&$ops, &$y) {
            $ops[] = ['text', $t, $size, $bold, $rgb, $x, $y];
            $y -= $size + 7;
        };
        $line = function (int $x1, int $x2, float $w = 0.7, array $rgb = [0, 0, 0]) use (&$ops, &$y) {
            $ops[] = ['line', $x1, $y, $x2, $y, $w, $rgb];
        };
        $newPage = function () use (&$pages, &$ops, &$y) {
            $pages[] = $ops;
            $ops = [];
            $y = 792;
        };

        $text('GYM Tracker by Coach Neil', 11, true, $gray);
        $y -= 10;
        $text('Laporan Bulanan Personal Training', 20, true);
        $y -= 4;
        $text('Periode: ' . $d['label'] . (! empty($d['includes_november']) ? ' (termasuk sesi November 2026)' : ''), 12, false, $gray);
        $text('Personal Trainer: Coach Neil', 12, false, $gray);
        $y -= 2;
        $line(48, 547, 1.6);
        $y -= 16;

        $jam = $d['total_sessions']; // sistem atasan: 1 sesi dihitung 1 jam
        $text('Ringkasan', 13, true);
        $rows = [
            ['Total sesi selesai', $d['total_sessions'] . ' sesi'],
            ['Klien yang latihan', $d['total_clients'] . ' orang'],
            ['Total waktu mengajar', $jam . ' jam'],
            ['Klien baru bulan ini', $d['new_clients'] . ' orang'],
        ];
        foreach ($rows as [$label, $value]) {
            $ops[] = ['text', $label, 11, false, $black, 48, $y];
            $ops[] = ['text', $value, 11, true, $black, 300, $y];
            $y -= 18;
        }
        $y -= 10;

        $text('Detail per Klien', 13, true);
        $y -= 2;
        // Kolom: Nama | Sesi | Menit | Sisa Paket | Sesi Terakhir
        $cols = [48, 268, 318, 378, 448, 547];
        $heads = ['Nama Klien', 'Sesi', 'Menit', 'Sisa Paket', 'Sesi Terakhir'];
        $rowH = 21;
        $drawHead = function () use (&$ops, &$y, $cols, $heads, $rowH) {
            $ops[] = ['rect', $cols[0], $y - $rowH + 15, $cols[5] - $cols[0], $rowH, [0.92, 0.92, 0.92]];
            foreach ($heads as $i => $h) {
                $ops[] = ['text', $h, 10, true, [0, 0, 0], $cols[$i] + 7, $y];
            }
            $y -= $rowH;
        };
        $drawHead();
        $tableTop = $y + $rowH + 15;
        $rowTops = [$tableTop];
        if ($d['per_client']->isEmpty()) {
            $ops[] = ['text', 'Belum ada sesi selesai pada bulan ini.', 10, false, $gray, 55, $y];
            $y -= $rowH;
            $rowTops[] = $y + 15;
        }
        foreach ($d['per_client'] as $c) {
            if ($y < 90) {
                // Tutup garis tabel halaman ini, lanjut halaman baru dengan kepala tabel lagi.
                foreach ($rowTops as $ry) {
                    $ops[] = ['line', $cols[0], $ry, $cols[5], $ry, 0.7, [0, 0, 0]];
                }
                foreach ($cols as $cx) {
                    $ops[] = ['line', $cx, $tableTop, $cx, $y + 15, 0.7, [0, 0, 0]];
                }
                $newPage();
                $drawHead();
                $tableTop = $y + $rowH + 15;
                $rowTops = [$tableTop];
            }
            $name = mb_strlen($c['name']) > 34 ? mb_substr($c['name'], 0, 34) : $c['name'];
            if ($c['is_trial']) {
                $name .= ' (trial)';
            }
            $last = $c['last'] ? Carbon::parse($c['last'])->translatedFormat('d M Y') : '-';
            $vals = [$name, (string) $c['sessions'], (string) $c['minutes'],
                $c['remaining'] === null ? '-' : (string) $c['remaining'], $last];
            foreach ($vals as $i => $v) {
                $ops[] = ['text', $v, 10, false, $black, $cols[$i] + 7, $y];
            }
            $y -= $rowH;
            $rowTops[] = $y + 15;
        }
        foreach ($rowTops as $ry) {
            $ops[] = ['line', $cols[0], $ry, $cols[5], $ry, 0.7, [0, 0, 0]];
        }
        foreach ($cols as $cx) {
            $ops[] = ['line', $cx, $tableTop, $cx, $y + 15, 0.7, [0, 0, 0]];
        }
        $y -= 16;
        $text('Dibuat otomatis oleh GYM Tracker by Coach Neil, ' . now()->translatedFormat('d F Y') . '.', 9, false, $gray);
        $pages[] = $ops;

        return $this->buildPdf($pages);
    }

    private function buildPdf(array $pages): string
    {
        $objects = [];
        $pageIds = [];
        $nextId = 3;
        $contentIds = [];
        foreach ($pages as $lines) {
            $stream = '';
            foreach ($lines as $op) {
                if ($op[0] === 'line') {
                    [, $x1, $y1, $x2, $y2, $w, $rgb] = $op;
                    $stream .= sprintf("%.2f %.2f %.2f RG %.1f w %d %d m %d %d l S\n",
                        $rgb[0], $rgb[1], $rgb[2], $w, $x1, $y1, $x2, $y2);
                } elseif ($op[0] === 'rect') {
                    [, $x, $y, $w, $h, $rgb] = $op;
                    $stream .= sprintf("%.2f %.2f %.2f rg %d %d %d %d re f\n",
                        $rgb[0], $rgb[1], $rgb[2], $x, $y, $w, $h);
                } else {
                    [, $text, $size, $bold, $rgb, $x, $y] = $op;
                    $font = $bold ? 'F2' : 'F1';
                    $esc = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $this->toLatin1($text));
                    $stream .= sprintf("BT /%s %d Tf %.2f %.2f %.2f rg %d %d Td (%s) Tj ET\n",
                        $font, $size, $rgb[0], $rgb[1], $rgb[2], $x, $y, $esc);
                }
            }
            $contentIds[] = $nextId;
            $objects[$nextId++] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
            $pageIds[] = $nextId;
            $objects[$nextId++] = null; // diisi setelah tahu id konten
        }
        foreach ($pageIds as $i => $pid) {
            $objects[$pid] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] "
                . "/Resources << /Font << /F1 << /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >> "
                . "/F2 << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >> >> >> "
                . "/Contents {$contentIds[$i]} 0 R >>";
        }
        $kids = implode(' ', array_map(fn ($id) => "$id 0 R", $pageIds));
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = "<< /Type /Pages /Kids [$kids] /Count " . count($pageIds) . " >>";
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }

    private function toLatin1(string $text): string
    {
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        return $out === false ? preg_replace('/[^\x20-\x7E]/', '', $text) : $out;
    }
}
