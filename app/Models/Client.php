<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    protected $fillable = [
        'name', 'phone', 'gender', 'age', 'weight_kg', 'height_cm', 'waist_cm', 'goal', 'goal_note', 'health_condition', 'body_focus',
        'pt_frequency_per_week', 'activity_level', 'remaining_sessions', 'package_months', 'package_total_sessions', 'package_started_at', 'is_trial', 'archived_at',
        'daily_protein_min', 'daily_protein_max', 'daily_protein_target', 'notes',
    ];

    public const GOALS = ['Bentuk & Kencangkan', 'Turun Berat Badan', 'Naik Massa Otot', 'Bugar & Sehat', 'Persiapan Lari / Marathon'];
    public const FOCUSES = ['Bokong (Glutes)', 'Kaki & Paha', 'Dada (Chest)', 'Punggung (Back)', 'Lengan & Bahu', 'Perut & Pinggang', 'Seluruh Tubuh'];

    protected $casts = ['body_focus' => 'array', 'is_trial' => 'boolean', 'archived_at' => 'datetime', 'package_started_at' => 'date'];

    /** Seragamkan nomor WA: +62/62/spasi/strip/titik -> 08xxxxxxxxxx. */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '62')) {
            $digits = '0' . substr($digits, 2);
        } elseif ($digits !== '' && ! str_starts_with($digits, '0')) {
            $digits = '0' . $digits;
        }
        return $digits;
    }

    /** Klien arsip: disembunyikan dari daftar aktif & pemilih jadwal, datanya tetap tersimpan. */
    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Slug link profil publik: /profile/{nama}-{token}. Token acak 6 karakter
     * dibuat sekali lalu tetap, supaya link tidak bisa ditebak dari nama saja.
     */
    public function profileSlug(): string
    {
        if (! $this->profile_token) {
            do {
                $token = strtolower(\Illuminate\Support\Str::random(6));
            } while (static::where('profile_token', $token)->exists());
            $this->forceFill(['profile_token' => $token])->saveQuietly();
        }
        return (\Illuminate\Support\Str::slug($this->name) ?: 'klien') . '-' . $this->profile_token;
    }

    public function profileUrl(): string
    {
        return url('/profile/' . $this->profileSlug());
    }

    /**
     * Ritme paket berbatas bulan (sesi TIDAK hangus lewat target).
     * Rekomendasi dinamis: sisa sesi dibagi sisa bulan.
     */
    public function packagePace(): ?array
    {
        if (! $this->package_months || ! $this->package_started_at || $this->remaining_sessions <= 0) {
            return null;
        }
        $start = $this->package_started_at->copy()->startOfDay();
        $target = $start->copy()->addMonths((int) $this->package_months);
        $today = now('Asia/Jakarta')->startOfDay();
        $total = (int) ($this->package_total_sessions ?: $this->remaining_sessions);
        $done = max(0, $total - (int) $this->remaining_sessions);
        $overdue = $today->gt($target);
        $daysLeft = $overdue ? 0 : (int) $today->diffInDays($target);
        $monthsLeft = $overdue ? 0 : max(1, (int) ceil($daysLeft / 30.44));
        $recommended = (int) ceil($this->remaining_sessions / max(1, $monthsLeft));
        $doneThisMonth = $this->schedules()->where('status', 'completed')
            ->whereBetween('scheduled_date', [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()])
            ->count();
        $span = max(1, $start->diffInDays($target));
        $expected = $total * min(1, max(0, $start->diffInDays($today, false)) / $span);
        return [
            'months' => (int) $this->package_months,
            'total' => $total,
            'done' => $done,
            'target_label' => $target->translatedFormat('d M Y'),
            'months_left' => $monthsLeft,
            'days_left' => $daysLeft,
            'recommended' => $recommended,
            'done_this_month' => $doneThisMonth,
            'behind' => ! $overdue && $done < $expected - 1,
            'overdue' => $overdue,
        ];
    }

    /**
     * Perkiraan kalori harian (Mifflin-St Jeor + faktor aktivitas), target
     * disesuaikan goal. Null bila data dasar belum lengkap.
     */
    public function dailyCalories(): ?array
    {
        if (! $this->weight_kg || ! $this->height_cm || ! $this->age) {
            return null;
        }
        $bmr = 10 * (float) $this->weight_kg + 6.25 * (float) $this->height_cm - 5 * (int) $this->age
            + ($this->gender === 'Pria' ? 5 : -161);
        $factor = match ($this->activity_level) {
            'Baru Mulai / Santai' => 1.3,
            'Sangat Aktif' => 1.55,
            default => 1.42,
        };
        $tdee = $bmr * $factor;
        $goal = (string) $this->goal;
        $target = match (true) {
            str_contains($goal, 'Turun') => max($bmr, $tdee - 400),
            str_contains($goal, 'Naik Massa') => $tdee + 300,
            str_contains($goal, 'Lari') => $tdee + 150,
            default => $tdee,
        };
        $round = fn ($v) => (int) (round($v / 10) * 10);
        return [
            'bmr' => $round($bmr),
            'tdee' => $round($tdee),
            'target_min' => $round($target - 50),
            'target_max' => $round($target + 50),
        ];
    }

    /** Fokus tubuh sebagai teks, mis. "Bokong (Glutes), Punggung (Back)". */
    public function focusText(): string
    {
        return implode(', ', $this->body_focus ?? []);
    }

    /** Jika "Seluruh Tubuh" dipilih, abaikan pilihan spesifik lainnya. */
    public static function normalizeFocus(array $focus): array
    {
        $focus = array_values(array_unique(array_intersect(self::FOCUSES, $focus)));
        return in_array('Seluruh Tubuh', $focus, true) ? ['Seluruh Tubuh'] : $focus;
    }

    public function programs(): HasMany
    {
        return $this->hasMany(WorkoutProgram::class);
    }

    public function activePrograms(): HasMany
    {
        return $this->hasMany(WorkoutProgram::class)->where('is_active', true)->orderBy('id');
    }

    public function weightLogs(): HasMany
    {
        return $this->hasMany(WeightLog::class)->orderBy('recorded_at')->orderBy('id');
    }

    /**
     * Analisis 9 skenario pergeseran komposisi fisik (materi Ade Rai): lemak
     * (massa lemak kg) dan bobot murni (massa tanpa lemak kg) dari pengukuran
     * pertama ke terakhir, masing-masing naik/tetap/turun. Hanya 3 skenario
     * yang sehat. Null bila belum ada 2 pengukuran ber-body-fat.
     */
    public function compositionAnalysis(?string $until = null): ?array
    {
        $q = $this->measurements()->whereNotNull('fat_percent');
        if ($until !== null) {
            $q->where('measured_at', '<=', $until);
        }
        $all = $q->get();
        if ($all->count() < 2) {
            return null;
        }
        $first = $all->first();
        $last = $all->last();
        $fatMass = fn ($m) => (float) $m->weight_kg * (float) $m->fat_percent / 100;
        $leanMass = fn ($m) => (float) $m->weight_kg - $fatMass($m);
        $dFat = $fatMass($last) - $fatMass($first);
        $dLean = $leanMass($last) - $leanMass($first);
        $dir = fn (float $d) => $d > 0.3 ? 'naik' : ($d < -0.3 ? 'turun' : 'tetap');
        $f = $dir($dFat);
        $l = $dir($dLean);

        $map = [
            'naik|naik' => [1, 'Kurang Tepat', 'Latihan bebanmu sudah tepat, tapi surplus kalorinya terlalu besar. Tambah aerobik 30 menit setelah latihan beban 3x seminggu dan kurangi karbohidrat sederhana serta minyak goreng.'],
            'naik|tetap' => [2, 'Kurang Tepat', 'Intensitas beban dan surplus kalori perlu dibenahi. Naikkan intensitas dan teknik latihan beban, tambah aerobik 3x seminggu, kurangi karbohidrat dan lemak tambahan.'],
            'naik|turun' => [3, 'Buruk', 'Latihan beban belum seimbang, kardio berlebihan, defisit terlalu ekstrem, atau kurang istirahat. Perbaiki rasio beban vs kardio, makronutrisi, dan kualitas tidur.'],
            'tetap|naik' => [4, 'Sehat', 'Bobot murni naik dengan lemak terkendali, ideal untuk target naik berat badan. Kalau kadar lemak awal masih tinggi, buat defisit ringan dan tambah aerobik 3x seminggu.'],
            'tetap|tetap' => [5, 'Stagnan', 'Intensitas kurang, frekuensi latihan terlalu jarang, atau pola makan belum berubah. Naikkan intensitas beban, lakukan aerobik zona fat-burn, dan buat meal plan terukur.'],
            'tetap|turun' => [6, 'Kurang Tepat', 'Terlalu fokus kardio tanpa beban memadai dan kurang istirahat. Seimbangkan aerobik, naikkan protein, kurangi karbohidrat dan lemak, optimalkan istirahat.'],
            'turun|naik' => [7, 'Sehat', 'Hasil paling ideal: lemak berkurang bersamaan dengan bertambahnya massa otot murni (body recomposition). Pertahankan pola ini!'],
            'turun|tetap' => [8, 'Sehat', 'Berhasil memangkas cadangan lemak tanpa mengorbankan massa otot murni. Pertahankan pola ini!'],
            'turun|turun' => [9, 'Katabolik', 'Defisit kalori terlalu besar atau kardio terlalu lama sehingga otot ikut menyusut. Kurangi durasi kardio, tambahkan kalori dari protein, dan perbaiki istirahat.'],
        ];
        [$no, $status, $advice] = $map["$f|$l"];

        return [
            'scenario' => $no,
            'status' => $status,
            'healthy' => $status === 'Sehat',
            'title' => "Lemak $f, bobot murni $l",
            'advice' => $advice,
            'fat_delta_kg' => round($dFat, 1),
            'lean_delta_kg' => round($dLean, 1),
            'first_date' => $first->measured_at->translatedFormat('d M Y'),
            'latest_date' => $last->measured_at->translatedFormat('d M Y'),
        ];
    }

    /**
     * Peringatan health assessment dari pengukuran terakhir: rasio
     * pinggang-pinggul (WHR) dan kenaikan detak jantung istirahat (RHR)
     * lebih dari 5 BPM dari pengukuran sebelumnya.
     */
    public function healthAlerts(): array
    {
        $alerts = [];
        $all = $this->measurements()->get();
        $last = $all->last();
        if (! $last) {
            return $alerts;
        }
        if ($last->waist_cm !== null && $last->hip_cm !== null && (float) $last->hip_cm > 0) {
            $whr = round((float) $last->waist_cm / (float) $last->hip_cm, 2);
            $limit = $this->gender === 'Pria' ? 0.90 : 0.85;
            $alerts['whr'] = $whr;
            $alerts['whr_risk'] = $whr >= $limit;
        }
        $rhrs = $all->filter(fn ($m) => $m->resting_hr !== null)->values();
        if ($rhrs->count() >= 2) {
            $prev = $rhrs[$rhrs->count() - 2]->resting_hr;
            $now = $rhrs->last()->resting_hr;
            if ($now - $prev > 5) {
                $alerts['rhr_warning'] = "Detak jantung istirahat naik dari $prev ke $now BPM. Ini bisa tanda kurang tidur, dehidrasi, stres, atau overtraining. Istirahat cukup dan minum air yang banyak ya.";
            }
        }
        return $alerts;
    }

    public function measurements(): HasMany
    {
        return $this->hasMany(ClientMeasurement::class)->orderBy('measured_at')->orderBy('id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    /**
     * Matriks pengali protein (gram per kg berat badan) [min, max]:
     * tujuan => gender => [tier 1 (1x/minggu), tier 2 (2x/minggu), tier 3 (3x+/minggu)].
     * Sumber tunggal: dipakai backend dan dikirim ke JavaScript untuk kalkulator real-time.
     */
    public const PROTEIN_MATRIX = [
        'Naik Massa Otot' => [
            'Pria' => [[1.6, 1.8], [1.8, 2.0], [2.0, 2.2]],
            'Wanita' => [[1.4, 1.6], [1.6, 1.8], [1.8, 2.0]],
        ],
        'Turun Berat Badan' => [
            'Pria' => [[1.6, 1.9], [1.8, 2.1], [2.0, 2.3]],
            'Wanita' => [[1.4, 1.7], [1.6, 1.9], [1.8, 2.1]],
        ],
        'Bentuk & Kencangkan' => [
            'Pria' => [[1.5, 1.7], [1.7, 1.9], [1.8, 2.1]],
            'Wanita' => [[1.3, 1.5], [1.5, 1.7], [1.6, 1.9]],
        ],
        'Bugar & Sehat' => [
            'Pria' => [[1.2, 1.4], [1.4, 1.6], [1.5, 1.8]],
            'Wanita' => [[1.0, 1.2], [1.2, 1.4], [1.4, 1.6]],
        ],
        // Daya tahan (lari jauh/marathon): protein sedang, naik seiring beban latihan.
        'Persiapan Lari / Marathon' => [
            'Pria' => [[1.2, 1.4], [1.4, 1.6], [1.6, 1.8]],
            'Wanita' => [[1.1, 1.3], [1.3, 1.5], [1.5, 1.7]],
        ],
    ];

    /** Keaktifan di luar sesi PT => penyesuaian tier (-1, 0, +1). */
    public const ACTIVITIES = [
        'Baru Mulai / Santai' => -1,
        'Cukup Aktif' => 0,
        'Sangat Aktif' => 1,
    ];

    /** Tier 1-3 dari frekuensi sesi PT per minggu, disesuaikan keaktifan di luar sesi PT. */
    public static function proteinTier(int $frequency, string $activity = 'Cukup Aktif'): int
    {
        $base = max(1, min(3, $frequency));
        return max(1, min(3, $base + (self::ACTIVITIES[$activity] ?? 0)));
    }

    /** Pengali [min, max] gram per kg. */
    public static function proteinPerKgRange(string $goal, string $gender, int $frequency, string $activity = 'Cukup Aktif'): array
    {
        $byGender = self::PROTEIN_MATRIX[$goal] ?? self::PROTEIN_MATRIX['Bugar & Sehat'];
        $rows = $byGender[$gender] ?? $byGender['Wanita'];
        return $rows[self::proteinTier($frequency, $activity) - 1];
    }

    /**
     * Rentang protein harian [min, max] dalam gram, dibulatkan ke bilangan bulat terdekat.
     * Dihitung dengan aritmetika bilangan bulat (x10) agar hasilnya identik dengan JavaScript.
     */
    public static function calcProteinRange(float $weight, string $goal, string $gender, int $frequency, string $activity = 'Cukup Aktif'): array
    {
        [$min, $max] = self::proteinPerKgRange($goal, $gender, $frequency, $activity);
        $w10 = (int) round($weight * 10);
        $calc = fn (float $perKg) => (int) floor(($w10 * (int) round($perKg * 10)) / 100 + 0.5);
        return [$calc($min), $calc($max)];
    }

    /** "75g - 90g" untuk ditampilkan. */
    public function proteinRangeText(string $sep = ' – '): string
    {
        return $this->daily_protein_min && $this->daily_protein_max
            ? "{$this->daily_protein_min}g{$sep}{$this->daily_protein_max}g"
            : "{$this->daily_protein_target}g";
    }

    /** Konversi praktis protein ke makanan harian. */
    public static function proteinFoodHint(int $grams): string
    {
        // dada ayam 31 g/100 g, telur 6 g/butir, tempe 19 g/100 g
        $ayam = (int) (round(($grams * 0.45 / 31 * 100) / 10) * 10);
        $telur = max(1, (int) round($grams * 0.2 / 6));
        $tempe = (int) (round(($grams * 0.15 / 19 * 100) / 10) * 10);
        return "kira-kira {$ayam} g dada ayam + {$telur} butir telur + {$tempe} g tempe (sisanya dari nasi, susu, dan sayur)";
    }
}
