<?php

namespace App\Domain\Brands;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Brand Pro analytics (spend, completed deals, avg views, cost per 1,000
 * views). A deal counts as completed once it is paid out; spend is the sum
 * of completed deal amounts. Views come from the creators of those deals
 * (their effective recent views — avg_views_last_10 when > 0, else the
 * legacy avg_views — average of the last 10 posts).
 */
final class BrandAnalytics
{
    public function __construct(private readonly User $brand) {}

    public static function for(User $brand): self
    {
        return new self($brand);
    }

    /** @return Collection<int, Deal> */
    public function completedDeals(): Collection
    {
        return Deal::query()
            ->with('creator.creatorProfile')
            ->where('brand_user_id', $this->brand->id)
            ->whereNotNull('paid_out_at')
            ->get();
    }

    public function completedDealsCount(): int
    {
        return $this->completedDeals()->count();
    }

    /** Total spend in minor units (poisha) across completed deals. */
    public function spendMinor(): int
    {
        return (int) $this->completedDeals()->sum('amount_minor');
    }

    /** Average of the completed-deal creators' effective recent views. */
    public function avgViews(): int
    {
        $deals = $this->completedDeals();

        if ($deals->isEmpty()) {
            return 0;
        }

        $views = $deals->map(fn (Deal $deal) => (int) ($deal->creator->creatorProfile?->effectiveAvgViews() ?? 0));

        return (int) round($views->avg());
    }

    /** Cost per 1,000 views in minor units, from spend and total views. */
    public function costPerThousandViewsMinor(): int
    {
        $deals = $this->completedDeals();

        if ($deals->isEmpty()) {
            return 0;
        }

        $totalViews = $deals->sum(fn (Deal $deal) => (int) ($deal->creator->creatorProfile?->effectiveAvgViews() ?? 0));

        if ($totalViews <= 0) {
            return 0;
        }

        return intdiv($this->spendMinor() * 1000, $totalViews);
    }

    /** @return array<string, int> */
    public function toArray(): array
    {
        return [
            'spend_minor' => $this->spendMinor(),
            'completed_deals' => $this->completedDealsCount(),
            'avg_views' => $this->avgViews(),
            'cost_per_thousand_views_minor' => $this->costPerThousandViewsMinor(),
        ];
    }
}
