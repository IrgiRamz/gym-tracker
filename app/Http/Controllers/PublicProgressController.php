<?php

namespace App\Http\Controllers;

use App\Models\Schedule;
use App\Services\CardImageService;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class PublicProgressController extends Controller
{
    public function show(string $token)
    {
        [$schedule, $sessionNo, $sessionTotal] = $this->lookup($token);

        return view('public.progress', [
            's' => $schedule,
            'client' => $schedule->client,
            'sessionNo' => $sessionNo,
            'sessionTotal' => $sessionTotal,
        ]);
    }

    /**
     * Kartu progres sebagai PNG dari server (CardImageService). Ditampilkan
     * sebagai <img> di halaman progres dan di modal akhir sesi aplikasi;
     * di iPhone gambar tinggal ditahan lalu disimpan ke Foto (unduhan
     * html2canvas lama gagal di sana).
     */
    public function image(string $token, CardImageService $cards): Response
    {
        [$schedule, $sessionNo, $sessionTotal] = $this->lookup($token);
        $png = $cards->progressCardPng($schedule, $sessionNo, $sessionTotal);
        $name = 'Progress-' . Str::slug($schedule->client->name) . '-' . $schedule->scheduled_date->format('Y-m-d') . '.png';

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="' . $name . '"',
        ]);
    }

    /** @return array{0: Schedule, 1: int, 2: int} jadwal selesai + nomor sesi ini + total sesi */
    private function lookup(string $token): array
    {
        $schedule = Schedule::with('client', 'program')
            ->where('share_token', $token)
            ->where('status', 'completed')
            ->firstOrFail();

        $client = $schedule->client;
        $done = $client->schedules()->where('status', 'completed')->count();
        // Urutan sesi ini di antara sesi selesai klien
        $number = $client->schedules()->where('status', 'completed')
            ->where(fn ($q) => $q->where('finished_at', '<', $schedule->finished_at)
                ->orWhere(fn ($q2) => $q2->where('finished_at', $schedule->finished_at)->where('id', '<=', $schedule->id)))
            ->count();

        return [$schedule, max(1, $number), $done + $client->remaining_sessions];
    }
}
