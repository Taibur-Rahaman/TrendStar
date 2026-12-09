<?php

namespace App\Models;

use App\Domain\Deals\DealTimeline;
use App\Enums\PayoutMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

/**
 * Escrow-lite deal. Brief 1 ships the table and the guard rails only:
 * no gateway calls, no payouts. Money columns are minor units.
 */
class Deal extends Model
{
    use SoftDeletes;

    /**
     * L2: explicit allow-list, not $guarded = ['id']. Every field here is
     * used by a server-side Deal::create call site (hire / bulk hire /
     * rebook / retainer / UGC purchase / clipping hire) or by a test
     * fixture. Money and state columns that no create site ever sets —
     * payout_method, payout_channel, payout_details, payout_confirmed_*,
     * base_amount_minor, gateway_fee_minor, referral_*, posted_at,
     * dispute_deadline_at, escrowed_at, completed_at, is_duo — are NOT
     * mass-assignable; only forceFill() inside the domain services may
     * change them. No controller passes request data into Deal::create
     * or Deal::update (audit-verified).
     */
    protected $fillable = [
        'reference',
        'campaign_id',
        'brand_user_id',
        'creator_user_id',
        'title',
        'source',
        'amount_minor',
        'currency',
        'addons_amount_minor',
        'milestone_mode',
        'guarantee_applies',
        'status',
        'commission_minor',
        'platform_cut_minor',
        'cashback_minor',
        'creator_net_minor',
        'funded_at',
        'approved_at',
        'payout_release_at',
        'paid_out_at',
        'draft_submitted_at',
        'draft_review_due_at',
        'flagged_at',
        'retainer_id',
    ];

    /**
     * In-memory defaults (Lane K): DB column defaults do NOT appear on a model
     * that was only just created in memory, so these are set here too.
     */
    protected $attributes = [
        'payout_method' => 'escrow',
        'guarantee_applies' => true,
    ];

    // Hidden referral snapshot — the programme is invisible; a deal's JSON
    // must never leak who brought the brand in (Lane G INTEGRATION §3).
    protected $hidden = ['referral_first_user_id', 'referral_position_user_id', 'referral_snapshot'];

    protected function casts(): array
    {
        return [
            'funded_at' => 'datetime',
            'draft_submitted_at' => 'datetime',
            'draft_review_due_at' => 'datetime',
            'auto_approve_at' => 'datetime',
            'approved_at' => 'datetime',
            'payout_release_at' => 'datetime',
            'paid_out_at' => 'datetime',
            'posted_at' => 'datetime',
            'flagged_at' => 'datetime',
            'payout_details' => 'array',
            'payout_confirmed_at' => 'datetime',
            'guarantee_applies' => 'boolean',
            'base_amount_minor' => 'integer',
            'addons_amount_minor' => 'integer',
            'gateway_fee_minor' => 'integer',
            'platform_cut_minor' => 'integer',
            'is_duo' => 'boolean',
            'escrowed_at' => 'datetime',
            'completed_at' => 'datetime',
            'deadline' => 'date',
            'dispute_deadline_at' => 'datetime',
            'referral_first_share_minor' => 'integer',
            'referral_position_share_minor' => 'integer',
            'referral_total_minor' => 'integer',
            'referral_decay_deal_no' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A user can never be on both sides of the same deal.
        static::saving(function (Deal $deal) {
            if ((int) $deal->brand_user_id === (int) $deal->creator_user_id) {
                throw new InvalidArgumentException('Brand and creator must be different accounts.');
            }
        });
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brand_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** Deals that finished: paid out (or with a payout timestamp). */
    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('status', 'paid_out')->orWhereNotNull('paid_out_at'));
    }

    public function payoutMethod(): PayoutMethod
    {
        return PayoutMethod::tryFrom((string) ($this->payout_method ?? 'escrow')) ?? PayoutMethod::Escrow;
    }

    /** The guarantee applies ONLY on Escrow. */
    public function guaranteeApplies(): bool
    {
        return $this->payoutMethod()->guaranteeApplies();
    }

    /** Lane J: whitelisting licences bought on this deal. */
    public function whitelistingLicenses(): HasMany
    {
        return $this->hasMany(WhitelistingLicense::class);
    }

    /** Lane J: Triple Pay ledger rows for this deal. */
    public function triplePayEarnings(): HasMany
    {
        return $this->hasMany(TriplePayEarning::class);
    }

    /** Lane J: the retainer this monthly deal was billed from, if any. */
    public function retainer(): BelongsTo
    {
        return $this->belongsTo(Retainer::class);
    }

    public function clippingDeal(): HasOne
    {
        return $this->hasOne(ClippingDeal::class);
    }

    public function referralFirstUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referral_first_user_id');
    }

    public function referralPositionUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referral_position_user_id');
    }

    public function referralLedger(): HasOne
    {
        return $this->hasOne(ReferralLedger::class);
    }

    public function ugcLicenses(): HasMany
    {
        return $this->hasMany(UgcLicense::class);
    }

    public function addons(): HasMany
    {
        return $this->hasMany(DealAddon::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(DealMilestone::class)->orderBy('sort_order');
    }

    public function deliverables(): HasMany
    {
        return $this->hasMany(DealDeliverable::class);
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    public function escrowHolds(): HasMany
    {
        return $this->hasMany(EscrowHold::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function walletLedgerEntries(): HasMany
    {
        return $this->hasMany(WalletLedgerEntry::class);
    }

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

    public function liveSession(): HasOne
    {
        return $this->hasOne(LiveSession::class);
    }

    public function ugcLicense(): HasOne
    {
        return $this->hasOne(UgcLicense::class);
    }

    public function cashbackLedger(): HasMany
    {
        return $this->hasMany(CashbackLedger::class);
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

    public function isParty(?User $user): bool
    {
        return $user !== null && in_array($user->id, [$this->brand_user_id, $this->creator_user_id], true);
    }

    public function isBrand(?User $user): bool
    {
        return $user !== null && $user->id === $this->brand_user_id;
    }

    public function isCreator(?User $user): bool
    {
        return $user !== null && $user->id === $this->creator_user_id;
    }

    public function isFunded(): bool
    {
        return $this->funded_at !== null || in_array($this->status, ['funded', 'draft_submitted', 'in_hold', 'paid_out'], true);
    }

    public function isReviewable(): bool
    {
        return in_array($this->status, ['in_hold', 'paid_out'], true);
    }

    /** Days left on the 7-day payout hold, rounded up (6d 23h shows as 7 days left). */
    public function holdDaysRemaining(): int
    {
        if ($this->payout_release_at === null) {
            return 0;
        }
        $seconds = now()->diffInSeconds($this->payout_release_at, false);

        return $seconds <= 0 ? 0 : (int) ceil($seconds / 86400);
    }

    public function markDraftSubmitted(): void
    {
        $now = now();
        $this->forceFill([
            'status' => 'draft_submitted',
            'draft_submitted_at' => $now,
            'draft_review_due_at' => DealTimeline::draftReviewDueAt($now),
            'auto_approve_at' => DealTimeline::autoApproveAt($now),
        ])->save();
    }

    public function markApproved(): void
    {
        $now = now();
        $this->forceFill([
            'status' => 'in_hold',
            'approved_at' => $now,
            'payout_release_at' => DealTimeline::payoutReleaseAt($now),
        ])->save();
    }
}
