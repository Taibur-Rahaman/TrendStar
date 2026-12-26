<?php

/*
|--------------------------------------------------------------------------
| TrendStar locked business rules
|--------------------------------------------------------------------------
| Source: trendstar-plan.md (locked 2026-12-04 / 2026-12-06).
| Change these only when the plan changes. Code reads from here, never
| from hard-coded numbers. An admin may override the money values from
| /admin/settings/commission: overrides are stored in admin_settings and
| applied over these defaults at boot (CommissionSettings::applyOverrides),
| so the numbers below stay the defaults, not the live values.
*/

return [

    // Brands pay nothing on top of the creator's rate.
    'brand_fee_percent' => 0,

    // TrendStar keeps this share of every deal amount (base rate + add-ons).
    'creator_commission_percent' => 30,

    // Cashback to the creator, only from the Nth completed deal in a calendar month.
    'monthly_cashback_percent' => 10,
    'cashback_from_deal_number' => 2,

    // Calendar months are counted in this timezone, not UTC.
    'business_timezone' => env('TRENDSTAR_BUSINESS_TIMEZONE', 'Asia/Dhaka'),

    // WS-4 hands-off ops: the daily health check (`trendstar:health-check`).
    // health_log_path overrides the error-log file the check reads
    // (default: storage/logs/laravel.log). Null = default.
    'ops' => [
        'health_log_path' => env('TRENDSTAR_HEALTH_LOG_PATH'),
    ],

    // Escrow-lite: money is held after approval for this many days, then released.
    'payout_hold_days' => 7,

    // Brands must review a submitted draft within this window.
    'draft_review_hours' => 72,

    // A draft with no flags auto-approves after this many hours without a response.
    // WS-5C §5.7 (PM decision): same 72h as the review window — the old 48h
    // auto-approve contradicted the 72h review window.
    'draft_auto_approve_hours' => 72,

    // Blind reviews publish together when both are in, or after this many
    // days for a single review. Interpretation (no number in the plan):
    // 14 days.
    'review_reveal_days' => 14,

    'default_currency' => env('TRENDSTAR_CURRENCY', 'BDT'),

    // Connected social stats (Lane K). OAuth is optional and read-only.
    'social' => [
        // Sandbox fixture client until real Meta / Google / TikTok apps exist.
        // M4: OFF by default — sandbox tokens must be explicitly enabled and
        // only ever work in local/testing environments (see
        // OAuthConnectService::isSandbox()). Production must never accept a
        // self-asserted "connected" account.
        'sandbox' => (bool) env('TRENDSTAR_SOCIAL_SANDBOX', false),
        // Tokens expire after this many days; reconnect reminders start before that.
        'token_expiry_days' => 60,
        'reconnect_reminder_days' => 7,
    ],

    // TrendScore (Lane K). Weights are STARTING VALUES for the owner/admin
    // to tune — explicitly NOT locked truth. Followers are not an input.
    'trend_score' => [
        'weights' => [
            'views_per_taka' => 40,
            'on_time_rate' => 30,
            'revision_rate' => 20,
            'pair_history' => 10,
        ],
        'views_per_taka_benchmark' => 10, // views per BDT 1 = full marks
        'fake_view_score_cap' => 40, // clipping fake-view flag caps the score here
        'minimum_deals_for_public_score' => 3, // fewer = provisional
    ],

    // Clipping pay-per-view (Lane F). Floor values are placeholders pending
    // Admin-set values (plan open question Q13); food default BDT 12/1k.
    'clipping' => [
        'window_days' => 30,
        'rate_floors_minor' => [
            'default' => 1200, // BDT 12 per 1,000 views
            'food' => 1200, // BDT 12 per 1,000 views
        ],
        'max_video_kb' => 102400, // 100 MB video upload cap
    ],

    // UGC Library (Lane F).
    'ugc' => [
        'max_video_kb' => 102400, // 100 MB video upload cap
        'max_thumbnail_kb' => 5120, // 5 MB thumbnail upload cap
    ],

    // Bio-code verification (Brief 4 §C, locked).
    'bio_code' => [
        'validity_minutes' => 15,
        'max_checks' => 10,
        'recheck_days' => 90,
        'code_prefix' => 'TS-',
    ],

    // Guarantee (merge-locked): covers the FIRST deal of a brand↔creator
    // PAIR, not the brand's first deal platform-wide. A replacement is only
    // available on that first pair deal.
    'guarantee' => [
        'enabled' => true,
        'scope' => 'pair',
    ],

    // WS-6 referral money (PLAN.md §5.1): total capped at 20% of the deal
    // amount. First referrer: 10% on the brand's first completed deal,
    // then 1% flat for life. Position holder: flat 10% every deal.
    // Absent tier is not reallocated. Mirror of config/referral.php.
    'referral' => [
        'total_cap_bps' => 2000,
        'first_deal_bps' => 1000,
        'later_deal_bps' => 100,
        'position_bps' => 1000,
    ],

    // Homepage categories, in display order.
    'categories' => [
        'beauty' => 'Beauty',
        'food' => 'Food',
        'tech' => 'Tech',
        'fashion' => 'Fashion',
        'fitness' => 'Fitness',
        'travel' => 'Travel',
        'home' => 'Home & Living',
        'gaming' => 'Gaming',
    ],

    /*
    |--------------------------------------------------------------------------
    | Subscriptions (locked 2026-12-06)
    |--------------------------------------------------------------------------
    | Brand Pro and Creator Boost are monthly fees in minor units (poisha).
    | Sponsor Premium is ৳999/month (99,900 minor), set by the owner
    | 2026-12-06 — price_undecided is false. Never guess a price here.
    | Subscription money is never a deal: no 30% commission, no referral,
    | TrendStar keeps 100% of the fee.
    */
    'subscriptions' => [
        // Self-serve subscribe/renew gate (2026-12-26): billing is still
        // the NullBillingGateway stub (no real money moves), so paid
        // subscriptions must not activate for free. Default OFF =
        // manual only (admin grant still works, existing active
        // subscriptions untouched). Turn ON only when a real billing
        // gateway (Paddle/Polar MoR) is wired and verified live.
        'self_serve_enabled' => (bool) env('TRENDSTAR_SUBSCRIPTIONS_SELF_SERVE_ENABLED', false),

        'brand_pro' => [
            'label' => 'Brand Pro',
            'price_minor' => (int) env('TRENDSTAR_BRAND_PRO_PRICE_MINOR', 149900),
            'currency' => 'BDT',
            'interval' => 'monthly',
            // Perks must have code behind them (WS-3 G6): "Priority
            // shortlist" was removed — no ordering implements it, and the
            // page must not promise what the product does not do.
            'perks' => [
                'Featured campaigns',
                'Search priority',
                'Analytics and ROI dashboard',
            ],
        ],
        'creator_boost' => [
            'label' => 'Creator Boost',
            'price_minor' => (int) env('TRENDSTAR_CREATOR_BOOST_PRICE_MINOR', 29900),
            'currency' => 'BDT',
            'interval' => 'monthly',
            'perks' => [
                'Search priority',
                'Featured profile',
                'Shown first in new campaign matches',
            ],
        ],
        'sponsor_premium' => [
            'label' => 'Sponsor Premium',
            'price_minor' => (int) env('TRENDSTAR_SPONSOR_PREMIUM_PRICE_MINOR', 99900),
            'price_undecided' => false,
            'currency' => 'BDT',
            'interval' => 'monthly',
            'perks' => [
                'Smart Match creator suggestions',
                'Primary and adjacent niche groups',
            ],
        ],
    ],

    // A creator at or above this TrendScore is "Top" and appears in sponsor
    // suggestion lists for free, without any paid membership.
    'top_trend_score' => (int) env('TRENDSTAR_TOP_TREND_SCORE', 80),

    /*
    |--------------------------------------------------------------------------
    | Adjacent niches (Sponsor Premium)
    |--------------------------------------------------------------------------
    | For each primary niche key, the niche keys that count as adjacent.
    | A key matches a creator by category OR by niche label, so keys need
    | not be categories: "diy" matches the "DIY" niche label, "home"
    | matches the "Home & Living" label and the home category.
    | Example from the plan: a kitchen-item sponsor (primary food) also
    | sees home, diy and productivity creators.
    */
    'niche_map' => [
        'food' => ['home', 'diy', 'productivity'],
        'beauty' => ['fashion', 'fitness', 'home'],
        'tech' => ['gaming', 'productivity', 'home'],
        'fashion' => ['beauty', 'travel', 'fitness'],
        'fitness' => ['food', 'travel', 'beauty'],
        'travel' => ['food', 'fashion', 'home'],
        'home' => ['food', 'diy', 'beauty'],
        'gaming' => ['tech', 'travel', 'productivity'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Lane J — Triple Pay, Whitelisting, Creator Ladder, Bulk Hire,
    | Trusted Pair, Ambassador Retainer
    |--------------------------------------------------------------------------
    | Every Lane J number lives here, in one place. Rates marked
    | "placeholder" are NOT locked by the plan — they are config defaults
    | the admin "Commission rules" screen can later move to the database.
    */

    // Triple Pay: flat fee + per-view pay + promo-code commission.
    'triple_pay' => [
        // Default affiliate commission when a brand sets none, in basis
        // points. 1000 bps = 10%. Placeholder — the plan locks no rate.
        'default_affiliate_commission_bps' => 1000,
        // Per-view pay, in minor units per 1,000 views. Pay is pro-rata
        // per view (999 views pay 999 minor at 1,000 minor / 1,000 views,
        // never 0). Placeholder — the plan locks no rate.
        'view_rate_minor_per_thousand' => 1000,
    ],

    // Whitelisting (1-click): a brand pays extra to run the creator's
    // content as a Partnership Ad. The fee is part of the deal amount,
    // so the 30% platform cut applies to it.
    'whitelisting' => [
        'platforms' => ['instagram', 'facebook', 'tiktok', 'youtube'],
        'durations_days' => [30, 60],
        // Fee per 30 days, as a percent of the deal base. Default 40%,
        // inside the locked 30–50% range. A 60-day licence costs twice
        // the 30-day fee.
        'fee_percent_per_30_days' => 40,
        'fee_percent_min' => 30,
        'fee_percent_max' => 50,
    ],

    // Creator Ladder: Seed -> Rising -> Star -> Ambassador. Levels come
    // from completed deals, TrendScore, on-time delivery and rating —
    // NEVER from follower counts.
    'ladder' => [
        'levels' => ['seed', 'rising', 'star', 'ambassador'],
        // Minimums to reach each level (seed needs none).
        'thresholds' => [
            'rising' => ['completed_deals' => 3, 'trend_score' => 40, 'on_time_delivery_bps' => 9000, 'rating' => 4.0],
            'star' => ['completed_deals' => 10, 'trend_score' => 60, 'on_time_delivery_bps' => 9500, 'rating' => 4.5],
            'ambassador' => ['completed_deals' => 25, 'trend_score' => 80, 'on_time_delivery_bps' => 9800, 'rating' => 4.8],
        ],
        // Perks are early campaign access + top search ONLY. Faster
        // payout is NOT a perk at any level — the 7-day hold applies to
        // every payout, at every ladder level.
        'perks' => ['early_campaign_access', 'top_search'],
        'faster_payout' => false,
    ],

    // Bulk Hire: one campaign, one Deal per creator.
    'bulk_hire' => [
        'minimum_creators' => 5,
    ],

    // Trusted Pair: a brand + creator become "trusted" after this many
    // successful deals together.
    'trusted_pair' => [
        'successful_deals_required' => 2,
    ],

    // Ambassador Retainer: fixed monthly contracts with category exclusivity.
    'retainer' => [
        'durations_months' => [3, 6, 12],
        'default_deliverables' => ['2 Reels', '1 Story'],
        'category_exclusivity' => true,
    ],
];
