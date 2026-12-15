<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppErrorLog;
use App\Services\Billing\BillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class BillingWebhookController extends Controller
{
    public function __construct(
        protected BillingService $billingService
    ) {}

    /**
     * Handle incoming Stripe webhook notifications. Only events signed with
     * STRIPE_WEBHOOK_SECRET are accepted.
     */
    public function stripe(Request $request): JsonResponse
    {
        $secret = config('services.stripe.webhook_secret');
        if (empty($secret)) {
            Log::error('Stripe webhook received but STRIPE_WEBHOOK_SECRET is not set.');

            return response()->json(['error' => 'Webhook not configured'], 503);
        }

        $payload = $request->getContent();
        if (!$this->billingService->verifyStripeSignature($payload, $request->header('Stripe-Signature'), $secret)) {
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        $event = json_decode($payload, true);
        if (!is_array($event)) {
            return response()->json(['error' => 'Invalid payload'], 400);
        }

        return $this->process('Stripe', $event, fn () => $this->billingService->handleStripeWebhook($event));
    }

    /**
     * Handle incoming RevenueCat webhook notifications. The Authorization header
     * must equal REVENUECAT_WEBHOOK_AUTHORIZATION.
     */
    public function revenuecat(Request $request): JsonResponse
    {
        $expectedAuth = (string) config('services.revenuecat.webhook_authorization');
        if ($expectedAuth === '') {
            Log::error('RevenueCat webhook received but REVENUECAT_WEBHOOK_AUTHORIZATION is not set.');

            return response()->json(['error' => 'Webhook not configured'], 503);
        }

        if (!hash_equals($expectedAuth, (string) $request->header('Authorization'))) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $payload = $request->all();

        return $this->process('RevenueCat', $payload['event'] ?? $payload, fn () => $this->billingService->handleRevenueCatWebhook($payload));
    }

    protected function process(string $provider, array $event, callable $handler): JsonResponse
    {
        try {
            return response()->json($handler());
        } catch (Throwable $e) {
            // Only identifiers are logged: payloads carry customer details.
            $context = ['event_id' => $event['id'] ?? null, 'event_type' => $event['type'] ?? null];
            Log::error("{$provider} webhook processing error: " . $e->getMessage(), $context);
            AppErrorLog::logPaymentError("{$provider} webhook processing exception: " . $e->getMessage(), $context, null, $e);

            // 500 makes the provider retry later.
            return response()->json(['error' => 'Webhook processing failed'], 500);
        }
    }
}
