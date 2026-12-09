<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class GeminiFenomenaService
{
    public function hashFenomena(?string $text): string
    {
        return hash('sha256', trim((string) $text));
    }

    /**
     * Evaluasi rule-based tanpa memanggil AI (0 token) untuk kasus kosong / 0%.
     */
    public function evaluateDeterministic(array $item): ?array
    {
        $growth = isset($item['growth_value']) && $item['growth_value'] !== null
            ? (float) $item['growth_value']
            : 0.0;

        $isZero = abs($growth) < 0.00005;
        $text = trim((string) ($item['fenomena'] ?? ''));
        $isEmpty = $text === '' || $text === '-';

        if ($isZero && $isEmpty) {
            return [
                'analysis_mode' => 'rule',
                'status' => 'Tidak Ada Fenomena',
                'direction' => null,
                'result_label' => 'Tidak Ada Fenomena',
                'context_match' => null,
                'recommendation' => '-',
                'model_used' => 'deterministic',
            ];
        }

        if (!$isZero && $isEmpty) {
            $direction = $growth > 0 ? 'Naik' : 'Turun';
            $dirWord = $growth > 0 ? 'kenaikan' : 'penurunan';
            $fmtGrowth = $this->formatGrowth($growth);

            return [
                'analysis_mode' => 'rule',
                'status' => 'Fenomena Kosong',
                'direction' => $direction,
                'result_label' => "Fenomena Kosong - {$direction}",
                'context_match' => null,
                'recommendation' => "Tercatat pertumbuhan sebesar {$fmtGrowth}, namun catatan fenomena belum diisi. Mohon lengkapi penjelasan penyebab {$dirWord} pada komponen ini.",
                'model_used' => 'deterministic',
            ];
        }

        if ($isZero && !$isEmpty) {
            return [
                'analysis_mode' => 'rule',
                'status' => 'Perlu Cek',
                'direction' => 'Stagnan',
                'result_label' => 'Perlu Cek - Stagnan',
                'context_match' => null,
                'recommendation' => 'Nilai pertumbuhan tercatat 0% (atau data PDRB belum terisi), namun terdapat catatan fenomena. Periksa kembali apakah komponen ini memang stagnan atau angka PDRB putaran ini belum lengkap.',
                'model_used' => 'deterministic',
            ];
        }

        return null;
    }

    /**
     * Analisis penuh batch item (klasifikasi + kesesuaian konteks + rekomendasi hanya bila diperlukan).
     *
     * @param array<int, array<string, mixed>> $items
     */
    public function analyzeBatch(array $items, array $contextMeta): array
    {
        if (empty($items)) {
            return [];
        }

        $apiKey = trim((string) config('services.gemini.api_key'));
        if ($apiKey === '') {
            throw new RuntimeException('GEMINI_API_KEY belum dikonfigurasi pada server (.env).');
        }

        $model = trim((string) config('services.gemini.model', 'gemini-3.5-flash-lite'));
        $timeout = (int) config('services.gemini.timeout', 90);
        $endpoint = $this->resolveEndpoint($model);

        $payloadItems = array_values(array_map(function (array $item): array {
            $growth = (float) $item['growth_value'];
            return [
                'id' => $item['client_id'],
                'komponen' => $item['component_name'] ?? $item['row_key'],
                'metrik' => $this->formatMetricLabel($item['metric']),
                'nilai_growth_persen' => round($growth, 4),
                'arah_aktual' => $growth >= 0 ? 'Naik' : 'Turun',
                'fenomena' => trim((string) $item['fenomena']),
            ];
        }, $items));

        $body = [
            'systemInstruction' => [
                'parts' => [
                    ['text' => $this->buildSystemPrompt($contextMeta)],
                ],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        [
                            'text' => "Analisis daftar fenomena PDRB berikut dan kembalikan JSON array sesuai schema:\n"
                                . json_encode($payloadItems, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
                'responseSchema' => $this->buildResponseSchema(),
            ],
        ];

        $response = Http::timeout($timeout)
            ->retry(2, 2500, function (Throwable $exception): bool {
                if ($exception instanceof ConnectionException) {
                    return true;
                }
                if ($exception instanceof RequestException) {
                    return in_array($exception->response->status(), [429, 500, 502, 503, 504], true);
                }
                return false;
            }, throw: false)
            ->withHeaders([
                'x-goog-api-key' => $apiKey,
                'Content-Type' => 'application/json',
            ])
            ->post($endpoint, $body);

        if (!$response->successful()) {
            $errMsg = $response->json('error.message') ?: $response->body();
            throw new RuntimeException("Gagal menghubungi Gemini API ({$response->status()}): {$errMsg}");
        }

        $rawText = $response->json('candidates.0.content.parts.0.text');
        if (!is_string($rawText) || trim($rawText) === '') {
            throw new RuntimeException('Gemini API mengembalikan respons kosong.');
        }

        $decoded = json_decode($rawText, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Gagal mengurai output JSON dari Gemini API.');
        }

        $byId = [];
        foreach ($decoded as $row) {
            if (is_array($row) && isset($row['id'])) {
                $byId[(string) $row['id']] = $row;
            }
        }

        $results = [];
        foreach ($items as $item) {
            $cid = (string) $item['client_id'];
            $growth = (float) $item['growth_value'];
            $direction = $growth >= 0 ? 'Naik' : 'Turun';
            $aiRow = $byId[$cid] ?? null;

            $status = $this->normalizeStatus($aiRow['status'] ?? null);
            $contextMatch = isset($aiRow['context_match']) ? (bool) $aiRow['context_match'] : true;

            $recommendation = $this->resolveRecommendation(
                $status,
                $contextMatch,
                $growth,
                $aiRow['recommendation'] ?? null
            );

            $results[$cid] = [
                'analysis_mode' => 'ai',
                'status' => $status,
                'direction' => $direction,
                'result_label' => "{$status} - {$direction}",
                'context_match' => $contextMatch,
                'recommendation' => $recommendation,
                'model_used' => $model,
            ];
        }

        return $results;
    }

    private function resolveEndpoint(string $model): string
    {
        $customBase = trim((string) config('services.gemini.base_url'));
        if ($customBase !== '') {
            return rtrim($customBase, '/') . "/{$model}:generateContent";
        }

        return "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
    }

    private function buildSystemPrompt(array $contextMeta): string
    {
        $type = $contextMeta['type'] ?? 'PDRB';
        $year = $contextMeta['year'] ?? '';
        $quarter = $contextMeta['quarter'] ?? '';
        $qLabel = (int) $quarter === 5 ? 'Tahunan' : "Triwulan {$quarter}";

        return <<<PROMPT
Anda adalah analis ahli ekonomi regional BPS (Badan Pusat Statistik) untuk pemeriksaan keselarasan catatan fenomena PDRB ({$type}, {$year} - {$qLabel}).

Tugas Anda untuk setiap item:
1. Klasifikasikan `status` narasi fenomena terhadap `nilai_growth_persen` (`arah_aktual`):
   - "Selaras": Narasi fenomena dengan jelas mendukung arah pertumbuhan aktual (misal arah_aktual = Naik dan fenomena menjelaskan kenaikan/pertumbuhan/perbaikan aktivitas; atau arah_aktual = Turun dan fenomena menjelaskan penurunan/kontraksi/perlambatan) DAN menyebutkan minimal satu faktor penyebab, pendorong, komoditas, atau kegiatan ekonomi yang konkret.
   - "Kurang Informatif": Narasi searah dengan arah pertumbuhan aktual, namun terlalu dangkal/generik karena hanya mengulang arah kenaikan/penurunan tanpa menjelaskan faktor penyebab atau kegiatan ekonomi (contoh: "Lapangan Usaha ini naik pada triwulan ini", "Mengalami penurunan dibanding triwulan lalu").
   - "Tidak Selaras": Narasi fenomena bertolak belakang dengan arah pertumbuhan aktual (misal nilai growth positif/Naik tetapi narasi menyimpulkan penurunan/kontraksi, atau sebaliknya).
   - "Ambigu": Narasi menyebut faktor naik dan turun sekaligus tanpa menegaskan arah bersihnya (contoh: "produksi menurun tinggi namun harga jual sangat tinggi" pada growth volume), terlalu normatif/umum tanpa arah ("berjalan normal/stabil"), atau hanya menyebut kejadian tanpa arah dampak ekonomi yang jelas.

2. Aturan metrik & pengecekan `context_match` (boolean):
   - Q-to-Q, Y-on-Y, dan C-to-C adalah pertumbuhan volume riil (ADHK). Q-to-Q membandingkan dengan triwulan sebelumnya; Y-on-Y membandingkan dengan triwulan yang sama tahun lalu; C-to-C membandingkan kumulatif hingga triwulan berjalan dengan periode sama tahun lalu.
   - Implisit adalah perubahan indeks harga implisit (inflasi/deflasi produsen/komponen).
   - `context_match` = true jika periode pembanding yang disebut dalam teks sesuai dengan `metrik` (atau teks tidak menyebut periode pembanding yang salah); false jika bertentangan (misal metrik Q-to-Q tetapi teks menulis "dibandingkan triwulan yang sama tahun lalu").

3. Aturan `recommendation` (string singkat 1-2 kalimat bahasa Indonesia, HEMAT TOKEN):
   - PENTING: Jika `status` adalah "Selaras" DAN `context_match` = true, WAJIB isi `recommendation` dengan string kosong "" (JANGAN tulis pujian, konfirmasi, atau ringkasan apa pun).
   - Jika `status` adalah "Selaras" tetapi `context_match` = false: sarankan memperbaiki kalimat periode pembanding agar cocok dengan metriknya.
   - Jika `status` adalah "Kurang Informatif": sarankan petugas melengkapi faktor penyebab atau pendorong konkret (misalnya komoditas, permintaan, musim panen, proyek, atau kegiatan usaha utama).
   - Jika `status` adalah "Tidak Selaras": jelaskan pertentangan arah angka vs narasi secara spesifik dan sarankan mengecek angka PDRB putaran ini atau merevisi narasi sesuai arah dan metriknya.
   - Jika `status` adalah "Ambigu": arahkan agar kalimat diawali dengan menegaskan arah bersih komponen (naik/turun sebesar angka growth) terlebih dahulu, lalu jelaskan pendorong utamanya secara jelas.
PROMPT;
    }

    private function buildResponseSchema(): array
    {
        return [
            'type' => 'ARRAY',
            'items' => [
                'type' => 'OBJECT',
                'properties' => [
                    'id' => ['type' => 'STRING'],
                    'status' => [
                        'type' => 'STRING',
                        'enum' => ['Selaras', 'Kurang Informatif', 'Tidak Selaras', 'Ambigu'],
                    ],
                    'context_match' => ['type' => 'BOOLEAN'],
                    'recommendation' => ['type' => 'STRING'],
                ],
                'required' => ['id', 'status', 'context_match', 'recommendation'],
            ],
        ];
    }

    private function normalizeStatus(?string $raw): string
    {
        $val = strtolower(trim((string) $raw));
        if (str_contains($val, 'tidak selaras')) {
            return 'Tidak Selaras';
        }
        if (str_contains($val, 'kurang informatif')) {
            return 'Kurang Informatif';
        }
        if (str_contains($val, 'ambigu')) {
            return 'Ambigu';
        }
        if (str_contains($val, 'selaras')) {
            return 'Selaras';
        }
        return 'Ambigu';
    }

    private function resolveRecommendation(
        string $status,
        bool $contextMatch,
        float $growth,
        ?string $aiRec
    ): string {
        if ($status === 'Selaras' && $contextMatch) {
            return '-';
        }

        $clean = trim((string) $aiRec);
        if ($clean !== '') {
            return $clean;
        }

        $fmt = $this->formatGrowth($growth);
        if ($status === 'Selaras') {
            return "Arah narasi sudah selaras dengan pertumbuhan ({$fmt}), namun sesuaikan kalimat periode pembanding agar cocok dengan metriknya.";
        }

        if ($status === 'Kurang Informatif') {
            return "Arah narasi sudah sesuai dengan pertumbuhan ({$fmt}), namun belum menyebut penyebabnya. Mohon lengkapi faktor pendorong atau kegiatan ekonomi utama.";
        }

        if ($status === 'Tidak Selaras') {
            return "Narasi tidak selaras dengan angka pertumbuhan ({$fmt}). Periksa kembali angka PDRB putaran ini atau revisi narasi sesuai arah sebenarnya.";
        }

        return "Narasi masih ambigu terhadap pertumbuhan ({$fmt}). Tegaskan di awal kalimat bahwa komponen ini naik/turun, lalu paparkan pendorong utamanya.";
    }

    private function formatMetricLabel(string $metric): string
    {
        return match ($metric) {
            'qtoq' => 'Q-to-Q (dibandingkan triwulan sebelumnya, ADHK/riil)',
            'yony' => 'Y-on-Y (dibandingkan triwulan yang sama tahun lalu, ADHK/riil)',
            'ctoc' => 'C-to-C (kumulatif tahun berjalan dibanding tahun lalu, ADHK/riil)',
            'implisit' => 'Indeks Implisit (perubahan harga/deflator dibanding periode sebelumnya)',
            default => strtoupper($metric),
        };
    }

    private function formatGrowth(float $growth): string
    {
        $prefix = $growth > 0 ? '+' : '';
        return $prefix . number_format($growth, 2, ',', '.') . '%';
    }
}
