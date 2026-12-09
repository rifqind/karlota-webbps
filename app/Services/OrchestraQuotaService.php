<?php

namespace App\Services;

use App\Models\OrchestraUsageLog;
use App\Models\User;

class OrchestraQuotaService
{
    public function isUnlimited(User $user): bool
    {
        $unlimitedList = config('services.orchestra.unlimited_users', []);
        if (!is_array($unlimitedList) || empty($unlimitedList)) {
            return false;
        }

        $name = strtolower(trim((string) $user->name));
        $email = strtolower(trim((string) $user->email));
        $emailPrefix = str_contains($email, '@') ? explode('@', $email)[0] : $email;

        return in_array($name, $unlimitedList, true)
            || in_array($email, $unlimitedList, true)
            || ($emailPrefix !== '' && in_array($emailPrefix, $unlimitedList, true));
    }

    public function getLimits(): array
    {
        return [
            'full' => (int) config('services.orchestra.daily_limit_full', 1),
            'single' => (int) config('services.orchestra.daily_limit_single', 10),
        ];
    }

    public function getQuotaSummary(User $user, int $regionId): array
    {
        $isUnlimited = $this->isUnlimited($user);
        $limits = $this->getLimits();

        $startOfDay = now()->startOfDay();
        $endOfDay = now()->endOfDay();
        $resetAt = now()->addDay()->startOfDay();

        $usedRows = OrchestraUsageLog::where('user_id', $user->id)
            ->where('region_id', $regionId)
            ->where('ai_items_count', '>', 0)
            ->whereBetween('created_at', [$startOfDay, $endOfDay])
            ->selectRaw('mode, COUNT(DISTINCT run_id) as used_count')
            ->groupBy('mode')
            ->pluck('used_count', 'mode');

        $usedFull = (int) ($usedRows['full'] ?? 0)
            + (int) ($usedRows['basic'] ?? 0)
            + (int) ($usedRows['advanced'] ?? 0);

        $used = [
            'full' => $usedFull,
            'single' => (int) ($usedRows['single'] ?? 0),
        ];

        $remaining = [];
        foreach ($limits as $mode => $limit) {
            $remaining[$mode] = $isUnlimited ? null : max(0, $limit - ($used[$mode] ?? 0));
        }

        return [
            'is_unlimited' => $isUnlimited,
            'limits' => $limits,
            'used' => $used,
            'remaining' => $remaining,
            'reset_at' => $resetAt->toIso8601String(),
            'reset_label' => $resetAt->format('d M Y H:i') . ' WITA',
        ];
    }

    public function canConsume(User $user, int $regionId, string $mode, string $runId): bool
    {
        if ($this->isUnlimited($user)) {
            return true;
        }

        $startOfDay = now()->startOfDay();
        $endOfDay = now()->endOfDay();
        $targetModes = $mode === 'full' ? ['full', 'basic', 'advanced'] : [$mode];

        // Jika masih merupakan kelanjutan batch dalam 1 sesi (run_id sama), izinkan tanpa memotong kuota lagi
        $alreadyActiveRun = OrchestraUsageLog::where('user_id', $user->id)
            ->where('region_id', $regionId)
            ->whereIn('mode', $targetModes)
            ->where('run_id', $runId)
            ->where('ai_items_count', '>', 0)
            ->whereBetween('created_at', [$startOfDay, $endOfDay])
            ->exists();

        if ($alreadyActiveRun) {
            return true;
        }

        $limits = $this->getLimits();
        $limit = $limits[$mode] ?? 0;

        $usedCount = (int) OrchestraUsageLog::where('user_id', $user->id)
            ->where('region_id', $regionId)
            ->whereIn('mode', $targetModes)
            ->where('ai_items_count', '>', 0)
            ->whereBetween('created_at', [$startOfDay, $endOfDay])
            ->distinct('run_id')
            ->count('run_id');

        return $usedCount < $limit;
    }

    public function recordUsage(
        User $user,
        int $regionId,
        int $periodId,
        string $type,
        string $mode,
        string $runId,
        int $itemsCount,
        int $aiItemsCount
    ): void {
        OrchestraUsageLog::create([
            'run_id' => $runId,
            'user_id' => $user->id,
            'region_id' => $regionId,
            'period_id' => $periodId,
            'type' => $type,
            'mode' => $mode,
            'items_count' => $itemsCount,
            'ai_items_count' => $aiItemsCount,
        ]);
    }
}
