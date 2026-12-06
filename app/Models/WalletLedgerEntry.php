<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Append-only ledger: rows are never updated or deleted.
 * MERGE: Lane B's wallet_ledger table has no updated_at, so $timestamps is
 * off (created_at fills from the DB default). saving() mirrors Lane C's
 * balance_minor into Lane B's balance_after_minor, fills Lane B's required
 * uuid + direction (in|out from the sign), and mirrors back.
 */
class WalletLedgerEntry extends Model
{
    protected $table = 'wallet_ledger';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'balance_minor' => 'integer',
            'balance_after_minor' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WalletLedgerEntry $entry) {
            if (empty($entry->uuid)) {
                $entry->uuid = (string) Str::uuid();
            }
            if (empty($entry->direction)) {
                $entry->direction = ((int) $entry->amount_minor < 0) ? 'out' : 'in';
            }
            if (empty($entry->balance_after_minor) && $entry->balance_minor !== null) {
                $entry->balance_after_minor = $entry->balance_minor;
            }
            if ($entry->balance_minor === null && $entry->balance_after_minor !== null) {
                $entry->balance_minor = $entry->balance_after_minor;
            }
        });
        static::updating(function () {
            throw new RuntimeException('Wallet ledger is append-only.');
        });
        static::deleting(function () {
            throw new RuntimeException('Wallet ledger is append-only.');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    /** Record one entry, keeping a running balance per user. */
    public static function record(User $user, string $kind, int $amountMinor, ?Deal $deal = null, ?string $reference = null): self
    {
        $last = static::query()->where('user_id', $user->id)->latest('id')->first();

        return static::create([
            'user_id' => $user->id,
            'deal_id' => $deal?->id,
            'kind' => $kind,
            'amount_minor' => $amountMinor,
            'balance_minor' => ($last?->balance_minor ?? 0) + $amountMinor,
            'reference' => $reference,
        ]);
    }

    public static function balanceFor(int $userId): int
    {
        return (int) (static::query()->where('user_id', $userId)->latest('id')->first()?->balance_minor ?? 0);
    }
}
