<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ambassador retainer: a fixed monthly contract (3, 6 or 12 months) with
 * category exclusivity. Each monthly billing creates one Deal
 * (source=retainer_month) so the monthly amount counts as a deal for
 * referral / cashback counting once approved.
 *
 * Actual gateway charging for auto-billing is NOT built here: no live
 * payment keys are allowed, and charging is Group C's escrow flow.
 *
 * MERGED (Lane J base + Lane B extras): Lane J's user-keyed contract plus
 * Lane B's profile links and per-month/exclusivity casts.
 */
class Retainer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'duration_months' => 'integer',
            'deliverables' => 'array',
            'is_exclusive' => 'boolean',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'auto_bill_day' => 'integer',
            'deliverables_per_month' => 'array',
            'ends_on' => 'date',
            'exclusivity_ends_at' => 'date',
            'monthly_amount_minor' => 'integer',
            'starts_on' => 'date',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brand_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function brandProfile(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function billings(): HasMany
    {
        return $this->hasMany(RetainerBilling::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
