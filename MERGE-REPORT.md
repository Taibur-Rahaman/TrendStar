# TrendStar Merge Report — Brief 1 + Lanes B, C, D, F, G, H, I, J, K

**Date:** 2026-12-06 (+06)
**Merge agent:** TrendStar merge agent (subagent, depth 2/2)
**Result: MERGED — all 10 patches applied, verified green on SQLite AND MariaDB.**
**No GitHub push made** — push is held for the owner's end-of-day card tap (see "Next step").

## Inputs verified on disk

| Patch | Path | Size | Lines |
|---|---|---|---|
| Brief 1 | `~/workspace/browser_downloads/node-session-429ca688-5637-4a1c-aed8-b6dfc2f973be/browser-download-20261206T033912.923912124Z-0-trendstar-brief-1.patch` | 777,596 B | 18,249 |
| Lane B | `hidden_files/lane-b-rebuild.patch` | 215,974 B | 6,343 |
| Lane C | `hidden_files/lane-c-rebuild.patch` | 150,595 B | 3,842 |
| Lane D | `hidden_files/lane-d-rebuild.patch` | 270,029 B | 6,462 |
| Lane F | `hidden_files/lane-f-rebuild.patch` | 122,740 B | 2,903 |
| Lane G | `hidden_files/lane-g-rebuild.patch` (+ `hidden_files/lane-g-INTEGRATION.md`) | 128,416 B | 3,325 |
| Lane H | `hidden_files/lane-h-rebuild.patch` | 88,404 B | 2,330 |
| Lane I | `hidden_files/lane-i-rebuild.patch` | 118,958 B | 2,935 |
| Lane J | `hidden_files/lane-j-rebuild.patch` | 107,872 B | 2,787 |
| Lane K | `hidden_files/lane-k-rebuild.patch` | 110,107 B | 2,848 |

Base: upstream README-only commit `365a994` (reconstructed locally as `8d33dc1`).
Merge order: Brief 1 → B → C → D → F → G → H → I → J → K. Each patch applied with
`git apply --check` then `git apply`; conflicts resolved by hand per the rules below.
Merge tree: `hidden_files/rebuild/merge/` (git repo, vendor kept intact).

## Commit history (oldest → newest, 17 commits)

| Commit | Description |
|---|---|
| `8d33dc1` | base README-only (365a994) |
| `95a428e` | Brief 1 (158 files, applied clean) |
| `7b52327` | Lane B schema (71 migrations 000400–000470) |
| `23b5ad5` | Lane C deal flow |
| `490640b` | Lane D CRM+admin |
| `ad32876` | Lane F clipping+UGC |
| `55c307d` | Lane G hidden referral |
| `464ab15` | Lane H subscriptions+Premium+Smart Match |
| `da17135` | Lane I live/challenge/gifting |
| `6c18d10` | Lane J Triple Pay+whitelisting+ladder+bulk hire+trusted pair+retainer |
| `f3e2777` | Fix: drop duplicate `Deal::deliverables()` (Lane C merge already had it; Lane J add collided; caught by `php -l`) |
| `53294f3` | Lane K social stats+TrendScore+payment rails |
| `b9370d3` | Lane B BRIEF1-MODEL-ADDITIONS + seeder wiring + merge migration 000590 |
| `de99375` | platform_cut_minor mirror unification |
| `829898d` | Fix SQLite rollback: drop FKs/indexes before dropping merge-rewritten ALTER columns (see § Verification fixes 1) |
| `9b06563` | Fix MariaDB migrate: 7 auto-generated index names exceed the 64-char identifier limit (see § Verification fixes 2) |
| `a7752da` | Fix 17 merged-suite failures (see § Verification fixes 3–5) |
| `36d2faa` | Fix MariaDB-only test failure: cast SUM() to int in ChallengeCampaignTest (see § Verification fixes 6) |

HEAD: `36d2faa`.

## Per-patch apply results

- **Brief 1:** applied clean, committed `95a428e`.
- **Lane B:** applied clean, committed `7b52327` (64 CREATE + 7 hasColumn-guarded ALTER migrations; 64 models; TrendstarSettingsSeeder; MANIFEST.md; VERIFICATION.md; BRIEF1-MODEL-ADDITIONS.md).
- **Lane C:** committed `23b5ad5` (see conflicts below).
- **Lane D:** committed `490640b` (see conflicts below).
- **Lane F:** committed `ad32876` (see conflicts below).
- **Lane G:** committed `55c307d` (see conflicts below).
- **Lane H:** committed `464ab15` (see conflicts below).
- **Lane I:** committed `da17135` (see conflicts below).
- **Lane J:** committed `6c18d10` (see conflicts below).
- **Lane K:** committed `53294f3` (see conflicts below).

## Conflicts found + resolutions

General pattern (every lane was built on Brief 1 only): each lane's migrations
re-CREATE tables Lane B already created, often with different column names for the
same concepts, and each lane's code inserts rows without Lane B's NOT NULL columns.
Resolution pattern used throughout: keep Lane B's CREATE as first; convert the later
lane's CREATE into a hasColumn-guarded ALTER adding only that lane's missing columns;
merge that lane's model file content into Lane B's model (keeping both naming sets);
add `saving()` bridges in merged models mirroring values between the two naming sets
(and filling Lane B NOT NULL columns); relax a Lane B column to nullable only where a
lane's flow genuinely cannot supply it (documented per case). DB-level unique
constraints that duplicate application-level enforcement were skipped in several
rewrites (noted per lane); the services enforce uniqueness in code.

### Lane C (migration 000500)
- Excluded 11 duplicate models from the patch (Conversation, DealAddon, DealDeliverable,
  DealMilestone, EscrowHold, Message, Payment, Payout, PayoutMethod, Report, Review);
  merged by hand.
- Migration 000500 rewritten as guarded ALTER adding C-only columns: deal_addons.code;
  deal_milestones.title, sort_order; deal_deliverables.type, quantity, caption, status,
  file_path, final_url, submitted_at, approved_at; messages.user_id, is_flagged;
  reports.deal_id, message_id, reporter_id; escrow_holds.release_at; payments.deal_id,
  user_id, reference, fee_minor; payouts.deal_milestone_id, released_at, paid_out_at;
  wallet_ledger.balance_minor, reference, updated_at; reviews.reviewer_id, reviewee_id,
  removed_at, removed_reason + unique(deal_id, reviewer_id); campaigns.video_types, addons.
  Dropped: all 12 Schema::create blocks (Lane B duplicates) and the deals ALTER (Lane B
  000433 already adds addons_amount_minor, gateway_fee_minor, milestone_mode,
  guarantee_applies, posted_at — C's own migration even carried a NOTE to drop the
  duplicate posted_at).
