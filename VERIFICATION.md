# TrendStar Lane B — Verification (rebuilt 2026-12-06)

Rebuilt from `hidden_files/lane-b-report.md` + the Lane 3 draft
(`hidden_files/migrations-draft/`, 71 files) after the original Lane B
patch was lost in the VM restart. Base: Brief 1 applied on README-only
(`6dbc968`), static PHP 8.3.14, Composer 2.11-dev. No MariaDB on this VM —
SQLite only; **no MariaDB counts are claimed.**

## What was checked

| Check | Result |
|---|---|
| `php -l` on all Lane B files | **143 files, 0 failures** — 71 migrations + 64 new models + 1 seeder + 7 Brief 1 models (re-linted as present in the tree). (The lint loop's single FAIL line was an unmatched `0005*.php` glob pattern, not a file — no `0005*` migration exists.) |
| Duplicate relation-method scan over all 64 new models | 0 duplicates |
| FK-order check (generator) | **0 violations** — every FK target is a Brief 1 table or an earlier file in `000400`–`000470`. Deals ALTER (`000433`) runs after retainers (`000432`). |
| `composer install` (work dir, vendor inside work dir, gitignored) | exit 0 |
| `php artisan migrate --pretend` (fresh SQLite) | exit 0, 492 statements, ends at `000470` |
| `php artisan migrate` (fresh SQLite file) | **exit 0 — 77 migrations, 79 tables** (6 Brief 1 + 71 Lane B migrations; tables include Laravel's cache/jobs tables) |
| Schema spot checks on the migrated SQLite DB | users gained `full_name`, `nickname`, `default_mode`, `locale`, `country`, `deleted_at`; `deal_creators.currency` present; `bio_verifications.code_hash` present, no `code` column; `deal_deliverables` has `review_due_at` + `auto_approve_at`; `deals.platform_cut_minor` nullable; `referral_ledger`, `admin_settings`, `subscription_plans`, `wallet_ledger`, `notifications` all exist |
| `php artisan db:seed --class=TrendstarSettingsSeeder` | exit 0 — **13 admin_settings rows** (locked values only) + **3 subscription_plans** (`brand_pro` 149900, `creator_boost` 29900, `sponsor_premium_niche` price NULL) |
| `php artisan migrate:rollback` (full batch) | exit 0, 77 rolled back, migrations table empty, `referral_ledger` gone — all `down()` methods work on SQLite |
| `php artisan migrate` again after rollback | exit 0, 77 migrations |
| Brief 1 test suite (`vendor/bin/phpunit`, RefreshDatabase = migrate:fresh in :memory: SQLite, so Lane B migrations run under test) | **OK — 27 tests, 135 assertions** |
| `git apply --check` of `schema.patch` on a fresh Brief 1 tree | see below |

## Lane B fixes confirmed in the final set

- `deal_creators` money columns gained `currency CHAR(3) DEFAULT 'BDT'`.
- `bio_verifications.code` (plaintext) → `code_hash CHAR(64)` (SHA-256; plain code shown once, never stored).
- `deal_deliverables` gained `auto_approve_at` (upload + 48h) alongside `review_due_at` (72h).
- `referral_ledger` comment carries the locked split formula (first = half of
  decaying rate, position = remainder to 10% cap; 1st deal 5%+5%, 10th+ 0.5%+9.5%).

## Conflict resolutions encoded

- `users.name` canonical; `full_name` nullable extra, no rename.
- `deals.reference` kept; `uuid` nullable unique extra.
- `deals.brand_user_id` / `creator_user_id` win; profile FKs nullable, populated later.
- `platform_cut_minor` standard (Brief 1 `commission_minor` kept alongside, unify at merge).
- `avg_views_last_10` standard (Brief 1 `avg_views` kept alongside).
- New money columns on the deals ALTER are NULLABLE.
- Referral total cap 10% (`referral_ledger.total_referral_minor` ≤ 10%,
  `admin_settings.referral.cap_bps = 1000`); partner change NEVER resets decay
  (counter lives per-brand on `brand_profiles`); referral changes admin-only
  (`referral_partner_history.changed_by_admin_id` NOT NULL).

## Not verified (out of scope / unavailable)

- MariaDB: no MariaDB binaries on this VM — MySQL/MariaDB syntax (FK adds in
  ALTERs, unique indexes over NULLable columns) is standard Laravel and
  untested on a real MySQL server. Run the suite on MariaDB before live use.
- No live deploy, no live payment keys, no GitHub push, no Claude contact.
- The seeder is NOT wired into `DatabaseSeeder` (Brief 1's seeder untouched —
  patch is new-files-only). Run it explicitly:
  `php artisan db:seed --class=TrendstarSettingsSeeder`.
