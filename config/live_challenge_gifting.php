<?php

/*
|--------------------------------------------------------------------------
| TrendStar — Live Selling, Challenge Campaigns, Gifting / Seeding
|--------------------------------------------------------------------------
| Lane I values. These are ASSUMPTIONS from the Lane I build, not locked
| plan rules — the plan does not fix them, so they live here as clearly
| marked defaults the owner can confirm or change without touching code.
|
| Locked plan rules (30% cut, 10% cashback from the 2nd deal of the month,
| 7-day payout hold) stay in config/trendstar.php and are read by
| LaneIPayoutSplit with the same locked defaults as fallback.
*/

return [

    // Affiliate commission on a live session's promo-code / link sales when
    // the session sets no rate of its own. (Lane I assumption, not a plan rule.)
    'live_affiliate_default_rate_percent' => 10,

    // Challenge pools: the pool size (number of participants) must be
    // between these two numbers, inclusive. (Lane I assumption.)
    'challenge_min_participants' => 10,
    'challenge_max_participants' => 20,

    // Default top-3 prize split of the pool, in percent: 1st / 2nd / 3rd.
    // (Lane I assumption.)
    'challenge_default_prize_split' => [50, 30, 20],

    // A challenge entry's views only count inside this many days from its
    // submission. Views reported outside the window are ignored, never counted.
    'challenge_view_window_days' => 30,

    // Seeder shortlist for Paid work: score at least this, with at least
    // this many posted seedings. (Lane I assumption.)
    'seeder_shortlist_score' => 20,
    'seeder_shortlist_min_posts' => 2,

    // Seeder score points, recomputed from shipments on every transition.
    'seeder_score_points' => [
        'posted' => 10,
        'received' => 3,
        'shipped' => 1,
        'no_post' => -5,
        'lost' => -5,
    ],
];
