<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One snapshot per account per day (unique). change_vs_prev_30d_percent
 * is measured against the snapshot from 30 days ago, because platforms
 * never give yesterday's numbers later (IG lags 48h, YouTube 72h).
 *
 * MERGED (Lane K base + Lane B extras): Lane K's OAuth-account snapshots
 * plus Lane B's bio-verification snapshots (connected_social_account_id,
 * bps columns); each side reads its own columns.
 */
class SocialStatSnapshot extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date',
            'engagement_rate' => 'decimal:2',
            'change_vs_prev_30d_percent' => 'decimal:2',
            'avg_views' => 'integer',
            'data_lag_hours' => 'integer',
            'engagement_rate_bps' => 'integer',
            'followers' => 'integer',
            'views_last_30d' => 'integer',
            'views_prev_30d' => 'integer',
        ];
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function connectedSocialAccount(): BelongsTo
    {
        return $this->belongsTo(ConnectedSocialAccount::class, 'connected_social_account_id');
    }
}
