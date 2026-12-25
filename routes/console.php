<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Laporan bulanan PDF ke WA atasan: dicek tiap hari 20.00 WIB, command
// hanya benar-benar mengirim pada hari terakhir bulan berjalan.
Schedule::command('laporan:bulanan')->dailyAt('20:00')->timezone('Asia/Jakarta');
