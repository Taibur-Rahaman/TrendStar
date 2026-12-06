<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message — merged Lane B schema model + Lane C behaviour.
 * MERGE: saving() mirrors Lane C's `user_id` and Lane B's
 * `sender_user_id` both ways.
 */
class Message extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'blocked_content_detected' => 'boolean',
            'is_flagged' => 'boolean',
            'is_system' => 'boolean',
            'read_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Message $message) {
            if (empty($message->sender_user_id) && ! empty($message->user_id)) {
                $message->sender_user_id = $message->user_id;
            }
            if (empty($message->user_id) && ! empty($message->sender_user_id)) {
                $message->user_id = $message->sender_user_id;
            }
        });
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function senderUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}
