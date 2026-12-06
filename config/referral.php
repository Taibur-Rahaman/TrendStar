<?php

/*
|--------------------------------------------------------------------------
| TrendStar hidden referral programme (Lane G)
|--------------------------------------------------------------------------
| All referral numbers live here. Locked by Profitability §2
| (2026-12-06): total referral per deal is CAPPED at 10% of the full
| deal amount, split between two tiers — never 10% + 10%.
|
| Enrolment bonus amount is UNDECIDED (owner decision pending).
| It defaults to 0; a row is still recorded so the trigger is testable.
| Do not guess a price here.
*/

return [

    // Total referral per deal, in basis points (1000 = 10% of the deal).
    'cap_bps' => 1000,

    // First referrer's decaying rate, in basis points, per COMPLETED deal
    // of the brand: 1000, 900, ..., 200, then 100 for life from deal 10.
    'decay_start_bps' => 1000,
    'decay_step_bps' => 100,
    'decay_floor_bps' => 100,

    // One-time bonus for the first referrer, on the brand's first
    // completed deal. UNDECIDED — placeholder only, see header.
    'enrollment_bonus_minor' => (int) env('REFERRAL_ENROLLMENT_BONUS_MINOR', 0),

    // Admin claim verification: name/phone match score needed to verify.
    'claim_score_threshold' => 80,

    // Payouts are recorded only (bKash/Nagad reference). No gateway call.
    // Ledger rows become payable after this hold, in days.
    'payout_hold_days' => 7,

    // Public share link base is the app URL: {app.url}/r/{code}.
    'code_prefix' => 'TS',
];
