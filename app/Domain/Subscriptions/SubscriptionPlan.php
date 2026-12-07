<?php

namespace App\Domain\Subscriptions;

/**
 * Subscription plans. Prices live in config/trendstar.php (subscriptions
 * key) — never hard-coded here — so the numbers live in one place and the
 * admin screen can later move them to the database without touching code.
 */
enum SubscriptionPlan: string
{
    case BrandPro = 'brand_pro';
    case CreatorBoost = 'creator_boost';
    case SponsorPremium = 'sponsor_premium';

    /** @return array<string, mixed> */
    public function config(): array
    {
        return (array) config('trendstar.subscriptions.'.$this->value, []);
    }

    public function label(): string
    {
        return (string) ($this->config()['label'] ?? $this->value);
    }

    /** Price in minor units (poisha). Sponsor Premium is ৳999/month (99,900). */
    public function priceMinor(): int
    {
        return (int) ($this->config()['price_minor'] ?? 0);
    }

    public function currency(): string
    {
        return (string) ($this->config()['currency'] ?? config('trendstar.default_currency', 'BDT'));
    }

    /** True while the price is undecided. All three prices are now decided. */
    public function isPriceUndecided(): bool
    {
        return (bool) ($this->config()['price_undecided'] ?? false);
    }

    /** @return string[] */
    public function perks(): array
    {
        return (array) ($this->config()['perks'] ?? []);
    }
}
