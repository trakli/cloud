<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Trakli\Cloud\CloudServiceProvider;
use Trakli\Cloud\Support\CloudPlanSync;
use Whilesmart\Entitlements\Enums\SubscriptionStatus;
use Whilesmart\Entitlements\Models\Plan;
use Whilesmart\Entitlements\Models\Subscription;
use Whilesmart\EntitlementsCashier\EntitlementsCashierServiceProvider;
use Whilesmart\EntitlementsRevenueCat\EntitlementsRevenueCatServiceProvider;

class DeviceSyncTest extends TestCase
{
    use RefreshDatabase;

    private const APP = ['User-Agent' => 'Dart/3.10 (dart:io)'];

    private const BROWSER = ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) Chrome/142.0 Safari/537.36'];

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
        app(CloudPlanSync::class)->run();
    }

    private function token(User $user, array $headers): array
    {
        return $headers + ['Authorization' => 'Bearer '.$user->createToken('device')->plainTextToken];
    }

    private function wallet(): array
    {
        return ['name' => 'Cash', 'type' => 'cash', 'currency' => 'USD', 'balance' => 0];
    }

    public function test_the_app_cannot_sync_on_the_free_plan(): void
    {
        $user = User::factory()->create();
        $app = $this->token($user, self::APP);

        $this->getJson('/api/v1/wallets', $app)
            ->assertStatus(402)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.feature', 'sync');
        $this->postJson('/api/v1/wallets', $this->wallet(), $app)->assertStatus(402);
        $this->assertSame(0, $user->wallets()->count());
    }

    public function test_an_app_naming_itself_is_refused_like_an_installed_one(): void
    {
        $headers = $this->token(User::factory()->create(), ['X-Trakli-Client' => 'mobile'] + self::BROWSER);

        $this->getJson('/api/v1/transactions', $headers)
            ->assertStatus(402)
            ->assertJsonPath('errors.feature', 'sync');
    }

    public function test_the_app_can_still_sign_in_read_the_account_and_upgrade_on_the_free_plan(): void
    {
        $app = $this->token(User::factory()->create(), self::APP);

        $this->getJson('/api/v1/user', $app)->assertOk();
        $this->getJson('/api/v1/feedback', $app)->assertOk();
        $this->getJson('/api/v1/cloud/billing/status', $app)->assertOk()->assertJsonPath('data.paid_access', false);
    }

    public function test_the_web_app_keeps_working_on_the_free_plan(): void
    {
        $user = User::factory()->create();
        $browser = $this->token($user, self::BROWSER);

        $this->postJson('/api/v1/wallets', $this->wallet(), $browser)->assertCreated();
        $this->getJson('/api/v1/wallets', $browser)->assertOk();
    }

    public function test_the_app_syncs_on_a_paid_plan(): void
    {
        $user = User::factory()->create();
        Subscription::create([
            'owner_type' => $user->getMorphClass(), 'owner_id' => $user->getKey(),
            'plan_id' => Plan::where('key', CloudPlanSync::key('monthly', 'us'))->value('id'),
            'status' => SubscriptionStatus::Active, 'current_period_end' => now()->addMonth(),
            'metadata' => ['stripe_subscription_id' => 'sub_stripe_fixture'],
        ]);
        $app = $this->token($user, self::APP);

        $this->postJson('/api/v1/wallets', $this->wallet(), $app)->assertCreated();
        $this->getJson('/api/v1/wallets', $app)->assertOk();
    }
}
