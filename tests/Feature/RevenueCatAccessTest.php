<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Trakli\Cloud\CloudServiceProvider;
use Trakli\Cloud\Support\CloudPlanSync;
use Whilesmart\Entitlements\Enums\SubscriptionStatus;
use Whilesmart\Entitlements\Models\Plan;
use Whilesmart\Entitlements\Models\Subscription;
use Whilesmart\EntitlementsCashier\EntitlementsCashierServiceProvider;
use Whilesmart\EntitlementsRevenueCat\EntitlementsRevenueCatServiceProvider;
use Whilesmart\EntitlementsRevenueCat\Models\Customer;

class RevenueCatAccessTest extends TestCase
{
    use RefreshDatabase;

    private const AUTH = 'Bearer your-webhook-auth-here';

    private const PRODUCTS = ['REVENUECAT_PRODUCTS' => 'prod_fixture_monthly:monthly, prod_fixture_yearly:yearly'];

    public function createApplication(): Application
    {
        foreach (self::PRODUCTS as $name => $value) {
            putenv("$name=$value");
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        try {
            $app = parent::createApplication();
        } finally {
            foreach (array_keys(self::PRODUCTS) as $name) {
                putenv($name);
                unset($_ENV[$name], $_SERVER[$name]);
            }
        }
        $loader = require $app->basePath('vendor/autoload.php');
        $loader->addPsr4('Trakli\\Cloud\\', $app->basePath('plugins/cloud/src'));
        $loader->addPsr4('Whilesmart\\EntitlementsCashier\\', $app->basePath('packages/entitlements-cashier/src'));
        $loader->addPsr4('Whilesmart\\EntitlementsRevenueCat\\', $app->basePath('packages/entitlements-revenuecat/src'));
        $app->register(EntitlementsCashierServiceProvider::class);
        $app->register(EntitlementsRevenueCatServiceProvider::class);
        $app['config']->set([
            'queue.default' => 'sync',
            'entitlements-revenuecat.project_id' => 'proj_fixture',
            'entitlements-revenuecat.secret_api_key' => 'your-api-key-here',
            'entitlements-revenuecat.environment' => 'production',
            'entitlements-revenuecat.webhook_authorization' => self::AUTH,
        ]);
        $app->register(CloudServiceProvider::class);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        app(CloudPlanSync::class)->run();
    }

    public function test_an_app_store_purchase_gives_paid_access_on_every_client(): void
    {
        $user = User::factory()->create();
        $id = $this->actingAs($user)->getJson('/api/v1/cloud/billing/status')->assertOk()
            ->assertJsonPath('data.paid_access', false)
            ->assertJsonPath('data.plan', null)
            ->assertJsonPath('data.source', null)
            ->json('data.store_customer_id');
        $this->assertSame($id, $this->getJson('/api/v1/cloud/billing/status')->json('data.store_customer_id'));
        $this->revenueCat($id, givesAccess: true, product: 'prod_fixture_yearly');

        $this->purchase($id)->assertOk();

        $this->getJson('/api/v1/cloud/billing/status')->assertOk()
            ->assertJsonPath('data.paid_access', true)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.limits.bank_connections', null)
            ->assertJsonPath('data.manage_url', 'https://play.google.com/store/account/subscriptions')
            ->assertJsonPath('data.plan', 'yearly')
            ->assertJsonPath('data.source', 'store');
        $this->assertSame(CloudPlanSync::key('yearly', 'us'), Subscription::sole()->plan->key);
    }

    public function test_the_app_syncs_only_once_the_account_pays(): void
    {
        $app = ['User-Agent' => 'Dart/3.10 (dart:io)'];
        $user = User::factory()->create();
        $id = $this->actingAs($user)->getJson('/api/v1/cloud/billing/status', $app)->assertOk()
            ->json('data.store_customer_id');

        $this->getJson('/api/v1/wallets', $app)->assertStatus(402)->assertJsonPath('errors.feature', 'sync');

        $this->revenueCat($id, givesAccess: true, product: 'prod_fixture_monthly');
        $this->purchase($id)->assertOk();

        $this->getJson('/api/v1/wallets', $app)->assertOk();
    }

    public function test_an_expired_store_subscription_does_not_hide_an_active_stripe_one(): void
    {
        $user = User::factory()->create();
        $stripe = Subscription::create([
            'owner_type' => $user->getMorphClass(), 'owner_id' => $user->getKey(),
            'plan_id' => Plan::where('key', CloudPlanSync::key('monthly', 'us'))->value('id'),
            'status' => SubscriptionStatus::Active, 'current_period_end' => now()->addMonth()->startOfSecond(),
            'metadata' => ['stripe_subscription_id' => 'sub_stripe_fixture'],
        ]);
        $id = Customer::forOwner($user)->app_user_id;
        $this->revenueCat($id, givesAccess: true);
        $this->purchase($id)->assertOk();
        $this->revenueCat($id, givesAccess: false);

        $this->purchase($id, 'evt_expired')->assertOk();

        $this->actingAs($user)->getJson('/api/v1/cloud/billing/status')->assertOk()
            ->assertJsonPath('data.paid_access', true)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.paid_through', $stripe->current_period_end->toIso8601String())
            ->assertJsonPath('data.manage_url', null)
            ->assertJsonPath('data.plan', 'monthly')
            ->assertJsonPath('data.source', 'web');
    }

    public function test_an_app_store_subscriber_cannot_pay_again_on_the_web(): void
    {
        $user = User::factory()->create();
        $id = Customer::forOwner($user)->app_user_id;
        $this->revenueCat($id, givesAccess: true);
        $this->purchase($id)->assertOk();

        $this->actingAs($user)->postJson('/api/v1/cloud/billing/checkout', ['plan' => 'monthly'])
            ->assertStatus(409);
    }

    private function purchase(string $id, string $event = 'evt_purchase')
    {
        return $this->postJson('/revenuecat/webhook', ['api_version' => '1.0', 'event' => [
            'id' => $event, 'type' => 'INITIAL_PURCHASE', 'environment' => 'PRODUCTION', 'store' => 'PLAY_STORE',
            'app_user_id' => $id, 'entitlement_ids' => ['premium'],
        ]], ['Authorization' => self::AUTH]);
    }

    private function revenueCat(string $id, bool $givesAccess, string $product = 'prod_fixture_monthly'): void
    {
        $this->answer = [
            'object' => 'subscription', 'id' => 'sub_fixture', 'product_id' => $product, 'store' => 'play_store',
            'environment' => 'production', 'status' => $givesAccess ? 'active' : 'expired', 'gives_access' => $givesAccess,
            'auto_renewal_status' => $givesAccess ? 'will_renew' : 'will_not_renew', 'pending_payment' => false, 'pending_changes' => null,
            'current_period_starts_at' => now()->subDay()->getTimestampMs(),
            'current_period_ends_at' => ($givesAccess ? now()->addMonth() : now()->subHour())->getTimestampMs(),
            'management_url' => 'https://play.google.com/store/account/subscriptions',
            'entitlements' => ['object' => 'list', 'next_page' => null, 'items' => $givesAccess ? [['lookup_key' => 'premium']] : []],
        ];

        if (! $this->faked) {
            $this->faked = true;
            Http::fake(fn () => Http::response(['object' => 'list', 'items' => [$this->answer], 'next_page' => null]));
        }
    }

    private array $answer = [];

    private bool $faked = false;
}
