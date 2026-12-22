<?php

namespace App\Domain\LaneI;

use App\Models\GiftShipment;
use App\Models\User;
use App\Support\DeadlockRetry;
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

        // Shipment + score recompute in one transaction: the score
        // recompute locks the creator row, so a seed racing a
        // transition cannot leave a stale score behind.
        return DeadlockRetry::transaction(function () use ($brand, $creator, $productName, $productValueMinor) {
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
        });
    }

    public function transition(GiftShipment $shipment, string $to, ?string $postUrl = null): GiftShipment
    {
        return DeadlockRetry::transaction(function () use ($shipment, $to, $postUrl) {
            // Lock the shipment and re-read its status: simultaneous
            // transitions serialise, and the loser is judged against
            // the winner's status instead of overwriting it (e.g. a
            // stale pending -> shipped replaying over shipped, or a
            // lost/posted race flipping a terminal state). The score
            // recompute runs inside the same transaction (it locks
            // the creator row next: shipment -> creator user).
            GiftShipment::query()->whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            $shipment->refresh();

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
        });
    }
}
