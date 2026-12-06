<?php

namespace Database\Seeders;

use App\Models\AdminSetting;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/**
 * TrendStar platform settings + subscription plans — LOCKED values only.
 *
 * Sources: schema.md §10.1 (locked values) and config/trendstar.php
 * (Brief 1: creator_commission_percent 30, monthly_cashback_percent 10,
 * cashback_from_deal_number 2, payout_hold_days 7, draft_review_hours 72,
 * draft_auto_approve_hours 48).
 *
 * Key naming follows schema.md §10.1. Brief 2 §1.36 lists the same values
 * under different key names (commission.creator_cut_bps,
 * commission.cashback_bps, commission.cashback_from_deal_no,
 * commission.referral_total_cap_bps, bio_code.valid_minutes,
 * bio_code.max_checks, bio_code.recheck_days) — the merge must unify the
 * two namings to one canonical set; this seeder does NOT seed both.
 *
 * Open questions stay placeholders (nothing guessed):
 * - Q1 Sponsor Premium price: price_minor NULL below.
 * - Q2 Enrolment bonus amount: unset (no enrollment_bonuses rows seeded);
 *   proposed trigger is first_deal_completed (see the migration default).
 * - Q9 Affiliate / promo-code commission rate: per-code, unset.
 * - Q12 TrendScore scale + weights: components are stored separately in
 *   trend_scores; no weights seeded anywhere.
 * - Q13 Clipping rate floors: keys are clipping.floor_bps.{category}
 *   (e.g. clipping.floor_bps.food) — values are set by Admin, none seeded.
 */
class TrendstarSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            // 30% platform cut on every deal amount (base + add-ons).
            'commission.creator_bps' => 3000,
            // 10% cashback to the creator, from the 2nd completed deal of the month.
            'cashback.bps' => 1000,
            'cashback.from_deal_no' => 2,
            // Referral TOTAL cap per deal is 10% (split, not stacked).
            'referral.cap_bps' => 1000,
            // Referral decay: 1st deal 10%, then -1% per completed deal, floor 1%.
            'referral.decay_start_bps' => 1000,
            'referral.decay_step_bps' => 100,
            'referral.decay_floor_bps' => 100,
            // All payouts have a 7-day hold, no exceptions (ladder "faster
            // payout" does NOT shorten it).
            'payout.hold_days' => 7,
            // Draft review window 72h; auto-approve after 48h if unflagged.
            'draft.review_hours' => 72,
            'draft.auto_approve_hours' => 48,
            // Bio-code verification: 15-minute code, max 10 checks, re-check every 90 days.
            'bio.recheck_days' => 90,
            'bio.code_ttl_minutes' => 15,
            'bio.max_checks' => 10,
        ];

        foreach ($settings as $key => $value) {
            AdminSetting::updateOrCreate(
                ['key' => $key],
                ['value' => json_encode($value)]
            );
        }

        $plans = [
            [
                'code' => 'brand_pro',
                'name' => 'Brand Pro',
                'price_minor' => 149900, // ৳1,499/month (locked, Profitability §4)
                'currency' => 'BDT',
                'billing_period' => 'monthly',
                'perks' => ['featured_campaign', 'search_top', 'roi_dashboard', 'priority_shortlist'],
                'is_active' => true,
            ],
            [
                'code' => 'creator_boost',
                'name' => 'Creator Boost',
                'price_minor' => 29900, // ৳299/month (locked, Profitability §4)
                'currency' => 'BDT',
                'billing_period' => 'monthly',
                'perks' => ['search_top', 'featured_profile', 'early_campaign_match'],
                'is_active' => true,
            ],
            [
                'code' => 'sponsor_premium_niche',
                'name' => 'Sponsor Premium Niche Match',
                // Q1: price NOT locked — NULL on purpose, do not guess.
                'price_minor' => null,
                'currency' => 'BDT',
                'billing_period' => 'monthly',
                'perks' => ['niche_match'],
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::updateOrCreate(
                ['code' => $plan['code']],
                $plan
            );
        }
    }
}