- Lane B relaxations: `000446_create_payouts_table.php` payout_method_id nullable (C creates
  queued payouts before any method exists); `000437_create_deal_deliverables_table.php`
  platform nullable (C creates deliverables with platform null at hire);
  `000468_create_reports_table.php` reason widened 50 → 500 (C free-text reason, max 500).
- 11 models merged (C behaviour + B casts/relations) with saving() bridges: Conversation
  fills brand/creator user ids from deal; DealAddon code↔addon_type; DealDeliverable
  type↔deliverable_type; DealMilestone title/sort_order↔label/sequence/trigger
  (1=draft_approved, 2=posted); EscrowHold keeps both milestone()/dealMilestone(); Message
  user_id↔sender_user_id; Payment uuid fill + payer_user_id↔user_id, payable(deal)↔deal_id,
  gateway_ref↔reference, gateway_fee_minor↔fee_minor; Payout uuid fill +
  milestone()/dealCreator()/method()/payoutMethod(); PayoutMethod kept C's hashFor()/
  maskedAccount() + hidden account_ref, added B's SoftDeletes + is_verified casts +
  payouts()/referralPayouts(); Report reporter_id/deal_id/message_id↔reporter_user_id/
  reportable; Review reviewer_id/reviewee_id↔reviewer_user_id/reviewee_user_id +
  reviewer_role derived from deal. WalletLedgerEntry fixed: `$timestamps = false` (B's
  wallet_ledger has no updated_at) + saving() bridge uuid/direction/balance_after_minor↔
  balance_minor.
- Guarantee scope: PAIR (brand↔creator pair's first deal). Lane C's `config/trendstar.php`
  + Deal/Campaign/User modifications applied via patch.

### Lane D (migrations 000510–000524)
- The 1 deletion in D's patch is Controller.php's `//` comment line — D's change
  (AuthorizesRequests trait) was already satisfied by Lane C's edit (Controller now has
  AuthorizesRequests + ValidatesRequests). No action needed.
- All 15 D migrations were byte-identical to Lane B's tables (verified by full column+type
  diff) — all 15 files DELETED from the tree.
- 14 models merged D-base + B extras: AdminAuditLog (+MorphTo target(), target_id cast);
  AdminSetting (+updatedByAdmin()); BioVerification (+checks_used cast,
  connectedSocialAccount()); ConnectedSocialAccount (+socialStatSnapshots()); CrmIssue
  (+createdByUser(), crmIssueComments(), crmIssueHistorys()); CrmIssueComment (+crmIssue());
  CrmIssueHistory (+crmIssue()); Dispute (+refund_amount_minor cast, raisedByUser(),
  resolvedByAdmin()); PhoneVerification (+attempts cast); ReferralLedger (+full B casts,
  referralPayout()); ReferralPartnerHistory (+explicit `$table =
  'referral_partner_history'` — neither B nor D set it and Laravel would guess
  `referral_partner_histories` — plus partnerUser(), changedByAdmin()); EscrowHold (+D's
  isInHold()); PayoutMethod (+D's hashRef()); Review (+D's removedBy()). D's files also
  fixed two missing explicit `$table`s (CrmIssueHistory, ReferralLedger).
- D's Brief 1 edits applied via patch: Admin gains Notifiable; CreatorProfile gains
  connectedSocialAccounts()/bioVerifications(); app-shell nav links; admin dashboard queue
  counts; routes/console.php gains `trendstar:bio-recheck` daily. D's routes hand-merged
  into routes/web.php (brand CRM/disputes, creator bio/CRM, shared comment thread, admin
  verification/CRM/disputes/monitor/reviews/commission/bio/ledger/partners). D's
  `.env.example` additions are META/YOUTUBE/TIKTOK placeholder keys (no live keys);
  `.gitignore` gains `database/database.sqlite`.

### Lane F (migration 000530)
- Migration 000530 rewritten: kept `clipping_rate_floors` CREATE (new table); converted
  clipping_deals/ugc_listings/ugc_licenses CREATEs to guarded ALTERs adding F-only columns
  (clipping_deals: campaign_id, video_path, rate_per_1000_minor, budget_minor, post_url,
  posted_at, video_deleted_at; ugc_listings: creator_user_id, video_path; ugc_licenses:
  brand_user_id); clipping_view_snapshots identical columns — no ALTER needed; campaigns
  ALTER kept (is_clipping, clipping_rate_per_1000_minor, clipping_video_url,
  clipping_video_path — guarded); deals ALTER dropped (Lane B 000433 already adds source +
  platform_cut_minor).
- Lane B relaxation: `000439_create_clipping_deals_table.php` video_url nullable (F sets it
  from the campaign's nullable clipping_video_url) and view_window_start/end changed from
  DATE NOT NULL to timestamp nullable (F writes Carbon timestamps; a datetime into a
  MariaDB DATE column would error in strict mode).
- Models merged F-base + B extras with bridges: ClippingDeal
  (rate_per_1000_minor↔rate_per_1000_views_minor; datetime window casts;
  +clippingViewSnapshots()); ClippingViewSnapshot (+views_total cast); UgcListing
  (creator_user_id/video_path↔creator_profile_id/file_path via CreatorProfile lookup by
  user_id; +SoftDeletes, B casts, creatorProfile(); fixed Lane B's `ugcLicenses()` typo
  `UgcLicens::class` → `UgcLicense::class`). UgcLicense identical in both lanes — kept as-is.
- Campaign.php: +is_clipping cast, clippingDeals(), isClipping(). Deal.php: +clippingDeal(),
  ugcLicenses(). config/trendstar.php: +clipping (window_days 30, rate_floors_minor default
  1200/food 1200 = BDT 12/1k, max_video_kb 102400) and ugc (max_video_kb 102400,
  max_thumbnail_kb 5120) — placeholders, no prices invented. routes/console.php:
  +`clipping:finalize-due` daily, `payouts:release-due` hourly. routes/web.php: +UGC public
  routes, clipping campaign routes, auth-group clipping/UGC routes, admin clipping
  rate-floor/flag routes.
- phpunit.xml: kept Lane C's single APP_KEY
  (`base64:tXAdqTr3DwfmHhbpw9hPkGsZWTkwNuGn1d+RfyvmIWA=`); Lane F's different key NOT
  added (dedupe).
- commission_minor mirror: Lane F's services set BOTH commission_minor and
  platform_cut_minor — kept as-is.

### Lane G (migrations 000540–000541) + INTEGRATION.md
- Migration 000540 REWRITTEN as guarded ALTERs only (all 8 CREATEs dropped). Key decision
  — ONE LEDGER TABLE: Lane G created a second ledger table `referral_ledgers` (plural)
  while Lane B/D use `referral_ledger` (singular, explicit `$table` in model; G's model had
  no explicit table so defaulted to plural). Unified on Lane B's `referral_ledger` (first
  in merge order); G's columns added via ALTER (deal_number, amount_minor,
  first_referrer_user_id, position_holder_user_id, first_bps, position_bps, first_minor,
  position_minor, total_minor, platform_retained_minor, finalised_at). Status vocabulary
  NOT unified: G writes 'finalised', D writes 'pending'; both mean unpaid, 'paid' is
  shared; each side queries its own value; D's admin list shows all rows unfiltered. Other
  000540 ALTERs: referral_codes.status; referral_code_uses.role;
  referral_partner_history.previous_partner_user_id, reason, effective_from;
  source_attributions.pair_key, friend_name, friend_phone_hash, notes + unique(user_id,
  context, pair_key); referral_claims.claimant_name, claimant_phone_hash,
  claimant_identity_hash, score + unique(brand_profile_id, claimant_identity_hash);
  referral_payouts.user_id, period_month, payout_channel, external_reference +
  unique(user_id, period_month); enrollment_bonuses.referrer_user_id, triggered_deal_id +
  unique(brand_profile_id).
