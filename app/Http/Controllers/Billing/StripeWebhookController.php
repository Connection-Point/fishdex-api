<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Services\StripeBilling;
use App\Domain\Identity\Models\User;
use App\Http\Controllers\Controller;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Stripe → FishDex. Verifies the signature, ignores repeats, and keeps subscriptions + users.plan
 * in step. If handling fails the event is not recorded, so Stripe's retry runs it again. Always answers 2xx for events it doesn't use, so Stripe doesn't retry them.
 */
class StripeWebhookController extends Controller
{
    private const SUBSCRIPTION_EVENTS = [
        'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted',
        'customer.subscription.paused', 'customer.subscription.resumed',
    ];

    public function __invoke(Request $request, StripeBilling $billing): Response
    {
        $secret = (string) config('fishdex.billing.stripe.webhook_secret');
        abort_if($secret === '', 404);

        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response('invalid signature', 400);
        }

        $type = $event->type;
        $object = $event->data->object->toArray();

        try {
            DB::transaction(function () use ($event, $type, $object, $billing) {
                DB::table('billing_events')->insert([
                    'provider' => 'stripe', 'event_id' => $event->id, 'type' => $type,
                    'processed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);

                if ($type === 'checkout.session.completed' && ($object['mode'] ?? null) === 'subscription' && ! empty($object['subscription'])) {
                    $owner = isset($object['client_reference_id'])
                        ? User::query()->where('public_id', $object['client_reference_id'])->first()
                        : null;
                    $billing->retrieveAndApply($object['subscription'], $owner);
                } elseif (in_array($type, self::SUBSCRIPTION_EVENTS, true)) {
                    // Events can arrive out of order: read the subscription as it is now.
                    $billing->retrieveAndApply($object['id']);
                }
            });
        } catch (UniqueConstraintViolationException) {
            return response('duplicate', 200);
        }

        return response('ok', 200);
    }
}
