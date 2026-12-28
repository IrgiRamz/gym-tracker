<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GowaWhatsappService
{
    public function configured(): bool
    {
        return filled(config('services.gowa.base_url'));
    }

    private function http()
    {
        $req = Http::timeout(8)->acceptJson();
        $user = config('services.gowa.username');
        if (filled($user)) {
            $req = $req->withBasicAuth($user, (string) config('services.gowa.password'));
        }
        // GoWA multi-device: pilih device lewat header X-Device-Id (opsional)
        if (filled(config('services.gowa.device_id'))) {
            $req = $req->withHeaders(['X-Device-Id' => config('services.gowa.device_id')]);
        }
        return $req;
    }

    private function url(string $path): string
    {
        return rtrim(config('services.gowa.base_url'), '/') . $path;
    }

    /**
     * Status dari cache saja, TANPA request HTTP (aman dipanggil di setiap render halaman).
     * true/false = hasil cek terakhir; null = belum pernah dicek (browser akan mengecek via AJAX).
     */
    public function cachedStatus(): ?bool
    {
        if (! $this->configured()) {
            return false;
        }
        $v = Cache::get('gowa_status');
        return is_bool($v) ? $v : null;
    }

    /** Cek koneksi GoWA (di-cache 2 menit; dipanggil dari endpoint AJAX, bukan saat render halaman). */
    public function checkStatus(bool $fresh = false): bool
    {
        if (! $this->configured()) {
            return false;
        }
        if ($fresh) {
            Cache::forget('gowa_status');
        }
        return Cache::remember('gowa_status', 120, function () {
            try {
                // API GoWA berubah (ketahuan 16 Des 2026): endpoint lama /app/devices
                // sudah 404, status per device kini di /devices/{id}/status.
                $deviceId = config('services.gowa.device_id');
                $res = $this->http()->timeout(4)->get($this->url('/devices/' . $deviceId . '/status'));
                if ($res->successful()) {
                    return (bool) $res->json('results.is_logged_in');
                }
                // Cadangan format lama: daftar device, aktif bila device kita ada dan jid terisi.
                $res = $this->http()->timeout(4)->get($this->url('/devices'));
                if (! $res->successful()) {
                    return false;
                }
                $results = $res->json('results.data') ?? $res->json('results');
                if (! is_array($results)) {
                    return false;
                }
                foreach ($results as $d) {
                    if (($d['id'] ?? $d['device'] ?? null) === $deviceId) {
                        return ($d['state'] ?? null) === 'logged_in' || filled($d['jid'] ?? null);
                    }
                }
                return false;
            } catch (Throwable $e) {
                return false;
            }
        });
    }

    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62' . $digits;
        }
        return $digits;
    }

    /** Kirim pesan teks. Tidak pernah melempar exception. */
    public function sendMessage(string $phone, string $message): bool
    {
        if (! $this->configured()) {
            return false;
        }
        try {
            $res = $this->http()->asJson()->post($this->url('/send/message'), [
                'phone' => $this->normalizePhone($phone) . '@s.whatsapp.net',
                'message' => $message,
            ]);
            if (! $res->successful()) {
                Log::warning('GoWA gagal kirim', ['status' => $res->status(), 'body' => $res->body()]);
            }
            return $res->successful();
        } catch (Throwable $e) {
            Log::warning('GoWA error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Kirim dokumen (mis. PDF laporan bulanan) lewat /send/file multipart.
     * Mengembalikan [berhasil, pesan]. Tidak pernah melempar exception.
     */
    public function sendDocument(string $phone, string $contents, string $fileName, string $caption = ''): array
    {
        if (! $this->configured()) {
            return [false, 'GoWA belum terkonfigurasi'];
        }
        try {
            $res = $this->http()->timeout(30)
                ->attach('file', $contents, $fileName)
                ->post($this->url('/send/file'), [
                    'phone' => $this->normalizePhone($phone) . '@s.whatsapp.net',
                    'caption' => $caption,
                ]);
            if (! $res->successful()) {
                Log::warning('GoWA gagal kirim dokumen', ['status' => $res->status(), 'body' => $res->body()]);
                return [false, 'GoWA menolak (' . $res->status() . '): ' . mb_substr((string) $res->json('message'), 0, 120)];
            }
            return [true, 'terkirim'];
        } catch (Throwable $e) {
            Log::warning('GoWA error kirim dokumen: ' . $e->getMessage());
            return [false, $e->getMessage()];
        }
    }

    /** Susun pesan laporan sesi latihan. */
    public function buildSessionReport(Schedule $schedule): string
    {
        $client = $schedule->client;
        $first = explode(' ', trim($client->name))[0];
        $program = $schedule->program?->day_label ?? 'Latihan Bersama PT';

        $lines = [];
        $lines[] = "Halo kak {$first}! 💖";
        $lines[] = "Terima kasih banyak ya sudah latihan hari ini, kakak keren banget! 🌸";
        $lines[] = '';
        $lines[] = '*Ringkasan Sesi*';
        $lines[] = "• Program: {$program}";
        $lines[] = "• Durasi: {$schedule->duration_minutes} menit";
        $lines[] = "• Sisa paket sesi: {$client->remaining_sessions}x";
        $lines[] = '';
        // Rincian gerakan (termasuk per set) SENGAJA tidak dicantumkan di WA agar pesan tetap ringkas;
        // detailnya hidup di kartu progres (tautan di bawah) dan di History aplikasi.
        if (filled($schedule->coach_note)) {
            $lines[] = '';
            $lines[] = '*Catatan dari Coach Neil* 📝';
            $lines[] = $schedule->coach_note;
        }
        $max = $client->daily_protein_max ?: $client->daily_protein_target;
        if ($max) {
        $lines[] = '';
        $lines[] = '*Pengingat Nutrisi* 🥗';
        if ($client->daily_protein_min && $client->daily_protein_max) {
            $lines[] = "Target protein harian kakak: *{$client->daily_protein_min}g – {$client->daily_protein_max}g per hari*";
            $lines[] = "(batas minimal aman {$client->daily_protein_min}g, target optimal {$client->daily_protein_max}g).";
        } else {
            $lines[] = "Target protein harian kakak: *{$max} g*.";
        }
        $lines[] = 'Setelah latihan, yuk makan dalam 1-2 jam: ' . Client::proteinFoodHint((int) round($max * 0.3)) . '.';
        }
        $saran = $this->weeklyAdvice($client);
        if ($saran !== null) {
            $lines[] = '';
            $lines[] = '*Saran Minggu Ini* 📌';
            foreach (explode("\n", $saran) as $saranLine) {
                $lines[] = $saranLine;
            }
        }
        $lines[] = '';
        $lines[] = '*Tips Pemulihan* 😴';
        $lines[] = 'Minum air putih yang cukup, tidur 7-8 jam, dan lakukan peregangan ringan ya kak. Otot tumbuh saat istirahat!';
        $lines[] = '';
        $lines[] = 'Kamu sudah melangkah lebih dekat ke tujuanmu. Aku bangga sama kamu! Sampai ketemu di sesi berikutnya ✨💖';
        if (filled($schedule->share_token)) {
            $lines[] = '';
            $lines[] = '📸 *Kartu Progres Mu:*';
            $lines[] = 'Lihat & simpan kartu latihanmu hari ini di sini ya:';
            $lines[] = url('/progress/' . $schedule->share_token);
        }
        $lines[] = '';
        $lines[] = '👤 *Profil Progres Mu:*';
        $lines[] = 'Lihat seluruh progres latihanmu kapan saja di sini:';
        $lines[] = $client->profileUrl();
        $lines[] = '';
        $lines[] = '_- GYM Tracker by Coach Neil_';

        return implode("\n", $lines);
    }

    /**
     * Saran latihan + jam makan mingguan untuk laporan WA, dipilih dari goal klien
     * dan pengukuran body fat terakhir. Null bila klien belum pernah diukur body fat-nya
     * (blok saran tidak ditampilkan). Ambang body fat tinggi: Wanita >= 32%, Pria >= 25%.
     */
    private function weeklyAdvice(Client $client): ?string
    {
        $last = $client->measurements()->reorder('measured_at', 'desc')->reorder('id', 'desc')->first();
        if (! $last || $last->fat_percent === null) {
            return null;
        }
        $goal = (string) $client->goal;
        $fatTinggi = (float) $last->fat_percent >= ($client->gender === 'Pria' ? 25 : 32);

        // Analisis 9 skenario komposisi + health assessment (materi Ade Rai).
        $extra = '';
        $analysis = $client->compositionAnalysis();
        if ($analysis) {
            $extra .= "\nAnalisis komposisi tubuhmu: {$analysis['title']} ({$analysis['status']}). {$analysis['advice']}";
        }
        if (str_contains(strtolower((string) $client->health_condition), 'asma')) {
            $extra .= "\nKarena ada riwayat asma, saat kardio bernapaslah lewat hidung ya, bukan mulut, supaya saluran napas tetap hangat dan lembap.";
        }
        $alerts = $client->healthAlerts();
        if (! empty($alerts['rhr_warning'])) {
            $extra .= "\n" . $alerts['rhr_warning'];
        }

        if (str_contains($goal, 'Lari') || str_contains($goal, 'Marathon')) {
            return "Lari 3x seminggu ya: 1x easy run santai, 1x tempo atau interval, 1x long run di akhir pekan. Ditambah latihan beban 2x seminggu buat penopang kaki dan mencegah cedera.\n"
                . 'Jam makan: sarapan sebelum lari pagi jangan dilewatkan (boleh ringan dulu, makan besarnya setelah lari), dan makan malam cukup karbohidrat buat isi ulang tenaga.' . $extra;
        }
        if (str_contains($goal, 'Naik Massa')) {
            return "Latihan beban 3-4x seminggu, fokus nambah beban pelan-pelan tiap minggu. Kardio dibatasi cukup 1x ringan saja ya, biar kalori yang masuk nggak kebuang dan berat badan bisa naik.\n"
                . 'Makan surplus: 3x makan besar plus 2x snack di antara jam makan, protein di tiap waktu makan. Jangan skip sarapan, itu yang paling sering bikin bulking gagal.' . $extra;
        }
        if (str_contains($goal, 'Turun Berat') || $fatTinggi) {
            return "Latihan beban 3-4x seminggu ya, ditambah kardio ringan 2-3x seminggu (jalan cepat atau incline treadmill 20-30 menit). Kardio ini bantu bakar kalori tanpa bikin otot ikut turun, jadi jangan dilewatkan.\n"
                . 'Jam makan dijaga teratur: sarapan, makan siang, snack sore, makan malam. Usahakan makan terakhir 2-3 jam sebelum tidur, dan ada protein di tiap waktu makan biar kenyang lebih lama.' . $extra;
        }

        return "Latihan beban 3-4x seminggu sudah pas buat goal kamu. Di hari istirahat, jalan santai 20-30 menit boleh banget buat pemulihan.\n"
            . 'Jam makan teratur ya: sarapan, makan siang, snack sore, makan malam, dengan protein di tiap waktu makan. Makan ringan 1-2 jam sebelum latihan biar tenaganya cukup.' . $extra;
    }
}
