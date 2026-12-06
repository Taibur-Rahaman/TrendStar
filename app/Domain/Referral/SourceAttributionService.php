<?php

namespace App\Domain\Referral;

use App\Models\Deal;
use App\Models\SourceAttribution;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Collection;

/**
 * The four "Where did you hear?" gates: signup, first deal, deal close,
 * first chat (per pair, optionally per deal). An answer is stored once
 * and never shown back to anyone; friend phone numbers are stored hashed.
 */
final class SourceAttributionService
{
    public const CONTEXT_SIGNUP = 'signup';

    public const CONTEXT_FIRST_DEAL = 'first_deal';

    public const CONTEXT_DEAL_CLOSE = 'deal_close';

    public const CONTEXT_FIRST_CHAT = 'first_chat';

    public const CONTEXTS = [
        self::CONTEXT_SIGNUP,
        self::CONTEXT_FIRST_DEAL,
        self::CONTEXT_DEAL_CLOSE,
        self::CONTEXT_FIRST_CHAT,
    ];

    public const SOURCES = ['friend', 'facebook', 'instagram', 'google', 'youtube', 'other'];

    /** Pair key for the first-chat gate: order-independent, per user pair. */
    public static function pairKey(User $a, User $b, ?Deal $deal = null): string
    {
        $ids = [(int) $a->id, (int) $b->id];
        sort($ids);

        $key = 'pair:'.$ids[0].':'.$ids[1];

        return $deal !== null ? 'deal:'.$deal->id.':'.$key : $key;
    }

    public function answered(User $user, string $context, ?string $pairKey = null): bool
    {
        return $this->findAnswer($user, $context, $pairKey) !== null;
    }

    public function needsAnswer(User $user, string $context, ?string $pairKey = null): bool
    {
        return ! $this->answered($user, $context, $pairKey);
    }

    public function findAnswer(User $user, string $context, ?string $pairKey = null): ?SourceAttribution
    {
        return SourceAttribution::query()
            ->where('user_id', $user->id)
            ->where('context', $context)
            ->where('pair_key', $pairKey)
            ->first();
    }

    /**
     * Store an answer once. A second answer for the same user + context +
     * pair is ignored and the original is returned.
     *
     * @param  array{source: string, friend_name?: ?string, friend_phone?: ?string, notes?: ?string}  $data
     */
    public function record(User $user, string $context, array $data, ?string $pairKey = null): SourceAttribution
    {
        $existing = $this->findAnswer($user, $context, $pairKey);

        if ($existing !== null) {
            return $existing;
        }

        $phone = isset($data['friend_phone']) ? Phone::normalize($data['friend_phone']) : null;

        return SourceAttribution::create([
            'user_id' => $user->id,
            'context' => $context,
            'pair_key' => $pairKey,
            'source' => $data['source'],
            'friend_name' => $data['source'] === 'friend' ? ($data['friend_name'] ?? null) : null,
            'friend_phone_hash' => $phone !== null ? hash('sha256', $phone) : null,
            'notes' => $data['notes'] ?? null,
            'answered_at' => now(),
        ]);
    }

    /** Friend answers a brand gave at signup, for claim verification. */
    public function friendAnswersForUser(User $user): Collection
    {
        return SourceAttribution::query()
            ->where('user_id', $user->id)
            ->where('source', 'friend')
            ->whereNotNull('friend_name')
            ->get();
    }
}
