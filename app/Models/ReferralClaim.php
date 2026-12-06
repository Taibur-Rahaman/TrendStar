<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ReferralClaim — merged Lane B schema model + Lane G behaviour.
 * MERGE: Lane G's status constants + claimant()/verifiedBy()/isVerified()
 * added; Lane B's claimantUser()/verifiedByAdmin()/sourceAttribution()
 * kept. claim_type is nullable at merge (Lane G claims carry no place).
 */
class ReferralClaim extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REJECTED = 'rejected';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
        ];
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function claimant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimant_user_id');
    }

    public function claimantUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimant_user_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'verified_by_admin_id');
    }

    public function verifiedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'verified_by_admin_id');
    }

    public function sourceAttribution(): BelongsTo
    {
        return $this->belongsTo(SourceAttribution::class, 'source_attribution_id');
    }

    public function isVerified(): bool
    {
        return $this->status === self::STATUS_VERIFIED;
    }
}
