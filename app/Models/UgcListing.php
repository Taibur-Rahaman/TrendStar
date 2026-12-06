<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * UgcListing — merged Lane B schema model + Lane F behaviour.
 * MERGE: saving() mirrors Lane F's creator_user_id/video_path into Lane B's
 * creator_profile_id/file_path and back (profile looked up by user id).
 * Lane B's ugcLicenses() typo (UgcLicens) is fixed to UgcLicense here.
 */
class UgcListing extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'exclusive_price_minor' => 'integer',
            'is_sold_exclusively' => 'boolean',
            'nonexclusive_price_minor' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (UgcListing $listing) {
            if (empty($listing->creator_profile_id) && ! empty($listing->creator_user_id)) {
                $listing->creator_profile_id = CreatorProfile::where('user_id', $listing->creator_user_id)->value('id');
            }
            if (empty($listing->creator_user_id) && ! empty($listing->creator_profile_id)) {
                $listing->creator_user_id = CreatorProfile::where('id', $listing->creator_profile_id)->value('user_id');
            }
            if (empty($listing->file_path) && ! empty($listing->video_path)) {
                $listing->file_path = $listing->video_path;
            }
            if (empty($listing->video_path) && ! empty($listing->file_path)) {
                $listing->video_path = $listing->file_path;
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function creatorProfile(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_profile_id');
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(UgcLicense::class);
    }

    public function ugcLicenses(): HasMany
    {
        return $this->hasMany(UgcLicense::class);
    }

    /** Sold-exclusive listings are hidden from browse/search. */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! $term) {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn ($q) => $q->where('title', 'like', $like)
            ->orWhere('description', 'like', $like)
            ->orWhere('niche', 'like', $like));
    }

    public function scopeInNiche(Builder $query, ?string $niche): Builder
    {
        return $niche ? $query->where('niche', $niche) : $query;
    }

    public function isSold(): bool
    {
        return $this->status === 'sold';
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && (int) $this->creator_user_id === (int) $user->id;
    }

    public function hasExclusivePrice(): bool
    {
        return $this->exclusive_price_minor !== null;
    }
}
