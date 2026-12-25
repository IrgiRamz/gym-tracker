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
            'label' => $start->translatedFormat('F Y'),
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
        $caption = "Halo, berikut laporan bulanan personal training bulan {$data['label']}.\n"
            . "Total {$data['total_sessions']} sesi dari {$data['total_clients']} klien. "
            . "Detailnya ada di file PDF terlampir ya.\n\n_- Gym Tracker by Neil_";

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

    /** PDF A4 sederhana: kop, ringkasan, tabel per klien. */
    public function pdf(array $d): string
    {
        $pages = [];
        $lines = [];
        $y = 780;
        $add = function (string $text, int $size = 11, bool $bold = false, array $rgb = [0.09, 0.13, 0.21], int $x = 48) use (&$lines, &$y, &$pages) {
            if ($y < 64) {
                $pages[] = $lines;
                $lines = [];
                $y = 780;
            }
            $lines[] = [$text, $size, $bold, $rgb, $x, $y];
            $y -= $size + 7;
        };

        $add('GYM TRACKER by Neil', 13, true, [0.86, 0.15, 0.47]);
        $add('Laporan Bulanan Personal Training', 20, true);
        $add('Periode: ' . $d['label'], 12, false, [0.45, 0.50, 0.60]);
        $y -= 8;
        $jam = number_format($d['total_minutes'] / 60, 1, ',', '.');
        $add('Ringkasan', 13, true, [0.86, 0.15, 0.47]);
        $add('Total sesi selesai: ' . $d['total_sessions'] . ' sesi');
        $add('Klien yang latihan: ' . $d['total_clients'] . ' orang');
        $add('Total waktu mengajar: ' . number_format($d['total_minutes'], 0, ',', '.') . ' menit (' . $jam . ' jam)');
        $add('Sesi trial: ' . $d['trial_sessions'] . ' sesi');
        $add('Klien baru bulan ini: ' . $d['new_clients'] . ' orang');
        $y -= 8;
        $add('Detail per Klien', 13, true, [0.86, 0.15, 0.47]);
        $add(str_pad('Nama Klien', 34) . str_pad('Sesi', 8) . str_pad('Menit', 10) . str_pad('Sisa Paket', 13) . 'Sesi Terakhir', 10, true, [0.45, 0.50, 0.60]);
        foreach ($d['per_client'] as $c) {
            $name = mb_strlen($c['name']) > 32 ? mb_substr($c['name'], 0, 32) : $c['name'];
            if ($c['is_trial']) {
                $name .= ' (trial)';
            }
            $last = $c['last'] ? Carbon::parse($c['last'])->translatedFormat('d M Y') : '-';
            $add(str_pad($name, 34) . str_pad((string) $c['sessions'], 8) . str_pad((string) $c['minutes'], 10)
                . str_pad($c['remaining'] === null ? '-' : $c['remaining'] . 'x', 13) . $last, 10);
        }
        if ($d['per_client']->isEmpty()) {
            $add('Belum ada sesi selesai pada bulan ini.', 10, false, [0.45, 0.50, 0.60]);
        }
        $y -= 10;
        $add('Dibuat otomatis oleh Gym Tracker by Neil, ' . now()->translatedFormat('d F Y') . '.', 9, false, [0.45, 0.50, 0.60]);
        $pages[] = $lines;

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
            foreach ($lines as [$text, $size, $bold, $rgb, $x, $y]) {
                $font = $bold ? 'F2' : 'F1';
                $esc = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $this->toLatin1($text));
                $stream .= sprintf("BT /%s %d Tf %.2f %.2f %.2f rg %d %d Td (%s) Tj ET\n",
                    $font, $size, $rgb[0], $rgb[1], $rgb[2], $x, $y, $esc);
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
