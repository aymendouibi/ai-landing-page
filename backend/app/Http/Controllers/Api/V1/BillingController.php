<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppErrorLog;
use App\Models\SubscriptionPlan;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentException;
use App\Services\Billing\SubscriptionEntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function __construct(
        protected BillingService $billingService,
        protected SubscriptionEntitlementService $entitlementService
    ) {}

    /**
     * List all available subscription plans.
     */
    public function plans(): JsonResponse
    {
        $plans = SubscriptionPlan::where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return response()->json(['plans' => $plans]);
    }

    /**
     * Get current user's subscription, limits, and real-time usage summary.
     */
    public function subscription(Request $request): JsonResponse
    {
        return response()->json($this->entitlementService->getSummary($request->user()));
    }

    /**
     * Create Stripe checkout session for web subscription.
     */
    public function checkout(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_slug' => ['required', 'string', 'exists:subscription_plans,slug'],
            'interval' => ['nullable', 'string', 'in:monthly,yearly,annual'],
        ]);

        $plan = SubscriptionPlan::where('slug', $validated['plan_slug'])->firstOrFail();

        try {
            return response()->json($this->billingService->createStripeCheckoutSession(
                user: $request->user(),
                plan: $plan,
                interval: $validated['interval'] ?? 'monthly'
            ));
        } catch (PaymentException $e) {
            return $this->paymentError($request, $e, 'checkout');
        }
    }

    /**
     * Create Stripe billing portal session.
     */
    public function portal(Request $request): JsonResponse
    {
        try {
            return response()->json($this->billingService->createStripePortalSession($request->user()));
        } catch (PaymentException $e) {
            return $this->paymentError($request, $e, 'portal');
        }
    }

    /**
     * Create Stripe PaymentIntent for native mobile app PaymentSheet.
     */
    public function paymentIntent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'interval' => ['nullable', 'string', 'in:monthly,yearly,annual'],
        ]);

        try {
            return response()->json($this->billingService->createStripePaymentIntent(
                user: $request->user(),
                interval: $validated['interval'] ?? 'monthly'
            ));
        } catch (PaymentException $e) {
            return $this->paymentError($request, $e, 'payment_intent');
        }
    }

    /**
     * Switch plan. Premium needs a Stripe PaymentIntent that Stripe confirms was
     * paid by this user; the plan length comes from that payment, not the request.
     * Switching to free ends Premium straight away.
     */
    public function subscribe(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_slug' => ['required', 'string', 'in:free,pro'],
            'payment_intent_id' => ['required_if:plan_slug,pro', 'nullable', 'string', 'max:255'],
            // Still sent by older app versions; ignored.
            'interval' => ['nullable', 'string'],
            'provider' => ['nullable', 'string'],
        ]);

        $user = $request->user();

        if ($validated['plan_slug'] === 'free') {
            $this->billingService->cancelActiveSubscription($user);
            $plan = SubscriptionPlan::where('slug', 'free')->first();
        } else {
            try {
                $this->billingService->activateFromPaymentIntent($user, $validated['payment_intent_id']);
            } catch (PaymentException $e) {
                return $this->paymentError($request, $e, 'subscribe');
            }
            $plan = SubscriptionPlan::where('slug', 'pro')->first();
        }

        return response()->json([
            'message' => 'Successfully switched to ' . ($plan?->name ?? $validated['plan_slug']) . ' plan.',
            'summary' => $this->entitlementService->getSummary($user->fresh()),
        ]);
    }

    /**
     * Get complete billing and payment history for authenticated user.
     */
    public function history(Request $request): JsonResponse
    {
        return response()->json([
            'history' => $this->billingService->getUserBillingHistory($request->user()),
        ]);
    }

    /**
     * Re-read the user's in-app purchase state from RevenueCat's servers.
     * The request body is ignored: what the app claims is never trusted.
     */
    public function syncRevenueCat(Request $request): JsonResponse
    {
        try {
            $this->billingService->syncRevenueCatSubscription($request->user());
        } catch (PaymentException $e) {
            return $this->paymentError($request, $e, 'revenuecat_sync');
        }

        return response()->json([
            'message' => 'RevenueCat subscription synchronized successfully.',
            'summary' => $this->entitlementService->getSummary($request->user()->fresh()),
        ]);
    }

    protected function paymentError(Request $request, PaymentException $e, string $action): JsonResponse
    {
        if ($e->status >= 500) {
            AppErrorLog::logPaymentError(
                "Billing {$action} failed: " . $e->getMessage(),
                ['action' => $action],
                $request->user()?->id,
                $e
            );
        }

        return response()->json(['message' => $e->publicMessage()], $e->status);
    }
}
