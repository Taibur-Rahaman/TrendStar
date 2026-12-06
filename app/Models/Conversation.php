<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conversation — merged Lane B schema model + Lane C behaviour.
 * MERGE: saving() fills Lane B's brand_user_id/creator_user_id from the
 * deal when Lane C code creates a conversation with only deal_id.
 */
class Conversation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Conversation $conversation) {
            if (($conversation->brand_user_id === null || $conversation->creator_user_id === null) && $conversation->deal_id !== null) {
                $deal = Deal::query()->find($conversation->deal_id);
                if ($deal !== null) {
                    $conversation->brand_user_id ??= $deal->brand_user_id;
                    $conversation->creator_user_id ??= $deal->creator_user_id;
                }
            }
        });
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class, 'deal_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    public function brandUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brand_user_id');
    }

    public function creatorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->latest();
    }
}
