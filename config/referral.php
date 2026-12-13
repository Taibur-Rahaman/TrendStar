<?php

/*
|--------------------------------------------------------------------------
| TrendStar hidden referral programme (WS-6 money model)
|--------------------------------------------------------------------------
| All referral numbers live here. Locked by PLAN.md §5.1 (WS-6):
| total referral per deal is CAPPED at 20% of the full deal amount.
| The first referrer earns 10% on the brand's FIRST completed deal,
| then 1% flat on every later completed deal for life (no decay).
| The position holder earns a flat 10% on every completed deal.
| An absent tier's share stays platform profit — never reallocated.
|
| The enrolment bonus is folded into the first deal's 10%: there is no
| separate bonus, so enrollment_bonus_minor is hard-locked to 0 below
| (not env-overridable) and is never payable on its own.
*/

return [

    // Total referral per deal, in basis points (2000 = 20% of the deal).
    'cap_bps' => 2000,

    // First referrer, in basis points: 10% on the brand's first completed
    // deal (deal_number 1) only, then 1% flat on every later deal.
    'first_deal_bps' => 1000,
    'later_deal_bps' => 100,

    // Position holder, in basis points: flat 10% on every completed deal.
    'position_bps' => 1000,

    // Folded into the first deal's 10% — no separate bonus is payable.
    // Hard-locked to 0; do not make this env-overridable.
    'enrollment_bonus_minor' => 0,

    // Admin claim verification: name/phone match score needed to verify.
    'claim_score_threshold' => 80,

    // Payouts are recorded only (bKash/Nagad reference). No gateway call.
    // Ledger rows become payable after this hold, in days.
    'payout_hold_days' => 7,

    // Public share link base is the app URL: {app.url}/r/{code}.
    'code_prefix' => 'TS',
];