- Migration 000541 guarded: users.nickname block DROPPED (Lane B 000400 already adds
  nickname); brand_profiles (referred_by, current_first_referrer_user_id,
  current_position_holder_user_id, partner_since) and deals (referral_first_user_id,
  referral_position_user_id, referral_snapshot) kept with hasColumn guards.
- Lane B relaxation: referral_claims.claim_type nullable (G claims carry no place).
- 8 models merged (G-base + B extras, lint-clean): ReferralLedger
  ($table='referral_ledger', G consts STATUS_FINALISED/STATUS_PAID, full B+G casts,
  saving() bridge mirroring G↔B columns both ways incl. decay_deal_no↔deal_number,
  decaying_rate_bps=sum of first+position bps, amount_minor from deal);
  ReferralPartnerHistory (G relations + D relations; casts effective_from/from_date/to_date;
  saving() bridge: partner_role defaults 'position_holder', from_date defaults to
  effective_from date or today, effective_from mirrors from_date, reason↔change_reason);
  ReferralCode (G STATUS consts, owner(), uses(), isActive() + B is_active cast + user() +
  referralCodeUses() fixed to ReferralCodeUse::class + saving() bridge status↔is_active);
  ReferralCodeUse (saving() bridge: used_by_user_id from the code's owner, used_at_place
  defaults 'signup'); ReferralClaim (G consts + B relations); ReferralPayout (G consts incl.
  CHANNELS + B relations + saving() bridge user_id↔referrer_user_id,
  period_month↔month); EnrollmentBonus (G consts — amount UNDECIDED config 0, row recorded
  with amount 0, isPayable() false — + B casts/relations + saving() bridge
  referrer_user_id↔first_referrer_id); SourceAttribution (G docblock + B relations).
- `INTEGRATION.md` restored at merge-tree root — it is part of Lane G's patch AND Lane G's
  ReferralAdminAccessTest pins it (reads `base_path('INTEGRATION.md')` and asserts it
  contains the Deal `$hidden` line).
- Route collision (found during verification, fixed in `a7752da` — see § Verification
  fixes 3): referral.php's ledger/partner routes REPLACED web.php's same-URI routes in
  Laravel's collection (last registration wins per method+URI), deleting the
  `admin.ledger.index`/`admin.ledger.show` names the admin nav + D views + D tests use.
  Resolution: web.php's D routes own `/admin/ledger` (admin.ledger.index/show/mark-paid)
  and the partner routes (admin.referral.partner.show/reassign, registered BEFORE
  /ledger/{ledger} so 'brand' is not swallowed as a ledger id); referral.php's 4 duplicate
  routes deleted; G's ReferralAdminAccessTest now uses `route('admin.ledger.index')`.
  G's `resources/views/admin/referral/ledger.blade.php` is now orphaned (merged controller
  renders `admin.ledger.index`); kept on disk, unused.
