<?php

namespace App\Domain\Subscriptions;

use RuntimeException;

/**
 * A subscription charge failed at the gateway (WS-3 G1 groundwork).
 *
 * Thrown by SubscriptionService::subscribe()/renew() after the failed
 * attempt has been recorded as a subscription_payments row with
 * status='failed'. No subscription is created, extended, or activated.
 * The controller turns this into a failure flash; dunning (retry,
 * past_due, grace) is a later step that builds on these rows.
 */
final class SubscriptionPaymentFailedException extends RuntimeException
{
    public function __construct(
        public readonly ?string $failureReason = null,
    ) {
        parent::__construct(
            $failureReason !== null && $failureReason !== ''
                ? "Subscription payment failed: {$failureReason}"
                : 'Subscription payment failed.'
        );
    }
}
