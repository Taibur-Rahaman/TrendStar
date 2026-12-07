<?php

namespace App\Models;

use App\Domain\Referral\ReferralLedgerService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class BrandProfile extends Model
{
    use SoftDeletes;

    protected $guarded = ['id', 'user_id'];

    protected function casts(): array
    {
        return [
            'is_pro' => 'boolean',
            'partner_since' => 'date',
            'referral_decay_deals_completed' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * MERGE (Lane G INTEGRATION §6): when a BrandProfile is first created,
     * bind the signup referral code (if the visitor arrived via /r/{code}).
     * No code, or an invalid code, is a no-op and the brand is created
     * normally. The session read is guarded so factory/CLI creates never
     * fail when no session exists.
     */
    protected static function booted(): void
    {
        static::created(function (BrandProfile $profile) {
            try {
                $code = session('signup_referral_code');
            } catch (\Throwable) {
                $code = null;
            }

            // Brief 8c: fall back to the code stored at registration when
            // the brand profile is made in a later session.
            $code ??= User::query()->whereKey($profile->user_id)->value('signup_invite_code');

            app(ReferralLedgerService::class)
                ->bindBrandFromSignup($profile, $code);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function firstReferrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_first_referrer_user_id');
    }

    public function positionHolder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_position_holder_user_id');
    }

    public function referralLedgers(): HasMany
    {
        return $this->hasMany(ReferralLedger::class);
    }

    public function referralClaims(): HasMany
    {
        return $this->hasMany(ReferralClaim::class);
    }

    public function enrollmentBonus(): HasOne
    {
        return $this->hasOne(EnrollmentBonus::class);
    }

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

    public function initials(): string
    {
        $words = array_values(array_filter(preg_split('/[\s&]+/', $this->company_name) ?: []));

        return mb_strtoupper(mb_substr($words[0] ?? '', 0, 1).mb_substr($words[1] ?? '', 0, 1));
    }
}
