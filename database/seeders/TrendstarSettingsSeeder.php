<?php

namespace Database\Seeders;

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
 * - Q1 Sponsor Premium price: DECIDED by the owner 2026-12-06 — ৳999/month
 *   (99,900 minor), seeded below; price_undecided is false.
 * - Q2 Enrolment bonus: DECIDED (WS-6) — folded into the first deal's
 *   10% first-referrer share; no separate bonus is seeded or payable,
 *   and enrollment_bonus_minor stays hard-locked to 0 in config.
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
        // NOTE (Batch 2, admin QA #33): this seeder used to seed 13
        // money keys into admin_settings (commission.creator_bps,
        // cashback.bps, cashback.from_deal_no, referral.cap_bps,
        // referral.first_deal_bps, referral.later_deal_bps,
        // referral.position_bps, payout.hold_days,
        // draft.review_hours, draft.auto_approve_hours,
        // bio.recheck_days, bio.code_ttl_minutes, bio.max_checks).
        // Nothing ever read them: the only AdminSetting readers in
        // app/ are CommissionSettings::editable()/update(), for the
        // two non-money keys admin_contact_email and verification_note,
        // and all domain code reads config/trendstar.php and
        // config/referral.php instead. The rows were dead data that
        // looked like live settings, so they are no longer seeded.
        // Do NOT re-add money keys here; the locked values live in
        // config and are displayed (not edited) from there.

        $plans = [
            [
                'code' => 'brand_pro',
                'name' => 'Brand Pro',
                'price_minor' => 149900, // ৳1,499/month (locked, Profitability §4)
                'currency' => 'BDT',
                'billing_period' => 'monthly',
                'perks' => ['featured_campaign', 'search_top', 'roi_dashboard'],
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
                // Code matches the domain enum value (WS-3 G7b): it was
                // 'sponsor_premium_niche', which no code ever produces.
                // Note: an already-seeded database keeps the old-code row
                // as an orphan; the plan table is not read by domain code.
                'code' => 'sponsor_premium',
                'name' => 'Sponsor Premium',
                // Q1 decided by the owner 2026-12-06: ৳999/month.
                'price_minor' => 99900,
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
