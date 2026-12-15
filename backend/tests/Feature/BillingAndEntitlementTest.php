<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Enums\WebsiteStatus;
use App\Models\BillingCustomer;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Website;
use App\Services\Documents\DefaultDocumentFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BillingAndEntitlementTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Project $project;
    protected SubscriptionPlan $freePlan;
    protected SubscriptionPlan $proPlan;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('hosting');

        config([
            'services.stripe.secret' => 'sk_test_fake',
            'services.stripe.webhook_secret' => 'whsec_test_secret',
            'services.revenuecat.webhook_authorization' => 'Bearer rc_test_webhook_secret',
            'services.revenuecat.api_key' => 'sk_rc_test',
        ]);

        $this->user = User::factory()->create();

        $this->freePlan = SubscriptionPlan::create([
            'name' => 'Free',
            'slug' => 'free',
            'limits' => [
                'max_websites' => 2,
                'max_published' => 1,
                'ai_generations_monthly' => 4,
                'ai_edits_monthly' => 20,
                'custom_domains' => 0,
                'has_ads' => true,
                'all_templates' => false,
                'ssl_enabled' => false,
            ],
            'price_monthly' => 0,
            'is_active' => true,
        ]);

        $this->proPlan = SubscriptionPlan::create([
            'name' => 'Premium',
            'slug' => 'pro',
            'google_play_product_id' => 'com.aibuilder.pro_monthly',
            'limits' => [
                'max_websites' => 10,
                'max_published' => 5,
                'ai_generations_monthly' => 90,
                'ai_edits_monthly' => 100,
                'custom_domains' => 5,
                'has_ads' => false,
                'all_templates' => true,
                'premium_templates' => true,
                'ssl_enabled' => true,
            ],
            'price_monthly' => 9.99,
            'is_active' => true,
        ]);

        $this->project = Project::create([
            'user_id' => $this->user->id,
            'name' => 'Entitlement Test Project',
            'slug' => 'entitlement-test-project',
        ]);
    }

    public function test_can_list_plans_and_get_user_entitlement_summary(): void
    {
        $plansResponse = $this->actingAs($this->user, 'sanctum')->getJson('/api/v1/billing/plans');
        $plansResponse->assertStatus(200)
            ->assertJsonStructure(['plans' => [['name', 'slug', 'limits']]]);

        $subResponse = $this->actingAs($this->user, 'sanctum')->getJson('/api/v1/billing/subscription');
        $subResponse->assertStatus(200)
            ->assertJsonPath('plan.slug', 'free')
            ->assertJsonStructure(['limits', 'usage']);
    }

    public function test_free_user_cannot_attach_custom_domain(): void
    {
        $website = Website::create([
            'project_id' => $this->project->id,
            'name' => 'Free Site',
            'slug' => 'free-site',
            'subdomain' => 'free-site',
            'document' => DefaultDocumentFactory::createDefault('Free Site'),
        ]);

        $response = $this->actingAs($this->user, 'sanctum')->postJson("/api/v1/websites/{$website->id}/domains", [
            'domain' => 'https://custom.mybrand.com',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('error', 'subscription_limit_exceeded')
            ->assertJsonPath('entitlement.metric', 'custom_domains')
            ->assertJsonPath('entitlement.upgrade_required', true);
    }

    public function test_free_user_hits_website_limit(): void
    {
        // Limit is 2
        Website::create([
            'project_id' => $this->project->id,
            'name' => 'Site 1',
            'slug' => 'site-1',
            'subdomain' => 'site-1',
            'document' => DefaultDocumentFactory::createDefault('Site 1'),
        ]);

        Website::create([
            'project_id' => $this->project->id,
            'name' => 'Site 2',
            'slug' => 'site-2',
            'subdomain' => 'site-2',
            'document' => DefaultDocumentFactory::createDefault('Site 2'),
        ]);

        // Attempt to create 3rd website
        $response = $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/websites', [
            'project_id' => $this->project->id,
            'name' => 'Site 3 (Limit Exceeded)',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('error', 'subscription_limit_exceeded')
            ->assertJsonPath('entitlement.metric', 'max_websites');
    }

    public function test_free_user_hits_published_website_limit(): void
    {
        // 1st site published
        $site1 = Website::create([
            'project_id' => $this->project->id,
            'name' => 'Published Site 1',
            'slug' => 'pub-1',
            'subdomain' => 'pub-1',
            'document' => DefaultDocumentFactory::createDefault('Published Site 1'),
            'status' => WebsiteStatus::Draft,
        ]);

        $pubRes1 = $this->actingAs($this->user, 'sanctum')->postJson("/api/v1/websites/{$site1->id}/publish");
        $pubRes1->assertStatus(200);

        // 2nd site publication should fail (limit is 1 for Free)
        $site2 = Website::create([
            'project_id' => $this->project->id,
            'name' => 'Published Site 2',
            'slug' => 'pub-2',
            'subdomain' => 'pub-2',
            'document' => DefaultDocumentFactory::createDefault('Published Site 2'),
            'status' => WebsiteStatus::Draft,
        ]);

        $pubRes2 = $this->actingAs($this->user, 'sanctum')->postJson("/api/v1/websites/{$site2->id}/publish");
        $pubRes2->assertStatus(403)
            ->assertJsonPath('error', 'subscription_limit_exceeded')
            ->assertJsonPath('entitlement.metric', 'max_published');
    }

    public function test_stripe_webhook_checkout_session_activates_pro_subscription_idempotently(): void
    {
        BillingCustomer::create([
            'user_id' => $this->user->id,
            'stripe_customer_id' => 'cus_stripe_test_123',
        ]);

        $webhookPayload = [
            'id' => 'evt_test_checkout_session_123',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_test_abc123',
                    'customer' => 'cus_stripe_test_123',
                    'subscription' => 'sub_stripe_real_456',
                    'payment_status' => 'paid',
                    'metadata' => [
                        'user_id' => $this->user->id,
                        'plan_slug' => 'pro',
                    ],
                ],
            ],
        ];

        $this->postStripeWebhook($webhookPayload)
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $this->user->id,
            'status' => SubscriptionStatus::Active->value,
            'provider' => 'stripe',
            'provider_subscription_id' => 'sub_stripe_real_456',
        ]);

        $this->postStripeWebhook($webhookPayload)
            ->assertStatus(200)
            ->assertJsonPath('status', 'already_processed');
    }
    public function test_free_user_cannot_use_premium_template(): void
    {
        $template = \App\Models\Template::create([
            'name' => 'Luxury Villa',
            'slug' => 'luxury-villa',
            'is_premium' => true,
            'is_public' => true,
            'status' => \App\Enums\TemplateStatus::Published,
        ]);

        \App\Models\TemplateVersion::create([
            'template_id' => $template->id,
            'version_number' => 1,
            'document' => DefaultDocumentFactory::createDefault('Luxury Villa'),
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user, 'sanctum')->postJson("/api/v1/templates/{$template->id}/use", [
            'project_id' => $this->project->id,
            'name' => 'My Villa Project',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('error', 'subscription_limit_exceeded')
            ->assertJsonPath('entitlement.metric', 'premium_templates');
    }

    public function test_user_can_switch_to_premium_and_access_premium_features(): void
    {
        // 1. Upgrade to Premium with a payment Stripe confirms
        $this->fakeStripePaymentIntent('pi_paidmonthly1', 499, 'monthly');
        $subResponse = $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/billing/subscribe', [
            'plan_slug' => 'pro',
            'payment_intent_id' => 'pi_paidmonthly1',
        ]);

        $subResponse->assertStatus(200)
            ->assertJsonPath('summary.plan.slug', 'pro');

        // 2. Can now use premium template
        $template = \App\Models\Template::create([
            'name' => 'High-end Studio',
            'slug' => 'highend-studio',
            'badge' => 'PRO',
            'is_public' => true,
            'status' => \App\Enums\TemplateStatus::Published,
        ]);

        \App\Models\TemplateVersion::create([
            'template_id' => $template->id,
            'version_number' => 1,
            'document' => DefaultDocumentFactory::createDefault('High-end Studio'),
            'is_active' => true,
        ]);

        $useResponse = $this->actingAs($this->user, 'sanctum')->postJson("/api/v1/templates/{$template->id}/use", [
            'project_id' => $this->project->id,
            'name' => 'My Pro Site',
        ]);

        $useResponse->assertStatus(201)
            ->assertJsonPath('website.name', 'My Pro Site');
    }

    public function test_user_can_create_payment_intent_for_mobile_payment_sheet(): void
    {
        Http::fake([
            'api.stripe.com/v1/customers' => Http::response(['id' => 'cus_new123']),
            'api.stripe.com/v1/payment_intents' => Http::response([
                'id' => 'pi_new123', 'client_secret' => 'pi_new123_secret_abc', 'amount' => 499, 'currency' => 'eur',
            ]),
        ]);

        $response = $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/billing/payment-intent', [
            'interval' => 'monthly',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'paymentIntentId',
                'clientSecret',
                'amount',
                'currency',
            ])
            ->assertJsonPath('amount', 499)
            ->assertJsonPath('currency', 'eur')
            ->assertJsonPath('is_mock', false);

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/payment_intents')
            && $request['amount'] == 499
            && $request['metadata[user_id]'] === (string) $this->user->id);
    }

    public function test_stripe_webhook_payment_intent_succeeded_activates_pro_subscription(): void
    {
        $payload = [
            'id' => 'evt_pi_success_' . uniqid(),
            'type' => 'payment_intent.succeeded',
            'data' => [
                'object' => [
                    'id' => 'pi_webhook' . uniqid(),
                    'object' => 'payment_intent',
                    'status' => 'succeeded',
                    'customer' => null,
                    'amount' => 499,
                    'currency' => 'eur',
                    'metadata' => [
                        'user_id' => $this->user->id,
                        'interval' => 'monthly',
                    ],
                ],
            ],
        ];

        $this->postStripeWebhook($payload)
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $entitlementService = app(\App\Services\Billing\SubscriptionEntitlementService::class);
        $this->assertEquals('pro', $entitlementService->getUserPlan($this->user->fresh())->slug);
    }
    public function test_user_can_subscribe_yearly_with_verified_stripe_payment(): void
    {
        $this->fakeStripePaymentIntent('pi_paidyearly1', 3990, 'yearly');

        $response = $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/billing/subscribe', [
            'plan_slug' => 'pro',
            'payment_intent_id' => 'pi_paidyearly1',
        ]);

        $response->assertStatus(200)->assertJsonPath('summary.plan.slug', 'pro');

        $subscription = Subscription::where('user_id', $this->user->id)->first();
        $this->assertEquals('stripe', $subscription->provider->value);
        $this->assertEquals('pi_paidyearly1', $subscription->provider_subscription_id);
        $this->assertTrue($subscription->current_period_end->isAfter(now()->addMonths(11)));

        $history = $this->actingAs($this->user, 'sanctum')->getJson('/api/v1/billing/history')
            ->assertStatus(200)
            ->json('history');
        $this->assertCount(1, $history);
        $this->assertEquals(39.90, $history[0]['amount']);
        $this->assertEquals('pi_paidyearly1', $history[0]['reference']);

        // Reusing the same payment does not stack another year.
        $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/billing/subscribe', [
            'plan_slug' => 'pro',
            'payment_intent_id' => 'pi_paidyearly1',
        ])->assertStatus(200);
        $this->assertEquals(1, Subscription::where('user_id', $this->user->id)->count());
    }
    public function test_free_user_cannot_export_project_zip_and_gets_entitlement_error(): void
    {
        $website = Website::create([
            'project_id' => $this->project->id,
            'name' => 'Free Export Test Site',
            'slug' => 'free-export-test-site',
            'status' => WebsiteStatus::Draft,
            'subdomain' => 'freeexport',
            'revision_number' => 1,
            'document' => DefaultDocumentFactory::createDefault('Free Export Test Site'),
        ]);

        $response = $this->actingAs($this->user, 'sanctum')->getJson("/api/v1/websites/{$website->id}/export");

        $response->assertStatus(403)
            ->assertJsonPath('error', 'subscription_limit_exceeded')
            ->assertJsonPath('entitlement.metric', 'code_export')
            ->assertJsonPath('entitlement.upgrade_required', true);
    }

    public function test_premium_user_can_export_project_zip(): void
    {
        // Upgrade user to Pro / Premium
        $this->fakeStripePaymentIntent('pi_paidexport1', 499, 'monthly');
        $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/billing/subscribe', [
            'plan_slug' => 'pro',
            'payment_intent_id' => 'pi_paidexport1',
        ])->assertStatus(200);

        $website = Website::create([
            'project_id' => $this->project->id,
            'name' => 'Pro Export Test Site',
            'slug' => 'pro-export-test-site',
            'status' => WebsiteStatus::Published,
            'subdomain' => 'proexport',
            'revision_number' => 1,
            'document' => DefaultDocumentFactory::createDefault('Pro Export Test Site'),
        ]);

        $response = $this->actingAs($this->user, 'sanctum')->get("/api/v1/websites/{$website->id}/export");

        $response->assertStatus(200)
            ->assertHeader('Content-Type', 'application/zip');

        $this->assertStringContainsString('filename=pro-export-test-site-project.zip', $response->headers->get('Content-Disposition'));

        // Verify that the response file exists and contains valid zip binary data (starts with PK)
        $file = $response->getFile();
        $this->assertFileExists($file->getPathname());
        $content = file_get_contents($file->getPathname());
        $this->assertStringStartsWith("PK", $content);
    }

    public function test_revenuecat_webhook_initial_purchase_activates_pro_subscription(): void
    {
        $payload = [
            'api_version' => '1.0',
            'event' => [
                'id' => 'rc_evt_test_1001',
                'type' => 'INITIAL_PURCHASE',
                'app_user_id' => (string) $this->user->id,
                'product_id' => 'com.douibi.landing.ai.pro.monthly',
                'purchased_at_ms' => now()->getTimestampMs(),
                'expiration_at_ms' => now()->addMonth()->getTimestampMs(),
                'transaction_id' => 'rc_txn_1001',
            ],
        ];

        $response = $this->postRevenueCatWebhook($payload);
        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('event_id', 'rc_evt_test_1001');

        $subscription = Subscription::where('user_id', $this->user->id)->first();
        $this->assertNotNull($subscription);
        $this->assertEquals('active', $subscription->status->value);
        $this->assertEquals('revenuecat', $subscription->provider->value);
        $this->assertEquals('rc_txn_1001', $subscription->provider_subscription_id);

        $entitlementService = app(\App\Services\Billing\SubscriptionEntitlementService::class);
        $this->assertEquals('pro', $entitlementService->getUserPlan($this->user)->slug);

        // Test idempotency
        $response2 = $this->postRevenueCatWebhook($payload);
        $response2->assertStatus(200)
            ->assertJsonPath('status', 'already_processed');
    }

    public function test_revenuecat_webhook_expiration_deactivates_pro_subscription(): void
    {
        // First activate
        $this->test_revenuecat_webhook_initial_purchase_activates_pro_subscription();

        $expirationPayload = [
            'api_version' => '1.0',
            'event' => [
                'id' => 'rc_evt_test_1002',
                'type' => 'EXPIRATION',
                'app_user_id' => (string) $this->user->id,
                'product_id' => 'com.douibi.landing.ai.pro.monthly',
            ],
        ];

        $response = $this->postRevenueCatWebhook($expirationPayload);
        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $subscription = Subscription::where('user_id', $this->user->id)->first();
        $this->assertEquals('expired', $subscription->status->value);
    }

    public function test_revenuecat_sync_reads_entitlement_from_revenuecat_servers(): void
    {
        Http::fake([
            'api.revenuecat.com/v1/subscribers/*' => Http::response(['subscriber' => ['entitlements' => [
                'ai_landing_page_pro' => [
                    'expires_date' => now()->addYear()->toIso8601String(),
                    'purchase_date' => now()->toIso8601String(),
                    'product_identifier' => 'pro_yearly',
                ],
            ]]]),
        ]);

        $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/billing/revenuecat/sync', ['is_pro' => true])
            ->assertStatus(200)
            ->assertJsonPath('summary.plan.slug', 'pro');

        $subscription = Subscription::where('user_id', $this->user->id)->first();
        $this->assertEquals('revenuecat', $subscription->provider->value);
        $this->assertTrue($subscription->current_period_end->isAfter(now()->addMonths(11)));
    }

    public function test_revenuecat_sync_ignores_client_claim_without_entitlement(): void
    {
        Http::fake([
            'api.revenuecat.com/v1/subscribers/*' => Http::response(['subscriber' => ['entitlements' => []]]),
        ]);

        $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/billing/revenuecat/sync', [
            'is_pro' => true,
            'interval' => 'lifetime',
        ])->assertStatus(200)->assertJsonPath('summary.plan.slug', 'free');
    }

    public function test_subscribe_to_pro_without_payment_is_rejected(): void
    {
        $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/billing/subscribe', [
            'plan_slug' => 'pro',
            'interval' => 'lifetime',
        ])->assertStatus(422);

        $this->assertDatabaseMissing('subscriptions', ['user_id' => $this->user->id]);
    }

    public function test_subscribe_rejects_unpaid_foreign_or_underpaid_payment_intents(): void
    {
        $other = User::factory()->create();

        $this->fakeStripePaymentIntents([
            'pi_unpaid1' => ['status' => 'requires_payment_method', 'amount' => 499, 'interval' => 'monthly'],
            'pi_foreign1' => ['amount' => 499, 'interval' => 'monthly', 'user_id' => $other->id],
            'pi_cheap1' => ['amount' => 499, 'interval' => 'yearly'],
        ]);

        foreach (['pi_unpaid1' => 402, 'pi_foreign1' => 403, 'pi_cheap1' => 422] as $id => $status) {
            $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/billing/subscribe', [
                'plan_slug' => 'pro',
                'payment_intent_id' => $id,
            ])->assertStatus($status);
        }

        $this->assertDatabaseMissing('subscriptions', ['user_id' => $this->user->id]);
    }

    public function test_stripe_webhook_rejects_unsigned_or_forged_events(): void
    {
        $payload = [
            'id' => 'evt_forged_1',
            'type' => 'payment_intent.succeeded',
            'data' => ['object' => [
                'id' => 'pi_forged1', 'status' => 'succeeded', 'amount' => 3990, 'currency' => 'eur',
                'metadata' => ['user_id' => $this->user->id, 'interval' => 'yearly'],
            ]],
        ];

        $this->postJson('/api/v1/billing/webhook/stripe', $payload)->assertStatus(400);
        $this->postJson('/api/v1/billing/webhook/stripe', $payload, [
            'Stripe-Signature' => 't=' . time() . ',v1=' . hash_hmac('sha256', 'x', 'wrong'),
        ])->assertStatus(400);

        $this->assertDatabaseMissing('subscriptions', ['user_id' => $this->user->id]);
    }

    public function test_webhooks_refuse_everything_when_secrets_are_not_configured(): void
    {
        config(['services.stripe.webhook_secret' => null, 'services.revenuecat.webhook_authorization' => '']);

        $this->postJson('/api/v1/billing/webhook/stripe', ['id' => 'evt_1'])->assertStatus(503);
        $this->postJson('/api/v1/billing/webhook/revenuecat', ['event' => ['id' => 'x']])->assertStatus(503);
    }

    public function test_revenuecat_webhook_rejects_wrong_authorization(): void
    {
        $this->postJson('/api/v1/billing/webhook/revenuecat', [
            'event' => ['id' => 'rc_evt_bad', 'type' => 'INITIAL_PURCHASE', 'app_user_id' => (string) $this->user->id],
        ], ['Authorization' => 'Bearer wrong'])->assertStatus(401);

        $this->assertDatabaseMissing('subscriptions', ['user_id' => $this->user->id]);
    }

    public function test_expired_subscription_no_longer_grants_premium(): void
    {
        Subscription::create([
            'user_id' => $this->user->id,
            'plan_id' => $this->proPlan->id,
            'status' => SubscriptionStatus::Active,
            'provider' => 'stripe',
            'provider_subscription_id' => 'pi_old1',
            'current_period_start' => now()->subMonths(2),
            'current_period_end' => now()->subMonth(),
        ]);

        $entitlementService = app(\App\Services\Billing\SubscriptionEntitlementService::class);
        $this->assertEquals('free', $entitlementService->getUserPlan($this->user->fresh())->slug);
        $this->assertFalse($this->user->fresh()->isPremium());
    }

    public function test_google_play_verify_endpoint_is_gone(): void
    {
        $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/billing/google-play/verify', [
            'product_id' => 'pro', 'purchase_token' => 'anything',
        ])->assertClientError();

        $this->assertDatabaseMissing('subscriptions', ['user_id' => $this->user->id]);
    }

    public function test_payment_intent_creation_needs_stripe_in_production(): void
    {
        $this->app['env'] = 'production';
        config(['services.stripe.secret' => null]);

        $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/billing/payment-intent', ['interval' => 'monthly'])
            ->assertStatus(503);
    }

    protected function fakeStripePaymentIntent(string $id, int $amount, string $interval): void
    {
        $this->fakeStripePaymentIntents([$id => ['amount' => $amount, 'interval' => $interval]]);
    }

    protected function fakeStripePaymentIntents(array $intents): void
    {
        Http::fake(function ($request) use ($intents) {
            foreach ($intents as $id => $data) {
                if (str_ends_with($request->url(), "/v1/payment_intents/{$id}")) {
                    return Http::response([
                        'id' => $id,
                        'object' => 'payment_intent',
                        'status' => $data['status'] ?? 'succeeded',
                        'amount' => $data['amount'],
                        'amount_received' => ($data['status'] ?? 'succeeded') === 'succeeded' ? $data['amount'] : 0,
                        'currency' => 'eur',
                        'metadata' => [
                            'user_id' => (string) ($data['user_id'] ?? $this->user->id),
                            'interval' => $data['interval'],
                        ],
                    ]);
                }
            }

            return Http::response(['error' => ['message' => 'No such payment_intent']], 404);
        });
    }

    protected function postStripeWebhook(array $payload)
    {
        $body = json_encode($payload);
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", 'whsec_test_secret');

        return $this->call('POST', '/api/v1/billing/webhook/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $body);
    }

    protected function postRevenueCatWebhook(array $payload)
    {
        return $this->postJson('/api/v1/billing/webhook/revenuecat', $payload, [
            'Authorization' => 'Bearer rc_test_webhook_secret',
        ]);
    }


}
