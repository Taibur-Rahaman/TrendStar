# Lane I — Live Selling / Page Takeover + Challenge Campaign + Gifting / Seeding

Rebuilt 2026-12-06 from `hidden_files/lane-i-report.md` after the original
lane patch was lost in the VM restart. New files only; no Brief 1 file is
touched.

## What it builds

### Live Selling / Page Takeover
- `LiveSessionService::schedule()` — date/time, product list, flat fee +
  affiliate rate, promo code, takeover instructions. Creates a Deal with
  source `live_takeover` on the escrow rail (brand fee 0%, guarantee
  applies); self-deals are blocked (the service checks, and Brief 1's
  `Deal` saving hook blocks them too).
- `markEscrowed()` — the seam for the payments lane: it records the escrow,
  it does not charge anything. `start()` / `completeWithReport()` /
  `cancel()`. Completing with a report (views / comments / sales + notes)
  is the brand's approval: it starts the 7-day payout hold on the deal and
  applies the cashback rule by the creator's deal number that month.
- `LiveAffiliateService::recordSale()` — promo-code / link commission at the
  session rate, creator net = commission minus the 30% cut, 7-day hold.
  `publicSummary()` returns final amounts only — never the promo code.

### Challenge Campaign
- `ChallengeService::createPool()` — hashtag / theme, 10–20 participants
  enforced, participation pay, entry deadline, default 50/30/20 top-3 prize
  split, pool escrowed upfront.
- `submitEntry()` — one video per creator, entries close at the deadline.
- `recordViews()` — views count only inside the 30-day window from
  submission; reports outside the window are kept as audit rows with
  `counted_views` 0 and never count.
- `judge()` — ranks by counted views, ties by earliest submission; top 3
  take the prize split, every participant is paid from the remainder,
  capped so prizes + participation never exceed the pool. Each payout
  becomes a `challenge_prize` Deal (30% cut + cashback rule + 7-day hold).
  There is no admin rank override.

### Gifting / Seeding
- `GiftingService::seed()` — product only. No cash, no Deal, no escrow.
- `transition()` — legal steps only: pending → shipped → received →
  posted / no_post / lost. `posted` requires a post URL.
- `SeederScoreService` recomputes the score from shipments on every
  transition (posted +10, received +3, shipped +1, no_post −5, lost −5;
  only the current status counts). Shortlisted for Paid at score ≥ 20
  with ≥ 2 posts (`SeederShortlistController`).

### Shared money
- `LaneIPayoutSplit` — 30% cut, 10% cashback only from the 2nd deal of the
  calendar month (Asia/Dhaka), 7-day hold. Reads `config('trendstar.*')`
  with the locked defaults as fallback.

## Files (39)

- `config/live_challenge_gifting.php`
- 6 migrations, renumbered `2026_12_06_000560`–`000565` (the original lane
  used 000400–000405; other rebuild lanes use that range, so this lane
  moved). They are additive on top of the Brief 1 schema: `deals.source`
  is added with a `hasColumn` guard, plus live sessions + products,
  affiliate sales, challenge pools / entries / view reports / prizes,
  gift shipments, seeder scores. No Lane 3 draft table is duplicated or
  edited.
- 9 models: `LiveSession`, `LiveSessionProduct`, `LiveAffiliateSale`,
  `ChallengePool`, `ChallengeEntry`, `ChallengeViewReport`,
  `ChallengePrize`, `GiftShipment`, `SeederScore`.
- 6 domain services under `app/Domain/LaneI/`.
- 5 controllers + 2 form requests; routes in
  `routes/live_challenge_gifting.php`; 4 Blade views (English only, no
  emoji); this doc.
- 19 feature tests: `LiveSellingTest` (5), `ChallengeCampaignTest` (6),
  `GiftingSeedingTest` (5), `LiveAffiliateTest` (3).

## Merge wiring (one line, deliberately NOT in the patch)

Add to `routes/web.php`:

```php
require __DIR__.'/live_challenge_gifting.php';
```

## Deviations from the original lane report

- **Views use `<x-app-shell>`, not `layouts.app`.** Brief 1 has no
  `layouts.app` view; its layout is the `x-app-shell` component (which
  wraps `x-layouts.base`). The views follow Brief 1 so they render.
- **Migrations renumbered 000560–000565** (see above) instead of
  000400–000405.
- **`deals.source` is added here** with a `hasColumn` guard, because the
  rebuild tree is Brief 1 only and no other lane has added it yet. If the
  schema lane already added `source`, this migration skips the alter.
- **Controllers confirmed against Brief 1's `User` model**: `brandProfile`
  and `creatorProfile` `HasOne` relations exist, so the merge-time check
  passes.
- **Services and tests use `forceFill`**, so Brief 1 `$fillable` / `$guarded`
  lists cannot break them.

## Assumptions (NOT locked plan rules — as the original lane stated)

- Live affiliate default rate 10% when a session sets no rate.
- Affiliate commission is subject to the same 30% cut.
- Seeder shortlist threshold: score ≥ 20 with ≥ 2 posts.
- Participation pay is capped by the pool remainder.
- Challenge judging ranks by counted views; no admin rank override.
- Challenge winners also receive participation pay (they participated).
- A live session's flat-fee split is first computed at schedule time with
  deal #1 (no cashback); the final split, with the cashback rule by deal
  number, is applied when the report is approved.

## Not built

- No payment-gateway calls (placeholders only); `markEscrowed()` is the
  seam for the payments lane.
- No live view-count API — views come from reports.
- No admin judge UI beyond the `judge` route.
- No referral UI anywhere.

## Tests

```bash
php artisan test --filter='LiveSellingTest|ChallengeCampaignTest|GiftingSeedingTest|LiveAffiliateTest'
```

Run after migrating. SQLite only on this VM (no MariaDB).
