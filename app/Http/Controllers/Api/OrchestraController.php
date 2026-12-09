<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Fenomena;
use App\Models\FenomenaAiAnalysis;
use App\Models\FenomenaSet;
use App\Models\OrchestraUsageLog;
use App\Models\Region;
use App\Models\Subsector;
use App\Services\GeminiFenomenaService;
use App\Services\OrchestraGrowthService;
use App\Services\OrchestraQuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OrchestraController extends Controller
{
    public function __construct(
        private readonly OrchestraGrowthService $growthService,
        private readonly OrchestraQuotaService $quotaService,
        private readonly GeminiFenomenaService $geminiService
    ) {
    }

    public function regions(): JsonResponse
    {
        return response()->json(Region::getMyRegion());
    }

    public function data(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:Lapangan Usaha,Pengeluaran'],
            'kbli' => ['required', 'string'],
            'year' => ['required', 'integer'],
            'quarter' => ['required', 'integer', 'between:1,5'],
            'period_id' => ['required', 'integer', 'exists:periods,id'],
            'period_before_id' => ['sometimes', 'nullable', 'integer', 'exists:periods,id'],
            'region_id' => ['required', 'integer', 'exists:regions,id'],
        ]);

        $user = $request->user();
        $regionId = (int) $validated['region_id'];

        if (!$this->userCanAccessRegion($regionId)) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses untuk melihat data wilayah tersebut.',
            ], 403);
        }

        $growthResult = $this->growthService->computeGrowth(
            $validated['kbli'],
            $validated['type'],
            (int) $validated['year'],
            (int) $validated['quarter'],
            (int) $validated['period_id'],
            $regionId,
            isset($validated['period_before_id']) ? (int) $validated['period_before_id'] : null
        );

        $fenomenaSet = FenomenaSet::where('kbli', $validated['kbli'])
            ->where('type', $validated['type'])
            ->where('region_id', $regionId)
            ->where('year', (int) $validated['year'])
            ->where('quarter', (int) $validated['quarter'])
            ->first();

        $fenomenas = $fenomenaSet
            ? Fenomena::where('fenomena_sets', $fenomenaSet->id)->get()
            : collect();

        $fenomenaLookup = [];
        foreach ($fenomenas as $fen) {
            $rowKey = $this->resolveRowKey(
                (int) $fen->category_id,
                $fen->sector_id ? (int) $fen->sector_id : null,
                $fen->subsector_id ? (int) $fen->subsector_id : null
            );
            $fenomenaLookup[$rowKey] = $fen;
        }

        $savedRows = FenomenaAiAnalysis::where('period_id', (int) $validated['period_id'])
            ->where('region_id', $regionId)
            ->get();

        $analyses = [];
        foreach ($savedRows as $saved) {
            $metric = $saved->metric;
            $rowKey = $saved->row_key;
            $currentText = $fenomenaLookup[$rowKey]?->{$metric} ?? null;
            $currentHash = $this->geminiService->hashFenomena($currentText);
            $currentGrowth = isset($growthResult['growth'][$metric][$rowKey])
                ? (float) $growthResult['growth'][$metric][$rowKey]
                : 0.0;

            $savedGrowth = $saved->growth_value !== null ? (float) $saved->growth_value : 0.0;
            $isStale = $saved->fenomena_hash !== $currentHash
                || abs($savedGrowth - $currentGrowth) > 0.0001;

            $analyses["{$rowKey}_{$metric}"] = [
                'row_key' => $rowKey,
                'metric' => $metric,
                'analysis_mode' => $saved->analysis_mode,
                'status' => $saved->status,
                'direction' => $saved->direction,
                'result_label' => $saved->result_label,
                'context_match' => $saved->context_match,
                'recommendation' => $saved->recommendation,
                'model_used' => $saved->model_used,
                'is_stale' => $isStale,
                'updated_at' => $saved->updated_at?->toIso8601String(),
            ];
        }

        return response()->json([
            'fenomena_set' => $fenomenaSet,
            'fenomenas' => $fenomenas,
            'growth' => $growthResult['growth'],
            'has_current_pdrb' => $growthResult['has_current_pdrb'],
            'has_previous_pdrb' => $growthResult['has_previous_pdrb'],
            'period_before' => $growthResult['period_before'],
            'analyses' => $analyses,
            'quota' => $this->quotaService->getQuotaSummary($user, $regionId),
        ]);
    }

    public function analyze(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:Lapangan Usaha,Pengeluaran'],
            'kbli' => ['required', 'string'],
            'year' => ['required', 'integer'],
            'quarter' => ['required', 'integer', 'between:1,5'],
            'period_id' => ['required', 'integer', 'exists:periods,id'],
            'period_before_id' => ['sometimes', 'nullable', 'integer', 'exists:periods,id'],
            'region_id' => ['required', 'integer', 'exists:regions,id'],
            'mode' => ['required', 'string', 'in:full,single,basic,advanced'],
            'run_id' => ['sometimes', 'nullable', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.row_key' => ['required', 'string', 'max:50'],
            'items.*.category_id' => ['required', 'integer'],
            'items.*.sector_id' => ['sometimes', 'nullable', 'integer'],
            'items.*.subsector_id' => ['sometimes', 'nullable', 'integer'],
            'items.*.metric' => ['required', 'string', 'in:qtoq,yony,ctoc,implisit'],
            'items.*.component_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'items.*.growth_value' => ['sometimes', 'nullable', 'numeric'],
            'items.*.fenomena' => ['sometimes', 'nullable', 'string'],
        ]);

        $user = $request->user();
        $regionId = (int) $validated['region_id'];

        if (!$this->userCanAccessRegion($regionId)) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses untuk menganalisis wilayah tersebut.',
            ], 403);
        }

        $quotaMode = $validated['mode'] === 'single' ? 'single' : 'full';
        $runId = $validated['run_id'] ?? (string) Str::uuid();

        $resultsByKey = [];
        $aiQueue = [];
        $ruleCount = 0;

        foreach ($validated['items'] as $idx => $item) {
            $slotKey = "{$item['row_key']}_{$item['metric']}";
            $item['client_id'] = $slotKey;

            $deterministic = $this->geminiService->evaluateDeterministic($item);
            if ($deterministic !== null) {
                $resultsByKey[$slotKey] = array_merge($deterministic, [
                    'row_key' => $item['row_key'],
                    'category_id' => (int) $item['category_id'],
                    'sector_id' => isset($item['sector_id']) ? (int) $item['sector_id'] : null,
                    'subsector_id' => isset($item['subsector_id']) ? (int) $item['subsector_id'] : null,
                    'metric' => $item['metric'],
                    'growth_value' => isset($item['growth_value']) ? (float) $item['growth_value'] : 0.0,
                    'fenomena_hash' => $this->geminiService->hashFenomena($item['fenomena'] ?? null),
                ]);
                $ruleCount++;
            } else {
                $aiQueue[$idx] = $item;
            }
        }

        $aiCount = count($aiQueue);

        if ($aiCount > 0 && !$this->quotaService->canConsume($user, $regionId, $quotaMode, $runId)) {
            $quota = $this->quotaService->getQuotaSummary($user, $regionId);
            return response()->json([
                'message' => "Kuota harian mode {$quotaMode} untuk wilayah ini sudah habis. Silakan coba lagi setelah reset ({$quota['reset_label']}).",
                'quota' => $quota,
            ], 429);
        }

        if ($aiCount > 0) {
            $aiResults = $this->geminiService->analyzeBatch(
                array_values($aiQueue),
                [
                    'type' => $validated['type'],
                    'year' => (int) $validated['year'],
                    'quarter' => (int) $validated['quarter'],
                ]
            );

            foreach ($aiQueue as $item) {
                $slotKey = $item['client_id'];
                if (isset($aiResults[$slotKey])) {
                    $resultsByKey[$slotKey] = array_merge($aiResults[$slotKey], [
                        'row_key' => $item['row_key'],
                        'category_id' => (int) $item['category_id'],
                        'sector_id' => isset($item['sector_id']) ? (int) $item['sector_id'] : null,
                        'subsector_id' => isset($item['subsector_id']) ? (int) $item['subsector_id'] : null,
                        'metric' => $item['metric'],
                        'growth_value' => isset($item['growth_value']) ? (float) $item['growth_value'] : 0.0,
                        'fenomena_hash' => $this->geminiService->hashFenomena($item['fenomena'] ?? null),
                    ]);
                }
            }
        }

        $savedRecords = [];
        foreach ($resultsByKey as $slotKey => $res) {
            $record = FenomenaAiAnalysis::updateOrCreate(
                [
                    'period_id' => (int) $validated['period_id'],
                    'region_id' => $regionId,
                    'row_key' => $res['row_key'],
                    'metric' => $res['metric'],
                ],
                [
                    'kbli' => $validated['kbli'],
                    'type' => $validated['type'],
                    'year' => (int) $validated['year'],
                    'quarter' => (int) $validated['quarter'],
                    'period_before_id' => isset($validated['period_before_id']) ? (int) $validated['period_before_id'] : null,
                    'category_id' => $res['category_id'],
                    'sector_id' => $res['sector_id'],
                    'subsector_id' => $res['subsector_id'],
                    'growth_value' => $res['growth_value'],
                    'fenomena_hash' => $res['fenomena_hash'],
                    'analysis_mode' => $res['analysis_mode'],
                    'status' => $res['status'],
                    'direction' => $res['direction'],
                    'result_label' => $res['result_label'],
                    'context_match' => $res['context_match'],
                    'recommendation' => $res['recommendation'],
                    'model_used' => $res['model_used'],
                    'analyzed_by' => $user->id,
                ]
            );

            $savedRecords[$slotKey] = [
                'row_key' => $record->row_key,
                'metric' => $record->metric,
                'analysis_mode' => $record->analysis_mode,
                'status' => $record->status,
                'direction' => $record->direction,
                'result_label' => $record->result_label,
                'context_match' => $record->context_match,
                'recommendation' => $record->recommendation,
                'model_used' => $record->model_used,
                'is_stale' => false,
                'updated_at' => $record->updated_at?->toIso8601String(),
            ];
        }

        if ($aiCount > 0) {
            $this->quotaService->recordUsage(
                $user,
                $regionId,
                (int) $validated['period_id'],
                $validated['type'],
                $quotaMode,
                $runId,
                count($validated['items']),
                $aiCount
            );
        }

        return response()->json([
            'run_id' => $runId,
            'results' => $savedRecords,
            'ai_processed_count' => $aiCount,
            'rule_processed_count' => $ruleCount,
            'quota' => $this->quotaService->getQuotaSummary($user, $regionId),
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'period_id' => ['required', 'integer', 'exists:periods,id'],
            'region_id' => ['required', 'integer', 'exists:regions,id'],
        ]);

        $regionId = (int) $validated['region_id'];
        if (!$this->userCanAccessRegion($regionId)) {
            return response()->json([
                'message' => 'Anda tidak memiliki akses untuk mereset analisis wilayah tersebut.',
            ], 403);
        }

        $deleted = FenomenaAiAnalysis::where('period_id', (int) $validated['period_id'])
            ->where('region_id', $regionId)
            ->delete();

        return response()->json([
            'message' => 'Hasil analisis AI untuk periode dan wilayah ini berhasil direset.',
            'deleted_count' => $deleted,
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:Lapangan Usaha,Pengeluaran'],
            'kbli' => ['required', 'string'],
            'year' => ['required', 'integer'],
            'quarter' => ['required', 'integer', 'between:1,5'],
            'period_id' => ['required', 'integer', 'exists:periods,id'],
            'include_implisit' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $allowedIds = Region::getMyRegionId()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if (count($allowedIds) <= 1) {
            return response()->json([
                'message' => 'Fitur rekap semua Kabupaten/Kota hanya tersedia untuk akun tingkat Provinsi.',
            ], 403);
        }

        $quarter = (int) $validated['quarter'];
        $includeImplisit = filter_var($validated['include_implisit'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $activeMetrics = $quarter === 5 ? ['yony', 'ctoc'] : ['qtoq', 'yony', 'ctoc'];
        if ($includeImplisit) {
            $activeMetrics[] = 'implisit';
        }

        $componentCount = $this->countComponentRows($validated['type'], $validated['kbli']);
        $totalSlots = $componentCount * count($activeMetrics);

        $regions = Region::whereIn('id', $allowedIds)
            ->orderBy('id')
            ->get(['id', 'name', 'satker_id']);

        $fenomenaSets = FenomenaSet::where('kbli', $validated['kbli'])
            ->where('type', $validated['type'])
            ->where('year', (int) $validated['year'])
            ->where('quarter', $quarter)
            ->whereIn('region_id', $allowedIds)
            ->pluck('status', 'region_id');

        $analysesByRegion = FenomenaAiAnalysis::where('period_id', (int) $validated['period_id'])
            ->whereIn('region_id', $allowedIds)
            ->whereIn('metric', $activeMetrics)
            ->get([
                'region_id',
                'status',
                'context_match',
            ])
            ->groupBy('region_id');

        $isUnlimited = $this->quotaService->isUnlimited($user);
        $limits = $this->quotaService->getLimits();
        $fullLimit = (int) ($limits['full'] ?? 1);

        $usedByRegion = OrchestraUsageLog::where('user_id', $user->id)
            ->whereIn('region_id', $allowedIds)
            ->whereIn('mode', ['full', 'basic', 'advanced'])
            ->where('ai_items_count', '>', 0)
            ->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
            ->selectRaw('region_id, COUNT(DISTINCT run_id) as used_count')
            ->groupBy('region_id')
            ->pluck('used_count', 'region_id');

        $rows = [];
        foreach ($regions as $region) {
            $rid = (int) $region->id;
            $regionAnalyses = $analysesByRegion->get($rid, collect());

            $counts = [
                'selaras' => 0,
                'selaras_context_mismatch' => 0,
                'kurang_informatif' => 0,
                'ambigu' => 0,
                'perlu_cek' => 0,
                'fenomena_kosong' => 0,
                'tidak_selaras' => 0,
                'tidak_ada_fenomena' => 0,
            ];

            $weightedSum = 0.0;
            $activeCount = 0;

            foreach ($regionAnalyses as $item) {
                $status = (string) $item->status;
                if ($status === 'Tidak Ada Fenomena') {
                    $counts['tidak_ada_fenomena']++;
                    continue;
                }

                $activeCount++;
                if ($status === 'Selaras') {
                    if ($item->context_match === false) {
                        $counts['selaras_context_mismatch']++;
                        $weightedSum += 0.8;
                    } else {
                        $counts['selaras']++;
                        $weightedSum += 1.0;
                    }
                } elseif ($status === 'Kurang Informatif') {
                    $counts['kurang_informatif']++;
                    $weightedSum += 0.5;
                } elseif ($status === 'Ambigu') {
                    $counts['ambigu']++;
                    $weightedSum += 0.2;
                } elseif ($status === 'Perlu Cek') {
                    $counts['perlu_cek']++;
                    $weightedSum += 0.2;
                } elseif ($status === 'Fenomena Kosong') {
                    $counts['fenomena_kosong']++;
                } elseif ($status === 'Tidak Selaras') {
                    $counts['tidak_selaras']++;
                }
            }

            $analyzedCount = $regionAnalyses->count();
            $score = null;
            if ($analyzedCount > 0) {
                $score = $activeCount > 0
                    ? round(($weightedSum / $activeCount) * 100, 2)
                    : 100.0;
            }

            $usedFull = (int) ($usedByRegion[$rid] ?? 0);
            $rows[] = [
                'region_id' => $rid,
                'region_name' => $region->name,
                'fenomena_status' => $fenomenaSets[$rid] ?? 'Belum',
                'total_slots' => $totalSlots,
                'analyzed_count' => $analyzedCount,
                'active_count' => $activeCount,
                'counts' => $counts,
                'score' => $score,
                'quota_remaining_full' => $isUnlimited ? null : max(0, $fullLimit - $usedFull),
                'quota_limit_full' => $fullLimit,
            ];
        }

        $scoredRows = array_values(array_filter($rows, fn ($r) => $r['score'] !== null));
        $averageScore = count($scoredRows) > 0
            ? round(array_sum(array_column($scoredRows, 'score')) / count($scoredRows), 2)
            : null;
        $completedRegions = count(array_filter(
            $rows,
            fn ($r) => $totalSlots > 0 && $r['analyzed_count'] >= $totalSlots
        ));

        return response()->json([
            'total_slots' => $totalSlots,
            'active_metrics' => $activeMetrics,
            'is_unlimited' => $isUnlimited,
            'average_score' => $averageScore,
            'completed_regions' => $completedRegions,
            'total_regions' => count($rows),
            'rows' => $rows,
        ]);
    }

    private function countComponentRows(string $type, string $kbli): int
    {
        $subsectors = Subsector::where('type', $type)
            ->where('kbli', $kbli)
            ->with(['sector.category'])
            ->orderBy('id')
            ->get();

        $count = 0;
        foreach ($subsectors as $node) {
            if ($node->sector?->category?->type !== $type) {
                continue;
            }

            $subCode = $node->code;
            $secCode = $node->sector?->code;

            if (
                $type === 'Lapangan Usaha' &&
                (($subCode !== null && $subCode === 'a' && $secCode === '1') ||
                    ($subCode === null && $secCode === '1'))
            ) {
                $count++;
            }

            if ($subCode !== null && $subCode === 'a' && $node->sector_id) {
                $count++;
            }

            if ($node->id) {
                $count++;
            }
        }

        return $count;
    }

    private function userCanAccessRegion(int $regionId): bool
    {
        $allowedIds = Region::getMyRegionId()
            ->map(fn ($id) => (int) $id)
            ->all();

        return in_array($regionId, $allowedIds, true);
    }

    private function resolveRowKey(int $categoryId, ?int $sectorId, ?int $subsectorId): string
    {
        if ($subsectorId) {
            return "sub-{$subsectorId}";
        }
        if ($sectorId) {
            return "sec-{$sectorId}";
        }
        return "cat-{$categoryId}";
    }
}
