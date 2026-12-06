# Clipping pay-per-view + UGC Library (Lane F)

Rebuilt 2026-12-06 against the Brief 1 base (HEAD `365a994`). No GitHub push,
no Claude contact. Migration renumbered to `2026_12_06_000530` (the original
lane used `000400`; other rebuild lanes use different ranges).

## Clipping flow

1. Brand posts a campaign: video file or link + per-1,000-view rate + budget.
   Rate is validated `>=` the Admin floor for the category:
   `clipping_rate_floors` wins, else `config/trendstar.php` defaults
   (food default BDT 12 per 1,000 views = 1,200 minor). Admin sets floors via
   `POST /admin/clipping-rate-floors`. Floor values are placeholders pending
   Admin-set values (plan open question Q13).
2. Creator applies — only bio-verified creators (`creator_profiles.verification`
   = `bio_code` / `connected`). Unverified applicants are rejected.
3. Brand hires → `Deal` (`source=clipping`, amount = escrowed budget) +
   `ClippingDeal` (rate, category, video url/path).
4. Brand funds escrow → creator posts on their own page and submits the post
   link → the 30-day window starts at the post instant.
5. View snapshots (`api` / `manual` + `read_at`). Live tracking is NOT in scope.
6. Finalize (`clipping:finalize-due`, daily): counted views = latest in-window
   snapshot; earnings = views × rate / 1,000, capped at budget; 30% commission
   (`platform_cut_minor`, mirrored into Brief 1's `commission_minor`), 10%
   cashback from the creator's 2nd deal of the month (clipping counts toward
   the monthly count via Brief 1 `MonthlyDealCounter`); Deal → `in_hold`,
   payout release = +7 days.
7. Release (`payouts:release-due`, hourly): past-hold deals → `paid_out`,
   unless blocked.

## View-fraud guards

- 30-day window enforced in code (`ClippingEarnings::countedViews`);
  out-of-window snapshots are recorded but never counted.
- `video_deleted_at`: counting stops at deletion; deletion during the hold
  blocks release.
- `fake_view_flagged` (admin only, `POST /admin/clipping-deals/{id}/flag`):
  blocks finalize and release until cleared.

## UGC Library

- Creator upload: video + thumbnail, niche, length, non-exclusive price
  required, exclusive price optional and `>=` non-exclusive.
- Brand browse/search; sold-exclusive listings are hidden.
- Instant buy: `Deal` (`source=ugc_purchase`, 30% commission, 10% cashback
  from 2nd deal of the month — library sales count) + `UgcLicense` with
  `file_delivered_at` = now and a download URL. Exclusive buy marks the
  listing `sold`; further sales are refused. Download only for the buying
  brand. 7-day payout hold starts at purchase.

## Base-tree adaptation

Built against the Brief 1 tree, not the Lane 3 draft schema: Brief 1 deals
use `brand_user_id` / `creator_user_id` (no `brand_profile_id`), campaigns
have no `type` column (clipping campaigns use `is_clipping` + the
`clipping_*` columns), and there are no `escrow_holds` / `payouts` /
`wallet_ledger` / `admin_settings` / `bio_verifications` tables. Lane 3
additions made here: `clipping_deals.post_url` / `posted_at` /
`video_deleted_at` / `video_path`, and `clipping_rate_floors` (Lane 3 has no
floor table; Brief 1 has no `admin_settings` to hold it). UGC listings point
at `creator_user_id`, not the draft's `creator_profile_id`.

## Not built (and why)

- **No live payment/gateway charge, no real payout transfer.** Brief 1 has no
  gateway or money-movement tables; escrow/payout state lives on the `deals`
  row only. The gateway lane must charge at fund/buy, refund unspent
  clipping budget at finalize, and send bKash/Nagad payouts at release.
- **No live view tracking** — snapshots only, per plan.
- **No admin UI pages** for floors/flags — POST routes only; the admin
  dashboard lane owns the screens.
- **No `cashback_ledger` / `monthly_deal_counters` rows** — those tables exist
  only in the Lane 3 draft; cashback is recorded on `deals.cashback_minor`
  and counted via Brief 1 `MonthlyDealCounter`.
- **No bio-code re-check before payout** (Lane 3 column, no table in Brief 1)
  — the payout lane should add the 90-day / pre-first-payout re-check.
- **No referral handling** — hidden system owned by its own lane; no
  referral UI in brand/creator views.

## Tests

- `tests/Unit/ClippingEarningsTest.php` — 8 tests.
- `tests/Feature/ClippingFlowTest.php` — 10 tests.
- `tests/Feature/UgcLibraryTest.php` — 8 tests.
- Full suite target: 53 tests / 253 assertions (27 Brief 1 + 26 Lane F),
  SQLite `:memory:`.
