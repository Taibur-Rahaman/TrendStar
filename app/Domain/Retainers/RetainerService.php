<?php

namespace App\Domain\Retainers;

use App\Domain\Deals\DealReference;
use App\Domain\Referral\ReferralLedgerService;
use App\Models\Deal;
use App\Models\Retainer;
use App\Models\RetainerBilling;
use App\Models\User;
use App\Support\DeadlockRetry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Ambassador Retainer: 3/6/12-month contracts, default 2 Reels + 1
 * Story per month, monthly fixed amount, category exclusivity.
 *
 * billMonth() is idempotent: billing the same month twice returns the
 * existing billing. Each monthly billing creates one Deal
 * (source=retainer_month) so the monthly amount counts as a deal for
 * referral / cashback counting once approved (MonthlyDealCounter
 * counts by approved_at).
 *
 * Actual gateway charging for auto-billing is NOT built here: no live
 * payment keys are allowed, and charging is Group C's escrow flow.
 */
final class RetainerService
{
    public function create(
        int $brandUserId,
        int $creatorUserId,
        string $category,
        int $durationMonths,
        int $monthlyAmountMinor,
        ?array $deliverables = null,
        bool $exclusive = true,
    ): Retainer {
        if ($brandUserId === $creatorUserId) {
            throw new InvalidArgumentException('Brand and creator must be different accounts.');
        }
        if (! in_array($durationMonths, config('trendstar.retainer.durations_months'), true)) {
            throw new InvalidArgumentException('Retainer duration must be 3, 6 or 12 months.');
        }
        if ($monthlyAmountMinor < 0) {
            throw new InvalidArgumentException('Retainer amount cannot be negative.');
        }

        return DeadlockRetry::transaction(function () use ($brandUserId, $creatorUserId, $category, $durationMonths, $monthlyAmountMinor, $deliverables, $exclusive) {
            // Lock both parties' user rows (id order, so two creates
            // for the same pair cannot deadlock each other) and run
            // the exclusivity check inside: simultaneous exclusive
            // creates for one pair + category serialise instead of
            // both passing the check. (A non-exclusive double-submit
            // still creates two retainers, as sequentially — that is
            // the create-action idempotency-key item, not locking.)
            User::query()->whereIn('id', [$brandUserId, $creatorUserId])
                ->orderBy('id')->lockForUpdate()->get();

            // A competing retainer in the same exclusive category is rejected.
            if ($exclusive && (bool) config('trendstar.retainer.category_exclusivity')) {
                $competing = Retainer::query()
                    ->where('brand_user_id', $brandUserId)
                    ->where('creator_user_id', $creatorUserId)
                    ->where('category', $category)
                    ->where('is_exclusive', true)
                    ->where('status', 'active')
                    ->exists();

                if ($competing) {
                    throw new InvalidArgumentException('An active exclusive retainer already exists for this category.');
                }
            }

            $startsAt = CarbonImmutable::today();

            return Retainer::create([
                'brand_user_id' => $brandUserId,
                'creator_user_id' => $creatorUserId,
                'category' => $category,
                'duration_months' => $durationMonths,
                'monthly_amount_minor' => $monthlyAmountMinor,
                'deliverables' => $deliverables ?? config('trendstar.retainer.default_deliverables'),
                'is_exclusive' => $exclusive,
                'status' => 'active',
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addMonths($durationMonths),
            ]);
        });
    }

    /** Bill one calendar month. Idempotent: the same month billed twice returns the first billing. */
    public function billMonth(Retainer $retainer, ?CarbonInterface $month = null): RetainerBilling
    {
        $month = $month ? CarbonImmutable::instance($month) : CarbonImmutable::today();
        $periodStart = $month->startOfMonth();
        $periodEnd = $month->endOfMonth();

        return DeadlockRetry::transaction(function () use ($retainer, $periodStart, $periodEnd) {
            // Lock the retainer row and re-check for an existing
            // billing inside: unique(retainer_id, period_start) backs
            // the billing row, but the Deal is created first — without
            // the lock a simultaneous double-bill creates two deals
            // and the loser's billing insert then fails on the unique,
            // leaving an orphan deal awaiting escrow.
            Retainer::query()->whereKey($retainer->id)->lockForUpdate()->firstOrFail();
            $retainer->refresh();

            $existing = RetainerBilling::query()
                ->where('retainer_id', $retainer->id)
                ->whereDate('period_start', $periodStart->toDateString())
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $deal = Deal::create([
                'reference' => DealReference::generate(),
                'campaign_id' => null,
                'brand_user_id' => $retainer->brand_user_id,
                'creator_user_id' => $retainer->creator_user_id,
                'title' => "Retainer — {$retainer->category} — {$periodStart->format('Y-m')}",
                'amount_minor' => $retainer->monthly_amount_minor,
                'currency' => config('trendstar.default_currency'),
                'status' => 'awaiting_escrow',
                'source' => 'retainer_month',
                'retainer_id' => $retainer->id,
            ]);

            // MERGE (Lane G INTEGRATION §7): freeze the brand's current referral
            // partners onto the monthly retainer deal.
            app(ReferralLedgerService::class)->snapshotPartners($deal);

            return RetainerBilling::create([
                'retainer_id' => $retainer->id,
                'deal_id' => $deal->id,
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'amount_minor' => $retainer->monthly_amount_minor,
                'billed_at' => now(),
            ]);
        });
    }

    public function cancel(Retainer $retainer): Retainer
    {
        $retainer->forceFill(['status' => 'cancelled'])->save();

        return $retainer->refresh();
    }
}
