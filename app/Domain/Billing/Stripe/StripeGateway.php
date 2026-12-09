<?php

namespace App\Domain\Billing\Stripe;

/** The few Stripe calls FishDex makes. Faked in tests; the container uses StripeApiGateway. */
interface StripeGateway
{
    /** @return string customer id */
    public function createCustomer(string $email, string $name, array $metadata): string;

    /** @return string|null price id for a lookup key, null if it doesn't exist */
    public function priceIdForLookupKey(string $lookupKey): ?string;

    /** @return array{id: string, url: string} */
    public function createCheckoutSession(array $params): array;

    /** @return string portal URL */
    public function createPortalSession(string $customerId, string $returnUrl): string;

    /** @return array the subscription as Stripe returns it */
    public function retrieveSubscription(string $id): array;

    /** Stop (or resume) renewing at the end of the paid period. */
    public function setCancelAtPeriodEnd(string $id, bool $cancel): void;

    /** Cancel now (no refund). */
    public function cancelSubscription(string $id): void;
}