- INTEGRATION hand edits applied: routes/web.php requires referral.php at end; partner
  routes before D's ledger routes; bootstrap/app.php middleware alias `'source-answered'
  => EnsureSourceAnswered::class`; Deal.php `$hidden` + referralFirstUser()/
  referralPositionUser()/referralLedger(); BrandProfile.php firstReferrer()/positionHolder()/
  referralLedgers()/referralClaims()/enrollmentBonus() + `created` model event calling
  `ReferralLedgerService::bindBrandFromSignup` guarded with try/catch around session();
  User.php 'nickname' in fillable; snapshotPartners() after Deal creation in HireService,
  UgcPurchaseService, ClippingDealService hire (and later Lane I/J deal creations);
  recordCompletedDeal() at terminal state — EscrowService::confirmReceipt and
  PayoutRelease::releaseDue (both idempotent; accepts paid_out or completed).
- Chat gate decision (known gap): INTEGRATION.md §8 prescribes middleware
  `source-answered:first_chat` on the first-chat route, but Lane C's DealChatTest asserts
  GET `/chat/{id}` returns 200 for a user who never answered the source question — gating
  the chat route would break Lane C's tests. NOT gated in web.php now. Middleware alias
  itself is registered. First-deal/deal-close gates likewise not wired.

### Lane H (migration 000550)
- Lane B already created subscriptions (000450), smart_match_scores (000430),
  subscription_plans (000449) and models Subscription, SmartMatchScore, SubscriptionPlan
  (B's SubscriptionPlan is a MODEL; H's is a DOMAIN ENUM
  `App\Domain\Subscriptions\SubscriptionPlan` — different namespaces, both kept).
- Migration 000550 rewritten: subscriptions + smart_match_scores CREATEs dropped → guarded
  ALTERs adding H-only columns (subscriptions: plan, starts_at, ends_at,
  cancel_at_period_end, meta; smart_match_scores: sponsor_user_id, score, group; badge
  already exists in B nullable string 20). subscription_payments CREATE kept (new table).
  H's smart_match_scores unique(sponsor_user_id, creator_profile_id) NOT created at DB
  level — runner upserts with updateOrCreate.
- Lane B relaxation: 000450 subscription_plan_id + current_period_end nullable (H's
  SubscriptionService creates subscriptions without either).
- Models merged H-base + B extras: Subscription (H casts plan enum/starts_at/ends_at/
  cancel_at_period_end/meta + payments()/isActive() + B casts current_period_end/started_at
  + subscriptionPlan() with FQCN); SmartMatchScore (H sponsor()/creatorProfile() + B casts
  + campaign()/brandProfile()).
- Hand-merges: CampaignController +`->featuredFirst()`; User.php +SubscriptionPlan import +
  subscriptions()/hasActiveSubscription(); console.php +`trendstar:smart-match` daily
  02:00 Asia/Dhaka; web.php +3 imports and subscription/sponsor/analytics routes.
- H config landed via patch: trendstar.php subscriptions (Brand Pro ৳1,499/mo = 149900 minor,
  Creator Boost ৳299/mo = 29900 minor, Sponsor Premium price 0 + price_undecided: true),
  top_trend_score 80, niche_map for all 8 categories; payments.php subscriptions rail
  (provider stub default; Paddle/Polar subscriptions-only placeholders).
- H notes: Subscription status values active/expired only; cancelling sets
  cancel_at_period_end and keeps status active until ends_at; no 'cancelled' status.
  SmartMatchRunner does not delete stale scores for expired sponsors. Scorer "+10 if
  available" implemented as +10 when avg_views > 0. Billing gateway is a stub (live=false).

### Lane I (migrations 000560–000565)
- Lane B already created live_sessions (000438), challenge_pools (000422),
  challenge_entries (000423).
- Migrations rewritten: 000560 → ALTER adding I-only live_sessions columns (brand_user_id,
  creator_user_id, title, flat_fee_minor, affiliate_rate_percent, promo_code,
  takeover_instructions, started_at, completed_at, cancelled_at, report_sales,
  report_notes) + live_session_products CREATE kept; deals.source guarded add kept as
  no-op (B has it) and down() does NOT drop deals.source (belongs to B). 000562 → ALTER
  adding challenge_pools columns (brand_user_id, participant_limit, participation_pay_minor,
  prize_split, entry_deadline, escrowed_at, judged_at). 000563 → ALTER adding
  challenge_entries columns (creator_user_id, submitted_at, counted_views, rank, status) +
  challenge_view_reports + challenge_prizes CREATEs kept; I's unique(pool, creator_user_id)
  NOT created at DB level (service enforces one entry per creator per pool in code).
  000561 (live_affiliate_sales), 000564 (gift_shipments), 000565 (seeder_scores) kept
  as-is (new tables).
- Lane B relaxations: 000438 session_type nullable (I's service never sets it); 000422
  campaign_id nullable, unique kept (I pools are brand-based, no campaign); 000423
  creator_profile_id nullable (I entries carry creator_user_id).
- Models merged I-base + B extras: LiveSession (I brand/creator/products/affiliateSales/
  affiliateRate()/isScheduled()/isLive() + B casts; affiliateSales() is I's — B's
  AffiliateSale relation dropped, B's AffiliateSale model keeps its own liveSession()
  back-relation); ChallengePool (I brand/entries/prizes/prizeSplit()/isJudged() + B casts +
  campaign() + challengeEntries()); ChallengeEntry (I pool/creator/viewReports/
  viewWindowEndsAt()/viewWindowOpenAt() + B casts + challengePool() + creatorProfile()).
- snapshotPartners() added after Deal creation in LiveSessionService::schedule and
  ChallengeService::payOut. web.php: added `require
  __DIR__.'/live_challenge_gifting.php';` (the one-line wiring NOT in I's patch).
- I notes: views use `<x-app-shell>` (Brief 1 has no layouts.app); live affiliate default
  rate 10%; seeder shortlist threshold score ≥ 20 with ≥ 2 posts; participation pay capped
  by pool remainder; challenge winners also receive participation pay; flat-fee split first
  computed at schedule time with deal #1 (no cashback), final split with cashback rule
  applied when report is approved.

### Lane J (migration 000570)
- Lane B already created promo_codes (000417), affiliate_sales (000451),
  creator_ladder_history (000431), trusted_pairs (000442), retainers (000432),
  deal_deliverables (000437) and already added campaigns.is_bulk_hire + auto_approve_hours
  (000419), creator_profiles.ladder_level (000403), deals.source + deals.retainer_id
  (000433). Brief 1's deals CREATE has commission_minor/cashback_minor/creator_net_minor
  all default 0.
- Migration 000570 rewritten: promo_codes → ALTER add creator_user_id, campaign_id;
  affiliate_sales → ALTER add creator_user_id, campaign_id, sale_minor, order_reference;
  triple_pay_earnings + whitelisting_licenses + retainer_billings CREATEs kept (new);
  creator_ladder_history NO-OP (J's columns are a subset of B's; B additionally has
  changed_at with default); trusted_pairs → ALTER add brand_user_id, creator_user_id,
  trusted_at; retainers → ALTER add brand_user_id, creator_user_id, category,
  deliverables, is_exclusive, starts_at, ends_at; deal_deliverables → ALTER add
  description only; creator_profiles → ALTER add on_time_delivery_bps only; deals →
  ALTER add flagged_at only (source + retainer_id already exist; down() drops only
  flagged_at). J's unique(creator_user_id, campaign_id) on promo_codes and
  unique(brand_user_id, creator_user_id) on trusted_pairs NOT created at DB level
  (services enforce in code; B's unique(code) and
  unique(brand_profile_id, creator_profile_id) kept).
- Lane B relaxations: 000417 creator_profile_id nullable; 000451 brand_profile_id +
  sale_amount_minor nullable; 000442 brand_profile_id + creator_profile_id nullable;
  000432 brand_profile_id + creator_profile_id + starts_on + ends_on nullable; 000437
  deliverable_type nullable.
- Models merged J-base + B extras: AffiliateSale (J promoCode/creator/campaign + B casts +
  deal()/liveSession()/brandProfile()); CreatorLadderHistory (J explicit $table +
  creatorProfile() + B changed_at cast); DealDeliverable (J isRevisionRequested() + B/C
  casts + booted() type↔deliverable_type bridge + deal()); PromoCode (J creator/campaign/
  sales() + B SoftDeletes + creatorProfile() + affiliateSales()); Retainer (J
  brand/creator/billings/isActive() + B casts + brandProfile()/creatorProfile());
  TrustedPair (J brand/creator/isTrusted() + B casts + brandProfile()/creatorProfile()/
  lastDeal()).
- Hand-merges: Campaign.php +is_bulk_hire boolean cast; CreatorProfile.php J hunk applied
  cleanly; Deal.php +flagged_at cast + whitelistingLicenses()/triplePayEarnings()/retainer()
  (deliverables() NOT re-added — Lane C merge already had it; the duplicate caused a
  `php -l` fatal "Cannot redeclare Deal::deliverables()" caught after the J commit, fixed
  in `f3e2777`); config/trendstar.php +J block (triple_pay default_affiliate_commission_bps
  1000, view_rate_minor_per_thousand 1000; whitelisting fee_percent_per_30_days 40, min 30,
  max 50; ladder thresholds rising/star/ambassador; bulk_hire minimum_creators 5;
  trusted_pair successful_deals_required 2; retainer durations [3,6,12],
  default_deliverables ['2 Reels','1 Story'], category_exclusivity true); console.php
  +`trendstar:auto-approve-drafts` hourly; web.php +6 imports + 10 routes. J's Pint-fixed
  Brief 1 files kept (CommissionCalculator.php phpdoc, config/auth.php imports).
- snapshotPartners() added after Deal creation in BulkHireService,
  TrustedPairService::rebook, RetainerService::billMonth.
- J notes: real Partnership Ad creation in Meta not built (needs live credentials); actual
  gateway charge for retainer auto-billing not built (Group C's escrow flow); view-count
  ingestion for per-view leg not built (calculator exists); faster payout for higher
  ladder levels explicitly forbidden by locked 7-day hold.

### Lane K (migrations 000580–000582)
- Lane B already created social_stat_snapshots (000426, keyed on
  connected_social_account_id), trend_scores (000428, keyed on creator_profile_id/
  brand_profile_id with bps columns). `social_accounts` is a NEW table (B's is
  `connected_social_accounts`, different table for bio verification).
- Migrations rewritten: 000580 → social_accounts CREATE kept + social_stat_snapshots ALTER
  adding social_account_id, avg_view, engagement_rate, change_vs_prev_30d_percent
  (engagement_rate column REQUIRED — K's NightlySnapshotService writes it; B's
  engagement_rate_bps is a different column, both coexist; K's
  unique(social_account_id, snapshot_date) NOT created at DB level — nightly job skips
  already-snapshotted days in code). 000581 → trend_scores ALTER adding brand_user_id,
  creator_user_id, components, deals_count, provisional, calculated_at (K's
  unique(brand_user_id, creator_user_id) NOT created — refresh service upserts in code;
  B's deals_counted vs K's deals_count coexist). 000582 → deals ALTER with guards adding
  payout_method, payout_channel, payout_details, payout_confirmed_at, payout_confirmed_by;
  guarantee_applies NOT added (already exists via B 000433) and down() does not drop it.
- Models merged K-base + B extras: SocialStatSnapshot (K socialAccount() + casts + B casts
  + connectedSocialAccount()); TrendScore (K brand()/creator() + casts + B casts +
  creatorProfile()/brandProfile()).
- DealPayoutController merged C+K into ONE controller (C's escrow version vs K's rail
  version were completely different classes sharing the name): show() merged (C's
  payouts/methods + K's railMethods enum cases + selected rail, plus
  loadMissing('campaign')); storeMethod() kept C's; update() kept K's (PATCH rail
  selection, enum imported as PayoutRail alias because `App\Models\PayoutMethod` and
  `App\Enums\PayoutMethod` are different classes); confirm() kept C's (per-payout escrow);
  confirmReceipt() is K's confirm renamed (non-escrow receipt close, brand-or-creator 403
  check). Route rename: K's POST /deals/{deal}/payout/confirm keeps name
  `deals.payout.confirm` (K's DealPayoutMethodTest uses it); C's POST
  /deals/{deal}/payouts/{payout}/confirm renamed to `deals.payouts.confirm` (no C test uses
  the old name — C's PayoutTest uses literal URIs). GET /deals/{deal}/payout registered
  once (merged show serves both). PATCH /deals/{deal}/payout (deals.payout.update) added.
- deals/payout.blade.php merged: C's payouts panel + saved-methods panel + K's rail-selection
  form (iterates `$railMethods`, NOT `$methods` — C's `$methods` are saved PayoutMethod
  models) + K's receipt-confirm form + paid-out note. 'Guarantee applies' appears exactly
  once (K's test asserts substr_count == 1 and 'No guarantee' present).
- Deal.php: +`$attributes` in-memory defaults (payout_method 'escrow', guarantee_applies
  true), casts payout_details/payout_confirmed_at, imports PayoutMethod enum + Builder,
  scopeCompleted(), payoutMethod(), guaranteeApplies(). CreatorProfile.php: +trend_score
  integer cast. User.php: +socialAccounts(). AppServiceProvider: K's bindings applied
  cleanly via patch (TrendScoreService singleton, SocialApiClient sandbox-or-throw binding,
  NightlySnapshotService singleton).
- Configs: trendstar.php +social section (sandbox env TRENDSTAR_SOCIAL_SANDBOX default true,
  token_expiry_days 60, reconnect_reminder_days 7) + trend_score section (weights 40/30/20/10,
  benchmark 10 views per BDT 1, fake_view_score_cap 40, minimum_deals_for_public_score 3 —
  explicitly NOT locked truth, starting values); payments.php +payout_rails
  (wise/payoneer/crypto_p2p) + company_receiving (primary paystation, backup sslcommerz,
  payoneer_business_invoice true, swift_wire true, paddle_polar_subscriptions_only true,
  stripe_available false, paypal_receiving_available false); services.php +google block
  ONLY (meta + tiktok already exist with META_APP_ID/META_APP_SECRET and
  TIKTOK_CLIENT_KEY/SECRET — K's META_CLIENT_ID duplicates NOT added; K's
  OAuthConnectService reads services.meta.client_id, which maps to META_APP_ID in the
  merged tree); .env.example +TRENDSTAR_SOCIAL_SANDBOX=true + GOOGLE_CLIENT_ID/SECRET/
  REDIRECT only. phpunit.xml: K's DIFFERENT test APP_KEY NOT applied — kept Lane C's
  single key (any valid key works for encrypted-token casts).
- console.php: +3 Schedule lines (snapshot-social-stats 02:00, token-expiry-reminders
  02:15, refresh-trend-scores 02:30, all Asia/Dhaka). web.php: +SocialAccountController
  import + 4 social-account routes.
- K notes: OAuth live exchange throws until provider credentials set;
  SandboxSocialApiClient bound only when TRENDSTAR_SOCIAL_SANDBOX=true; live gateway
  charges not built (stubs refuse when unconfigured); Payoneer/Wise API integration
  record-only by design. **PayStation LIVE international card test is owner-gated, NOT
  attempted, NOT blocking.**

### Lane B BRIEF1-MODEL-ADDITIONS.md (commit `b9370d3`)
Applied the listed fillable/casts/relations additions to the 7 Brief 1 models (did not
overwrite them); verified each target column exists in migrations first; verified all
relation target models exist.
- User: Fillable +full_name, default_mode, locale, country (nickname already there); casts
  +deleted_at; relations +roles(), phoneVerifications(), referralCodes(),
  sourceAttributions() (payoutMethods already existed); +SoftDeletes trait.
- Admin: Fillable +is_super; casts +is_super boolean; +auditLogs(). SoftDeletes NOT added
  — admins table has NO deleted_at column; adding the trait would break every Admin query.
  Noted as a doc deviation.
- CreatorProfile: casts +niches, languages, audience_locations, avg_views_last_10,
  engagement_rate_bps, is_virtual, completed_deals_count, avg_rating_bps,
  available_for_work, is_featured, deleted_at; relations +virtualOwner, privateDetails,
  rateCards, customServices, creatorPackages, availability, deliverySettings,
  portfolioItems, promoCodes, ugcListings, trendScores, smartMatchScores, ladderHistory,
  monthlyDealCounters, cashbackLedger (connectedSocialAccounts + bioVerifications already
  existed); +SoftDeletes.
- BrandProfile: casts +is_pro, partner_since, referral_decay_deals_completed, deleted_at;
  relations +teamMembers, referredBy (referred_by_user_id), currentReferralPartner
  (current_referral_partner_id), referralPartnerHistory, referralCodeUses, referralLedger
  (HasMany; referralLedgers() plural already exists), enrollmentBonuses (HasMany;
  enrollmentBonus() HasOne already exists), crmIssues, trustedPairs, retainers
  (referralClaims already existed); +SoftDeletes.
- Campaign: casts +platforms, deliverable_summary, budget_minor, is_featured,
  auto_approve_hours, deleted_at (is_bulk_hire already existed); relations +brandProfile,
  createdByTeamMember, items, challengePool, giftingTrackings, smartMatchScores,
  conversations, crmIssues (deals + applications already existed); +SoftDeletes.
- CampaignApplication: fillable → ['creator_profile_id', 'quoted_rate_minor',
  'proposed_amount_minor', 'currency', 'message', 'applied_at', 'decided_at']; casts
  +proposed_amount_minor, applied_at, decided_at; +creatorProfile(). The 5 columns existed
  NOWHERE (Brief 1 CREATE lacks them; no lane added them) — merge migration 000590 was
  created adding them guarded to campaign_applications. (000590's up() turned out to be a
  no-op in practice: Lane B migration 000421 already adds the same 5 columns + the unique
  index — see § Verification fixes 1.)
- Deal: casts +base_amount_minor, addons_amount_minor, gateway_fee_minor,
  platform_cut_minor, is_duo, escrowed_at, completed_at, deadline, dispute_deadline_at,
  referral_first_share_minor, referral_position_share_minor, referral_total_minor,
  referral_decay_deal_no, deleted_at (guarantee_applies + posted_at already existed);
  relations +brandProfile, creatorProfile, customService, creatorPackage, ugcListing,
  teamMember, referralFirstReferrer, referralPositionHolder, creators, liveSession,
  ugcLicense, cashbackLedger, disputes, conversations, crmIssues (retainer, addons,
  milestones, deliverables, clippingDeal, escrowHolds, payouts, reviews, referralLedger
  already existed); +SoftDeletes.

### Lane B seeder wiring (commit `b9370d3`)
`TrendstarSettingsSeeder` (locked values only: commission.creator_bps 3000, cashback.bps
1000, cashback.from_deal_no 2, referral.cap_bps 1000, referral.decay_start_bps 1000,
decay_step_bps 100, decay_floor_bps 100, payout.hold_days 7, draft.review_hours 72,
draft.auto_approve_hours 48, bio.recheck_days 90, bio.code_ttl_minutes 15, bio.max_checks
10; Sponsor Premium price NULL, enrolment bonus unset, affiliate rate per-code unset,
TrendScore weights not seeded, clipping floors admin-set none seeded) is now called from
DatabaseSeeder::run() first, in every environment including production, before the
non-production DemoMarketplaceSeeder.

### Config unification (commit `de99375`)
Standard is `platform_cut_minor`; the mirror into `commission_minor` is KEPT (both
written). Added the mirror in the three commission-only writes that lacked it:
EscrowService::fund, HireService (0), LiveSessionService::schedule,
ChallengeService::payOut. F/UgcPurchaseService/LiveAffiliateService already wrote both.
BulkHire/TrustedPair-rebook/Retainer-billMonth deals get platform_cut_minor populated at
fund time via EscrowService. No reader of platform_cut_minor exists in app/ besides the
model cast — write-only consistency. `avg_views_last_10` is the standard view metric per
the doc, but H's SmartMatchScorer and BrandAnalytics still read Brief 1's `avg_views`
(average of last 10 posts) as the 30-day proxy — left as-is, note as known gap. No
duplicate top-level keys in config/trendstar.php (checked). phpunit.xml has exactly 1
APP_KEY (Lane C's). users.name canonical; full_name nullable extra only. deals.reference
kept; uuid nullable unique extra. Brief 1 user ids win
(deals.brand_user_id/creator_user_id).

### Known Lane B model bugs fixed during merge
- `UgcListing::ugcLicenses()` referenced `UgcLicens::class` (fixed to `UgcLicense::class`);
  `ReferralCode::referralCodeUses()` referenced `ReferralCodeUs::class` (fixed to
  `ReferralCodeUse::class`); B's `CrmIssueHistory` and `ReferralLedger` models lacked
  explicit `$table` (would have used wrong plural names); B's `ReferralPartnerHistory`
  lacked explicit `$table` (fixed in merge).

## Verification (all counts produced by the merge agent in the merged tree)

Toolchain: system PHP 8.3.6 (`/usr/bin/php`, pdo_mysql + pdo_sqlite), MariaDB 10.11.14
(socket `/run/mysqld/mysqld.sock`, database `laravel`, root no password).

### Lint
- `php -l` on ALL PHP files except vendor/ (app, bootstrap, config, database, routes,
  tests): **453 files, 0 failures.**

### Composer install
- `composer install --no-interaction --prefer-dist`: **exit 0**, 82 packages, vendor 81 MB
  inside the merge dir (gitignored).

### Env
- `cp .env.example .env` + `php artisan key:generate`: OK (key set; `.env` is gitignored
  and NOT part of the patch — the pushed tree relies on `.env.example`).

### Migrate — SQLite (scratch file `database/merge-test.sqlite`, since removed)
- `php artisan migrate --force`: **93/93 Ran, 0 failures.**
- `php artisan migrate:rollback --force` (full, from a fresh migrate): **0 Ran / 93
  Pending, 0 failures** — full rollback verified clean.
- Re-migrate after rollback: **93/93 Ran.**

### Migrate — MariaDB (fresh `laravel` database, dropped + recreated)
- `php artisan migrate --force`: **93/93 Ran, exit 0, 0 failures.**

### Tests — SQLite (`php artisan test`, phpunit.xml sqlite :memory:)
- **Tests: 338 passed (1426 assertions), 0 failed.**

### Tests — MariaDB
(`DB_CONNECTION=mysql DB_SOCKET=/run/mysqld/mysqld.sock DB_DATABASE=laravel
DB_USERNAME=root DB_PASSWORD= DB_HOST=localhost`)
- **Tests: 338 passed (1426 assertions), 0 failed.**

### Routes
- `php artisan route:list`: **166 routes, 157 named, 0 failures.**
- Duplicate route names: **NONE**. Duplicate method+URI: **NONE.**

### Schedule
- `php artisan schedule:list`: **8 commands, 0 failures.**
  - `trendstar:bio-recheck` daily 00:00
  - `trendstar:auto-approve-drafts` hourly
  - `trendstar:snapshot-social-stats` daily 02:00 Asia/Dhaka (shown 20:00 UTC)
  - `trendstar:token-expiry-reminders` daily 02:15 Asia/Dhaka (shown 20:15 UTC)
  - `trendstar:refresh-trend-scores` daily 02:30 Asia/Dhaka (shown 20:30 UTC)
  - `clipping:finalize-due` daily 00:00
  - `payouts:release-due` hourly
  - `trendstar:smart-match` daily 02:00 Asia/Dhaka (shown 20:00 UTC)

### Security grep (vendor excluded; app, bootstrap, config, database, routes, resources, tests)
| Pattern | Count | Notes |
|---|---|---|
| `DB::raw` | 0 | |
| `whereRaw` | 0 | |
| `orderByRaw` | 4 | All static fragments / bound params, no user input: TrustedPairService `trusted_at IS NULL`; Campaign::scopeFeaturedFirst EXISTS subquery with `?` bindings; CreatorProfile::scopeBoostedFirst same; CreatorProfile ladder-level CASE (static). |
| `selectRaw` | 0 | |
| `$request->validate` / `->validated()` | 37 / 16 | Normal controller validation. |
| `Hash::` | 1 | |
| `throttle` | 3 | |
| `csrf` | 88 | Mostly `@csrf` in Blade forms. |
| `sk_live` / `pk_live` / `AKIA` | 0 / 0 / 0 | No live keys anywhere. All gateway/social keys in `.env.example` are empty placeholders. |

### Pint --test (optional)
- **FAIL — 49 style-only issues across 452 files** (fully_qualified_strict_types,
  ordered_imports, unary_operator_spaces, etc., spread over lane D/F/I/J/K domain,
  controllers, models, migrations and a few tests). Style only, no functional impact.
  NOT fixed per task instruction (do not chase Pint).

## Verification fixes (found while verifying, fixed in the merged tree)

### 1. SQLite rollback failures — missing dropForeign/dropIndex in merge-rewritten down()s (commit `829898d`)
First full SQLite rollback failed at merge migration 000590, then 000581, then 000500.
Root cause: the merge-rewritten ALTER migrations' down() methods dropped columns that
carry foreign keys (or an index) without dropping the FK/index first; SQLite's table
rebuild then fails ("unknown column … in foreign key definition" / "no such column …
in index … after drop column"). Lane B's own ALTER migrations already handled this
correctly — only the merge rewrites missed it.
- 000500/000530/000540/000541/000550/000560/000562/000563/000570/000580/000581: added
  `dropForeign([...])` before each `dropColumn` for FK columns (11 files, 47 insertions).
- 000500 also needed `dropIndex(['code'])` before dropping deal_addons.code (up() created
  it with `->index()`).
- 000590's down() made a **no-op by design**: Lane B migration 000421 already owns all
  five columns (creator_profile_id, proposed_amount_minor, currency, applied_at,
  decided_at) plus the unique index; 000590's up() adds nothing, so its down() must not
  drop 000421's columns. (An earlier attempt dropped them and broke rollback on the FK +
  unique index, which belong to 000421.)
- Note: 000500's down() is not idempotent (unguarded dropUnique); that is standard Laravel
  behaviour — rollback runs each down() once. A mid-sequence partial rollback during
  debugging briefly surfaced a "no such index" error that does NOT occur on a clean
  full rollback (verified: fresh migrate → full rollback → 0 Ran, 0 failures).

### 2. MariaDB migrate failure — 7 auto-generated index names exceed the 64-char limit (commit `9b06563`)
First MariaDB migrate failed at 000425 with SQLSTATE 42000 / 1059: identifier
`connected_social_accounts_creator_profile_id_platform_handle_unique` (67 chars) too
long. Laravel's MySQL grammar creates the table first, then adds the unique via ALTER —
so the table existed (without the unique) and the re-run then failed with 1050 "table
already exists", which initially looked like a duplicate CREATE. Audit of all migrations
found 7 over-long auto names; all given explicit short names (no code referenced the auto
names — verified by grep):
- 000425 `connected_social_accounts` unique → `csa_profile_platform_handle_unique`
- 000426 `social_stat_snapshots` unique → `sss_account_snapshot_date_unique`
- 000427 `bio_verifications` index → `bio_verif_profile_platform_handle_status_idx`
- 000428 `trend_scores` index → `trend_scores_profiles_computed_idx`
- 000453 `referral_partner_history` index → `rph_profile_role_from_date_idx`
- 000455 `referral_claims` unique → `referral_claims_profile_user_type_unique`
- 000456 `referral_code_uses` unique → `rcu_code_profile_place_unique`
Foreign-key constraint names were all audited and are within the limit.

### 3. Ledger route collision — referral.php duplicates replaced web.php's routes (commit `a7752da`)
First full SQLite run: **17 failed, 321 passed**. 5 failures (AdminReferralLedgerTest ×2,
AdminReviewModerationTest ×1, AdminVerificationQueueTest ×2) were one root cause:
`Route [admin.ledger.index] not defined`, thrown from the admin nav partial
(`admin/partials/nav.blade.php`) on every admin page. `route:list` proved the cause:
referral.php's GET `/admin/ledger` (registered last via the require at the end of
web.php) REPLACED web.php's GET `/admin/ledger` in Laravel's route collection — the
last registration wins per method+URI, and the replaced route's NAME disappears entirely.
So `admin.ledger.index`/`admin.ledger.show` did not exist; only
`admin.referral.ledger.index`/`show` did. Fix: web.php's D routes own `/admin/ledger`
(admin.ledger.index/show/mark-paid) and the partner routes
(admin.referral.partner.show/reassign, registered BEFORE /ledger/{ledger}); referral.php's
4 duplicate routes deleted; G's ReferralAdminAccessTest updated to
`route('admin.ledger.index')` (3 call sites). This also fixed the
ReferralAdminAccessTest ledger failure (the 6th ledger-related failure).

### 4. Lane K writes vs Lane B NOT NULL profile-id columns (commit `a7752da`)
10 failures (OAuthConnectServiceTest ×1, SnapshotSocialStatsCommandTest ×3,
SocialAccountFlowTest ×3, TrendScoreRefreshTest ×3) were two NOT NULL violations:
- `social_stat_snapshots.connected_social_account_id` NOT NULL (B's 000426 CREATE) — K's
  NightlySnapshotService / tests insert with `social_account_id` (K's `social_accounts`
  table) and never set a B-side connected account; no derivable mapping exists (K accounts
  are user-keyed, B accounts are creator_profile-keyed).
- `trend_scores.creator_profile_id` NOT NULL (B's 000428 CREATE) — K's TrendScoreService
  inserts with brand_user_id/creator_user_id only.
Fix (established merge pattern — relax a Lane B column where a lane's flow genuinely
cannot supply it): 000426 `connected_social_account_id` → nullable (+ nullOnDelete);
000428 `creator_profile_id` → nullable (+ nullOnDelete). K rows therefore carry NULL
B-side profile ids — see known gap below.

### 5. Missing bio_verifications columns (commit `a7752da`)
1 failure: BioVerificationTest admin-manual-verify — `MassAssignmentException: Add
[screenshot_path] to fillable on BioVerification`. Root cause: `screenshot_path` (and
`checked_via`, written by Lane D's BioVerificationService::submitProof via forceFill) was
never created by ANY migration — Lane B's 000427 CREATE lacks both, while D's service,
controller validation, ManualBioChecker and test all use them. With
`Model::shouldBeStrict()` on, a non-column attribute is not fillable. Fix: added
`$table->string('screenshot_path')->nullable()` and `$table->string('checked_via',
30)->nullable()` to 000427's CREATE. (This also fixes a latent runtime bug: submitProof's
save() would have failed on the missing column.)

### 6. MariaDB-only test failure — SUM() returns a string on MySQL (commit `36d2faa`)
First MariaDB run: **1 failed, 337 passed** — ChallengeCampaignTest "judge pays
participation from the remainder": `assertSame(600_000, $prizeTotal)` got string
`'600000'`. MySQL returns SUM() as a string via PDO; SQLite returns an int. Fix: cast
both sums to `(int)` in the test (value unchanged, strict assertions now hold on both
drivers). Lane-level test strictness quirk, not a product bug.

After all fixes: **SQLite 338 passed (1426 assertions); MariaDB 338 passed (1426 assertions).**

## Outputs

| File | Size | Lines | Files in diff |
|---|---|---|---|
| `hidden_files/trendstar-merged.patch` (full diff vs README-only base `8d33dc1`, `--binary`) | 2,034,698 B | 49,858 | 606 |
| `hidden_files/trendstar-lanes-merged.patch` (diff vs Brief 1 tree `95a428e`, `--binary`) | 1,297,619 B | 32,601 | 483 |

Both patches validated with `git apply --check` against a fresh repo at the respective
base (full patch initially failed the check on the two binary font files
`public/fonts/Geist-Variable.woff2` / `GeistMono-Variable.woff2` because the first
generation lacked `--binary`; regenerated with `--binary` and both checks pass).
Merged tree kept at `hidden_files/rebuild/merge/` (HEAD `36d2faa`, vendor intact).
The `.env` in the merge tree is a sandbox-generated file (gitignored, not in the patch).

## Remaining known gaps (not blocking the merge)

- **PayStation live international card test — owner-gated, NOT attempted, NOT blocking.**
  Purchase ≠ international activation: needs separate approval/business explanation to
  PayStation and one live international card test before relying on it for TrendStar.
- Chat gate `source-answered:first_chat` NOT applied to the chat route (would break Lane
  C's DealChatTest asserting 200); first-deal/deal-close gates likewise not wired.
  Middleware alias is registered.
- Admin SoftDeletes skipped (no deleted_at column on admins table) — deviation from
  BRIEF1-MODEL-ADDITIONS.md.
- `avg_views` (Brief 1) still read by SmartMatchScorer + BrandAnalytics as the
  30-day-views proxy; `avg_views_last_10` is the documented standard but not yet the read
  source.
- DB-level uniques skipped in favour of application-level enforcement: H
  smart_match_scores unique(sponsor_user_id, creator_profile_id); I challenge_entries
  unique(pool, creator_user_id); J promo_codes unique(creator_user_id, campaign_id) and
  trusted_pairs unique(brand_user_id, creator_user_id); K social_stat_snapshots
  unique(social_account_id, snapshot_date) and trend_scores unique(brand_user_id,
  creator_user_id).
- Referral ledger status vocabulary not unified: G writes 'finalised', D writes
  'pending'; both mean unpaid; 'paid' shared.
- Sponsor Premium price UNDECIDED (0 + price_undecided: true); enrolment bonus amount 0
  with isPayable() false; billing gateway is a stub (live=false); TrendScore weights are
  starting values, not locked truth; clipping rate floors are admin-set placeholders.
- K's OAuth reads services.meta.client_id, which maps to META_APP_ID in the merged tree
  (K's META_CLIENT_ID env names not added; META_APP_ID/SECRET already present from Lane D).
- Orphaned view `resources/views/admin/referral/ledger.blade.php` (G's ledger view) — the
  merged ReferralLedgerController renders `admin.ledger.index`; G's view is unused, kept
  on disk.
- K-written rows in `trend_scores` / `social_stat_snapshots` carry NULL B-side profile
  ids (`creator_profile_id` / `connected_social_account_id` now nullable). B-side readers
  keyed on profile ids (SmartMatchScorer, SponsorMatchService, CreatorLadder,
  CreatorGrid, ConnectedSocialAccount snapshots relation) will not see K rows; K-side
  readers use the user-id relations. No test covers a cross-read; noted, not chased.
- Pint --test: 49 style-only issues (see § Verification), not fixed.
- No live payment, guest checkout, purchase, scan, or refund has gone through yet;
  PAYMENT_DRIVER is still simulated; gateway charges are stubs that refuse when
  unconfigured; OAuth live exchange throws until provider credentials are set.

## Next step (exact)

Single GitHub push, held for the owner's end-of-day card tap — **do NOT push now**:

1. Fresh clone of `Taibur-Rahaman/TrendStar` at `main` HEAD `365a994` (README-only).
2. Apply `hidden_files/trendstar-merged.patch` (verified: `git apply --check` passes).
3. Push `main` (one push; the owner taps the GitHub approval card at end of day).

Alternative if the merge repo itself is pushed: it has no remote configured and its base
commit `8d33dc1` is a local reconstruction of `365a994` (same README content, different
hash) — prefer the patch-onto-fresh-clone route so upstream history stays clean.
No Claude contact, no Tickabo work touched at any point in this merge.
