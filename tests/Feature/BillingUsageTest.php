<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Trakli\Cloud\CloudServiceProvider;
use Trakli\Cloud\Support\CloudPlanSync;
use Whilesmart\EntitlementsCashier\EntitlementsCashierServiceProvider;
use Whilesmart\EntitlementsRevenueCat\EntitlementsRevenueCatServiceProvider;

class BillingUsageTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_the_billing_status_counts_what_the_free_limits_apply_to(): void
    {
        $user = User::factory()->create();
        $headers = ['Authorization' => 'Bearer '.$user->createToken('web')->plainTextToken];

        $this->getJson('/api/v1/cloud/billing/status', $headers)
            ->assertOk()
            ->assertJsonPath('data.usage', ['wallets' => 0, 'categories' => 0]);

        $this->postJson('/api/v1/wallets', ['name' => 'Cash', 'type' => 'cash', 'currency' => 'USD', 'balance' => 0], $headers)
            ->assertCreated();
        $this->postJson('/api/v1/categories', ['name' => 'Pets', 'type' => 'expense'], $headers)
            ->assertCreated();

        $this->getJson('/api/v1/cloud/billing/status', $headers)
            ->assertOk()
            ->assertJsonPath('data.limits.wallets', 3)
            ->assertJsonPath('data.usage', ['wallets' => 1, 'categories' => 1]);
    }
}
