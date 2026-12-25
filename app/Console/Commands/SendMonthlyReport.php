<?php

namespace App\Console\Commands;

use App\Services\MonthlyReportService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendMonthlyReport extends Command
{
    protected $signature = 'laporan:bulanan {--bulan= : Periode YYYY-MM, default bulan berjalan} {--force : Kirim walau bukan akhir bulan}';
    protected $description = 'Kirim laporan bulanan PDF ke WA penerima (data master menu Laporan)';

    public function handle(MonthlyReportService $reports): int
    {
        $now = Carbon::now('Asia/Jakarta');
        if (! $this->option('force') && ! $this->option('bulan') && $now->copy()->addDay()->month === $now->month) {
            $this->info('Bukan akhir bulan, laporan tidak dikirim.');
            return self::SUCCESS;
        }
        $period = $this->option('bulan') ?: $now->format('Y-m');
        $results = $reports->send($period);
        if (! $results) {
            $this->warn('Tidak ada penerima aktif di data master.');
            return self::SUCCESS;
        }
        foreach ($results as $r) {
            $this->info(($r['success'] ? 'OK  ' : 'GAGAL ') . $r['name'] . ' (' . $r['phone'] . '): ' . $r['message']);
        }
        return self::SUCCESS;
    }
}
