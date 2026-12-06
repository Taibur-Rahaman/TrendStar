# Lane J — Triple Pay + Whitelisting + Creator Ladder + Bulk Hire + Trusted Pair + Ambassador Retainer

- **Lane:** J (rebuilt 2026-12-06 — the original patch was lost when a VM restart wiped /tmp; rebuilt from `hidden_files/lane-j-report.md`)
- **Base:** Brief 1 (HEAD 365a994), plus this lane only. No GitHub push, no Claude contact.
- **Status:** DONE — all features built, all tests pass.

## Verified results (produced by this rebuild, SQLite only)

- **Lane J tests: 27/27 pass, 168 assertions** (2 unit files, 7 feature files).
- **Full suite (Brief 1 + Lane J): 54/54 pass, 306 assertions** — no regressions.
- **Lint:** `php -l` clean on every PHP file (0 failures).
- **Pint:** clean. (Pint also fixed 2 pre-existing style issues in Brief 1 files — `app/Domain/Money/CommissionCalculator.php` phpdoc alignment and `config/auth.php` import ordering — so the patch is fully Pint-clean.)
- **Routes:** all 10 new routes resolve (`php artisan route:list`).
- **Command:** `trendstar:auto-approve-drafts` is registered and scheduled hourly (`0 * * * *`, verified with `php artisan schedule:list`).
- **Migration:** `2026_12_06_000570_create_lane_j_tables` runs clean on a real SQLite file.
- **Patch:** verified with `git apply --check` + full apply on a fresh worktree of the Brief 1 base — applies clean.

## Features

| Feature | What | Key rule enforced |
|---|---|---|
| Triple Pay | `TriplePayCalculator` (flat + per-1,000-views pro-rata + promo-code commission), `AffiliateTracker` (one code per creator per campaign; re-issue returns the existing code), `TriplePayEarning` ledger rows | **Promo codes NEVER appear in order history — only the final amount** (`OrderHistoryPresenter` is the single shaper; test asserts the code string is absent). Default commission 10% (1000 bps) when the brand sets none — the plan locks no rate, so this is a config placeholder. Pay is pro-rata per view: 999 views pay 999 minor, NOT 0. |
| Whitelisting (1-click, CORE) | `WhitelistingService`: licence requested in-order (platform, 30/60 days, exclusivity), `activate()` is the 1-click step, expiry = activation + duration | Fee +30–50% of deal base per 30 days (default 40% in config), part of the deal amount so the 30% cut applies. |
| Creator Ladder | `CreatorLadder`: Seed → Rising → Star → Ambassador from completed deals / TrendScore / on-time delivery / rating — NOT followers; history rows on change; `scopeLadderFirst` search ordering | Perks are **early campaign access + top search ONLY. Faster payout is NOT a perk at any level — the 7-day hold applies to every payout.** Stated in code, config comments, tests and docs. |
| Bulk Hire | `BulkHireService::hire()` — one campaign, one Deal per creator, separate `deal_deliverables` per creator | Minimum 5 creators (config); fewer rejected. Each deal flows through the normal escrow flow. |
| Auto-Approve (48h) | `AutoApproveDrafts` + `trendstar:auto-approve-drafts` (hourly) | Auto-approves 48h after submission if no review and no flag. Blocked by `deals.flagged_at` or any deliverable in `revision_requested`. Auto-approval still starts the 7-day payout hold. |
| Trusted Pair | `TrustedPairService`: trusted after 2 successful deals; `forBrand()` powers `GET /my-creators` ("My Creators" list, trusted first); `rebook()` clones the old brief in 1 tap | Clone keeps title, amount, campaign and deliverables; fresh reference, `awaiting_escrow`, `source=rebook`. |
| Ambassador Retainer | `RetainerService`: 3/6/12-month contracts, default 2 Reels + 1 Story/month, monthly fixed amount, category exclusivity; `billMonth()` idempotent | Each monthly billing creates one Deal (`source=retainer_month`) so the monthly amount counts as a deal for referral/cashback counting. A competing retainer in the same exclusive category is rejected. |

