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

        // Messages inbox shows the conversation's last_message_at; stamp it
        // at the source on every creation so the count and the preview can
        // never disagree again (the column was never written before, so
        // every conversation rendered "No messages yet").
        static::created(function (Message $message) {
            $message->conversation()->update(['last_message_at' => $message->created_at]);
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
