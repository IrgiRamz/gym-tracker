<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kali pengukuran komposisi tubuh klien (timbangan analisis badan):
 * berat, lemak tubuh, visceral fat, lemak bawah kulit & otot rangka per segmen,
 * lingkar perut. Diisi pelatih di awal/akhir paket untuk tracking peningkatan.
 */
class ClientMeasurement extends Model
{
    protected $fillable = [
        'client_id', 'measured_at', 'weight_kg', 'fat_percent', 'visceral_fat',
        'subq_whole', 'subq_trunk', 'subq_arms', 'subq_legs',
        'muscle_whole', 'muscle_trunk', 'muscle_arms', 'muscle_legs',
        'waist_cm', 'hip_cm', 'bp_systolic', 'bp_diastolic', 'resting_hr', 'note',
    ];

    protected $casts = ['measured_at' => 'date:Y-m-d'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
