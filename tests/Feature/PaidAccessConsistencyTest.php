<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Trakli\Cloud\CloudServiceProvider;
use Trakli\Cloud\Support\CloudPlanSync;
use Whilesmart\Entitlements\Contracts\BillingProvider;
use Whilesmart\Entitlements\Enums\SubscriptionStatus;
use Whilesmart\Entitlements\Models\Plan;
use Whilesmart\Entitlements\Models\Subscription;
use Whilesmart\EntitlementsCashier\EntitlementsCashierServiceProvider;
use Whilesmart\EntitlementsRevenueCat\EntitlementsRevenueCatServiceProvider;

class PaidAccessConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private const APP = ['User-Agent' => 'Dart/3.10 (dart:io)', 'X-Trakli-Client' => 'mobile'];

    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $loader = require $app->basePath('vendor/autoload.php');
        $loader->addPsr4('Trakli\\Cloud\\', $app->basePath('plugins/cloud/src'));
        $loader->addPsr4('Whilesmart\\EntitlementsCashier\\', $app->basePath('packages/entitlements-cashier/src'));
        $loader->addPsr4('Whilesmart\\EntitlementsRevenueCat\\', $app->basePath('packages/entitlements-revenuecat/src'));
        $app->register(EntitlementsCashierServiceProvider::class);
        $app->register(EntitlementsRevenueCatServiceProvider::class);
        $app->register(CloudServiceProvider::class);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        app(CloudPlanSync::class)->run();
    }

    private function subscribe(User $user, string $plan, SubscriptionStatus $status, array $metadata): Subscription
    {
        return Subscription::create([
            'owner_type' => $user->getMorphClass(), 'owner_id' => $user->getKey(),
            'plan_id' => Plan::where('key', CloudPlanSync::key($plan, 'us'))->value('id'),
            'status' => $status, 'current_period_end' => now()->addMonth(),
            'metadata' => $metadata,
        ]);
    }

    private function token(User $user): array
    {
        return self::APP + ['Authorization' => 'Bearer '.$user->createToken('device')->plainTextToken];
    }

    public function test_plans_stored_before_sync_was_a_feature_regain_it_on_the_scheduled_update(): void
    {
        Plan::where('key', '!=', CloudPlanSync::key('free'))->get()
            ->each(fn (Plan $plan) => $plan->forceFill(['features' => ['ai' => true, 'plaid' => true, 'bank_connections' => true]])->save());
        $user = User::factory()->create();
        $this->subscribe($user, 'monthly', SubscriptionStatus::Active, ['stripe_subscription_id' => 'sub_stripe_fixture']);
        $app = $this->token($user);

        $this->getJson('/api/v1/wallets', $app)->assertStatus(402)->assertJsonPath('errors.feature', 'sync');

        $this->artisan('cloud:sync-plans', ['--features-only' => true])->assertSuccessful();

        $this->getJson('/api/v1/cloud/billing/status', $app)->assertOk()->assertJsonPath('data.paid_access', true);
        $this->getJson('/api/v1/wallets', $app)->assertOk();
    }

    public function test_the_plan_features_update_is_scheduled(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->map(fn ($event) => $event->command);

        $this->assertTrue($events->contains(fn ($command) => str_contains((string) $command, 'cloud:sync-plans --features-only')));
    }

    public function test_every_paid_status_that_reports_paid_access_can_sync(): void
    {
        foreach ([
            ['monthly', SubscriptionStatus::Active, ['stripe_subscription_id' => 'sub_stripe_fixture']],
            ['yearly', SubscriptionStatus::Trialing, ['stripe_subscription_id' => 'sub_stripe_trial']],
            ['monthly', SubscriptionStatus::Comped, ['free_pass' => true]],
        ] as [$plan, $status, $metadata]) {
            $user = User::factory()->create();
            $this->subscribe($user, $plan, $status, $metadata);
            $app = $this->token($user);

            $this->getJson('/api/v1/cloud/billing/status', $app)->assertOk()->assertJsonPath('data.paid_access', true);
            $this->getJson('/api/v1/wallets', $app)->assertOk();
        }
    }

    public function test_a_free_pass_is_not_reported_as_a_web_purchase(): void
    {
        $user = User::factory()->create();
        $this->subscribe($user, 'monthly', SubscriptionStatus::Comped, ['free_pass' => true]);

        $this->actingAs($user)->getJson('/api/v1/cloud/billing/status')->assertOk()
            ->assertJsonPath('data.status', 'comped')
            ->assertJsonPath('data.plan', 'monthly')
            ->assertJsonPath('data.source', null);
    }

    public function test_a_web_subscriber_cannot_start_a_second_checkout(): void
    {
        $provider = \Mockery::mock(BillingProvider::class);
        $provider->shouldNotReceive('createCheckout');
        $this->app->instance(BillingProvider::class, $provider);
        $user = User::factory()->create();
        $this->subscribe($user, 'monthly', SubscriptionStatus::Trialing, ['stripe_subscription_id' => 'sub_stripe_trial']);

        $this->actingAs($user)->postJson('/api/v1/cloud/billing/checkout', ['plan' => 'yearly'])
            ->assertStatus(409)
            ->assertJsonPath('success', false);
    }

    public function test_a_lapsed_web_subscriber_can_check_out_again(): void
    {
        $provider = \Mockery::mock(BillingProvider::class);
        $provider->shouldReceive('createCheckout')->once()->andReturn('https://checkout.stripe.com/c/pay/cs_test_fixture');
        $this->app->instance(BillingProvider::class, $provider);
        $user = User::factory()->create();
        $this->subscribe($user, 'monthly', SubscriptionStatus::Canceled, ['stripe_subscription_id' => 'sub_stripe_old']);

        $this->actingAs($user)->postJson('/api/v1/cloud/billing/checkout', ['plan' => 'monthly'])
            ->assertOk()
            ->assertJsonPath('data.url', 'https://checkout.stripe.com/c/pay/cs_test_fixture');
    }
}
