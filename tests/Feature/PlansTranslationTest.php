<?php

namespace Tests\Feature;

use Illuminate\Foundation\Application;
use Tests\TestCase;
use Trakli\Cloud\CloudServiceProvider;
use Whilesmart\EntitlementsCashier\EntitlementsCashierServiceProvider;
use Whilesmart\EntitlementsRevenueCat\EntitlementsRevenueCatServiceProvider;

class PlansTranslationTest extends TestCase
{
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

    public function test_plans_follow_the_language_of_the_request(): void
    {
        $english = $this->getJson('/api/v1/cloud/plans?region=us')->assertOk();
        $english->assertJsonPath('data.plans.1.name', 'Monthly');
        $english->assertJsonPath('data.plans.1.features.0', 'Sync across all your devices');
        $english->assertJsonPath('data.plans.1.features.3', '100,000 AI tokens per UTC calendar month');
        $english->assertJsonPath('data.plans.2.features', [
            'Everything in Monthly',
            'Premium support',
            'Early feature access',
            'Priority voting on roadmap',
        ]);

        $french = $this->getJson('/api/v1/cloud/plans?region=us', ['Accept-Language' => 'fr-FR,fr;q=0.9'])->assertOk();
        $french->assertJsonPath('data.plans.1.name', 'Mensuel');
        $french->assertJsonPath('data.plans.1.features.3', "100\u{202F}000 jetons IA par mois calendaire UTC");
        $french->assertJsonPath('data.plans.1.interval', 'month');

        $this->getJson('/api/v1/cloud/plans', ['Accept-Language' => 'de'])
            ->assertOk()
            ->assertJsonPath('data.plans.0.features.0', 'Bis zu 3 Wallets');
    }

    public function test_benefits_follow_the_language_of_the_request(): void
    {
        $this->getJson('/api/v1/cloud/benefits', ['Accept-Language' => 'es'])
            ->assertOk()
            ->assertJsonPath('data.overview.title', '¿Por qué crear una cuenta de Trakli Cloud?')
            ->assertJsonPath('data.benefits.0.title', 'Acceso desde cualquier lugar');
    }

    public function test_every_language_translates_every_plan_and_benefit_string(): void
    {
        $config = config('cloudplans');
        $strings = [];
        foreach (['benefits', 'plans'] as $section) {
            array_push($strings, ...array_values($config['overview'][$section]));
        }
        foreach ($config['benefits'] as $benefit) {
            array_push($strings, ...array_values($benefit));
        }
        foreach ($config['plans'] as $plan) {
            array_push($strings, $plan['name'], ...array_map(fn ($feature) => $feature['label'] ?? $feature, $plan['features']));
        }

        foreach (glob(base_path('plugins/cloud/lang/*.json')) as $file) {
            $translations = json_decode(file_get_contents($file), true);
            $this->assertSame([], array_values(array_diff($strings, array_keys($translations))), basename($file));
        }
    }
}
