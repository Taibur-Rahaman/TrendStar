<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * ClippingDeal — merged Lane B schema model + Lane F behaviour.
 * MERGE: saving() mirrors Lane F's rate_per_1000_minor into Lane B's
 * rate_per_1000_views_minor and back. Window casts are datetime (Lane F
 * writes Carbon timestamps; the B migration was relaxed from date).
 */
class ClippingDeal extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'earned_amount_minor' => 'integer',
            'posted_at' => 'datetime',
            'view_window_start' => 'datetime',
            'view_window_end' => 'datetime',
            'video_deleted_at' => 'datetime',
            'fake_view_flagged' => 'boolean',
            'rate_per_1000_views_minor' => 'integer',
            'views_counted' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ClippingDeal $clipping) {
            if (empty($clipping->rate_per_1000_views_minor) && ! empty($clipping->rate_per_1000_minor)) {
                $clipping->rate_per_1000_views_minor = $clipping->rate_per_1000_minor;
            }
            if (empty($clipping->rate_per_1000_minor) && ! empty($clipping->rate_per_1000_views_minor)) {
                $clipping->rate_per_1000_minor = $clipping->rate_per_1000_views_minor;
            }
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(ClippingViewSnapshot::class);
    }

    public function clippingViewSnapshots(): HasMany
    {
        return $this->hasMany(ClippingViewSnapshot::class);
    }

    /** Most recent view reading (API fetch or manual), for admin visibility (E3). */
    public function latestSnapshot(): HasOne
    {
        return $this->hasOne(ClippingViewSnapshot::class)->latestOfMany(['read_at', 'id']);
    }

    public function isPosted(): bool
    {
        return $this->posted_at !== null;
    }

    public function windowHasEnded(?CarbonInterface $now = null): bool
    {
        $now ??= now();

        return $this->view_window_end !== null && $now->greaterThanOrEqualTo($this->view_window_end);
    }

    /** Counting stops at deletion; a deletion during the hold blocks release. */
    public function isDeletedDuringHold(): bool
    {
        if ($this->video_deleted_at === null || $this->deal->approved_at === null) {
            return false;
        }

        return $this->video_deleted_at->greaterThanOrEqualTo($this->deal->approved_at);
    }
}
