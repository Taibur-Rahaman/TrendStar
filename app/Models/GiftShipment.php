<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GiftShipment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'shipped_at' => 'datetime',
            'received_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    /** Legal next steps from each status. Posted always requires a post URL. */
    public const TRANSITIONS = [
        'pending' => ['shipped'],
        'shipped' => ['received', 'lost'],
        'received' => ['posted', 'no_post', 'lost'],
        'posted' => [],
        'no_post' => [],
        'lost' => [],
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brand_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, ['posted', 'no_post', 'lost'], true);
    }
}
