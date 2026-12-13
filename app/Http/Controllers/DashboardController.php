<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Equipment;
use App\Models\ExerciseMedia;
use App\Services\AiWorkoutService;
use App\Services\GowaWhatsappService;

class DashboardController extends Controller
{
    public function index()
    {
        $clients = Client::with('activePrograms')
            ->whereNull('archived_at') // klien arsip tidak muncul di pemilih jadwal
            ->withCount(['schedules as booked_count' => fn ($q) => $q->where('status', 'scheduled')])
            ->orderBy('name')->get()->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'trial' => (bool) $c->is_trial,
            'remaining' => (int) $c->remaining_sessions,
            'booked' => (int) $c->booked_count, // jadwal scheduled yang sudah dibooking
            'programs' => $c->activePrograms->map(fn ($p) => ['id' => $p->id, 'label' => $p->day_label])->values(),
        ]);

        return view('calendar', ['clients' => $clients, 'equipmentImages' => Equipment::imageMap(), 'exerciseMedia' => ExerciseMedia::mediaMap(), 'muscleMap' => app(AiWorkoutService::class)->muscleMap(), 'benchMap' => app(AiWorkoutService::class)->benchMap()]);
    }

    public function waStatus(GowaWhatsappService $gowa)
    {
        // Memakai cache 2 menit; request ke GoWA hanya terjadi saat cache kedaluwarsa
        return response()->json(['active' => $gowa->checkStatus()]);
    }
}
