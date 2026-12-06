<?php

namespace App\Domain\LaneI;

use App\Models\GiftShipment;
use App\Models\User;
use InvalidArgumentException;

/**
 * Gifting / Seeding.
 *
 * seed() sends a product only — no cash, no Deal, no escrow. transition()
 * walks the legal steps only (pending -> shipped -> received -> posted /
 * no_post / lost); a posted shipment must carry the post URL. Every
 * transition recomputes the creator's seeder score.
 */
final class GiftingService
{
    public function __construct(private readonly SeederScoreService $scores = new SeederScoreService) {}

    public function seed(User $brand, User $creator, string $productName, ?int $productValueMinor = null): GiftShipment
    {
        if ($brand->is($creator)) {
            throw new InvalidArgumentException('A brand cannot seed a product to itself.');
        }

        $shipment = new GiftShipment;
        $shipment->forceFill([
            'brand_user_id' => $brand->id,
            'creator_user_id' => $creator->id,
            'product_name' => $productName,
            'product_value_minor' => $productValueMinor,
            'currency' => config('trendstar.default_currency', 'BDT'),
            'status' => 'pending',
        ])->save();

        $this->scores->recomputeFor($creator->id);

        return $shipment->fresh();
    }

    public function transition(GiftShipment $shipment, string $to, ?string $postUrl = null): GiftShipment
    {
        if (! $shipment->canTransitionTo($to)) {
            throw new InvalidArgumentException("Cannot move a {$shipment->status} shipment to {$to}.");
        }
        if ($to === 'posted' && empty($postUrl)) {
            throw new InvalidArgumentException('A posted shipment needs its post URL.');
        }

        $updates = ['status' => $to];
        if ($to === 'shipped') {
            $updates['shipped_at'] = now();
        }
        if ($to === 'received') {
            $updates['received_at'] = now();
        }
        if ($to === 'posted') {
            $updates['posted_at'] = now();
            $updates['post_url'] = $postUrl;
        }

        $shipment->forceFill($updates)->save();
        $this->scores->recomputeFor($shipment->creator_user_id);

        return $shipment->fresh();
    }
}
