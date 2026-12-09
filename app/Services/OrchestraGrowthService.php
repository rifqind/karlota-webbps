<?php

namespace App\Services;

use App\Models\Dataset;
use App\Models\Pdrb;
use App\Models\Period;
use App\Models\Subsector;

class OrchestraGrowthService
{
    /**
     * Hitung angka pertumbuhan PDRB (qtoq, yony, ctoc, implisit) secara read-only
     * tanpa membuat record dummy di database.
     */
    public function computeGrowth(
        string $kbli,
        string $type,
        int $year,
        int $quarter,
        int $periodId,
        int $regionId,
        ?int $periodBeforeId = null
    ): array {
        $currentPeriod = Period::find($periodId);
        $resolvedBeforeId = $this->resolvePreviousPeriodId(
            $kbli,
            $type,
            $year,
            $currentPeriod,
            $periodBeforeId
        );

        $periodBefore = $resolvedBeforeId ? Period::find($resolvedBeforeId) : null;

        $subsectors = Subsector::where('type', $type)
            ->where('kbli', $kbli)
            ->with(['sector.category'])
            ->orderBy('id')
            ->get();

        $subsectorIds = $subsectors->pluck('id')->all();

        $currentDataset = Dataset::where('period_id', $periodId)
            ->where('region_id', $regionId)
            ->first();

        $previousDataset = $resolvedBeforeId
            ? Dataset::where('period_id', $resolvedBeforeId)
                ->where('region_id', $regionId)
                ->first()
            : null;

        $currentRows = $currentDataset && !empty($subsectorIds)
            ? Pdrb::without(['dataset', 'subsector'])
                ->where('dataset_id', $currentDataset->id)
                ->whereIn('subsector_id', $subsectorIds)
                ->get(['subsector_id', 'quarter', 'adhb', 'adhk'])
            : collect();

        $previousRows = $previousDataset && !empty($subsectorIds)
            ? Pdrb::without(['dataset', 'subsector'])
                ->where('dataset_id', $previousDataset->id)
                ->whereIn('subsector_id', $subsectorIds)
                ->get(['subsector_id', 'quarter', 'adhb', 'adhk'])
            : collect();

        $idx = [
            'before' => $this->buildQuarterIndex($previousRows),
            'current' => $this->buildQuarterIndex($currentRows),
        ];

        $subsectorsBySector = [];
        $subsectorsByCategory = [];
        $allSubsectorIds = [];

        foreach ($subsectors as $sub) {
            $sid = (int) $sub->id;
            $allSubsectorIds[$sid] = $sid;

            if ($sub->sector_id) {
                $subsectorsBySector[(int) $sub->sector_id][] = $sid;
            }

            $catId = $sub->sector?->category_id;
            if ($catId) {
                $subsectorsByCategory[(int) $catId][] = $sid;
            }
        }

        $result = ['before' => [], 'current' => []];
        $periods = ['before', 'current'];
        $valTypes = ['adhb', 'adhk'];
        $quarters = ['1', '2', '3', '4'];

        $sumIds = function (string $p, array $ids, string $valType) use ($idx, $quarters): array {
            $q = [];
            foreach ($quarters as $qq) {
                $sum = 0.0;
                foreach ($ids as $sid) {
                    $sum += (float) ($idx[$p][$sid][$valType][$qq] ?? 0);
                }
                $q[] = $sum;
            }
            return [
                'q' => $q,
                'total' => array_sum($q),
            ];
        };

        foreach ($allSubsectorIds as $sid) {
            $rowKey = "sub-{$sid}";
            foreach ($periods as $p) {
                $result[$p][$rowKey] = [];
                foreach ($valTypes as $vt) {
                    $q = [];
                    foreach ($quarters as $qq) {
                        $q[] = (float) ($idx[$p][$sid][$vt][$qq] ?? 0);
                    }
                    $result[$p][$rowKey][$vt] = [
                        'q' => $q,
                        'total' => array_sum($q),
                    ];
                }
            }
        }

        foreach ($subsectorsBySector as $sectorId => $ids) {
            $rowKey = "sec-{$sectorId}";
            foreach ($periods as $p) {
                $result[$p][$rowKey] = [];
                if ($type === 'Pengeluaran' && (int) $sectorId === 54 && count($ids) >= 2) {
                    $id0 = $ids[0];
                    $id1 = $ids[1];
                    foreach ($valTypes as $vt) {
                        $q = [];
                        foreach ($quarters as $qq) {
                            $v0 = (float) ($idx[$p][$id0][$vt][$qq] ?? 0);
                            $v1 = (float) ($idx[$p][$id1][$vt][$qq] ?? 0);
                            $q[] = $v0 - $v1;
                        }
                        $result[$p][$rowKey][$vt] = [
                            'q' => $q,
                            'total' => array_sum($q),
                        ];
                    }
                } else {
                    foreach ($valTypes as $vt) {
                        $result[$p][$rowKey][$vt] = $sumIds($p, $ids, $vt);
                    }
                }
            }
        }

        foreach ($subsectorsByCategory as $catId => $ids) {
            $rowKey = "cat-{$catId}";
            foreach ($periods as $p) {
                $result[$p][$rowKey] = [];
                foreach ($valTypes as $vt) {
                    $result[$p][$rowKey][$vt] = $sumIds($p, $ids, $vt);
                }
            }
        }

        $growth = [
            'qtoq' => [],
            'yony' => [],
            'ctoc' => [],
            'implisit' => [],
        ];

        $current = $result['current'];
        $previous = $result['before'];

        foreach ($current as $rowKey => $currData) {
            if ($quarter === 5) {
                $currAdhk = (float) ($currData['adhk']['total'] ?? 0);
                $prevAdhk = (float) ($previous[$rowKey]['adhk']['total'] ?? 0);
                $currAdhb = (float) ($currData['adhb']['total'] ?? 0);
                $prevAdhb = (float) ($previous[$rowKey]['adhb']['total'] ?? 0);

                $growth['qtoq'][$rowKey] = 0.0;
                $yony = $prevAdhk != 0.0 ? ($currAdhk / $prevAdhk) * 100 - 100 : 0.0;
                $growth['yony'][$rowKey] = $yony;
                $growth['ctoc'][$rowKey] = $yony;

                $dImplisit = $currAdhk != 0.0 ? ($currAdhb / $currAdhk) : 0.0;
                $dsImplisit = $prevAdhk != 0.0 ? ($prevAdhb / $prevAdhk) : 0.0;
                $growth['implisit'][$rowKey] = $dsImplisit != 0.0
                    ? ($dImplisit / $dsImplisit) * 100 - 100
                    : 0.0;
                continue;
            }

            $qIdx = max(0, min(3, $quarter - 1));
            $currAdhk = (float) ($currData['adhk']['q'][$qIdx] ?? 0);
            $currAdhb = (float) ($currData['adhb']['q'][$qIdx] ?? 0);

            // Q-to-Q
            $dsQtoQ = $qIdx === 0
                ? (float) ($previous[$rowKey]['adhk']['q'][3] ?? 0)
                : (float) ($currData['adhk']['q'][$qIdx - 1] ?? 0);
            $growth['qtoq'][$rowKey] = $dsQtoQ != 0.0 ? ($currAdhk / $dsQtoQ) * 100 - 100 : 0.0;

            // Y-on-Y
            $dsYonY = (float) ($previous[$rowKey]['adhk']['q'][$qIdx] ?? 0);
            $growth['yony'][$rowKey] = $dsYonY != 0.0 ? ($currAdhk / $dsYonY) * 100 - 100 : 0.0;

            // C-to-C
            $dCtoC = 0.0;
            $dsCtoC = 0.0;
            for ($c = 0; $c <= $qIdx; $c++) {
                $dCtoC += (float) ($currData['adhk']['q'][$c] ?? 0);
                $dsCtoC += (float) ($previous[$rowKey]['adhk']['q'][$c] ?? 0);
            }
            $growth['ctoc'][$rowKey] = $dsCtoC != 0.0 ? ($dCtoC / $dsCtoC) * 100 - 100 : 0.0;

            // Implisit
            $dImplisit = $currAdhk != 0.0 ? ($currAdhb / $currAdhk) : 0.0;
            if ($qIdx === 0) {
                $prevAdhb = (float) ($previous[$rowKey]['adhb']['q'][3] ?? 0);
                $prevAdhk = (float) ($previous[$rowKey]['adhk']['q'][3] ?? 0);
            } else {
                $prevAdhb = (float) ($currData['adhb']['q'][$qIdx - 1] ?? 0);
                $prevAdhk = (float) ($currData['adhk']['q'][$qIdx - 1] ?? 0);
            }
            $dsImplisit = $prevAdhk != 0.0 ? ($prevAdhb / $prevAdhk) : 0.0;
            $growth['implisit'][$rowKey] = $dsImplisit != 0.0
                ? ($dImplisit / $dsImplisit) * 100 - 100
                : 0.0;
        }

        return [
            'growth' => $growth,
            'has_current_pdrb' => $currentRows->isNotEmpty(),
            'has_previous_pdrb' => $previousRows->isNotEmpty(),
            'period_before' => $periodBefore ? [
                'id' => $periodBefore->id,
                'label' => $periodBefore->year . ' - Triwulan ' . $periodBefore->quarter . ' - ' . $periodBefore->description . ' (' . $periodBefore->status . ')',
            ] : null,
        ];
    }

    private function resolvePreviousPeriodId(
        string $kbli,
        string $type,
        int $year,
        ?Period $currentPeriod,
        ?int $periodBeforeId
    ): ?int {
        if ($periodBeforeId) {
            return $periodBeforeId;
        }

        $query = Period::where('type', $type)
            ->where('kbli', $kbli)
            ->where('year', $year - 1)
            ->where('quarter', 4);

        if ($currentPeriod && $currentPeriod->status !== 'Aktif') {
            $query->where('status', '<>', 'Aktif');
        }

        return $query->latest('id')->value('id');
    }

    private function buildQuarterIndex($rows): array
    {
        $idx = [];
        foreach ($rows as $row) {
            $sid = (int) $row->subsector_id;
            $q = (string) $row->quarter;
            $idx[$sid]['adhb'][$q] = (float) ($row->adhb ?? 0);
            $idx[$sid]['adhk'][$q] = (float) ($row->adhk ?? 0);
        }
        return $idx;
    }
}
