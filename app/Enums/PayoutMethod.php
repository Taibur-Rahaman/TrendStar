<?php

namespace App\Enums;

/**
 * How a deal is paid out. The guarantee applies ONLY on Escrow.
 * P2P / Crypto / Direct-to-Bank are record-only routes: the money moves
 * outside TrendStar, so there is no guarantee and the risks are shown
 * to both sides before they agree.
 */
enum PayoutMethod: string
{
    case Escrow = 'escrow';
    case P2p = 'p2p';
    case Crypto = 'crypto';
    case DirectBank = 'direct_bank';

    public function label(): string
    {
        return match ($this) {
            self::Escrow => 'Escrow (TrendStar hold)',
            self::P2p => 'P2P transfer (Wise / Payoneer)',
            self::Crypto => 'Crypto P2P',
            self::DirectBank => 'Direct bank transfer',
        };
    }

    public function guaranteeApplies(): bool
    {
        return $this === self::Escrow;
    }

    /** Shown next to the method choice; empty for Escrow (it is guaranteed). */
    public function riskNote(): ?string
    {
        return match ($this) {
            self::Escrow => null,
            self::P2p => 'No TrendStar guarantee. The transfer happens outside TrendStar; keep the transfer receipt.',
            self::Crypto => 'No TrendStar guarantee. Crypto P2P is a grey zone in Bangladesh and carries bank-freeze risk; only use it if you accept that risk.',
            self::DirectBank => 'No TrendStar guarantee. A direct bank transfer cannot be reversed by TrendStar once sent.',
        };
    }

    /** Allowed payout channels per method. Anything else is rejected. */
    public function channels(): array
    {
        return match ($this) {
            self::Escrow => ['escrow_hold'],
            self::P2p => ['wise', 'payoneer', 'bank_transfer'],
            self::Crypto => ['crypto_p2p'],
            self::DirectBank => ['bank_transfer', 'swift'],
        };
    }

    public function requiresWalletAddress(): bool
    {
        return $this === self::Crypto;
    }
}
