<?php

namespace App\Http\Controllers;

use App\Models\ReportLog;
use App\Models\ReportRecipient;
use App\Services\MonthlyReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index(Request $request, MonthlyReportService $reports)
    {
        $period = $this->period($request->query('bulan'));
        return view('reports', [
            'period' => $period,
            'data' => $reports->data($period),
            'recipients' => ReportRecipient::orderBy('name')->get(),
            'logs' => ReportLog::latest()->limit(10)->get(),
        ]);
    }

    public function pdf(Request $request, MonthlyReportService $reports)
    {
        $period = $this->period($request->query('bulan'));
        return response($reports->pdf($reports->data($period)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $reports->fileName($period) . '"',
        ]);
    }

    public function send(Request $request, MonthlyReportService $reports)
    {
        $period = $this->period($request->input('bulan'));
        if (ReportRecipient::where('is_active', true)->doesntExist()) {
            return back()->withErrors(['Belum ada penerima aktif. Tambahkan nomor WA atasan dulu di data master ya.']);
        }
        $results = $reports->send($period);
        $ok = collect($results)->where('success', true)->count();
        $fail = count($results) - $ok;
        $msg = "Laporan {$period} terkirim ke {$ok} nomor WA" . ($fail ? ", {$fail} gagal (lihat riwayat kirim)" : '') . ' ✨';
        return back()->with('success', $msg);
    }

    public function storeRecipient(Request $request)
    {
        if ($request->filled('phone')) {
            $request->merge(['phone' => \App\Models\Client::normalizePhone((string) $request->input('phone'))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'regex:/^08[0-9]{7,13}$/'],
        ], ['phone.regex' => 'Format nomor WhatsApp belum benar (contoh 0812xxxxxxx).']);
        ReportRecipient::create($data);
        return back()->with('success', 'Penerima laporan ditambahkan ✨');
    }

    public function toggleRecipient(ReportRecipient $recipient)
    {
        $recipient->update(['is_active' => ! $recipient->is_active]);
        return back()->with('success', $recipient->is_active ? 'Penerima diaktifkan lagi ✨' : 'Penerima dinonaktifkan, tidak akan menerima laporan otomatis.');
    }

    public function destroyRecipient(ReportRecipient $recipient)
    {
        $recipient->delete();
        return back()->with('success', 'Penerima laporan dihapus.');
    }

    private function period(?string $value): string
    {
        if ($value && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return $value;
        }
        return Carbon::now('Asia/Jakarta')->format('Y-m');
    }
}
