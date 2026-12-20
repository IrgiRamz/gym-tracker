<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\AiWorkoutService;

/**
 * Halaman profil progres klien, publik tanpa login di /profile/{nama-klien}.
 * Isinya hanya baca: ringkasan paket, transformasi tubuh, grafik progres
 * per otot, target harian, riwayat sesi, dan tautan kartu terakhir.
 * Nomor HP dan catatan internal tidak pernah ditampilkan.
 */
class PublicProfileController extends Controller
{
    public function show(string $slug, AiWorkoutService $ai)
    {
        $token = str_contains($slug, '-') ? substr($slug, strrpos($slug, '-') + 1) : '';
        $client = $token ? Client::where('profile_token', $token)->first() : null;
        if ($client && $client->profileSlug() !== $slug) {
            $client = null;
        }
        abort_if(! $client, 404);

        $done = $client->schedules()->where('status', 'completed')
            ->orderByDesc('finished_at')->orderByDesc('id')->get();
        $latest = $done->first();

        $measurements = $client->measurements()->get();
        $firstM = $measurements->first();
        $lastM = $measurements->last();

        $muscle = $latest
            ? $ai->progressByMuscle($client, $latest)
            : ['areas' => [], 'best' => null, 'axis' => 0, 'first_label' => '', 'last_label' => ''];

        return view('public.profile', [
            'client' => $client,
            'done' => $done,
            'latest' => $latest,
            'totalMinutes' => (int) $done->sum('duration_minutes'),
            'firstM' => $measurements->count() >= 2 ? $firstM : null,
            'lastM' => $lastM,
            'analysis' => $client->compositionAnalysis(),
            'muscle' => $muscle,
            'calories' => $client->dailyCalories(),
        ]);
    }
}
