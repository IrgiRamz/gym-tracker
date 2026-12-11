<?php

namespace App\Http\Controllers;

use App\Models\Schedule;
use App\Services\CardImageService;
use Illuminate\Http\Request;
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

    /** Halaman kartu ucapan selesai paket: PNG kelulusan + pemilih 3 varian tampang. */
    public function graduation(string $token, Request $request)
    {
        [$schedule] = $this->lookup($token);

        return view('public.graduation', [
            's' => $schedule,
            'client' => $schedule->client,
            'variant' => $this->variant($request),
        ]);
    }

    /** PNG kartu selesai paket dari server, varian 1-3 lewat query ?varian=. */
    public function graduationImage(string $token, Request $request, CardImageService $cards): Response
    {
        [$schedule] = $this->lookup($token);
        $variant = $this->variant($request);
        $png = $cards->graduationCardPng($schedule, $variant);
        $name = 'Selesai-Paket-' . Str::slug($schedule->client->name) . '-v' . $variant . '.png';

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="' . $name . '"',
        ]);
    }

    private function variant(Request $request): int
    {
        $v = (int) $request->query('varian', 1);
        return in_array($v, [1, 2, 3], true) ? $v : 1;
    }

    /**
     * PNG transparan ala Strava (?gaya=klasik|besar|strip|daftar|story,
     * ?warna=putih|ink|aksen) untuk ditempel klien di atas foto gym-nya
     * sendiri sebelum diposting.
     */
    public function overlayImage(string $token, Request $request, CardImageService $cards): Response
    {
        [$schedule, $sessionNo, $sessionTotal] = $this->lookup($token);
        $warna = (string) $request->query('warna', 'putih');
        if (! in_array($warna, ['putih', 'ink', 'aksen'], true)) {
            $warna = 'putih';
        }
        $gaya = (string) $request->query('gaya', 'klasik');
        if (! in_array($gaya, ['klasik', 'besar', 'strip', 'daftar', 'story', 'penuh'], true)) {
            $gaya = 'klasik';
        }
        // akhir=1: stiker khusus selesai paket (total sesi/menit + pencapaian terbaik).
        $akhir = $request->query('akhir') === '1';
        $png = $cards->overlayPng($schedule, $warna, $sessionNo, $sessionTotal, $gaya, $akhir);
        $name = ($akhir ? 'Selesai-Paket-' : 'Transparan-') . Str::slug($schedule->client->name) . '-' . $gaya . '-' . $warna . '.png';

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