## New tables / columns

Migration `2026_12_06_000570_create_lane_j_tables.php` (renumbered from the
original `000400` — other rebuild lanes use different ranges, so Lane J keeps
its own block): `promo_codes`, `affiliate_sales`, `triple_pay_earnings`,
`whitelisting_licenses`, `creator_ladder_history`, `trusted_pairs`,
`retainers`, `retainer_billings`, `deal_deliverables`; plus
`campaigns.is_bulk_hire` + `auto_approve_hours`,
`creator_profiles.ladder_level` + `on_time_delivery_bps`,
`deals.flagged_at` + `source` + `retainer_id`. Config additions in
`config/trendstar.php` (all Lane J numbers in one place). 10 routes, 1 Blade
view (`brands/my-creators.blade.php`, English only), 6 controllers, 10
domain classes, 9 models.

## Assumptions about Group C's interfaces (NOT rebuilt)

- Brief 1 keys everything on **user ids** (`deals.brand_user_id` /
  `creator_user_id`, `campaigns.user_id`); Lane J follows Brief 1: new
  tables reference user ids; only `creator_ladder_history.creator_profile_id`
  keeps the Lane 3 key.
- Group C owns the core deal flow: escrow funding, the 30% split / cashback
  counting (`MonthlyDealCounter` counts by `approved_at`, so retainer-month
  deals count once approved), milestone 50/50, disputes, payouts. Lane J only
  reads deal statuses (`draft_submitted`, `in_hold`, `awaiting_escrow`) and
  calls the existing `Deal::markApproved()` / `markDraftSubmitted()`.
- `CreatorLadderHistory` needs an explicit `$table = 'creator_ladder_history'`
  (Laravel would pluralise to `creator_ladder_histories`).
- Money is standardised on `platform_cut_minor` (per the merge report);
  Lane J does not compute the platform cut itself.

## Not built + why

- **Real Partnership Ad creation in Meta** — needs live Meta credentials and
  the creator's ad-account permission; licence record only.
- **Actual gateway charge for retainer auto-billing** — no live payment keys
  allowed; billing records the amount + Deal, charging is Group C's escrow flow.
- **View-count ingestion for the per-view leg** — the calculator exists;
  reading views from platform APIs belongs to the clipping/view-snapshot work.
- **Faster payout for higher ladder levels** — explicitly forbidden by the
  locked 7-day hold; not built on purpose.

## Files

- `config/trendstar.php` — Lane J config block (triple_pay, whitelisting, ladder, bulk_hire, trusted_pair, retainer)
- `database/migrations/2026_12_06_000570_create_lane_j_tables.php`
- `app/Models/` — PromoCode, AffiliateSale, TriplePayEarning, WhitelistingLicense, CreatorLadderHistory, TrustedPair, Retainer, RetainerBilling, DealDeliverable; plus Lane J additions to Deal, Campaign, CreatorProfile
- `app/Domain/TriplePay/` — TriplePayCalculator, AffiliateTracker, OrderHistoryPresenter
- `app/Domain/Whitelisting/` — WhitelistingService
- `app/Domain/Ladder/` — CreatorLadder
- `app/Domain/Hiring/` — BulkHireService, TrustedPairService
- `app/Domain/Retainers/` — RetainerService
- `app/Domain/Deals/` — AutoApproveDrafts, DealReference
- `app/Console/Commands/AutoApproveDraftsCommand.php`
- `app/Http/Controllers/` — MyCreatorsController, TriplePayController, WhitelistingController, BulkHireController, RetainerController, DealDeliverableController
- `resources/views/brands/my-creators.blade.php`
- `routes/web.php`, `routes/console.php` — 10 routes, hourly schedule
- `tests/Unit/` — TriplePayCalculatorTest, CreatorLadderTest
- `tests/Feature/` — TriplePayTest, WhitelistingTest, CreatorLadderFeatureTest, BulkHireTest, AutoApproveTest, TrustedPairTest, RetainerTest
