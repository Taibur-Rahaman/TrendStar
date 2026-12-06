# Lane D — Brand CRM + Admin (rebuild)

Date: 2026-12-06. Lane: Group D (Brand CRM + Admin), TrendStar 1-day build.
Base: Brief 1 tree (upstream 365a994 + Brief 1 patch). This is a REBUILD:
the original Lane D patch was lost when a VM restart wiped /tmp, so this
lane was rebuilt from `hidden_files/lane-d-report.md` against a fresh
Brief 1 tree. Migrations are renumbered `2026_12_06_000510`–`000524`
(the original used `000400`–`000414`; other rebuild lanes use different
ranges).

## What was built

- **15 migrations** (`000510`–`000524`): connected_social_accounts,
  payout_methods, phone_verifications, bio_verifications, crm_issues,
  crm_issue_comments, crm_issue_history, disputes, reviews, escrow_holds,
  referral_ledger, referral_partner_history, admin_settings,
  admin_audit_logs, notifications. All follow the Lane 3 schema draft.
- **14 models**, **5 pure domain classes** (CrmIssueStatus, BioCodeService,
  DisputeWindow, ReferralSplit, PayoutIdentityCheck), **8 services**
  (CrmIssueService, BioVerificationService + BioProfileChecker +
  ApiBioChecker + ManualBioChecker, DisputeService, AdminAudit,
  ReferralLedgerService, CommissionSettings), **3 notifications**
  (database channel), **3 policies**, **14 controllers + Admin
  DashboardController extended with queue counts**, console command
  `trendstar:bio-recheck` (daily), **17 brand/creator routes + 30 admin
  routes**, **23 Blade views** (one more than the original 22 — the ledger
  row partial is kept as its own file), config sections, seeder.
- **Tests: 53 Lane D tests** (Unit 21, Feature 32) + fixture trait;
  full suite with Brief 1 targets 80 tests / 363 assertions (SQLite).

## Deviations from the Lane 3 draft (all three from the original lane)

1. **Bio code is hashed, never stored in plaintext.** The draft's `code`
   column is replaced by `code_hash` (SHA-256). The plain code is shown
   once (flash session) and never persisted.
2. **`screenshot_path` and `checked_via` added** to `bio_verifications`
   for the manual-review path.
3. **Two foreign keys dropped** because their target tables are not in the
   Brief 1 tree (columns kept nullable so a later lane can add the FK back):
   - `escrow_holds.deal_milestone_id` (no `deal_milestones` table yet).
   - `referral_ledger.referral_payout_id` (no `referral_payouts` table yet).

## Merge-locked change applied in this rebuild (overrides the original lane)

- **Guarantee scope is PAIR, not platform-wide.** The original lane read
  "first deal" as the brand's first non-cancelled deal on the platform.
  The merge report locks the pair reading: the Guarantee covers the first
  deal of a brand↔creator pair. `DisputeService::isFirstDealForPair()`
  implements this; a replacement is only available on that first pair
  deal. `config/trendstar.php` records `guarantee.scope = 'pair'`.

## Locked rules implemented

- CRM lifecycle open → in_progress → waiting → resolved → closed; closed
  never reopens; resolved may reopen to in_progress. Append-only history.
  Internal admin comments are never shown to brand/creator.
- Bio code `TS-XXXXX`, 15-minute validity, max 10 checks, re-check every
  90 days + before first payout. Badges: "Verified by Bio Code" vs
  "Connected" vs "Claimed". API checker is a wired stub reporting
  `not_configured` until keys + app review exist; manual screenshot +
  admin review is the working Day 1 path.
- Disputes only inside the 7-day hold; admin resolves refund / release /
  replacement (replacement is Guarantee-only). The 7-day hold is never
  shortened.
- Money settings are display-only: `CommissionSettings` rejects any locked
  money key, and every admin write is audit-logged.
- Referral split (locked 2026-12-06 00:08): total ≤ 10%, decaying
  10% → 1% (floor from the 10th deal), first = half the decaying rate,
  position = rest to cap, absent tier not reallocated, partner change
  never resets decay. This lane records the snapshot + admin-only
  ledger view / mark-paid only; it moves no money.
- The words "referral" and "ledger" never appear in any brand/creator
  view or controller (grep-verified).
- No live keys anywhere; `config/services.php` and `.env.example` carry
  meta/youtube/tiktok placeholders only.

## Open questions / not built

- **Live bio API polling** — Meta app review / Business Verification is a
  Day 2+ dependency; the checker is wired but reports `not_configured`.
- **OAuth connect flow** — tokens stay null; handles only.
- **Deal-creation wiring for the self-deal block** — no deal-create
  controller exists in Brief 1. `PayoutIdentityCheck::blocked()` is
  provided, tested, and used by the admin monitor's shared-identity flag;
  the deal-create flow should call it once it exists.
- **Live gateway / payout execution** — out of scope; placeholders only.
- **MariaDB suite run** — no MariaDB on this VM; SQLite only.
- **Live browser smoke test** — subagent has no live browser.

## How to verify

```bash
php -l on all new/changed PHP files
php artisan test            # full suite, SQLite :memory:
php artisan migrate --seed --class=CrmAdminDemoSeeder   # file SQLite smoke test
```
