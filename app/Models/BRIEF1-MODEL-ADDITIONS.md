# BRIEF 1 MODEL ADDITIONS (apply at merge — do NOT overwrite the Brief 1 models)

Lane B adds columns to 7 tables Brief 1 already creates. The Brief 1 model
files (`app/Models/User.php`, `Admin.php`, `CreatorProfile.php`,
`BrandProfile.php`, `Campaign.php`, `CampaignApplication.php`, `Deal.php`)
must NOT be replaced — apply only the additions below.

Conventions: `users.name` stays canonical (`full_name` is a nullable extra);
`deals.reference` stays (`uuid` is a nullable unique extra);
`deals.brand_user_id` / `creator_user_id` win (profile FKs are populated by a
later data migration); `platform_cut_minor` is the standard cut name
(Brief 1's `commission_minor` is kept alongside it and unified at merge);
`avg_views_last_10` is the standard view metric (Brief 1's `avg_views` kept).

---

## 1. `User` (`app/Models/User.php`)

Fillable — add: `full_name`, `nickname`, `default_mode`, `locale`, `country`.

```php
#[Fillable(['name', 'full_name', 'nickname', 'email', 'phone', 'password', 'active_mode', 'default_mode', 'locale', 'country'])]
```

Casts — add:

```php
'deleted_at' => 'datetime',
```

Relations — add:

```php
public function roles(): HasMany
{
    return $this->hasMany(UserRole::class);
}

public function payoutMethods(): HasMany
{
    return $this->hasMany(PayoutMethod::class);
}

public function phoneVerifications(): HasMany
{
    return $this->hasMany(PhoneVerification::class);
}

public function referralCodes(): HasOne
{
    return $this->hasOne(ReferralCode::class);
}

public function sourceAttributions(): HasMany
{
    return $this->hasMany(SourceAttribution::class);
}
```

Also add `use Illuminate\Database\Eloquent\SoftDeletes;` + `SoftDeletes` trait
(the users ALTER adds `deleted_at`).

## 2. `Admin` (`app/Models/Admin.php`)

Fillable — add: `is_super`.

```php
#[Fillable(['name', 'email', 'password', 'is_super'])]
```

Casts — add:

```php
'is_super' => 'boolean',
```

Relations — add:

```php
public function auditLogs(): HasMany
{
    return $this->hasMany(AdminAuditLog::class);
}
```

## 3. `CreatorProfile` (`app/Models/CreatorProfile.php`)

`$guarded` stays `['id', 'user_id']` — the new columns are mass-assignable
through it (nothing to add to `$guarded`).

Casts — add:

```php
'niches' => 'array',
'languages' => 'array',
'audience_locations' => 'array',
'avg_views_last_10' => 'integer',
'engagement_rate_bps' => 'integer',
'is_virtual' => 'boolean',
'completed_deals_count' => 'integer',
'avg_rating_bps' => 'integer',
'available_for_work' => 'boolean',
'is_featured' => 'boolean',
'deleted_at' => 'datetime',
```

Relations — add:

```php
public function virtualOwner(): BelongsTo
{
    return $this->belongsTo(User::class, 'virtual_owner_user_id');
}

public function privateDetails(): HasOne
{
    return $this->hasOne(CreatorPrivateDetail::class);
}

public function rateCards(): HasMany
{
    return $this->hasMany(RateCard::class);
}

public function customServices(): HasMany
{
    return $this->hasMany(CustomService::class);
}

public function creatorPackages(): HasMany
{
    return $this->hasMany(CreatorPackage::class);
}

public function availability(): HasMany
{
    return $this->hasMany(CreatorAvailability::class);
}

public function deliverySettings(): HasOne
{
    return $this->hasOne(CreatorDeliverySetting::class);
}

public function portfolioItems(): HasMany
{
    return $this->hasMany(PortfolioItem::class);
}

public function promoCodes(): HasMany
{
    return $this->hasMany(PromoCode::class);
}

public function ugcListings(): HasMany
{
    return $this->hasMany(UgcListing::class);
}

public function connectedSocialAccounts(): HasMany
{
    return $this->hasMany(ConnectedSocialAccount::class);
}

public function bioVerifications(): HasMany
{
    return $this->hasMany(BioVerification::class);
}

public function trendScores(): HasMany
{
    return $this->hasMany(TrendScore::class);
}

public function smartMatchScores(): HasMany
{
    return $this->hasMany(SmartMatchScore::class);
}

public function ladderHistory(): HasMany
{
    return $this->hasMany(CreatorLadderHistory::class);
}

public function monthlyDealCounters(): HasMany
{
    return $this->hasMany(MonthlyDealCounter::class);
}

public function cashbackLedger(): HasMany
{
    return $this->hasMany(CashbackLedger::class);
}
```

Also add `use Illuminate\Database\Eloquent\SoftDeletes;` + `SoftDeletes` trait
(the creator_profiles ALTER adds `deleted_at`).

Note: Brief 1's `avg_views`, `engagement_rate`, `completed_deals`, `rating`,
`is_available`, `trend_score` columns and their casts are KEPT — the
`*_bps` / `*_count` / `available_for_work` variants live alongside them
until the merge unifies each pair.

## 4. `BrandProfile` (`app/Models/BrandProfile.php`)

Casts — add:

```php
'is_pro' => 'boolean',
'partner_since' => 'date',
'referral_decay_deals_completed' => 'integer',
'deleted_at' => 'datetime',
```

Relations — add:

```php
public function teamMembers(): HasMany
{
    return $this->hasMany(BrandTeamMember::class);
}

public function referredBy(): BelongsTo
{
    return $this->belongsTo(User::class, 'referred_by_user_id');
}

public function currentReferralPartner(): BelongsTo
{
    return $this->belongsTo(User::class, 'current_referral_partner_id');
}

public function referralPartnerHistory(): HasMany
{
    return $this->hasMany(ReferralPartnerHistory::class);
}

public function referralClaims(): HasMany
{
    return $this->hasMany(ReferralClaim::class);
}

public function referralCodeUses(): HasMany
{
    return $this->hasMany(ReferralCodeUse::class);
}

public function referralLedger(): HasMany
{
    return $this->hasMany(ReferralLedger::class);
}

public function enrollmentBonuses(): HasMany
{
    return $this->hasMany(EnrollmentBonus::class);
}

public function crmIssues(): HasMany
{
    return $this->hasMany(CrmIssue::class);
}

public function trustedPairs(): HasMany
{
    return $this->hasMany(TrustedPair::class);
}

public function retainers(): HasMany
{
    return $this->hasMany(Retainer::class);
}
```

Also add `use Illuminate\Database\Eloquent\SoftDeletes;` + `SoftDeletes` trait
(the brand_profiles ALTER adds `deleted_at`).

Note: the referral relations above are Admin-only data — never expose them
in Brand/Creator UI or order-history payloads.

## 5. `Campaign` (`app/Models/Campaign.php`)

`$guarded` stays `['id', 'user_id']`.

Casts — add:

```php
'platforms' => 'array',
'deliverable_summary' => 'array',
'budget_minor' => 'integer',
'is_featured' => 'boolean',
'is_bulk_hire' => 'boolean',
'auto_approve_hours' => 'integer',
'deleted_at' => 'datetime',
```

Relations — add:

```php
public function brandProfile(): BelongsTo
{
    return $this->belongsTo(BrandProfile::class);
}

public function createdByTeamMember(): BelongsTo
{
    return $this->belongsTo(BrandTeamMember::class, 'created_by_team_member_id');
}

public function items(): HasMany
{
    return $this->hasMany(CampaignItem::class);
}

public function challengePool(): HasOne
{
    return $this->hasOne(ChallengePool::class);
}

public function giftingTrackings(): HasMany
{
    return $this->hasMany(GiftingTracking::class);
}

public function smartMatchScores(): HasMany
{
    return $this->hasMany(SmartMatchScore::class);
}

public function deals(): HasMany
{
    return $this->hasMany(Deal::class);
}

public function conversations(): HasMany
{
    return $this->hasMany(Conversation::class);
}

public function crmIssues(): HasMany
{
    return $this->hasMany(CrmIssue::class);
}
```

Also add `use Illuminate\Database\Eloquent\SoftDeletes;` + `SoftDeletes` trait
(the campaigns ALTER adds `deleted_at`).

## 6. `CampaignApplication` (`app/Models/CampaignApplication.php`)

Fillable — add: `creator_profile_id`, `proposed_amount_minor`, `currency`,
`applied_at`, `decided_at`.

```php
protected $fillable = ['creator_profile_id', 'quoted_rate_minor', 'proposed_amount_minor', 'currency', 'message', 'applied_at', 'decided_at'];
```

Casts — add:

```php
'proposed_amount_minor' => 'integer',
'applied_at' => 'datetime',
'decided_at' => 'datetime',
```

Relations — add:

```php
public function creatorProfile(): BelongsTo
{
    return $this->belongsTo(CreatorProfile::class);
}
```

## 7. `Deal` (`app/Models/Deal.php`)

`$guarded` stays `['id']`.

Casts — add:

```php
'base_amount_minor' => 'integer',
'addons_amount_minor' => 'integer',
'gateway_fee_minor' => 'integer',
'platform_cut_minor' => 'integer',
'guarantee_applies' => 'boolean',
'is_duo' => 'boolean',
'escrowed_at' => 'datetime',
'posted_at' => 'datetime',
'completed_at' => 'datetime',
'deadline' => 'date',
'dispute_deadline_at' => 'datetime',
'referral_first_share_minor' => 'integer',
'referral_position_share_minor' => 'integer',
'referral_total_minor' => 'integer',
'referral_decay_deal_no' => 'integer',
'deleted_at' => 'datetime',
```

Relations — add:

```php
public function brandProfile(): BelongsTo
{
    return $this->belongsTo(BrandProfile::class);
}

public function creatorProfile(): BelongsTo
{
    return $this->belongsTo(CreatorProfile::class);
}

public function customService(): BelongsTo
{
    return $this->belongsTo(CustomService::class);
}

public function creatorPackage(): BelongsTo
{
    return $this->belongsTo(CreatorPackage::class);
}

public function ugcListing(): BelongsTo
{
    return $this->belongsTo(UgcListing::class);
}

public function retainer(): BelongsTo
{
    return $this->belongsTo(Retainer::class);
}

public function teamMember(): BelongsTo
{
    return $this->belongsTo(BrandTeamMember::class);
}

public function referralFirstReferrer(): BelongsTo
{
    return $this->belongsTo(User::class, 'referral_first_referrer_id');
}

public function referralPositionHolder(): BelongsTo
{
    return $this->belongsTo(User::class, 'referral_position_holder_id');
}

public function creators(): HasMany
{
    return $this->hasMany(DealCreator::class);
}

public function addons(): HasMany
{
    return $this->hasMany(DealAddon::class);
}

public function milestones(): HasMany
{
    return $this->hasMany(DealMilestone::class);
}

public function deliverables(): HasMany
{
    return $this->hasMany(DealDeliverable::class);
}

public function liveSession(): HasOne
{
    return $this->hasOne(LiveSession::class);
}

public function clippingDeal(): HasOne
{
    return $this->hasOne(ClippingDeal::class);
}

public function ugcLicense(): HasOne
{
    return $this->hasOne(UgcLicense::class);
}

public function escrowHolds(): HasMany
{
    return $this->hasMany(EscrowHold::class);
}

public function payouts(): HasMany
{
    return $this->hasMany(Payout::class);
}

public function cashbackLedger(): HasMany
{
    return $this->hasMany(CashbackLedger::class);
}

public function referralLedger(): HasOne
{
    return $this->hasOne(ReferralLedger::class);
}

public function reviews(): HasMany
{
    return $this->hasMany(Review::class);
}

public function disputes(): HasMany
{
    return $this->hasMany(Dispute::class);
}

public function conversations(): HasMany
{
    return $this->hasMany(Conversation::class);
}

public function crmIssues(): HasMany
{
    return $this->hasMany(CrmIssue::class);
}
```

Also add `use Illuminate\Database\Eloquent\SoftDeletes;` + `SoftDeletes` trait
(the deals ALTER adds `deleted_at`).

Note: the `referral_*` relations are Admin-only — never include them in
brand/creator order-history payloads. Brief 1's `commission_minor` cast
already exists implicitly (no cast needed for integers); `platform_cut_minor`
is the standard cut name going forward.
