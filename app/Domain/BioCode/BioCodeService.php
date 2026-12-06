<?php

namespace App\Domain\BioCode;

use DateTimeImmutable;

/**
 * Bio-code rules (locked, Brief 4 §C): code format TS-XXXXX, valid 15
 * minutes, maximum 10 checks. Only a SHA-256 hash is ever stored — the
 * plain code is shown once at issuance. Re-check every 90 days and again
 * before the first payout.
 */
final class BioCodeService
{
    /** Unambiguous alphabet: no 0/O, 1/I/L. */
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const CODE_LENGTH = 5;

    public const PREFIX = 'TS-';

    public function __construct(
        private readonly int $validityMinutes = 15,
        private readonly int $maxChecks = 10,
        private readonly int $recheckDays = 90,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (int) config('trendstar.bio_code.validity_minutes', 15),
            (int) config('trendstar.bio_code.max_checks', 10),
            (int) config('trendstar.bio_code.recheck_days', 90),
        );
    }

    public function generateCode(): string
    {
        $code = '';
        $alphabet = self::ALPHABET;
        $len = strlen($alphabet);
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= $alphabet[random_int(0, $len - 1)];
        }

        return self::PREFIX.$code;
    }

    public function hashCode(string $code): string
    {
        return hash('sha256', mb_strtoupper(trim($code)));
    }

    public function matches(string $code, string $hash): bool
    {
        return hash_equals($hash, $this->hashCode($code));
    }

    public function isValidFormat(string $code): bool
    {
        return preg_match('/^TS-['.self::ALPHABET.']{5}$/', mb_strtoupper(trim($code))) === 1;
    }

    public function expiresAt(DateTimeImmutable $issuedAt): DateTimeImmutable
    {
        return $issuedAt->modify("+{$this->validityMinutes} minutes");
    }

    public function isExpired(DateTimeImmutable $expiresAt, ?DateTimeImmutable $now = null): bool
    {
        return ($now ?? new DateTimeImmutable) > $expiresAt;
    }

    public function checksRemaining(int $checksUsed): int
    {
        return max(0, $this->maxChecks - $checksUsed);
    }

    public function canCheck(int $checksUsed, DateTimeImmutable $expiresAt, ?DateTimeImmutable $now = null): bool
    {
        return $checksUsed < $this->maxChecks && ! $this->isExpired($expiresAt, $now);
    }

    public function recheckDueAt(DateTimeImmutable $verifiedAt): DateTimeImmutable
    {
        return $verifiedAt->modify("+{$this->recheckDays} days");
    }

    public function isRecheckDue(?DateTimeImmutable $recheckDueAt, ?DateTimeImmutable $now = null): bool
    {
        if ($recheckDueAt === null) {
            return false;
        }

        return ($now ?? new DateTimeImmutable) >= $recheckDueAt;
    }
}
