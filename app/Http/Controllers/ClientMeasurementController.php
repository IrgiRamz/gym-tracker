<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientMeasurement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pengukuran komposisi tubuh per klien (form awal/akhir paket dari timbangan
 * analisis badan). Semua aksi menjawab JSON berisi payload terbaru yang sama
 * seperti index(), agar modal Pengukuran bisa langsung menggambar ulang.
 *
 * Setiap perubahan menyelaraskan data klien dari pengukuran TERAKHIR:
 * berat badan + lingkar perut klien, catatan riwayat berat (weight_logs),
 * dan target protein dihitung ulang (semakna updateWeight()).
 */
class ClientMeasurementController extends Controller
{
    public function index(Client $client): JsonResponse
    {
        return response()->json($this->payload($client));
    }

    public function store(Request $request, Client $client): JsonResponse
    {
        $client->measurements()->create($this->validateMeasurement($request));
        $this->syncClient($client);
        return response()->json($this->payload($client->fresh()));
    }

    public function update(Request $request, Client $client, ClientMeasurement $measurement): JsonResponse
    {
        abort_unless($measurement->client_id === $client->id, 404);
        $measurement->update($this->validateMeasurement($request));
        $this->syncClient($client);
        return response()->json($this->payload($client->fresh()));
    }

    public function destroy(Client $client, ClientMeasurement $measurement): JsonResponse
    {
        abort_unless($measurement->client_id === $client->id, 404);
        $measurement->delete();
        $this->syncClient($client);
        return response()->json($this->payload($client->fresh()));
    }

    private function validateMeasurement(Request $request): array
    {
        $pct = ['nullable', 'numeric', 'min:0', 'max:100'];
        return $request->validate([
            'measured_at' => ['required', 'date'],
            'weight_kg' => ['required', 'numeric', 'min:20', 'max:300'],
            'fat_percent' => $pct,
            'visceral_fat' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'subq_whole' => $pct, 'subq_trunk' => $pct, 'subq_arms' => $pct, 'subq_legs' => $pct,
            'muscle_whole' => $pct, 'muscle_trunk' => $pct, 'muscle_arms' => $pct, 'muscle_legs' => $pct,
            'waist_cm' => ['nullable', 'numeric', 'min:20', 'max:300'],
            'hip_cm' => ['nullable', 'numeric', 'min:20', 'max:300'],
            'bp_systolic' => ['nullable', 'integer', 'min:60', 'max:260'],
            'bp_diastolic' => ['nullable', 'integer', 'min:30', 'max:180'],
            'resting_hr' => ['nullable', 'integer', 'min:30', 'max:160'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'measured_at.required' => 'Tanggal pengukuran wajib diisi ya.',
            'weight_kg.required' => 'Berat badan wajib diisi ya.',
            'weight_kg.min' => 'Berat badan minimal 20 kg.',
            'weight_kg.max' => 'Berat badan maksimal 300 kg.',
        ]);
    }

    /** Data klien mengikuti pengukuran terakhir (berdasarkan tanggal, lalu id). */
    private function syncClient(Client $client): void
    {
        // reorder() wajib: relasi measurements() sudah punya urutan naik bawaan,
        // orderByDesc tambahan tanpa reorder hanya menempel sebagai urutan kedua.
        $latest = $client->measurements()->reorder()->orderByDesc('measured_at')->orderByDesc('id')->first();
        if (! $latest) {
            return;
        }
        DB::transaction(function () use ($client, $latest) {
            $client->weightLogs()->updateOrCreate(
                ['recorded_at' => $latest->measured_at->format('Y-m-d')],
                ['weight_kg' => $latest->weight_kg]
            );
            [$min, $max] = Client::calcProteinRange(
                (float) $latest->weight_kg, $client->goal, $client->gender,
                (int) $client->pt_frequency_per_week, $client->activity_level ?? 'Cukup Aktif'
            );
            $updates = [
                'weight_kg' => $latest->weight_kg,
                'daily_protein_min' => $min, 'daily_protein_max' => $max, 'daily_protein_target' => $max,
            ];
            if ($latest->waist_cm !== null) {
                $updates['waist_cm'] = $latest->waist_cm;
            }
            $client->update($updates);
        });
    }

    private function payload(Client $client): array
    {
        $all = $client->measurements()->get(); // terurut lama -> baru dari relasi
        $items = $all->reverse()->map(fn (ClientMeasurement $m) => $this->item($m))->values();

        $summary = null;
        $first = $all->first();
        $latest = $all->last();
        if ($first && $latest && $first->id !== $latest->id) {
            $delta = fn (string $key) => ($first->$key !== null && $latest->$key !== null)
                ? round((float) $latest->$key - (float) $first->$key, 2) : null;
            $summary = [
                'first_date' => $first->measured_at->translatedFormat('d M Y'),
                'latest_date' => $latest->measured_at->translatedFormat('d M Y'),
                'weight' => $delta('weight_kg'),
                'fat' => $delta('fat_percent'),
                'visceral' => $delta('visceral_fat'),
                'waist' => $delta('waist_cm'),
                'muscle' => $delta('muscle_whole'),
            ];
        }

        return ['name' => $client->name, 'items' => $items, 'summary' => $summary,
            'analysis' => $client->compositionAnalysis(), 'health' => $client->healthAlerts()];
    }

    private function item(ClientMeasurement $m): array
    {
        $num = fn (string $key) => $m->$key !== null ? (float) $m->$key : null;
        return [
            'id' => $m->id,
            'measured_at' => $m->measured_at->format('Y-m-d'),
            'date_label' => $m->measured_at->translatedFormat('l, d F Y'),
            'weight_kg' => $num('weight_kg'),
            'fat_percent' => $num('fat_percent'),
            'visceral_fat' => $num('visceral_fat'),
            'subq_whole' => $num('subq_whole'), 'subq_trunk' => $num('subq_trunk'),
            'subq_arms' => $num('subq_arms'), 'subq_legs' => $num('subq_legs'),
            'muscle_whole' => $num('muscle_whole'), 'muscle_trunk' => $num('muscle_trunk'),
            'muscle_arms' => $num('muscle_arms'), 'muscle_legs' => $num('muscle_legs'),
            'waist_cm' => $num('waist_cm'),
            'hip_cm' => $num('hip_cm'),
            'bp_systolic' => $m->bp_systolic, 'bp_diastolic' => $m->bp_diastolic,
            'resting_hr' => $m->resting_hr,
            'note' => $m->note,
        ];
    }
}
