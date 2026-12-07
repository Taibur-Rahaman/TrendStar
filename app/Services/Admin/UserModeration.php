<?php

namespace App\Services\Admin;

use App\Models\Admin;
use App\Models\User;
use InvalidArgumentException;

/**
 * Brief 8a (#71-73): ban, suspend and hold, each with a reason, an audit
 * row and an undo. Enforcement lives in EnforceAccountStanding (requests),
 * LoginController (sign-in) and the payout release paths (held users).
 */
final class UserModeration
{
    public const ACTIONS = ['ban', 'suspend', 'hold'];

    public function apply(User $user, string $action, string $reason, ?int $days, Admin $admin, ?string $ip = null): User
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException('Unknown action.');
        }

        if ($action === 'suspend' && ($days === null || $days < 1)) {
            throw new InvalidArgumentException('A suspension needs a number of days.');
        }

        $old = $this->snapshot($user);

        $user->forceFill([
            'moderation_status' => match ($action) {
                'ban' => 'banned',
                'suspend' => 'suspended',
                'hold' => 'held',
            },
            'moderation_reason' => $reason,
            'moderation_until' => $action === 'suspend' ? now()->addDays($days) : null,
            'moderated_at' => now(),
            'moderated_by_admin_id' => $admin->id,
        ])->save();

        AdminAudit::log($admin, 'user.'.$action, User::class, $user->id, [
            'before' => $old,
            'after' => $this->snapshot($user),
            'reason' => $reason,
            'days' => $action === 'suspend' ? $days : null,
        ], $ip);

        return $user;
    }

    /** Undo: back to normal standing. */
    public function lift(User $user, string $reason, Admin $admin, ?string $ip = null): User
    {
        $old = $this->snapshot($user);

        $user->forceFill([
            'moderation_status' => null,
            'moderation_reason' => null,
            'moderation_until' => null,
            'moderated_at' => now(),
            'moderated_by_admin_id' => $admin->id,
        ])->save();

        AdminAudit::log($admin, 'user.lift', User::class, $user->id, [
            'before' => $old,
            'after' => $this->snapshot($user),
            'reason' => $reason,
        ], $ip);

        return $user;
    }

    /** @return array<string, mixed> */
    private function snapshot(User $user): array
    {
        return [
            'status' => $user->moderation_status,
            'until' => $user->moderation_until?->toDateTimeString(),
        ];
    }
}
