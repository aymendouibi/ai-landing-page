<?php

namespace App\Services\Billing;

use App\Enums\BillingProvider;
use App\Enums\SubscriptionStatus;
use App\Models\BillingCustomer;
use App\Models\BillingEvent;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class BillingService
{
    protected const STRIPE_API = 'https://api.stripe.com/v1';

    protected const REVENUECAT_API = 'https://api.revenuecat.com/v1';

    /** Premium prices in euro cents, the only amounts a payment is accepted for. */
    public const PRICES = [
        'monthly' => 499,
        'yearly' => 3990,
    ];

    public const CURRENCY = 'eur';

    /** Our own billing-event type for a payment that activated Premium. */
    public const PAYMENT_EVENT = 'payment.succeeded';

    /**
     * Mock mode is only for local development and tests without a Stripe key.
     * Production without a key fails loudly instead of handing out fake payments.
     */
    public function isMockMode(): bool
    {
        return empty(config('services.stripe.secret'))
            && app()->environment('local', 'testing');
    }

    public static function normalizeInterval(?string $interval): string
    {
        return in_array($interval, ['yearly', 'annual'], true) ? 'yearly' : 'monthly';
    }

    protected function stripe(): PendingRequest
    {
        $secret = config('services.stripe.secret');
        if (empty($secret)) {
            throw new PaymentException('Payments are not configured.', 503);
        }

        return Http::withToken($secret)->asForm()->timeout(20);
    }

    /**
     * Create a Stripe Checkout Session for web subscriptions.
     */
    public function createStripeCheckoutSession(User $user, SubscriptionPlan $plan, string $interval = 'monthly'): array
    {
        $interval = self::normalizeInterval($interval);

        if ($plan->slug === 'free') {
            throw new PaymentException('The free plan does not need a checkout.', 422);
        }

        if ($this->isMockMode()) {
            $mockSessionId = 'cs_mock_' . Str::random(24);

            return [
                'session_id' => $mockSessionId,
                'checkout_url' => "https://checkout.stripe.com/pay/{$mockSessionId}",
                'mode' => 'subscription',
                'plan' => $plan->slug,
                'is_mock' => true,
            ];
        }

        $priceId = $interval === 'yearly' ? $plan->stripe_price_annual_id : $plan->stripe_price_monthly_id;
        if (empty($priceId)) {
            throw new PaymentException('This plan is not available for web checkout.', 422);
        }

        $customer = $this->getOrCreateStripeCustomer($user);

        $response = $this->stripe()->post(self::STRIPE_API . '/checkout/sessions', [
            'mode' => 'subscription',
            'customer' => $customer->stripe_customer_id,
            'line_items[0][price]' => $priceId,
            'line_items[0][quantity]' => 1,
            'success_url' => url('/dashboard?session_id={CHECKOUT_SESSION_ID}&billing=success'),
            'cancel_url' => url('/dashboard?billing=cancelled'),
            'client_reference_id' => (string) $user->id,
            'metadata[user_id]' => (string) $user->id,
            'metadata[plan_slug]' => $plan->slug,
            'metadata[interval]' => $interval,
            'subscription_data[metadata][user_id]' => (string) $user->id,
        ]);

        if (!$response->successful()) {
            throw new PaymentException('Stripe checkout session creation failed: ' . $response->body());
        }

        $data = $response->json();

        return [
            'session_id' => $data['id'],
            'checkout_url' => $data['url'],
            'mode' => $data['mode'] ?? 'subscription',
            'plan' => $plan->slug,
        ];
    }

    /**
     * Create a Stripe PaymentIntent for the native mobile PaymentSheet.
     */
    public function createStripePaymentIntent(User $user, string $interval = 'monthly'): array
    {
        $interval = self::normalizeInterval($interval);
        $amount = self::PRICES[$interval];

        if ($this->isMockMode()) {
            // Matches the Stripe SDK client secret format: ^pi_[^_]+_secret_[^_]+$
            $mockPiId = 'pi_mock' . Str::lower(Str::random(24));

            return [
                'paymentIntentId' => $mockPiId,
                'clientSecret' => "{$mockPiId}_secret_" . Str::lower(Str::random(24)),
                'amount' => $amount,
                'currency' => self::CURRENCY,
                'customer' => 'cus_mock' . Str::random(14),
                'is_mock' => true,
            ];
        }

        $customer = $this->getOrCreateStripeCustomer($user);
        $response = $this->postPaymentIntent($user, $customer, $interval, $amount);

        // A customer deleted on Stripe's side: recreate it and retry once.
        if (!$response->successful() && ($response->json('error.param') === 'customer')) {
            $customer = $this->getOrCreateStripeCustomer($user, forceFresh: true);
            $response = $this->postPaymentIntent($user, $customer, $interval, $amount);
        }

        if (!$response->successful()) {
            throw new PaymentException('Stripe PaymentIntent creation failed: ' . $response->body());
        }

        $data = $response->json();

        return [
            'paymentIntentId' => $data['id'],
            'clientSecret' => $data['client_secret'],
            'amount' => $data['amount'],
            'currency' => $data['currency'],
            'customer' => $customer->stripe_customer_id,
            'is_mock' => false,
        ];
    }

    protected function postPaymentIntent(User $user, BillingCustomer $customer, string $interval, int $amount)
    {
        return $this->stripe()->post(self::STRIPE_API . '/payment_intents', [
            'amount' => $amount,
            'currency' => self::CURRENCY,
            'customer' => $customer->stripe_customer_id,
            'automatic_payment_methods[enabled]' => 'true',
            'description' => "AI Landing Page Premium - {$interval}",
            'metadata[user_id]' => (string) $user->id,
            'metadata[interval]' => $interval,
        ]);
    }

    /**
     * Activate Premium for a PaymentIntent the app says it paid. Stripe is asked
     * for the PaymentIntent, so only a real, successful payment of the right
     * amount, made by this user and not used before, activates anything.
     */
    public function activateFromPaymentIntent(User $user, string $paymentIntentId): Subscription
    {
        if ($this->isMockMode()) {
            if (!str_starts_with($paymentIntentId, 'pi_mock')) {
                throw new PaymentException('Unknown payment.', 422);
            }

            return $this->activatePaidIntent($user, [
                'id' => $paymentIntentId,
                'status' => 'succeeded',
                'amount' => self::PRICES['monthly'],
                'currency' => self::CURRENCY,
                'metadata' => ['user_id' => (string) $user->id, 'interval' => 'monthly'],
            ]);
        }

        if (!preg_match('/^pi_[A-Za-z0-9]+$/', $paymentIntentId)) {
            throw new PaymentException('Unknown payment.', 422);
        }

        $response = $this->stripe()->get(self::STRIPE_API . '/payment_intents/' . $paymentIntentId);
        if ($response->status() === 404) {
            throw new PaymentException('Unknown payment.', 422);
        }
        if (!$response->successful()) {
            throw new PaymentException('Stripe PaymentIntent lookup failed: ' . $response->body());
        }

        return $this->activatePaidIntent($user, $response->json());
    }

    /**
     * Check a PaymentIntent (from Stripe's API or a signed webhook) and give its
     * owner Premium for the period it paid for. Safe to call twice for the same
     * payment: the second call returns the subscription the first one made.
     */
    public function activatePaidIntent(User $user, array $intent): Subscription
    {
        $intentId = (string) ($intent['id'] ?? '');
        $interval = self::normalizeInterval($intent['metadata']['interval'] ?? $intent['metadata']['plan'] ?? null);

        if (($intent['status'] ?? null) !== 'succeeded') {
            throw new PaymentException('This payment has not succeeded.', 402);
        }
        if ((string) ($intent['metadata']['user_id'] ?? '') !== (string) $user->id) {
            throw new PaymentException('This payment belongs to another account.', 403);
        }
        if (strtolower((string) ($intent['currency'] ?? '')) !== self::CURRENCY
            || (int) ($intent['amount_received'] ?? $intent['amount'] ?? 0) < self::PRICES[$interval]) {
            throw new PaymentException('The payment amount does not match the plan.', 422);
        }

        $plan = SubscriptionPlan::where('slug', 'pro')->firstOrFail();

        return DB::transaction(function () use ($user, $intent, $intentId, $interval, $plan) {
            $existing = Subscription::where('provider_subscription_id', $intentId)->lockForUpdate()->first();
            if ($existing) {
                if ($existing->user_id !== $user->id) {
                    throw new PaymentException('This payment belongs to another account.', 403);
                }

                return $existing;
            }

            // Paying again before the current period ends adds the new period on top.
            $current = Subscription::where('user_id', $user->id)->currentlyActive()->latest('current_period_end')->first();
            $from = ($current?->current_period_end && $current->current_period_end->isFuture())
                ? $current->current_period_end->copy()
                : now();

            Subscription::where('user_id', $user->id)
                ->where('status', SubscriptionStatus::Active)
                ->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);

            $subscription = Subscription::create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Active,
                'provider' => BillingProvider::Stripe,
                'provider_subscription_id' => $intentId,
                'current_period_start' => now(),
                'current_period_end' => $interval === 'yearly' ? $from->addYear() : $from->addMonth(),
            ]);

            $customer = BillingCustomer::firstOrCreate(['user_id' => $user->id]);
            BillingEvent::firstOrCreate(
                ['provider_event_id' => 'payment_' . $intentId],
                [
                    'billing_customer_id' => $customer->id,
                    'provider' => BillingProvider::Stripe->value,
                    'event_type' => self::PAYMENT_EVENT,
                    'payload' => [
                        'payment_intent_id' => $intentId,
                        'interval' => $interval,
                        'amount' => (int) ($intent['amount_received'] ?? $intent['amount']),
                        'currency' => self::CURRENCY,
                        'paid_at' => now()->toIso8601String(),
                    ],
                    'processed' => true,
                ]
            );

            return $subscription;
        });
    }

    /**
     * Stop a user's Premium now (the "switch to free" action).
     */
    public function cancelActiveSubscription(User $user): void
    {
        Subscription::where('user_id', $user->id)
            ->where('status', SubscriptionStatus::Active)
            ->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);
    }

    /**
     * Create a Stripe Customer Portal session for subscription cancellation and invoices.
     */
    public function createStripePortalSession(User $user): array
    {
        $customer = $user->billingCustomer;

        if (!$customer || !$customer->stripe_customer_id) {
            throw new PaymentException('No billing account was found for this user.', 404);
        }

        if ($this->isMockMode()) {
            return ['portal_url' => 'https://billing.stripe.com/p/session/test_mock_portal', 'is_mock' => true];
        }

        $response = $this->stripe()->post(self::STRIPE_API . '/billing_portal/sessions', [
            'customer' => $customer->stripe_customer_id,
            'return_url' => url('/dashboard'),
        ]);

        if (!$response->successful()) {
            throw new PaymentException('Stripe portal session creation failed: ' . $response->body());
        }

        return ['portal_url' => $response->json('url')];
    }

    /**
     * Check a Stripe-Signature header against the raw request body
     * (https://docs.stripe.com/webhooks#verify-manually).
     */
    public function verifyStripeSignature(string $payload, ?string $header, string $secret, int $tolerance = 300): bool
    {
        if (empty($header)) {
            return false;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, null);
            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1' && $value !== null) {
                $signatures[] = $value;
            }
        }

        if (!$timestamp || !ctype_digit($timestamp) || empty($signatures)) {
            return false;
        }
        if (abs(time() - (int) $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Idempotently process a Stripe webhook event whose signature was already checked.
     */
    public function handleStripeWebhook(array $event): array
    {
        $eventId = $event['id'] ?? null;
        $eventType = $event['type'] ?? 'unknown';

        if (!$eventId) {
            throw new PaymentException('Missing event id in webhook payload.', 400);
        }

        $existingEvent = BillingEvent::where('provider_event_id', $eventId)->first();
        if ($existingEvent && $existingEvent->processed) {
            return ['status' => 'already_processed', 'event_id' => $eventId];
        }

        $dataObject = $event['data']['object'] ?? [];
        $customerId = $dataObject['customer'] ?? null;

        $customer = $customerId ? BillingCustomer::where('stripe_customer_id', $customerId)->first() : null;

        if (!$customer && isset($dataObject['metadata']['user_id']) && Str::isUuid((string) $dataObject['metadata']['user_id'])) {
            $user = User::find($dataObject['metadata']['user_id']);
            if ($user) {
                $customer = BillingCustomer::firstOrCreate(['user_id' => $user->id]);
                if ($customerId && !$customer->stripe_customer_id) {
                    $customer->update(['stripe_customer_id' => $customerId]);
                }
            }
        }

        if (!$customer) {
            return ['status' => 'ignored_unknown_customer', 'event_id' => $eventId];
        }

        DB::transaction(function () use ($customer, $eventId, $eventType, $event, $dataObject) {
            $billingEvent = BillingEvent::updateOrCreate(
                ['provider_event_id' => $eventId],
                [
                    'billing_customer_id' => $customer->id,
                    'provider' => 'stripe',
                    'event_type' => $eventType,
                    'payload' => $event,
                    'processed' => false,
                ]
            );

            switch ($eventType) {
                case 'checkout.session.completed':
                    $this->handleCheckoutSessionCompleted($customer, $dataObject);
                    break;

                case 'payment_intent.succeeded':
                    $this->handlePaymentIntentSucceeded($customer, $dataObject);
                    break;

                case 'customer.subscription.updated':
                    $this->handleSubscriptionUpdated($customer, $dataObject);
                    break;

                case 'customer.subscription.deleted':
                    $this->handleSubscriptionDeleted($customer, $dataObject);
                    break;

                case 'invoice.payment_failed':
                    $this->handleInvoicePaymentFailed($customer, $dataObject);
                    break;
            }

            $billingEvent->update(['processed' => true]);
        });

        return ['status' => 'success', 'event_id' => $eventId, 'event_type' => $eventType];
    }

    protected function handleCheckoutSessionCompleted(BillingCustomer $customer, array $session): void
    {
        if (($session['payment_status'] ?? null) !== 'paid') {
            return;
        }

        $plan = SubscriptionPlan::where('slug', $session['metadata']['plan_slug'] ?? 'pro')->first()
            ?? SubscriptionPlan::where('slug', 'pro')->first();
        if (!$plan || $plan->slug === 'free') {
            return;
        }

        $providerId = $session['subscription'] ?? $session['id'];
        if (Subscription::where('provider_subscription_id', $providerId)->exists()) {
            return;
        }

        $interval = self::normalizeInterval($session['metadata']['interval'] ?? null);

        Subscription::where('user_id', $customer->user_id)
            ->where('status', SubscriptionStatus::Active)
            ->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);

        Subscription::create([
            'user_id' => $customer->user_id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active,
            'provider' => BillingProvider::Stripe,
            'provider_subscription_id' => $providerId,
            'current_period_start' => now(),
            // customer.subscription.updated later sets Stripe's own period end.
            'current_period_end' => $interval === 'yearly' ? now()->addYear() : now()->addMonth(),
        ]);
    }

    protected function handlePaymentIntentSucceeded(BillingCustomer $customer, array $intent): void
    {
        // Only PaymentSheet payments carry our metadata; invoice payments for
        // Stripe subscriptions are handled through the subscription events.
        if (empty($intent['metadata']['user_id'])) {
            return;
        }

        $user = User::find($customer->user_id);
        if (!$user) {
            return;
        }

        $intent['status'] = $intent['status'] ?? 'succeeded';

        try {
            $this->activatePaidIntent($user, $intent);
        } catch (PaymentException $e) {
            // A payment that doesn't match a plan is recorded but grants nothing.
            \App\Models\AppErrorLog::logPaymentError(
                'Stripe payment_intent.succeeded rejected: ' . $e->getMessage(),
                ['payment_intent_id' => $intent['id'] ?? null],
                $user->id
            );
        }
    }

    protected function handleSubscriptionUpdated(BillingCustomer $customer, array $stripeSub): void
    {
        $status = match ($stripeSub['status'] ?? null) {
            'active', 'trialing' => SubscriptionStatus::Active,
            'canceled' => SubscriptionStatus::Cancelled,
            'incomplete_expired' => SubscriptionStatus::Expired,
            default => SubscriptionStatus::PastDue, // past_due, unpaid, incomplete, paused
        };

        $periodEnd = $stripeSub['current_period_end'] ?? $stripeSub['items']['data'][0]['current_period_end'] ?? null;

        $update = ['status' => $status];
        if ($periodEnd) {
            $update['current_period_end'] = Carbon::createFromTimestamp($periodEnd);
        }

        Subscription::where('user_id', $customer->user_id)
            ->where('provider_subscription_id', $stripeSub['id'] ?? '')
            ->update($update);
    }

    protected function handleSubscriptionDeleted(BillingCustomer $customer, array $stripeSub): void
    {
        Subscription::where('user_id', $customer->user_id)
            ->where('provider_subscription_id', $stripeSub['id'] ?? '')
            ->update([
                'status' => SubscriptionStatus::Cancelled,
                'cancelled_at' => now(),
            ]);
    }

    protected function handleInvoicePaymentFailed(BillingCustomer $customer, array $invoice): void
    {
        $subscriptionId = $invoice['subscription'] ?? $invoice['parent']['subscription_details']['subscription'] ?? null;
        if (!$subscriptionId) {
            return;
        }

        Subscription::where('user_id', $customer->user_id)
            ->where('provider_subscription_id', $subscriptionId)
            ->where('status', SubscriptionStatus::Active)
            ->update(['status' => SubscriptionStatus::PastDue]);
    }

    public function getOrCreateStripeCustomer(User $user, bool $forceFresh = false): BillingCustomer
    {
        $customer = $user->billingCustomer;

        if ($this->isMockMode()) {
            if ($customer?->stripe_customer_id) {
                return $customer;
            }

            return BillingCustomer::updateOrCreate(
                ['user_id' => $user->id],
                ['stripe_customer_id' => 'cus_mock' . Str::random(14)]
            );
        }

        $existingId = $customer?->stripe_customer_id;
        if (!$forceFresh && $existingId && !str_starts_with($existingId, 'cus_mock')) {
            $verify = $this->stripe()->get(self::STRIPE_API . '/customers/' . $existingId);
            // Only a missing or deleted customer is replaced; any other failure keeps it.
            if ($verify->status() !== 404 && !$verify->json('deleted')) {
                return $customer;
            }
        }

        $response = $this->stripe()->post(self::STRIPE_API . '/customers', [
            'email' => $user->email,
            'name' => $user->name,
            'metadata[user_id]' => (string) $user->id,
        ]);

        if (!$response->successful()) {
            throw new PaymentException('Stripe customer creation failed: ' . $response->body());
        }

        return BillingCustomer::updateOrCreate(
            ['user_id' => $user->id],
            ['stripe_customer_id' => $response->json('id')]
        );
    }

    /**
     * The user's real payments, newest first. Only records of money actually
     * received are listed, with the amount that was paid.
     */
    public function getUserBillingHistory(User $user): array
    {
        $customer = $user->billingCustomer;
        if (!$customer) {
            return [];
        }

        $events = BillingEvent::where('billing_customer_id', $customer->id)
            ->where(function ($q) {
                $q->where('event_type', self::PAYMENT_EVENT)
                    ->orWhere(fn ($q) => $q->where('provider', 'revenuecat')
                        ->whereIn('event_type', ['INITIAL_PURCHASE', 'RENEWAL', 'PRODUCT_CHANGE', 'NON_RENEWING_PURCHASE']));
            })
            ->orderBy('created_at', 'desc')
            ->get();

        $history = [];
        foreach ($events as $event) {
            $payload = $event->payload ?? [];

            if ($event->event_type === self::PAYMENT_EVENT) {
                $amount = ((int) ($payload['amount'] ?? 0)) / 100;
                $currency = strtoupper($payload['currency'] ?? self::CURRENCY);
                $interval = $payload['interval'] ?? 'monthly';
                $reference = $payload['payment_intent_id'] ?? $event->provider_event_id;
            } else {
                $rc = $payload['event'] ?? $payload;
                $amount = (float) ($rc['price_in_purchased_currency'] ?? $rc['price'] ?? 0);
                $currency = strtoupper($rc['currency'] ?? 'EUR');
                $productId = strtolower($rc['product_id'] ?? '');
                $interval = (str_contains($productId, 'year') || str_contains($productId, 'annual')) ? 'yearly' : 'monthly';
                $reference = $rc['transaction_id'] ?? $event->provider_event_id;
            }

            $isYearly = $interval === 'yearly';

            $history[] = [
                'id' => $event->id,
                'title' => $isYearly ? 'Yearly Premium Subscription' : 'Monthly Premium Subscription',
                'plan' => 'Premium',
                'interval' => $interval,
                'amount' => round($amount, 2),
                'currency' => $currency,
                'formatted_amount' => ($currency === 'EUR' ? '€' : $currency . ' ') . number_format($amount, 2),
                'provider' => $event->provider ?? 'stripe',
                'status' => 'Paid',
                'reference' => $reference,
                'date' => $event->created_at->format('M d, Y'),
                'time' => $event->created_at->format('H:i'),
                'created_at' => $event->created_at->toIso8601String(),
            ];
        }

        return $history;
    }

    /**
     * Handle a RevenueCat webhook event whose Authorization header was already checked.
     */
    public function handleRevenueCatWebhook(array $payload): array
    {
        $event = $payload['event'] ?? $payload;
        $eventId = $event['id'] ?? null;
        $eventType = $event['type'] ?? 'unknown';
        $appUserId = $event['app_user_id'] ?? $event['original_app_user_id'] ?? null;

        if (!$eventId) {
            throw new PaymentException('Missing event id in RevenueCat webhook payload.', 400);
        }

        $existingEvent = BillingEvent::where('provider_event_id', $eventId)->first();
        if ($existingEvent && $existingEvent->processed) {
            return ['status' => 'already_processed', 'event_id' => $eventId];
        }

        // Anonymous RevenueCat ids ($RCAnonymousID:...) are not our users.
        if (!$appUserId || !Str::isUuid((string) $appUserId)) {
            return ['status' => 'ignored_missing_app_user_id', 'event_id' => $eventId];
        }

        $user = User::find($appUserId);
        if (!$user) {
            return ['status' => 'ignored_unknown_user', 'event_id' => $eventId];
        }

        DB::transaction(function () use ($user, $eventId, $eventType, $event, $payload) {
            $customer = BillingCustomer::firstOrCreate(['user_id' => $user->id]);

            $billingEvent = BillingEvent::updateOrCreate(
                ['provider_event_id' => $eventId],
                [
                    'billing_customer_id' => $customer->id,
                    'provider' => 'revenuecat',
                    'event_type' => $eventType,
                    'payload' => $payload,
                    'processed' => false,
                ]
            );

            switch ($eventType) {
                case 'INITIAL_PURCHASE':
                case 'RENEWAL':
                case 'PRODUCT_CHANGE':
                case 'UNCANCELLATION':
                case 'NON_RENEWING_PURCHASE':
                    $start = isset($event['purchased_at_ms'])
                        ? Carbon::createFromTimestampMs($event['purchased_at_ms'])
                        : now();
                    // A missing expiration means a lifetime purchase.
                    $end = isset($event['expiration_at_ms'])
                        ? Carbon::createFromTimestampMs($event['expiration_at_ms'])
                        : null;

                    $this->activateRevenueCat($user, $event['transaction_id'] ?? $eventId, $start, $end);
                    break;

                case 'CANCELLATION':
                    // Auto-renew turned off: Premium stays until EXPIRATION.
                    $this->revenueCatSubscription($user)?->update(['cancelled_at' => now()]);
                    break;

                case 'EXPIRATION':
                    $this->revenueCatSubscription($user)?->update([
                        'status' => SubscriptionStatus::Expired,
                        'current_period_end' => now(),
                    ]);
                    break;

                case 'BILLING_ISSUE':
                    $this->revenueCatSubscription($user)?->update(['status' => SubscriptionStatus::PastDue]);
                    break;
            }

            $billingEvent->update(['processed' => true]);
        });

        return ['status' => 'success', 'event_id' => $eventId, 'event_type' => $eventType];
    }

    protected function revenueCatSubscription(User $user): ?Subscription
    {
        return Subscription::where('user_id', $user->id)
            ->where('provider', BillingProvider::RevenueCat)
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])
            ->latest('created_at')
            ->first();
    }

    protected function activateRevenueCat(User $user, ?string $transactionId, Carbon $start, ?Carbon $end): ?Subscription
    {
        $proPlan = SubscriptionPlan::where('slug', 'pro')->first();
        if (!$proPlan) {
            return null;
        }

        return Subscription::updateOrCreate(
            ['user_id' => $user->id, 'provider' => BillingProvider::RevenueCat],
            [
                'plan_id' => $proPlan->id,
                'status' => SubscriptionStatus::Active,
                'provider_subscription_id' => $transactionId,
                'current_period_start' => $start,
                'current_period_end' => $end,
                'cancelled_at' => null,
            ]
        );
    }

    /**
     * Bring the user's RevenueCat Premium in line with what RevenueCat's servers
     * say. Nothing the app sends is trusted.
     */
    public function syncRevenueCatSubscription(User $user): ?Subscription
    {
        $apiKey = config('services.revenuecat.api_key');
        if (empty($apiKey)) {
            throw new PaymentException('In-app purchases are not configured.', 503);
        }

        $response = Http::withToken($apiKey)->timeout(20)
            ->get(self::REVENUECAT_API . '/subscribers/' . rawurlencode((string) $user->id));

        if (!$response->successful()) {
            throw new PaymentException('RevenueCat subscriber lookup failed: ' . $response->body());
        }

        $entitlements = $response->json('subscriber.entitlements') ?? [];
        $active = null;
        foreach ((array) config('services.revenuecat.entitlement_ids') as $id) {
            $entitlement = $entitlements[$id] ?? null;
            if (!$entitlement) {
                continue;
            }
            $expires = isset($entitlement['expires_date']) ? Carbon::parse($entitlement['expires_date']) : null;
            if ($expires === null || $expires->isFuture()) {
                $active = $entitlement + ['_expires' => $expires];
                break;
            }
        }

        if (!$active) {
            $sub = $this->revenueCatSubscription($user);
            $sub?->update(['status' => SubscriptionStatus::Expired, 'current_period_end' => now()]);

            return $sub;
        }

        $start = isset($active['purchase_date']) ? Carbon::parse($active['purchase_date']) : now();

        return $this->activateRevenueCat(
            $user,
            $active['product_identifier'] ?? null,
            $start,
            $active['_expires']
        );
    }
}
