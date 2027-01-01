<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Equipment;
use App\Models\ExerciseMedia;
use App\Models\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiWorkoutService
{
    /**
     * Jumlah gerakan UTAMA per sesi: minimal 5, atau 6 bila fokusnya hanya
     * "Seluruh Tubuh" dan frekuensinya 1x/minggu (satu-satunya sesi minggu itu harus padat).
     * Pemanasan (jalan cepat, treadmill, sepeda statis, peregangan) BUKAN gerakan:
     * tidak dihitung dan tidak dimasukkan ke daftar gerakan sama sekali.
     */
    private function minExercises(array $client, int $freq): int
    {
        return ($this->focusList($client) === ['Seluruh Tubuh'] && $freq <= 1) ? 6 : 5;
    }

    private function maxExercises(array $client, int $freq): int
    {
        return $this->minExercises($client, $freq) + 1;
    }

    /** Nama gerakan pemanasan yang tidak boleh masuk daftar gerakan (jaga-jaga dari hasil AI). */
    private function isWarmup(string $name): bool
    {
        foreach (['pemanasan', 'jalan cepat', 'treadmill', 'sepeda statis', 'elliptical'] as $kw) {
            if (stripos($name, $kw) !== false) {
                return true;
            }
        }
        return false;
    }

    /** Nama gerakan bodyweight murni: tidak boleh masuk program walau AI menandainya beralat (mis. di atas matras). */
    private function isBodyweightName(string $name): bool
    {
        foreach (['plank', 'push up', 'push-up', 'pushup', 'superman', 'burpee', 'mountain climber', 'jumping jack', 'sit up', 'sit-up', 'dead bug'] as $kw) {
            if (stripos($name, $kw) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Pengecualian aturan wajib beralat: gerakan berbasis WAKTU (durasi detik, tanpa
     * beban) yang diminta Irgi satu per satu: Plank (2026-11-27), Wall Sit (2026-11-28),
     * dan Dead Hang (2026-12-06).
     * Hanya ditawarkan sebagai pilihan MANUAL pelatih (Tambah Gerakan / Ganti Gerakan);
     * program otomatis (AI maupun template) tetap beralat semua.
     */
    private function timedEntries(): array
    {
        return [
            'plank' => [
                'name' => 'Plank', 'equipment' => 'Tanpa Alat', 'sets_reps' => '3 x 45 detik',
                'target_kg' => 0, 'timed' => true,
                'tip' => 'Badan lurus dari kepala sampai tumit, kencangkan perut dan bokong, jangan sampai pinggul turun.',
            ],
            'wall sit' => [
                'name' => 'Wall Sit', 'equipment' => 'Tanpa Alat', 'sets_reps' => '3 x 45 detik',
                'target_kg' => 0, 'timed' => true,
                'tip' => 'Punggung menempel penuh ke dinding, lutut menekuk 90 derajat seperti duduk di kursi, tahan posisinya.',
            ],
            'dead hang' => [
                'name' => 'Dead Hang', 'equipment' => 'Tanpa Alat', 'sets_reps' => '3 x 30 detik',
                'target_kg' => 0, 'timed' => true,
                'tip' => 'Gantung di pull-up bar dengan lengan lurus, bahu tetap aktif (jangan menggantung lemas), badan diam tidak mengayun.',
            ],
        ];
    }

    /** Semua nama gerakan yang dikenal aplikasi dari pustaka bawaan + gerakan berbasis waktu. */
    public function libraryNames(array $equipmentNames): array
    {
        $names = [];
        foreach ($this->buildLibrary($equipmentNames, false) as $exercises) {
            foreach ($exercises as $e) {
                $names[] = $e['name'];
            }
        }
        foreach ($this->timedEntries() as $e) {
            $names[] = $e['name'];
        }
        return $names;
    }

    /** Gerakan berbasis waktu yang ditawarkan untuk satu area (pilihan manual pelatih). */
    private function timedForArea(string $area): array
    {
        $keys = match ($area) {
            'Perut & Pinggang' => ['plank', 'wall sit'],
            'Kaki & Paha' => ['wall sit'],
            'Punggung (Back)' => ['dead hang'],
            'Lengan & Bahu' => ['dead hang'],
            default => [],
        };
        $entries = $this->timedEntries();
        return array_values(array_map(fn ($k) => $entries[$k], $keys));
    }

    /** Bentuk resmi gerakan berbasis waktu dari masukan luar; null bila namanya bukan salah satunya. */
    private function asTimedExercise(array $e): ?array
    {
        $entries = $this->timedEntries();
        $key = ExerciseMedia::keyFor((string) ($e['name'] ?? ''));
        if (! isset($entries[$key])) {
            return null;
        }
        $entry = $entries[$key];
        $setsReps = trim((string) ($e['sets_reps'] ?? ''));
        if ($setsReps !== '') {
            $entry['sets_reps'] = $setsReps;
        }
        if (! empty($e['tip'])) {
            $entry['tip'] = (string) $e['tip'];
        }
        return $entry;
    }

    /**
     * Nama alat resmi dari daftar tersedia bila gerakan AI ini memakai alat itu;
     * null bila gerakannya tanpa alat atau alatnya tidak ada di daftar.
     * Program WAJIB hanya berisi gerakan beralat (keputusan Irgi 2026-11-23:
     * ke gym ya memakai alat gym, bukan gerakan bodyweight).
     */
    private function matchedEquipment(array $e, array $equipments): ?string
    {
        if ($this->isBodyweightName((string) ($e['name'] ?? ''))) {
            return null;
        }
        $given = strtolower(trim((string) ($e['equipment'] ?? '')));
        if ($given === '' || $given === 'tanpa alat' || $given === 'bodyweight') {
            return null;
        }
        foreach ($equipments as $eq) {
            $eqL = strtolower($eq);
            if ($given === $eqL || stripos($eqL, $given) !== false || stripos($given, $eqL) !== false) {
                return $eq;
            }
        }
        return null;
    }

    /**
     * Hasilkan program latihan: array of ['day_label' => string, 'exercises' => [...]].
     * Selalu mengembalikan hasil (fallback template jika AI tidak tersedia).
     *
     * @return array{programs: array, source: string}
     */
    public function generate(array $client): array
    {
        $equipments = Equipment::availableNames();
        $freq = (int) $client['pt_frequency_per_week'];

        if (filled(config('services.gemini.key'))) {
            try {
                $programs = $this->callGemini($client, $equipments, $freq);
                if ($programs) {
                    // Jaminan jumlah minimal: sesi AI yang gerakannya kurang dari minimal
                    // dilengkapi dari template fallback (nama yang belum ada).
                    $fallback = $this->fallback($client, $equipments, $freq);
                    $min = $this->minExercises($client, $freq);
                    foreach ($programs as $i => $day) {
                        $names = array_column($day['exercises'], 'name');
                        foreach (($fallback[$i]['exercises'] ?? []) as $f) {
                            if (count($programs[$i]['exercises']) >= $min) {
                                break;
                            }
                            if (! in_array($f['name'], $names, true)) {
                                $programs[$i]['exercises'][] = $f;
                                $names[] = $f['name'];
                            }
                        }
                    }
                    return ['programs' => $programs, 'source' => 'ai'];
                }
            } catch (Throwable $e) {
                Log::warning('Gemini gagal: ' . $e->getMessage());
            }
        }

        return ['programs' => $this->fallback($client, $equipments, $freq), 'source' => 'template'];
    }

    /** body_focus selalu berupa array (mendukung data lama berupa teks). */
    private function focusList(array $client): array
    {
        $f = $client['body_focus'] ?? ['Seluruh Tubuh'];
        $f = is_array($f) ? $f : [$f];
        return $f ?: ['Seluruh Tubuh'];
    }

    private function callGemini(array $client, array $equipments, int $freq): ?array
    {
        $focus = $this->focusList($client);
        $min = $this->minExercises($client, $freq);
        $max = $this->maxExercises($client, $freq);

        $system = "Kamu adalah personal trainer profesional yang ramah. Buat program latihan 1 siklus dalam Bahasa Indonesia. "
            . "WAJIB: setiap gerakan HARUS memakai satu alat dari daftar berikut, tanpa kecuali: "
            . implode('; ', $equipments) . '. '
            . "Balas HANYA JSON array berisi tepat {$freq} sesi. Format tiap sesi: "
            . '{"day_label":"Sesi A - Bokong (Glutes)","exercises":[{"name":"...","equipment":"(nama persis dari daftar alat)","sets_reps":"3 x 12","target_kg":0,"tip":"tips singkat"}]}. '
            . "Isi MINIMAL {$min} dan MAKSIMAL {$max} gerakan utama per sesi. Pemanasan (jalan cepat, treadmill, sepeda statis, elliptical, peregangan) BUKAN gerakan: jangan masukkan ke daftar exercises sama sekali. Urutkan dari gerakan utama ke gerakan pendukung. target_kg berupa angka perkiraan beban alat, konservatif untuk pemula. "
            . "Gerakan bodyweight/tanpa alat (push up, plank, superman, burpee, sit up, dan sejenisnya) DILARANG KERAS: klien datang ke gym untuk memakai alat gym. "
            . 'Klien bisa memiliki BEBERAPA fokus bagian tubuh. Bagi porsi latihan secara seimbang di seluruh sesi mingguan sehingga semua area fokus tertangani '
            . '(contoh: Sesi A fokus Bokong, Sesi B fokus Punggung). Cantumkan area fokus utama tiap sesi pada day_label. '
            . "Jika fokusnya 'Seluruh Tubuh', buat tiap sesi menyeluruh dengan variasi gerakan.";

        $user = sprintf(
            'Klien: %s, gender %s, umur %s tahun, berat %s kg, tinggi %s cm. Tujuan: %s. Fokus bagian tubuh (%d area): %s. Frekuensi PT: %dx/minggu. Catatan: %s',
            $client['name'], $client['gender'], $client['age'] ?? '-', $client['weight_kg'] ?? '-', $client['height_cm'] ?? '-',
            $client['goal'] . (filled($client['goal_note']) ? ' — ' . $client['goal_note'] : ''),
            count($focus), implode(', ', $focus), $freq, $client['notes'] ?? '-'
        );

        $model = config('services.gemini.model');
        $res = Http::timeout(40)->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.7],
            ]);

        if (! $res->successful()) {
            throw new \RuntimeException('HTTP ' . $res->status());
        }

        $text = $res->json('candidates.0.content.parts.0.text');
        $data = json_decode((string) $text, true);
        if (! is_array($data) || empty($data)) {
            return null;
        }
        if (isset($data['day_label'])) {
            $data = [$data];
        }

        $programs = [];
        foreach (array_slice($data, 0, $freq) as $i => $day) {
            $ex = [];
            foreach (($day['exercises'] ?? []) as $e) {
                if (empty($e['name']) || $this->isWarmup((string) $e['name'])) {
                    continue; // nama kosong atau gerakan pemanasan tidak dihitung sebagai gerakan
                }
                $eq = $this->matchedEquipment($e, $equipments);
                if ($eq === null) {
                    continue; // gerakan tanpa alat / alatnya tidak ada di daftar: program wajib beralat semua
                }
                // Seragamkan ke nama dasar + variasi (mis. "Dumbbell Shoulder Press" -> "Shoulder Press" + Dumbbell),
                // dan jangan sampai dua varian gerakan yang sama masuk satu sesi.
                $norm = $this->normalizeExercise([
                    'name' => (string) $e['name'],
                    'equipment' => $eq,
                    'sets_reps' => (string) ($e['sets_reps'] ?? '3 x 12'),
                    'target_kg' => (float) ($e['target_kg'] ?? 0),
                    'tip' => (string) ($e['tip'] ?? ''),
                ], $equipments);
                if (in_array($this->exerciseKey($norm['name']), array_map(fn ($x) => $this->exerciseKey($x['name']), $ex), true)) {
                    continue;
                }
                $ex[] = $norm;
            }
            $ex = array_slice($ex, 0, $this->maxExercises($client, $freq)); // jaga-jaga jika AI membuat lebih dari maksimal
            if ($ex) {
                $programs[] = [
                    'day_label' => (string) ($day['day_label'] ?? 'Sesi ' . chr(65 + $i)),
                    'exercises' => $ex,
                ];
            }
        }
        return $programs ?: null;
    }

    /**
     * Pustaka gerakan per area fokus: hanya gerakan beralat yang alatnya tersedia,
     * gerakan kembar dalam satu area dibuang. Dipakai template fallback dan fitur Ganti Gerakan.
     */
    private function buildLibrary(array $equipments, bool $wanita): array
    {
        $base = $wanita ? 0.6 : 1.0; // pengali beban awal

        // Cari alat pertama yang namanya memuat kata kunci. $kw bisa daftar kata kunci (dicoba berurutan).
        $find = function (string|array $kw) use ($equipments) {
            foreach ((array) $kw as $k) {
                foreach ($equipments as $n) {
                    if (stripos($n, $k) !== false) {
                        return $n;
                    }
                }
            }
            return null;
        };

        // Bangun satu gerakan. Gerakan WAJIB beralat: alatnya tidak ditemukan -> gerakan dilewati (null).
        // Tidak ada lagi gerakan bodyweight atau pengganti bodyweight (keputusan Irgi 2026-11-23).
        $ex = function (string $name, string|array|null $kw, string $sets, float $target, string $tip) use ($find, $base) {
            $eq = $kw ? $find($kw) : null;
            if (! $eq) {
                return null;
            }
            return [
                'name' => $name, 'equipment' => $eq, 'sets_reps' => $sets,
                'target_kg' => round($target * $base * 2) / 2, 'tip' => $tip,
            ];
        };

        $lib = [
            // Urutan = prioritas. Semua gerakan memakai alat dari daftar alat yang tersedia.
            'Bokong (Glutes)' => [
                $ex('Hip Thrust', ['hip thrust', 'barbell'], '3 x 12', 20, 'Remas bokong di puncak gerakan.'),
                $ex('Romanian Deadlift', 'dumbbell', '3 x 12', 6, 'Punggung lurus, dorong pinggul ke belakang.'),
                $ex('Cable Kickback', 'cable', '3 x 12 /kaki', 5, 'Pasang tali pergelangan kaki, dorong kaki ke belakang dengan tumit.'),
                $ex('Hip Abduction Machine', ['abductor', 'abduction'], '3 x 15', 20, 'Duduk tegak, buka paha ke luar melawan bantalan, tahan 1 detik, kembali perlahan.'),
                $ex('Smith Machine Squat', 'smith', '3 x 10', 15, 'Kaki sedikit di depan, dada tegak.'),
                $ex('Leg Press', 'leg press', '3 x 12', 30, 'Kaki agak tinggi di pijakan untuk menekan bokong.'),
                $ex('Leg Curl', 'leg curl', '3 x 12', 15, 'Tarik tumit ke arah bokong, gerakan terkontrol.'),
                $ex('Bulgarian Split Squat', 'dumbbell', '3 x 10 /kaki', 5, 'Kaki belakang bertumpu di bench, turun lurus ke bawah, dorong naik lewat tumit kaki depan.'),
                $ex('Dumbbell Step Up', 'dumbbell', '3 x 10 /kaki', 5, 'Naik ke box atau bench dengan satu kaki sambil memegang dumbbell, dorong lewat tumit, turun perlahan.'),
                $ex('Cable Step Up', 'cable', '3 x 10 /kaki', 10, 'Naik ke box atau bench dengan satu kaki, tangan memegang handle cable sebagai beban, dorong lewat tumit.'),
            ],
            'Kaki & Paha' => [
                $ex('Goblet Squat', 'dumbbell', '3 x 12', 6, 'Punggung tegak, lutut searah jari kaki.'),
                $ex('Leg Press', 'leg press', '3 x 12', 30, 'Jangan kunci lutut di ujung gerakan.'),
                $ex('Leg Extension', ['leg extension', 'extension'], '3 x 12', 15, 'Tahan 1 detik di atas, turun perlahan.'),
                $ex('Leg Curl', 'leg curl', '3 x 12', 15, 'Tarik tumit ke arah bokong, gerakan terkontrol.'),
                $ex('Walking Lunges', 'dumbbell', '2 x 10 /kaki', 4, 'Langkah cukup lebar, lutut stabil.'),
                $ex('Hack Squat', 'hack squat', '3 x 10', 20, 'Punggung menempel sandaran, turun sampai nyaman.'),
                $ex('Smith Machine Squat', 'smith', '3 x 10', 15, 'Kaki sedikit di depan, dada tegak.'),
                $ex('Calf Raise', ['leg press', 'smith'], '3 x 15', 20, 'Naik perlahan dengan ujung kaki, turun terkontrol.'),
                $ex('Hip Adduction Machine', ['adductor', 'adduction'], '3 x 15', 20, 'Duduk tegak, rapatkan paha ke dalam melawan bantalan, tahan 1 detik, kembali perlahan.'),
                $ex('Bulgarian Split Squat', 'dumbbell', '3 x 10 /kaki', 5, 'Kaki belakang bertumpu di bench, turun lurus ke bawah, dorong naik lewat tumit kaki depan.'),
                $ex('Dumbbell Step Up', 'dumbbell', '3 x 10 /kaki', 5, 'Naik ke box atau bench dengan satu kaki sambil memegang dumbbell, dorong lewat tumit, turun perlahan.'),
                $ex('Cable Step Up', 'cable', '3 x 10 /kaki', 10, 'Naik ke box atau bench dengan satu kaki, tangan memegang handle cable sebagai beban, dorong lewat tumit.'),
            ],
            'Dada (Chest)' => [
                $ex('Chest Press Machine', ['chest press', 'bench press'], '3 x 12', 15, 'Hembuskan napas saat mendorong, bahu turun.'),
                $ex('Dumbbell Bench Press', 'bench', '3 x 12', 5, 'Siku sekitar 45 derajat dari badan.'),
                $ex('Pec Deck Fly', 'pec deck', '3 x 12', 15, 'Peras dada di tengah, jangan angkat bahu.'),
                $ex('Incline Dumbbell Press', ['adjustable bench', 'bench'], '3 x 10', 5, 'Atur sandaran miring ke atas, dorong ke atas dada.'),
                $ex('Cable Fly', 'cable', '3 x 12', 5, 'Siku sedikit ditekuk, peluk ke depan dada.'),
            ],
            'Punggung (Back)' => [
                $ex('Lat Pulldown', 'lat pulldown', '3 x 12', 20, 'Tarik siku ke arah pinggang.'),
                $ex('Seated Row', 'seated row', '3 x 12', 15, 'Dada terbuka, bahu turun.'),
                $ex('Dumbbell Row', 'dumbbell', '3 x 12', 5, 'Punggung rata, tarik dengan siku.'),
                $ex('Deadlift', 'deadlift', '3 x 10', 20, 'Punggung lurus, dorong lantai dengan kaki.'),
                $ex('Straight Arm Pulldown', 'cable', '3 x 12', 10, 'Lengan hampir lurus, tarik dari punggung samping.'),
            ],
            'Lengan & Bahu' => [
                $ex('Dumbbell Shoulder Press', 'dumbbell', '3 x 12', 4, 'Jaga perut tetap kencang.'),
                $ex('Lateral Raise', 'dumbbell', '3 x 12', 2, 'Siku sedikit ditekuk, jangan diayun.'),
                $ex('Front Raise', 'dumbbell', '3 x 12', 3, 'Angkat dumbbell ke depan sampai setinggi bahu, turun perlahan jangan diayun.'),
                $ex('Reverse Pec Deck Fly', 'pec deck', '3 x 12', 15, 'Duduk menghadap mesin, dada menempel di bantalan, buka lengan ke belakang sampai sejajar bahu, fokus di bahu belakang.'),
                $ex('Bicep Curl', ['dumbbell', 'ez bar'], '3 x 12', 3, 'Siku tetap dekat badan.'),
                $ex('Triceps Pushdown', 'cable', '3 x 12', 10, 'Siku menempel badan, tekan sampai lurus.'),
                $ex('Shoulder Press Machine', 'shoulder press', '3 x 12', 10, 'Jangan kunci siku di atas.'),
                $ex('Triceps Extension', 'dumbbell', '3 x 12', 3, 'Siku menghadap ke depan.'),
                $ex('Face Pull', ['rope', 'cable'], '3 x 12', 10, 'Tarik tali ke arah wajah, siku sejajar bahu, peras bahu belakang.'),
            ],
            'Perut & Pinggang' => [
                $ex('Cable Crunch', 'cable', '3 x 15', 10, 'Tekuk dari perut, bukan dari tarikan lengan.'),
                $ex('Russian Twist', 'dumbbell', '3 x 20', 3, 'Pegang satu dumbbell di depan dada, putar dari pinggang.'),
                $ex('Cable Woodchopper', 'cable', '3 x 12 /sisi', 5, 'Putar badan menyamping dengan perut, lengan mengikuti.'),
            ],
            'Seluruh Tubuh' => [
                $ex('Squat', 'dumbbell', '3 x 12', 6, 'Turun sampai paha sejajar lantai.'),
                $ex('Chest Press', ['chest press', 'bench press'], '3 x 12', 15, 'Hembuskan napas saat mendorong.'),
                $ex('Seated Row', 'seated row', '3 x 12', 15, 'Dada terbuka, bahu turun.'),
                $ex('Lunges', 'dumbbell', '2 x 10 /kaki', 4, 'Lutut tidak melewati ujung kaki.'),
                $ex('Leg Press', 'leg press', '3 x 12', 30, 'Jangan kunci lutut di ujung gerakan.'),
                $ex('Lat Pulldown', 'lat pulldown', '3 x 12', 20, 'Tarik siku ke arah pinggang.'),
            ],
        ];
        // Buang gerakan yang dilewati (alat tidak ada) dan gerakan kembar dalam satu area
        $lib = array_map(function ($list) {
            $seen = [];
            $out = [];
            foreach (array_filter($list) as $e) {
                if (! isset($seen[$e['name']])) {
                    $seen[$e['name']] = true;
                    $out[] = $e;
                }
            }
            return $out;
        }, $lib);

        // Gabungkan varian alat menjadi satu gerakan dasar + daftar variasi.
        return $this->applyVariations($lib, $find);
    }

    /**
     * Template rapi yang menyesuaikan dengan alat yang tersedia dan membagi
     * beberapa area fokus secara bergiliran ke seluruh sesi mingguan.
     */
    public function fallback(array $client, array $equipments, int $freq): array
    {
        $freq = max(1, $freq);
        $focus = $this->focusList($client);
        $wanita = ($client['gender'] ?? '') === 'Wanita';

        $lib = $this->buildLibrary($equipments, $wanita);

        // Catatan: pemanasan SENGAJA tidak dimasukkan ke daftar gerakan (bukan gerakan, tidak dihitung).

        // Bagi area fokus ke tiap sesi secara bergiliran
        $n = count($focus);
        $assign = array_fill(0, $freq, []);
        if ($n >= $freq) {
            foreach ($focus as $i => $f) {
                $assign[$i % $freq][] = $f;
            }
        } else {
            for ($s = 0; $s < $freq; $s++) {
                $assign[$s][] = $focus[$s % $n];
            }
        }

        $min = $this->minExercises($client, $freq);
        $max = $this->maxExercises($client, $freq);
        $programs = [];
        foreach ($assign as $s => $areas) {
            // Semua slot adalah gerakan utama (tanpa pemanasan), dibagi rata ke area fokus sesi ini
            $mainSlots = $min;
            $areasUsed = array_slice($areas, 0, $mainSlots);
            $baseN = intdiv($mainSlots, count($areasUsed));
            $extra = $mainSlots % count($areasUsed);
            // Variasi gerakan: sesi berikutnya yang memakai area sama mulai dari gerakan berbeda
            $rot = intdiv($s, max(1, $n)) % 2;
            $exercises = [];
            foreach ($areasUsed as $i => $a) {
                $list = $lib[$a] ?? $lib['Seluruh Tubuh'];
                if ($rot && count($list) > 1) {
                    $list = array_merge(array_slice($list, 1), array_slice($list, 0, 1));
                }
                $exercises = array_merge($exercises, array_slice($list, 0, $baseN + ($i < $extra ? 1 : 0)));
            }
            $exercises = array_values(array_filter($exercises));
            // Jika ada gerakan yang terlewat (alat tidak ada), lengkapi sampai jumlah minimal
            foreach (array_merge($lib['Seluruh Tubuh'], $lib['Perut & Pinggang']) as $filler) {
                if (count($exercises) >= $min) {
                    break;
                }
                if (! in_array($filler['name'], array_column($exercises, 'name'), true)) {
                    $exercises[] = $filler;
                }
            }
            $programs[] = [
                'day_label' => 'Sesi ' . chr(65 + $s) . ' - ' . implode(' & ', $areasUsed),
                'exercises' => array_slice($exercises, 0, $max),
            ];
        }
        return $programs;
    }

    /**
     * Area otot sebuah gerakan, ditebak dari NAMA gerakannya (bukan dari daftar asal):
     * Squat selalu kaki walau muncul di sesi Seluruh Tubuh, Chest Press selalu dada.
     * Urutan aturan penting: yang spesifik didahulukan (romanian deadlift -> bokong
     * sebelum deadlift -> punggung; leg curl -> kaki sebelum curl -> lengan).
     * Cadangan terakhir: nama persis di pustaka, lalu label sesi, lalu Seluruh Tubuh.
     */
    private function muscleAreaFor(string $name, string $dayLabel, array $lib): string
    {
        $n = ExerciseMedia::keyFor($name);
        // Pengecualian spesifik: Reverse Pec Deck Fly melatih bahu belakang, bukan dada,
        // walau namanya mengandung kata 'pec' dan 'fly' (aturan Dada akan menangkapnya duluan).
        if (str_contains($n, 'reverse pec deck') || str_contains($n, 'rear delt fly')) {
            return 'Lengan & Bahu';
        }
        $rules = [
            'Bokong (Glutes)' => ['hip thrust', 'glute', 'kickback', 'abduction', 'romanian deadlift', 'donkey kick'],
            'Kaki & Paha' => ['leg curl', 'leg extension', 'leg press', 'squat', 'lunge', 'calf', 'step up', 'hack', 'wall sit'],
            'Dada (Chest)' => ['chest press', 'bench press', 'pec', 'fly', 'dip'],
            'Punggung (Back)' => ['pulldown', 'pull up', 'pullup', 'row', 'deadlift', 'pullover', 'back extension', 'dead hang'],
            'Perut & Pinggang' => ['crunch', 'twist', 'woodchopper', 'leg raise', 'sit up', 'plank'],
            'Lengan & Bahu' => ['shoulder press', 'lateral raise', 'bicep', 'tricep', 'curl', 'front raise', 'rear delt'],
        ];
        foreach ($rules as $area => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($n, $kw)) {
                    return $area;
                }
            }
        }
        foreach ($lib as $a => $items) {
            foreach ($items as $it) {
                if (ExerciseMedia::keyFor($it['name']) === $n) {
                    return $a;
                }
            }
        }
        foreach (array_keys($lib) as $a) {
            if ($a !== 'Seluruh Tubuh' && stripos($dayLabel, $a) !== false) {
                return $a;
            }
        }
        return 'Seluruh Tubuh';
    }

    /**
     * Gerakan alternatif untuk mengganti SATU gerakan dalam program (fitur Ganti Gerakan):
     * gerakan lain dari area otot yang sama (dari nama gerakannya), hanya yang beralat
     * dan alatnya tersedia, dan belum dipakai di sesi yang sama.
     */
    public function alternativesFor(Client $client, string $dayLabel, array $exercises, int $index): array
    {
        if (! isset($exercises[$index])) {
            return [];
        }
        $used = array_map(fn ($x) => $this->exerciseKey((string) ($x['name'] ?? '')), $exercises);

        return $this->sameMuscleAlternatives($client, (string) ($exercises[$index]['name'] ?? ''), $dayLabel, $used);
    }

    /**
     * Alternatif pengganti yang SEOTOT dengan gerakan asal (revisi 12 Des 2026):
     * kandidat diambil dari SEMUA area pustaka, lalu diurutkan dari yang otot
     * detailnya paling mirip (mis. Bulgarian Split Squat -> Lunges, Step Up, Squat
     * di urutan atas), bukan lagi hanya satu area. Gerakan satu area utama tetap
     * ditawarkan walau kemiripan detailnya rendah. Gerakan berbasis waktu area
     * utama tetap paling atas (pilihan manual pelatih, mis. Plank di area abs).
     */
    private function sameMuscleAlternatives(Client $client, string $name, string $dayLabel, array $excludeKeys): array
    {
        $equipments = Equipment::availableNames();
        $lib = $this->buildLibrary($equipments, $client->gender === 'Wanita');
        $area = $this->muscleAreaFor($name, $dayLabel, $lib);
        $targetTokens = $this->muscleTokens($this->muscleFor($name, $dayLabel) ?? '');

        $scored = [];
        $seen = [];
        $order = 0;
        foreach ($lib as $libArea => $list) {
            foreach ($list as $it) {
                $key = $this->exerciseKey($it['name']);
                if (in_array($key, $excludeKeys, true) || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $tokens = $this->muscleTokens($this->muscleFor($it['name'], $libArea) ?? '');
                $score = count(array_intersect($targetTokens, $tokens));
                if ($score === 0 && $libArea !== $area) {
                    continue;
                }
                $it['area'] = $libArea;
                $it['match'] = $score >= 3 ? 'Sangat sesuai' : ($score >= 2 ? 'Sesuai' : 'Satu area');
                $scored[] = ['score' => $score, 'sameArea' => $libArea === $area ? 1 : 0, 'order' => $order++, 'item' => $it];
            }
        }
        usort($scored, fn ($a, $b) => [$b['score'], $b['sameArea'], $a['order']] <=> [$a['score'], $a['sameArea'], $b['order']]);
        // Dibatasi 12 teratas agar daftar di modal tidak kepanjangan (keluhan Irgi 16 Des 2026).
        $out = array_map(fn ($r) => $r['item'], array_slice($scored, 0, 12));

        $timed = [];
        foreach ($this->timedForArea($area) as $entry) {
            if (! in_array(ExerciseMedia::keyFor($entry['name']), $excludeKeys, true)) {
                $timed[] = $entry;
            }
        }
        return array_merge($timed, $out);
    }

    /** Kata kunci otot dari teks detail, untuk menilai kemiripan dua gerakan. */
    private function muscleTokens(string $detail): array
    {
        $stop = ['dan', 'yang', 'bagian', 'dengan', 'untuk', 'lebih', 'dominan'];
        $words = preg_split('/[^a-z]+/', strtolower($detail)) ?: [];
        return array_values(array_unique(array_filter($words, fn ($w) => strlen($w) > 2 && ! in_array($w, $stop, true))));
    }

    /**
     * Buat SATU gerakan pengganti BARU memakai AI, khusus untuk satu posisi gerakan:
     * otot yang sama dengan gerakan yang diganti, memakai alat yang tersedia, dan
     * berbeda dari semua gerakan di sesi + nama-nama yang dikecualikan (yang sudah
     * ditawarkan). Null bila AI tidak tersedia atau hasilnya tidak lolos saringan.
     */
    public function generateReplacement(Client $client, string $dayLabel, array $exercises, int $index, array $excludeNames = []): ?array
    {
        if (! isset($exercises[$index]) || ! config('services.gemini.key')) {
            return null;
        }
        $equipments = Equipment::availableNames();
        if (! $equipments) {
            return null;
        }
        $lib = $this->buildLibrary($equipments, $client->gender === 'Wanita');
        $current = $exercises[$index];
        $area = $this->muscleAreaFor((string) ($current['name'] ?? ''), $dayLabel, $lib);
        $avoid = array_values(array_unique(array_merge(
            array_map(fn ($x) => (string) ($x['name'] ?? ''), $exercises),
            $excludeNames
        )));

        $system = 'Kamu adalah personal trainer profesional. Buat TEPAT SATU gerakan latihan pengganti dalam Bahasa Indonesia. '
            . 'WAJIB memakai satu alat dari daftar berikut: ' . implode('; ', $equipments) . '. '
            . 'Balas HANYA JSON object: {"name":"...","equipment":"(nama persis dari daftar alat)","sets_reps":"3 x 12","target_kg":0,"tip":"tips singkat"}. '
            . 'Gerakan bodyweight/tanpa alat DILARANG. Pemanasan BUKAN gerakan. target_kg berupa angka perkiraan beban alat, konservatif sesuai profil klien.';
        $user = sprintf(
            'Klien: %s, gender %s, umur %s tahun, berat %s kg. Gerakan yang diganti: %s (alat: %s). Buat gerakan LAIN yang melatih otot yang sama (area: %s); harus gerakan yang benar-benar berbeda, bukan gerakan yang sama dengan nama lain. Jangan pakai gerakan ini: %s.',
            $client->name, $client->gender, $client->age ?? '-', $client->weight_kg ?? '-',
            $current['name'] ?? '-', $current['equipment'] ?? '-', $area, implode(', ', $avoid)
        );

        try {
            $model = config('services.gemini.model');
            $res = Http::timeout(40)->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
                    'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.9],
                ]);
            if (! $res->successful()) {
                throw new \RuntimeException('HTTP ' . $res->status());
            }
            $e = json_decode((string) $res->json('candidates.0.content.parts.0.text'), true);
            if (! is_array($e)) {
                return null;
            }
            $valid = $this->validateReplacement($e);
            if (! $valid) {
                return null;
            }
            $newKey = $this->exerciseKey($valid['name']);
            foreach ($avoid as $a) {
                if ($this->exerciseKey($a) === $newKey) {
                    return null; // dobel dengan gerakan di sesi / yang sudah ditawarkan
                }
            }
            return $valid;
        } catch (Throwable $e) {
            Log::warning('Gemini gagal membuat gerakan pengganti: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * KELUARGA GERAKAN: satu gerakan dasar, banyak VARIASI ALAT (permintaan Irgi
     * 2026-12-05). Nama gerakan di program/sesi cukup nama dasarnya saja (mis.
     * "Shoulder Press"); embel-embel alat (Dumbbell / Smith Machine / Mesin /
     * Cable / Barbell / Hack) menjadi VARIASI yang dipilih pelatih saat sesi.
     * Peta: nama dasar => [kunci nama lama (keyFor) => label variasi]. Kunci nama
     * dasarnya sendiri menunjuk label variasi bawaannya.
     */
    private static function variationFamilies(): array
    {
        return [
            'Shoulder Press' => [
                'shoulder press' => 'Dumbbell', 'dumbbell shoulder press' => 'Dumbbell',
                'smith machine shoulder press' => 'Smith Machine', 'shoulder press machine' => 'Mesin',
                'cable shoulder press' => 'Cable',
            ],
            'Chest Press' => [
                'chest press' => 'Mesin', 'chest press machine' => 'Mesin',
                'dumbbell bench press' => 'Dumbbell', 'bench press' => 'Barbell', 'barbell bench press' => 'Barbell',
                'smith machine bench press' => 'Smith Machine', 'smith machine chest press' => 'Smith Machine',
                'cable chest press' => 'Cable', 'cable press' => 'Cable',
            ],
            'Incline Press' => [
                'incline press' => 'Dumbbell', 'incline dumbbell press' => 'Dumbbell',
                'incline barbell press' => 'Barbell', 'smith machine incline press' => 'Smith Machine',
            ],
            'Squat' => [
                'squat' => 'Dumbbell', 'goblet squat' => 'Dumbbell', 'dumbbell squat' => 'Dumbbell',
                'barbell squat' => 'Barbell', 'smith machine squat' => 'Smith Machine', 'hack squat' => 'Hack',
            ],
            'Row' => [
                'row' => 'Mesin', 'seated row' => 'Mesin', 'dumbbell row' => 'Dumbbell',
                'barbell row' => 'Barbell', 'seated cable row' => 'Cable', 'cable row' => 'Cable',
            ],
            'Bicep Curl' => [
                'bicep curl' => 'Dumbbell', 'dumbbell curl' => 'Dumbbell',
                'barbell curl' => 'Barbell', 'ez bar curl' => 'Barbell', 'cable curl' => 'Cable',
            ],
            'Triceps Extension' => [
                'triceps extension' => 'Dumbbell', 'dumbbell triceps extension' => 'Dumbbell',
                'cable triceps extension' => 'Cable', 'overhead triceps extension' => 'Cable',
                'barbell triceps extension' => 'Barbell',
            ],
            'Triceps Pushdown' => [
                'triceps pushdown' => 'Rope', 'rope triceps pushdown' => 'Rope',
                'straight bar triceps pushdown' => 'Bar Lurus', 'v bar triceps pushdown' => 'V-Bar',
            ],
            'Lat Pulldown' => [
                'lat pulldown' => 'Grip Lebar', 'wide grip lat pulldown' => 'Grip Lebar',
                'close grip lat pulldown' => 'Grip Sempit', 'neutral grip lat pulldown' => 'Neutral Grip',
                'reverse grip lat pulldown' => 'Reverse Grip', 'underhand lat pulldown' => 'Reverse Grip',
                'single arm lat pulldown' => 'Satu Tangan',
            ],
            'Lateral Raise' => [
                'lateral raise' => 'Dumbbell', 'dumbbell lateral raise' => 'Dumbbell', 'cable lateral raise' => 'Cable',
            ],
            'Front Raise' => [
                'front raise' => 'Dumbbell', 'dumbbell front raise' => 'Dumbbell', 'cable front raise' => 'Cable',
            ],
            'Fly' => [
                'fly' => 'Cable', 'cable fly' => 'Cable', 'pec deck' => 'Pec Deck', 'pec deck fly' => 'Pec Deck',
                'dumbbell fly' => 'Dumbbell',
            ],
            'Crunch' => ['crunch' => 'Cable', 'cable crunch' => 'Cable'],
            'Woodchopper' => ['woodchopper' => 'Cable', 'cable woodchopper' => 'Cable'],
            'Step Up' => [
                'step up' => 'Dumbbell', 'dumbbell step up' => 'Dumbbell',
                'cable step up' => 'Cable', 'plate step up' => 'Plate', 'weight plate step up' => 'Plate',
            ],
            'Kickback' => [
                'kickback' => 'Cable', 'cable kickback' => 'Cable', 'dumbbell kickback' => 'Dumbbell',
            ],
            'Deadlift' => [
                'deadlift' => 'Barbell', 'barbell deadlift' => 'Barbell', 'dumbbell deadlift' => 'Dumbbell',
            ],
            'Romanian Deadlift' => [
                'romanian deadlift' => 'Dumbbell', 'barbell romanian deadlift' => 'Barbell',
                'dumbbell romanian deadlift' => 'Dumbbell',
            ],
            'Lunges' => [
                'lunges' => 'Dumbbell', 'walking lunges' => 'Dumbbell', 'dumbbell lunges' => 'Dumbbell',
                'barbell lunges' => 'Barbell',
            ],
        ];
    }

    /** Variasi PELENGKAP yang ditambahkan walau belum ada entri pustakanya (mis. variasi cable), selama alatnya tersedia. */
    private static function syntheticVariations(): array
    {
        return [
            'Shoulder Press' => ['Smith Machine' => ['smith'], 'Cable' => ['cable']],
            'Chest Press' => ['Barbell' => ['barbell'], 'Cable' => ['cable']],
            'Squat' => ['Barbell' => ['barbell']],
            'Row' => ['Barbell' => ['barbell'], 'Cable' => ['cable']],
            'Bicep Curl' => ['Cable' => ['cable']],
            'Lateral Raise' => ['Cable' => ['cable']],
            'Front Raise' => ['Cable' => ['cable']],
            'Fly' => ['Dumbbell' => ['dumbbell']],
            'Kickback' => ['Dumbbell' => ['dumbbell']],
            'Step Up' => ['Plate' => ['plate']],
            'Lunges' => ['Kettlebell' => ['kettlebell'], 'Barbell' => ['barbell']],
            'Triceps Extension' => ['Cable' => ['cable']],
            'Triceps Pushdown' => ['Bar Lurus' => ['cable'], 'V-Bar' => ['cable']],
            'Lat Pulldown' => ['Grip Sempit' => ['lat pulldown'], 'Neutral Grip' => ['lat pulldown'], 'Reverse Grip' => ['lat pulldown'], 'Satu Tangan' => ['cable']],
        ];
    }

    /**
     * Progres beban PER BAGIAN OTOT untuk kartu progres: tiap area otot diwakili satu
     * gerakan (paling sering tercatat) dan digambar sebagai satu garis grafik beban
     * terberatnya dari sesi ke sesi. Hanya area yang bebannya NAIK yang
     * dikembalikan (kartu bersifat menyemangati), urut persen kenaikan terbesar,
     * maks 5 area. 'best' adalah gerakan dengan kenaikan kg terbesar (dipakai kartu
     * selesai paket). Cakupan: semua sesi selesai sampai sesi $current (inklusif),
     * agar kartu sesi lama tetap akurat pada masanya.
     */
    public function progressByMuscle(Client $client, Schedule $current): array
    {
        $done = $client->schedules()->where('status', 'completed')
            ->where(fn ($q) => $q->where('finished_at', '<', $current->finished_at)
                ->orWhere(fn ($q2) => $q2->where('finished_at', $current->finished_at)->where('id', '<=', $current->id)))
            ->orderBy('finished_at')->orderBy('id')->limit(60)->get();
        if ($done->count() < 2) {
            return ['areas' => [], 'best' => null, 'axis' => 0, 'first_label' => '', 'last_label' => ''];
        }
        $equipments = Equipment::availableNames();
        $lib = $this->buildLibrary($equipments, $client->gender === 'Wanita');

        $series = [];
        foreach ($done as $xi => $s) {
            foreach ($s->normalizedPerformance() as $perf) {
                $kg = (float) ($perf['kg'] ?? 0);
                if ($kg <= 0) {
                    continue;
                }
                $key = $this->exerciseKey($perf['name']);
                if (! isset($series[$key])) {
                    $series[$key] = [
                        'name' => self::familyBaseFor($perf['name']) ?? $perf['name'],
                        'area' => $this->muscleAreaFor($perf['name'], $s->program?->day_label ?? '', $lib),
                        'points' => [],
                    ];
                }
                // Satu titik per sesi: beban terberat sesi itu (xi = urutan sesi selesai).
                $lastIdx = count($series[$key]['points']) - 1;
                if ($lastIdx >= 0 && $series[$key]['points'][$lastIdx]['xi'] === $xi) {
                    $series[$key]['points'][$lastIdx]['value'] = max($series[$key]['points'][$lastIdx]['value'], $kg);
                } else {
                    $series[$key]['points'][] = ['xi' => $xi, 'value' => $kg];
                }
            }
        }

        $gainers = [];
        foreach ($series as $ex) {
            $pts = $ex['points'];
            if (count($pts) < 2) {
                continue;
            }
            $first = $pts[0]['value'];
            $last = $pts[count($pts) - 1]['value'];
            if ($first <= 0 || $last <= $first) {
                continue;
            }
            $gainers[] = [
                'name' => $ex['name'], 'area' => $ex['area'],
                'first' => $first, 'last' => $last,
                'delta' => $last - $first,
                'pct' => ($last - $first) / $first * 100,
                'n' => count($pts), 'points' => $pts,
            ];
        }
        if (! $gainers) {
            return ['areas' => [], 'best' => null, 'axis' => count($done),
                'first_label' => $done->first()->scheduled_date->translatedFormat('d M'),
                'last_label' => $done->last()->scheduled_date->translatedFormat('d M')];
        }

        $byDelta = $gainers;
        usort($byDelta, fn ($a, $b) => [$b['delta'], $b['pct']] <=> [$a['delta'], $a['pct']]);
        $best = $byDelta[0];

        $areas = [];
        foreach (collect($gainers)->where('area', '!=', 'Seluruh Tubuh')->groupBy('area') as $area => $list) {
            $candidates = $list->all();
            usort($candidates, fn ($a, $b) => [$b['n'], $b['delta'], $b['last']] <=> [$a['n'], $a['delta'], $a['last']]);
            $rep = $candidates[0];
            $areas[] = [
                'area' => $area, 'exercise' => $rep['name'],
                'first' => $rep['first'], 'last' => $rep['last'],
                'delta' => $rep['delta'], 'pct' => $rep['pct'],
                'points' => $rep['points'],
            ];
        }
        usort($areas, fn ($a, $b) => $b['pct'] <=> $a['pct']);

        return ['areas' => array_slice($areas, 0, 5), 'best' => $best,
            'axis' => count($done),
            'first_label' => $done->first()->scheduled_date->translatedFormat('d M'),
            'last_label' => $done->last()->scheduled_date->translatedFormat('d M')];
    }

    /**
     * Selesaikan kunci nama gerakan ke [nama dasar keluarga, label variasi]; null bila bukan
     * anggota keluarga mana pun. Selain nama lama yang terdaftar persis, bentuk hasil AI
     * "Lunges dengan Kettlebell" / "Lunges with Kettlebell" juga dikenali: nama dasarnya
     * dicocokkan ke keluarga, alat di belakangnya menjadi label variasi.
     */
    private static function resolveFamilyKey(string $key): ?array
    {
        foreach (self::variationFamilies() as $base => $vars) {
            if (isset($vars[$key])) {
                return [$base, $vars[$key]];
            }
        }
        if (preg_match('/^(.+?) (?:dengan|with) (.+)$/', $key, $m)) {
            $labels = [
                'kettlebell' => 'Kettlebell', 'dumbbell' => 'Dumbbell', 'barbell' => 'Barbell',
                'cable' => 'Cable', 'smith machine' => 'Smith Machine', 'plate' => 'Plate',
                'mesin' => 'Mesin', 'machine' => 'Mesin', 'hack' => 'Hack',
            ];
            $label = $labels[trim($m[2])] ?? null;
            if ($label !== null) {
                foreach (self::variationFamilies() as $base => $vars) {
                    if (isset($vars[trim($m[1])])) {
                        return [$base, $label];
                    }
                }
            }
        }
        return null;
    }

    /** Nama dasar sebuah gerakan bila ia anggota keluarga variasi (dari nama lama maupun nama dasarnya); null bila bukan. */
    public static function familyBaseFor(string $name): ?string
    {
        $resolved = self::resolveFamilyKey(ExerciseMedia::keyFor($name));
        return $resolved[0] ?? null;
    }

    /** Kunci kanonis gerakan untuk cek duplikat: nama dasar keluarganya bila ada, else nama ternormalisasi biasa. */
    public function exerciseKey(string $name): string
    {
        return ExerciseMedia::keyFor(self::familyBaseFor($name) ?? $name);
    }

    /**
     * Gabungkan entri-entri pustaka yang satu keluarga menjadi SATU entri nama dasar
     * berisi daftar variasi alat yang tersedia (dipakai buildLibrary per area).
     * Entri pertama keluarga menjadi bawaan (equipment/sets/target/tip), sisanya
     * menjadi pilihan variasi; variasi pelengkap ditambahkan bila alatnya ada.
     */
    private function applyVariations(array $lib, callable $find): array
    {
        $lookup = [];
        foreach (self::variationFamilies() as $base => $vars) {
            foreach ($vars as $key => $label) {
                $lookup[$key] = [$base, $label];
            }
        }
        $synth = self::syntheticVariations();
        foreach ($lib as $area => $list) {
            $out = [];
            $baseIdx = [];
            foreach ($list as $e) {
                $key = ExerciseMedia::keyFor($e['name']);
                if (! isset($lookup[$key])) {
                    $out[] = $e;
                    continue;
                }
                [$base, $label] = $lookup[$key];
                if (! isset($baseIdx[$base])) {
                    $baseIdx[$base] = count($out);
                    $out[] = [
                        'name' => $base, 'equipment' => $e['equipment'], 'sets_reps' => $e['sets_reps'],
                        'target_kg' => $e['target_kg'], 'tip' => $e['tip'],
                        'variation' => $label, 'variations' => [],
                    ];
                }
                $bi = $baseIdx[$base];
                if (! collect($out[$bi]['variations'])->contains('label', $label)) {
                    $out[$bi]['variations'][] = ['label' => $label, 'equipment' => $e['equipment'], 'target_kg' => $e['target_kg']];
                }
            }
            foreach ($baseIdx as $base => $bi) {
                foreach ($synth[$base] ?? [] as $label => $kws) {
                    if (collect($out[$bi]['variations'])->contains('label', $label)) {
                        continue;
                    }
                    $eq = $find($kws);
                    if ($eq) {
                        $out[$bi]['variations'][] = ['label' => $label, 'equipment' => $eq, 'target_kg' => $out[$bi]['target_kg']];
                    }
                }
            }
            $lib[$area] = $out;
        }
        return $lib;
    }

    /**
     * Seragamkan satu gerakan dari luar (program lama, hasil AI) ke nama dasar +
     * variasi terpilih + daftar variasi yang tersedia. Gerakan non-keluarga tidak
     * diubah. Variasi terpilih: dari field variation bila sah, dari nama lamanya,
     * atau ditebak dari alat yang sedang dipakai.
     */
    public function normalizeExercise(array $e, array $equipments): array
    {
        $name = (string) ($e['name'] ?? '');
        if ($name === '') {
            return $e;
        }
        $resolved = self::resolveFamilyKey(ExerciseMedia::keyFor($name));
        if ($resolved === null) {
            return $e;
        }
        [$base, $labelFromName] = $resolved;

        $variations = [];
        foreach ($this->buildLibrary($equipments, false) as $list) {
            foreach ($list as $it) {
                if (($it['name'] ?? '') === $base && count($it['variations'] ?? []) > count($variations)) {
                    $variations = $it['variations'];
                }
            }
        }
        $labels = array_column($variations, 'label');

        $label = (string) ($e['variation'] ?? '');
        if (! in_array($label, $labels, true)) {
            if (in_array($labelFromName, $labels, true)) {
                $label = $labelFromName;
            } else {
                $eqStr = strtolower((string) ($e['equipment'] ?? ''));
                $label = $labels[0] ?? $labelFromName;
                foreach (['cable' => 'Cable', 'smith' => 'Smith Machine', 'kettlebell' => 'Kettlebell', 'dumbbell' => 'Dumbbell', 'hack' => 'Hack', 'ez bar' => 'Barbell', 'barbell' => 'Barbell'] as $kw => $lab) {
                    if (str_contains($eqStr, $kw) && in_array($lab, $labels, true)) {
                        $label = $lab;
                        break;
                    }
                }
                if ($label === ($labels[0] ?? null) && in_array('Mesin', $labels, true)
                    && (str_contains($eqStr, 'press') || str_contains($eqStr, 'pec deck') || str_contains($eqStr, 'seated row'))) {
                    $label = 'Mesin';
                }
            }
        }

        $e['name'] = $base;
        $e['variation'] = $label;
        $e['variations'] = $variations;
        foreach ($variations as $v) {
            if ($v['label'] === $label) {
                $e['equipment'] = $v['equipment'];
                break;
            }
        }
        return $e;
    }

    /**
     * Otot spesifik yang dilatih tiap gerakan pustaka (kunci = ExerciseMedia::keyFor).
     * Ditampilkan sebagai info "Melatih: ..." di modal pilih gerakan saat sesi,
     * agar pelatih & klien tahu gerakan ini melatih otot apa.
     */
    /**
     * Detail otot yang dilatih tiap gerakan, sampai ke sub-bagiannya (dada tengah
     * vs dada luar, paha dalam vs paha luar, bahu depan/samping/belakang, dst)
     * sesuai permintaan Coach Neil. Kunci = ExerciseMedia::keyFor(nama gerakan).
     */
    private function muscleDetails(): array
    {
        return [
            // Dada: press = dada tengah/depan, incline = dada atas, decline = dada bawah,
            // fly/pec deck = dada luar (regangan), wide push up = dada luar.
            'chest press' => 'Dada tengah/depan (pektoral), bahu depan, trisep',
            'chest press machine' => 'Dada tengah/depan (pektoral), bahu depan, trisep',
            'bench press' => 'Dada tengah/depan (pektoral), bahu depan, trisep',
            'dumbbell bench press' => 'Dada tengah/depan (pektoral), bahu depan, trisep',
            'push up' => 'Dada tengah/depan (pektoral), bahu depan, trisep',
            'wide push up' => 'Dada luar (pektoral), bahu depan, trisep',
            'incline press' => 'Dada atas, bahu depan, trisep',
            'incline dumbbell press' => 'Dada atas, bahu depan, trisep',
            'decline press' => 'Dada bawah, bahu depan, trisep',
            'fly' => 'Dada luar (pektoral), bahu depan',
            'cable fly' => 'Dada luar (pektoral), bahu depan',
            'pec deck' => 'Dada luar (pektoral), bahu depan',
            'pec deck fly' => 'Dada luar (pektoral), bahu depan',
            // Bahu: press = depan+tengah, lateral = samping, front = depan, reverse/face pull = belakang.
            'shoulder press' => 'Bahu depan & tengah (deltoid), trisep',
            'dumbbell shoulder press' => 'Bahu depan & tengah (deltoid), trisep',
            'shoulder press machine' => 'Bahu depan & tengah (deltoid), trisep',
            'lateral raise' => 'Bahu samping/tengah (deltoid medial)',
            'front raise' => 'Bahu depan (deltoid anterior)',
            'reverse pec deck fly' => 'Bahu belakang (deltoid posterior), punggung atas',
            'face pull' => 'Bahu belakang, punggung atas (trap), rotator cuff',
            // Punggung: pulldown = lebar/samping (lat), row = tengah (rhomboid/trap tengah).
            'lat pulldown' => 'Punggung lebar/samping (latissimus dorsi), bisep',
            'close grip lat pulldown' => 'Punggung lebar/samping (latissimus dorsi), bisep, punggung tengah',
            'neutral grip lat pulldown' => 'Punggung lebar/samping (latissimus dorsi), bisep',
            'reverse grip lat pulldown' => 'Punggung lebar/samping (latissimus dorsi), bisep (lebih dominan)',
            'straight arm pulldown' => 'Punggung lebar/samping (latissimus dorsi)',
            'row' => 'Punggung tengah (rhomboid & trap tengah), punggung lebar (lat), bisep',
            'dumbbell row' => 'Punggung tengah (rhomboid & trap tengah), punggung lebar (lat), bisep',
            'seated row' => 'Punggung tengah (rhomboid & trap tengah), bisep',
            'seated cable row' => 'Punggung tengah (rhomboid & trap tengah), bisep',
            'dead hang' => 'Genggaman & lengan bawah (forearm), bahu, punggung lebar (lat)',
            // Lengan.
            'bicep curl' => 'Bisep (lengan atas bagian depan)',
            'hammer curl' => 'Bisep & lengan bawah (brachialis, brachioradialis)',
            'triceps extension' => 'Trisep (lengan atas bagian belakang)',
            'triceps pushdown' => 'Trisep (lengan atas bagian belakang)',
            // Kaki & paha: depan (quadriceps), belakang (hamstring), dalam (adductor), luar (abductor).
            'squat' => 'Paha depan (quadriceps), bokong (gluteus)',
            'barbell squat' => 'Paha depan (quadriceps), bokong (gluteus)',
            'smith machine squat' => 'Paha depan (quadriceps), bokong (gluteus)',
            'goblet squat' => 'Paha depan (quadriceps), bokong (gluteus)',
            'kettlebell goblet squat' => 'Paha depan (quadriceps), bokong (gluteus)',
            'hack squat' => 'Paha depan (quadriceps), bokong (gluteus)',
            'leg press' => 'Paha depan (quadriceps), bokong, paha belakang',
            'leg extension' => 'Paha depan (quadriceps)',
            'wall sit' => 'Paha depan (quadriceps)',
            'leg curl' => 'Paha belakang (hamstring)',
            'seated leg curl' => 'Paha belakang (hamstring)',
            'hamstring curl' => 'Paha belakang (hamstring)',
            'lunges' => 'Paha depan (quadriceps), bokong, betis',
            'walking lunges' => 'Paha depan (quadriceps), bokong, betis',
            'bulgarian split squat' => 'Paha depan (quadriceps), bokong (gluteus), paha belakang',
            'step up' => 'Paha depan (quadriceps), bokong (gluteus), betis',
            'abductor machine' => 'Paha luar (abductor: gluteus medius)',
            'hip abduction' => 'Paha luar (abductor: gluteus medius)',
            'cable hip abduction' => 'Paha luar (abductor: gluteus medius)',
            'adductor machine' => 'Paha dalam (adductor)',
            'hip adduction' => 'Paha dalam (adductor)',
            'cable hip adduction' => 'Paha dalam (adductor)',
            'calf raise' => 'Betis (gastrocnemius & soleus)',
            'calf raises' => 'Betis (gastrocnemius & soleus)',
            'calf raises di leg press machine' => 'Betis (gastrocnemius & soleus)',
            // Bokong & rantai belakang.
            'hip thrust' => 'Bokong (gluteus maximus), paha belakang',
            'glute bridge' => 'Bokong (gluteus maximus), paha belakang',
            'kickback' => 'Bokong atas (gluteus maximus & medius)',
            'cable kickback' => 'Bokong atas (gluteus maximus & medius)',
            'cable pull through' => 'Bokong (gluteus), paha belakang (hamstring)',
            'romanian deadlift' => 'Paha belakang (hamstring), bokong, punggung bawah',
            'deadlift' => 'Bokong, paha belakang (hamstring), punggung bawah',
            'deadlift sumo' => 'Bokong, paha dalam (adductor), paha depan',
            'sumo deadlift' => 'Bokong, paha dalam (adductor), paha depan',
            'kettlebell swing' => 'Bokong, paha belakang, punggung bawah, perut (core)',
            // Perut: crunch = atas/depan, twist/woodchopper = samping (oblik).
            'crunch' => 'Perut atas & depan (rectus abdominis)',
            'cable crunch' => 'Perut atas & depan (rectus abdominis)',
            'russian twist' => 'Perut samping (oblik), perut depan',
            'woodchopper' => 'Perut samping (oblik)',
            'cable woodchopper' => 'Perut samping (oblik)',
            'plank' => 'Perut (core: rectus abdominis & transversus)',
        ];
    }

    /**
     * Info otot yang dilatih satu gerakan: otot spesifik dari peta pustaka bila
     * dikenal; bila tidak, area ototnya (dari aturan nama/pustaka); null bila
     * benar-benar tidak dikenal agar UI cukup tidak menampilkan apa pun.
     */
    public function muscleFor(string $name, string $dayLabel = ''): ?string
    {
        $map = $this->muscleDetails();
        $key = ExerciseMedia::keyFor($name);
        if (isset($map[$key])) {
            return $map[$key];
        }
        // Nama varian keluarga (mis. "Lunges dengan Kettlebell") ikut detail nama dasarnya.
        $base = self::familyBaseFor($name);
        if ($base && isset($map[ExerciseMedia::keyFor($base)])) {
            return $map[ExerciseMedia::keyFor($base)];
        }
        // Pola "X dengan Y" / "X with Y" di luar keluarga variasi (mis. "Deadlift Sumo
        // dengan Kettlebell", "Glute Bridge dengan Barbell"): pakai detail X-nya.
        if (preg_match('/^(.+?) (?:dengan|with) .+$/', $key, $m) && isset($map[$m[1]])) {
            return $map[$m[1]];
        }
        if ($this->muscleLibCache === null) {
            $equipments = Equipment::availableNames();
            $this->muscleLibCache = $this->buildLibrary($equipments, false);
        }
        $area = $this->muscleAreaFor($name, $dayLabel, $this->muscleLibCache);
        return $area === 'Seluruh Tubuh' ? null : $area;
    }

    private ?array $muscleLibCache = null;

    /**
     * Peta keyFor(nama gerakan) -> detail otot untuk frontend (baris "Melatih: ..."
     * di kartu sesi live, modal rencana, dan Lihat Program). Mencakup semua entri
     * muscleDetails plus nama gerakan yang dikenal aplikasi (pustaka, media, program
     * aktif) yang diselesaikan lewat muscleFor agar gerakan hasil AI pun terisi.
     */
    /**
     * Keterangan setting bench untuk gerakan yang memakainya (revisi 12 Des 2026),
     * mis. Incline Dumbbell Press sandaran miring 30-45 derajat. Null bila gerakan
     * tidak memakai bench.
     */
    public static function benchAngleFor(string $name): ?string
    {
        $n = ExerciseMedia::keyFor($name);
        if (str_contains($n, 'incline')) {
            return 'Sandaran bench miring 30-45 derajat';
        }
        if (str_contains($n, 'decline')) {
            return 'Sandaran bench miring turun 15-30 derajat';
        }
        if (str_contains($n, 'shoulder press')) {
            return 'Sandaran bench tegak 75-90 derajat (variasi dumbbell)';
        }
        if (str_contains($n, 'bulgarian')) {
            return 'Kaki belakang bertumpu di bench datar';
        }
        if (str_contains($n, 'step up')) {
            return 'Bench/box setinggi lutut';
        }
        if (str_contains($n, 'hip thrust')) {
            return 'Punggung atas bersandar di bench datar';
        }
        if (str_contains($n, 'bench press') || str_contains($n, 'chest press')) {
            return 'Bench datar 0 derajat';
        }
        if (str_contains($n, 'fly') && ! str_contains($n, 'pec deck')) {
            return 'Bench datar 0 derajat (boleh miring 15-30 derajat)';
        }
        return null;
    }

    /** Peta keyFor(nama gerakan) => keterangan bench, untuk tampilan sesi & program. */
    public function benchMap(): array
    {
        $map = [];
        foreach (ExerciseMedia::knownNames() as $name) {
            $bench = self::benchAngleFor($name);
            if ($bench !== null) {
                $map[ExerciseMedia::keyFor($name)] = $bench;
            }
        }
        foreach (['Shoulder Press', 'Chest Press', 'Incline Press', 'Fly', 'Bulgarian Split Squat', 'Step Up', 'Hip Thrust'] as $name) {
            $bench = self::benchAngleFor($name);
            if ($bench !== null) {
                $map[ExerciseMedia::keyFor($name)] = $bench;
            }
        }
        return $map;
    }

    public function muscleMap(): array
    {
        $map = $this->muscleDetails();
        // Nama dari SEMUA program (bukan hanya aktif): sesi terjadwal bisa memakai
        // program yang tidak lagi aktif, dan gerakannya tetap harus terisi detailnya.
        $programNames = \App\Models\WorkoutProgram::query()->pluck('exercises_json')
            ->flatMap(fn ($list) => collect($list ?? [])->pluck('name'))->filter()->all();
        foreach (array_merge(ExerciseMedia::knownNames(), $programNames) as $name) {
            $key = ExerciseMedia::keyFor($name);
            if (! isset($map[$key])) {
                $detail = $this->muscleFor($name);
                if ($detail !== null) {
                    $map[$key] = $detail;
                }
            }
        }
        return $map;
    }

    /** Daftar area otot yang dikenal pustaka (untuk pilihan Tambah Gerakan). */
    public function areas(): array
    {
        return ['Bokong (Glutes)', 'Kaki & Paha', 'Dada (Chest)', 'Punggung (Back)', 'Lengan & Bahu', 'Perut & Pinggang', 'Seluruh Tubuh'];
    }

    /**
     * Alternatif dari satu AREA otot tertentu (fitur Tambah Gerakan): gerakan pustaka
     * untuk area itu, hanya yang beralat dan alatnya tersedia, dikurangi nama-nama
     * yang dikecualikan (mis. gerakan yang sudah ada di sesi).
     */
    public function alternativesForArea(Client $client, string $area, array $excludeNames = []): array
    {
        $equipments = Equipment::availableNames();
        $lib = $this->buildLibrary($equipments, $client->gender === 'Wanita');
        if (! isset($lib[$area])) {
            return [];
        }
        $excl = array_map(fn ($n) => $this->exerciseKey((string) $n), $excludeNames);
        $out = array_values(array_filter(
            $lib[$area],
            fn ($it) => ! in_array($this->exerciseKey($it['name']), $excl, true)
        ));
        $out = array_map(fn ($it) => $it + ['area' => $area], $out);
        // Pilihan manual berbasis waktu untuk area ini (pengecualian beralat, mis. Plank & Wall Sit),
        // ditampilkan PALING ATAS agar langsung terlihat (mis. Plank di area abs).
        $timed = [];
        foreach ($this->timedForArea($area) as $entry) {
            if (! in_array(ExerciseMedia::keyFor($entry['name']), $excl, true)) {
                $timed[] = $entry;
            }
        }
        return array_merge($timed, $out);
    }

    /**
     * Alternatif untuk mengganti gerakan berdasarkan NAMANYA saja (untuk gerakan
     * tambahan khusus sesi yang tidak tercatat di program): area dibaca dari nama
     * gerakan. Mengembalikan [area, daftar alternatif].
     */
    public function alternativesForName(Client $client, string $name, array $excludeNames = []): array
    {
        $equipments = Equipment::availableNames();
        $lib = $this->buildLibrary($equipments, $client->gender === 'Wanita');
        $area = $this->muscleAreaFor($name, '', $lib);
        $excludeNames[] = $name;
        $excludeKeys = array_map(fn ($n) => $this->exerciseKey((string) $n), $excludeNames);
        return [$area, $this->sameMuscleAlternatives($client, $name, '', $excludeKeys)];
    }

    /**
     * Buat SATU gerakan BARU memakai AI untuk satu AREA otot tertentu (fitur Tambah
     * Gerakan): wajib beralat dari daftar, beda dari nama-nama yang dikecualikan.
     * Null bila AI tidak tersedia atau hasilnya tidak lolos saringan.
     */
    public function generateForArea(Client $client, string $area, array $excludeNames = []): ?array
    {
        if (! config('services.gemini.key')) {
            return null;
        }
        $equipments = Equipment::availableNames();
        if (! $equipments) {
            return null;
        }
        $avoid = array_values(array_unique($excludeNames));
        $system = 'Kamu adalah personal trainer profesional. Buat TEPAT SATU gerakan latihan dalam Bahasa Indonesia. '
            . 'WAJIB memakai satu alat dari daftar berikut: ' . implode('; ', $equipments) . '. '
            . 'Balas HANYA JSON object: {"name":"...","equipment":"(nama persis dari daftar alat)","sets_reps":"3 x 12","target_kg":0,"tip":"tips singkat"}. '
            . 'Gerakan bodyweight/tanpa alat DILARANG. Pemanasan BUKAN gerakan. target_kg berupa angka perkiraan beban alat, konservatif sesuai profil klien.';
        $user = sprintf(
            'Klien: %s, gender %s, umur %s tahun, berat %s kg. Buat SATU gerakan latihan yang melatih area otot: %s. Jangan pakai gerakan ini: %s.',
            $client->name, $client->gender, $client->age ?? '-', $client->weight_kg ?? '-',
            $area, $avoid ? implode(', ', $avoid) : '-'
        );

        try {
            $model = config('services.gemini.model');
            $res = Http::timeout(40)->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
                    'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.9],
                ]);
            if (! $res->successful()) {
                throw new \RuntimeException('HTTP ' . $res->status());
            }
            $e = json_decode((string) $res->json('candidates.0.content.parts.0.text'), true);
            if (! is_array($e)) {
                return null;
            }
            $valid = $this->validateReplacement($e);
            if (! $valid) {
                return null;
            }
            $newKey = $this->exerciseKey($valid['name']);
            foreach ($avoid as $a) {
                if ($this->exerciseKey($a) === $newKey) {
                    return null;
                }
            }
            return $valid;
        } catch (Throwable $e) {
            Log::warning('Gemini gagal membuat gerakan untuk area: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Validasi gerakan pengganti dari luar (pilihan pustaka tidak lewat sini; ini untuk
     * hasil generate AI yang dipilih pelatih): wajib beralat, alatnya ada di daftar,
     * bukan pemanasan/bodyweight. Mengembalikan gerakan dengan nama alat resmi.
     */
    public function validateReplacement(array $e): ?array
    {
        if (empty($e['name']) || $this->isWarmup((string) $e['name'])) {
            return null;
        }
        // Pengecualian berbasis waktu: Plank boleh disimpan walau tanpa alat.
        $timed = $this->asTimedExercise($e);
        if ($timed) {
            return $timed;
        }
        $equipments = Equipment::availableNames();
        $eq = $this->matchedEquipment($e, $equipments);
        if ($eq === null) {
            return null;
        }
        $norm = $this->normalizeExercise([
            'name' => (string) $e['name'],
            'equipment' => $eq,
            'sets_reps' => (string) ($e['sets_reps'] ?? '3 x 12'),
            'target_kg' => (float) ($e['target_kg'] ?? 0),
            'tip' => (string) ($e['tip'] ?? ''),
            'variation' => (string) ($e['variation'] ?? ''),
        ], $equipments);
        return [
            'name' => $norm['name'],
            'equipment' => $norm['equipment'],
            'sets_reps' => $norm['sets_reps'],
            'target_kg' => $norm['target_kg'],
            'tip' => $norm['tip'],
        ] + (isset($norm['variation']) ? ['variation' => $norm['variation'], 'variations' => $norm['variations'] ?? []] : []);
    }
}
