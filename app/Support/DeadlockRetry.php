<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Bounded retry-on-deadlock for money/state transactions.
 *
 * Laravel's DB::transaction($callback, $attempts) re-runs the callback
 * only when the failure is a deadlock / serialization error, after
 * rolling the attempt back. That is safe ONLY when every effect of the
 * callback is a database write inside the same transaction (so the
 * rollback erases the failed attempt) and the callback re-reads the
 * state it acts on (the locking pattern used across the money
 * services: lock the governing row, refresh, then check + write).
 *
 * Never use this around a callback that performs an external side
 * effect — a gateway charge, mail, a notification, a file write, an
 * HTTP fetch: the rollback cannot undo those, so a retry would
 * duplicate them. Those transactions stay single-attempt
 * DB::transaction(...) and are commented as such at the call site;
 * notifications that must fire once belong after the transaction
 * commits, as DisputeService::resolve() already does.
 *
 * Nested use is fine: on a deadlock inside a nested transaction
 * Laravel throws DeadlockException out to the outermost transaction,
 * which is the one that retries the whole unit of work.
 */
final class DeadlockRetry
{
    /** Total attempts, including the first. */
    public const ATTEMPTS = 3;

    public static function transaction(callable $callback): mixed
    {
        return DB::transaction($callback, self::ATTEMPTS);
    }
}
