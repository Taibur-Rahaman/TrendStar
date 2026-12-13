<?php

namespace App\Http\Controllers;

use App\Models\CreatorProfile;
use App\Models\SocialStatSnapshot;
use Illuminate\View\View;

/**
 * Brief 6: public creator profile. Shows only public fields. Phone, email,
 * payout numbers and verification documents live on users /
 * creator_private_details / payout_methods and are never loaded here.
 */
class CreatorProfileController extends Controller
{
    public function show(CreatorProfile $creatorProfile): View
    {
        $creatorProfile->load([
            'creatorPackages' => fn ($q) => $q->where('is_active', true)->with('creatorPackageItems')->orderBy('bundle_price_minor'),
            'customServices' => fn ($q) => $q->where('status', 'active')->orderBy('price_minor'),
            'portfolioItems' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')->limit(5),
            // Exactly the 30 days the page heading promises (today..today+29).
            'availability' => fn ($q) => $q->where('date', '>=', today())->where('date', '<=', today()->addDays(29))->orderBy('date'),
        ]);

        // Page audit 2026-12-10 (/creators/1): the section is "Next 30 days"
        // but only the creator's saved rows rendered (6 dates for the demo
        // creator, 15–20 Dec). Build the real 30-day window instead: a day
        // with a saved row keeps its status; a day with no record renders
        // as 'blocked' (not taking work) — no availability is invented and
        // no rows are created, the underlying records are untouched.
        $saved = $creatorProfile->availability->keyBy(fn ($day) => $day->date->toDateString());
        $availabilityWindow = collect(range(0, 29))->map(function ($offset) use ($saved) {
            $date = today()->addDays($offset);

            return ['date' => $date, 'status' => $saved[$date->toDateString()]->status ?? null];
        });

        [$verifiedAvgViews, $verifiedAvgViewsPlatform] = $this->verifiedAvgViews($creatorProfile);

        return view('creators.show', [
            'profile' => $creatorProfile,
            'isOwner' => auth()->id() === $creatorProfile->user_id,
            'availabilityWindow' => $availabilityWindow,
            'verifiedAvgViews' => $verifiedAvgViews,
            'verifiedAvgViewsPlatform' => $verifiedAvgViewsPlatform,
        ]);
    }

    /**
     * WS-5C §5.12 / G12: the platform-verified headline figure.
     *
     * The profile's avg_views_last_10 / avg_views are self-reported. A
     * connected social account's latest snapshot is platform-measured.
     * Selection rule: the latest snapshot by snapshot_date across the
     * creator's currently-connected accounts (status = connected);
     * ties break by newest row. Only a snapshot with a positive
     * average counts — a zero/empty snapshot falls back to the
     * self-reported figure.
     *
     * Column note: the nightly sync writes the connected-account
     * average to `avg_view` (Lane K); `avg_views` is the
     * bio-verification side's column (Lane B). Prefer `avg_view`,
     * fall back to `avg_views`.
     *
     * @return array{0: int|null, 1: string|null} [verified average, platform label]
     */
    private function verifiedAvgViews(CreatorProfile $creatorProfile): array
    {
        $snapshot = SocialStatSnapshot::query()
            ->whereHas('socialAccount', fn ($q) => $q
                ->where('user_id', $creatorProfile->user_id)
                ->where('status', 'connected'))
            ->where(fn ($q) => $q->where('avg_view', '>', 0)->orWhere('avg_views', '>', 0))
            ->orderByDesc('snapshot_date')
            ->orderByDesc('id')
            ->with('socialAccount')
            ->first();

        if ($snapshot === null) {
            return [null, null];
        }

        return [
            (int) ($snapshot->avg_view ?: $snapshot->avg_views),
            $snapshot->socialAccount?->platform?->label(),
        ];
    }
}
