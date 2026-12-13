<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Trakli\Cloud\CloudServiceProvider;
use Trakli\Cloud\Support\CloudPlanSync;
use Whilesmart\Entitlements\Contracts\BillingProvider;
use Whilesmart\Entitlements\Models\Plan;
use Whilesmart\EntitlementsCashier\EntitlementsCashierServiceProvider;
use Whilesmart\EntitlementsRevenueCat\EntitlementsRevenueCatServiceProvider;

class PricingRegionTest extends TestCase
{
    use RefreshDatabase;

    private array $checkouts = [];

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
        $checkouts = &$this->checkouts;
        $provider = \Mockery::mock(BillingProvider::class);
        $provider->shouldReceive('createCheckout')->andReturnUsing(function (Model $owner, Plan $plan) use (&$checkouts) {
            $checkouts[] = $plan->key;

            return 'https://checkout.stripe.com/c/pay/cs_test_fixture';
        });
        $this->app->instance(BillingProvider::class, $provider);
    }

    public function test_plans_name_the_region_the_visitor_is_in(): void
    {
        $this->getJson('/api/v1/cloud/plans', ['CF-IPCountry' => 'DE'])->assertOk()->assertJsonPath('data.region', 'eu');
        $this->getJson('/api/v1/cloud/plans', ['CF-IPCountry' => 'GB'])->assertOk()->assertJsonPath('data.region', 'uk');
        $this->getJson('/api/v1/cloud/plans', ['CF-IPCountry' => 'CM'])->assertOk()->assertJsonPath('data.region', 'us');
        $this->getJson('/api/v1/cloud/plans')->assertOk()->assertJsonPath('data.region', 'us');
    }

    public function test_checkout_charges_the_visitors_region_whatever_the_page_sends(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/cloud/billing/checkout', ['plan' => 'yearly', 'region' => 'us'], ['CF-IPCountry' => 'GB'])
            ->assertOk();
        $this->postJson('/api/v1/cloud/billing/checkout', ['plan' => 'monthly'], ['CF-IPCountry' => 'FR'])->assertOk();

        $this->assertSame([CloudPlanSync::key('yearly', 'uk'), CloudPlanSync::key('monthly', 'eu')], $this->checkouts);
    }
}
