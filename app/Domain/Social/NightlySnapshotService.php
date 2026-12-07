<?php

namespace App\Domain\Social;

use App\Models\CreatorProfile;
use App\Models\SocialAccount;
use App\Models\SocialStatSnapshot;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Nightly snapshot job. One snapshot per account per day; already
 * snapshotted days are skipped, expired tokens are marked expired,
 * disconnected accounts are never snapshotted.
 */
final class NightlySnapshotService
{
    public function __construct(private readonly SocialApiClient $client) {}

    /**
     * @return array{created: int, skipped: int, expired: int}
     */
    public function snapshotAll(?CarbonInterface $date = null): array
    {
        $date = $date ? Carbon::instance($date)->startOfDay() : today();
        $created = 0;
        $skipped = 0;
        $expired = 0;

        foreach (SocialAccount::where('status', 'connected')->get() as $account) {
            $result = $this->snapshotFor($account, $date);
            $created += $result === 'created' ? 1 : 0;
            $skipped += $result === 'skipped' ? 1 : 0;
            $expired += $result === 'expired' ? 1 : 0;
        }

        return ['created' => $created, 'skipped' => $skipped, 'expired' => $expired];
    }

    /** Returns 'created', 'skipped', 'expired' or 'disconnected'. */
    public function snapshotFor(SocialAccount $account, ?CarbonInterface $date = null): string
    {
        $date = $date ? Carbon::instance($date)->startOfDay() : today();

        if ($account->status === 'disconnected') {
            return 'disconnected';
        }

        if ($account->isExpired()) {
            $account->forceFill(['status' => 'expired'])->save();

            return 'expired';
        }

        if (SocialStatSnapshot::where('social_account_id', $account->id)
            ->whereDate('snapshot_date', $date)
            ->exists()) {
            return 'skipped';
        }

        $totals = $this->client->totalsFor($account);
        $baseline = SocialStatSnapshot::where('social_account_id', $account->id)
            ->whereDate('snapshot_date', $date->copy()->subDays(30))
            ->first();

        $change = null;
        if ($baseline !== null && $baseline->views_prev_30d > 0) {
            $change = round((($totals['views_prev_30d'] - $baseline->views_prev_30d) / $baseline->views_prev_30d) * 100, 2);
        }

        SocialStatSnapshot::create([
            'social_account_id' => $account->id,
            'snapshot_date' => $date,
            'followers' => $totals['followers'],
            'views_prev_30d' => $totals['views_prev_30d'],
            'avg_view' => $totals['avg_view'],
            'engagement_rate' => $totals['engagement_rate'],
            'change_vs_prev_30d_percent' => $change,
        ]);

        $this->syncProfileAvgViewsLast10($account);

        return 'created';
    }

    /**
     * Sync the owning creator profile's avg_views_last_10 from the last 10
     * snapshots of each of the user's connected social accounts: per-account
     * average of avg_view over the 10 most recent snapshots, then the mean
     * across accounts. Returns the synced value, or null when the user has
     * no creator profile or no snapshots yet (the profile is left untouched).
     */
    public function syncProfileAvgViewsLast10(SocialAccount $account): ?int
    {
        $profile = CreatorProfile::where('user_id', $account->user_id)->first();

        if ($profile === null) {
            return null;
        }

        $accountIds = SocialAccount::where('user_id', $account->user_id)
            ->where('status', 'connected')
            ->pluck('id');

        $averages = [];
        foreach ($accountIds as $accountId) {
            $views = SocialStatSnapshot::where('social_account_id', $accountId)
                ->orderByDesc('snapshot_date')
                ->orderByDesc('id')
                ->limit(10)
                ->pluck('avg_view');

            if ($views->isNotEmpty()) {
                $averages[] = $views->avg();
            }
        }

        if ($averages === []) {
            return null;
        }

        $value = (int) round(array_sum($averages) / count($averages));
        $profile->forceFill(['avg_views_last_10' => $value])->save();

        return $value;
    }
}
