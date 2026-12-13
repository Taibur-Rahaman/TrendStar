<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ClippingViewSnapshot — merged Lane B schema model + Lane F behaviour.
 */
class ClippingViewSnapshot extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'views_total' => 'integer',
            'total_video_views' => 'integer',
        ];
    }

    public function clippingDeal(): BelongsTo
    {
        return $this->belongsTo(ClippingDeal::class, 'clipping_deal_id');
    }
}
