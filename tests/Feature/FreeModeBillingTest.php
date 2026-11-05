<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use Trakli\Cloud\CloudServiceProvider;

class FreeModeBillingTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication(): Application
    {
        $previous = [getenv('CLOUD_FREEMODE_ENABLED'), $_ENV['CLOUD_FREEMODE_ENABLED'] ?? null, $_SERVER['CLOUD_FREEMODE_ENABLED'] ?? null];
        putenv('CLOUD_FREEMODE_ENABLED=true');
        $_ENV['CLOUD_FREEMODE_ENABLED'] = $_SERVER['CLOUD_FREEMODE_ENABLED'] = 'true';
        try {
            $app = parent::createApplication();
        } finally {
            putenv($previous[0] === false ? 'CLOUD_FREEMODE_ENABLED' : 'CLOUD_FREEMODE_ENABLED='.$previous[0]);
            if ($previous[1] === null) {
                unset($_ENV['CLOUD_FREEMODE_ENABLED']);
            } else {
                $_ENV['CLOUD_FREEMODE_ENABLED'] = $previous[1];
            }
            if ($previous[2] === null) {
                unset($_SERVER['CLOUD_FREEMODE_ENABLED']);
            } else {
                $_SERVER['CLOUD_FREEMODE_ENABLED'] = $previous[2];
            }
        }
        $loader = require $app->basePath('vendor/autoload.php');
        $loader->addPsr4('Trakli\\Cloud\\', $app->basePath('plugins/cloud/src'));
        $loader->addPsr4('Whilesmart\\EntitlementsCashier\\', $app->basePath('packages/entitlements-cashier/src'));
        $app->register(\Whilesmart\EntitlementsCashier\EntitlementsCashierServiceProvider::class);
        $app['config']->set('cloudplans.freemode_enabled', true);
        $app->register(CloudServiceProvider::class);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_free_mode_hides_plans_and_keeps_paid_access_without_billing(): void
    {
        $this->getJson('/api/v1/cloud/plans')->assertOk()->assertJsonPath('data', []);
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v1/cloud/billing/status')->assertOk()
            ->assertJsonPath('data.billing_enabled', false)->assertJsonPath('data.paid_access', true)
            ->assertJsonPath('data.status', 'free')->assertJsonPath('data.limits.bank_connections', null);
        $slug = $this->postJson('/api/v1/workspaces', ['name' => 'Free shared space'])
            ->assertCreated()->json('data.slug');
        $this->getJson('/api/v1/cloud/workspaces/'.$slug.'/billing')->assertOk()
            ->assertJsonPath('data.billing_enabled', false);
        $this->getJson('/api/v1/cloud/workspace-pricing')->assertOk()
            ->assertJsonPath('data.billing_enabled', false);

        config(['cashier.secret' => 'your-api-key-here']);
        foreach (['/checkout', '/billing/checkout', '/billing/portal',
            '/workspaces/'.$slug.'/billing/checkout', '/workspaces/'.$slug.'/billing/cancel-checkout',
            '/workspaces/'.$slug.'/billing/portal'] as $route) {
            $this->postJson('/api/v1/cloud'.$route)->assertForbidden()
                ->assertJsonPath('success', false)->assertJsonPath('message', 'Billing is turned off.');
        }
    }

    public function test_free_mode_still_accepts_signed_stripe_webhooks(): void
    {
        config(['cashier.secret' => 'your-api-key-here', 'cashier.webhook.secret' => 'your-webhook-secret-here']);
        $subscription = file_get_contents(base_path('packages/entitlements-cashier/tests/Fixtures/stripe-subscription.json'));
        $client = \Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
        $client->shouldReceive('request')->once()->withArgs(fn ($method, $url) => $method === 'get'
            && str_ends_with($url, '/subscriptions/sub_fixture1'))
            ->andReturn([$subscription, 200, []]);
        \Stripe\ApiRequestor::setHttpClient($client);
        $payload = file_get_contents(base_path('packages/entitlements-cashier/tests/Fixtures/stripe-checkout-completed.json'));
        $time = time();
        $signature = hash_hmac('sha256', $time.'.'.$payload, 'your-webhook-secret-here');
        try {
            $this->call('POST', '/stripe/webhook', server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => 't='.$time.',v1='.$signature,
            ], content: $payload)->assertOk();
        } finally {
            \Stripe\ApiRequestor::setHttpClient(new \Stripe\HttpClient\CurlClient());
        }
    }
}
