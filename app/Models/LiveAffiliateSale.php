<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiveAffiliateSale extends Model
{
    /** L2: explicit allow-list (see Deal::$fillable for the reasoning). */
    protected $fillable = [
        'live_session_id',
        'creator_user_id',
        'sale_amount_minor',
        'order_reference',
        'rate_percent',
        'commission_minor',
        'platform_cut_minor',
        'creator_net_minor',
        'currency',
        'payout_release_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'payout_release_at' => 'datetime',
        ];
    }

    public function liveSession(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }
}
