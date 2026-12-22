<?php

namespace App\Support;

use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Delete stored database sessions that hold a given guard login, so a
 * password reset/change ends the account's other signed-in sessions
 * instead of leaving them valid until they expire. Best-effort: the
 * password change itself has already succeeded, so this never throws.
 *
 * The sessions table stores the serialized session, base64-encoded by
 * Laravel's DatabaseSessionHandler; raw serialized payloads are also
 * accepted. The guard's login key is `login_{guard}_<sha1(SessionGuard)>`.
 */
final class SessionInvalidation
{
    public static function forgetGuardSessions(string $guard, int $userId, ?string $exceptSessionId = null): void
    {
        try {
            if (! Schema::hasTable('sessions')) {
                return;
            }

            $loginKey = 'login_'.$guard.'_'.sha1(SessionGuard::class);

            foreach (DB::table('sessions')->select('id', 'payload')->get() as $row) {
                if ($exceptSessionId !== null && (string) $row->id === $exceptSessionId) {
                    continue;
                }

                $data = self::decode((string) $row->payload);
                if (is_array($data) && isset($data[$loginKey]) && (int) $data[$loginKey] === $userId) {
                    DB::table('sessions')->where('id', $row->id)->delete();
                }
            }
        } catch (Throwable) {
            // Session invalidation must never break the password change.
        }
    }

    private static function decode(string $payload): mixed
    {
        $decoded = base64_decode($payload, true);
        if (is_string($decoded) && $decoded !== '') {
            $data = @unserialize($decoded, ['allowed_classes' => false]);
            if (is_array($data)) {
                return $data;
            }
        }

        return @unserialize($payload, ['allowed_classes' => false]);
    }
}
