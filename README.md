# Trakli Cloud Plugin

This plugin controls whether the Trakli webservice operates in free or paid mode. It manages the subscription functionality, pricing plans, and feature access based on the current mode.

## Features

- Toggle between free and paid service modes
- Configurable pricing plans when in paid mode
- Simple API endpoints for checking service status and plans
- Environment-based configuration

## Installation

1. Clone or download this plugin into your `plugins/cloud` directory.

2. Publish the configuration file:
   ```bash
   php artisan vendor:publish --tag=cloud-config
   ```
   
   Or manually copy the config file:
   ```bash
   cp plugins/cloud/config/cloudplans.php config/cloudplans.php
   ```

3. The configuration will be available at `config/cloudplans.php` where you can customize the settings.

4. If you modify the configuration, clear the config cache:
   ```bash
   php artisan config:clear
   php artisan cache:clear
   ```

## Configuration

### Service Modes

1. **Free Mode** (default):
   - All features are available without payment
   - No subscription required
   - Set `CLOUD_FREE_PLAN_ENABLED=true`

2. **Paid Mode**:
   - Requires subscription after trial period
   - Configure pricing and plans
   - Set `CLOUD_FREE_PLAN_ENABLED=false`

### Environment Variables

```env
# Enable/disable free mode (when true, all features are free)
CLOUD_FREE_PLAN_ENABLED=true

# Pricing (in cents, only used when FREE_PLAN_ENABLED=false)
CLOUD_PLAN_MONTHLY_PRICE=500    # $5.00
CLOUD_PLAN_YEARLY_PRICE=5000    # $50.00 (about 17% off monthly)
```

### Regions

Currently supported regions:
- US (United States)
- EU (Europe)
- UK (United Kingdom)

All regions use USD as the currency.

## API Endpoints

### Get Plans

The `GET /api/cloud/plans` endpoint retrieves available subscription plans. The response structure changes based on whether the optional `region` query parameter is provided.

#### Get Plans for a Specific Region

When the `region` parameter is included (e.g., `?region=us`), the API returns a detailed response for that single region.

**Example Request:**
```http
GET /api/cloud/plans?region=us
```

**Example Response (`region=us`):**
```json
{
    "success": true,
    "message": "Operation successful",
    "data": {
        "overview": { /* ... */ },
        "region": "United States",
        "currency": "USD",
        "trial_days": 3,
        "free_plan_enabled": false,
        "plans": [
            {
                "id": "monthly",
                "name": "Monthly",
                "interval": "month",
                "features": [/* ... */],
                "cta": { /* ... */ },
                "price": 5.00,
                "price_formatted": "$5.00"
            },
            {
                "id": "yearly",
                "name": "Yearly",
                "interval": "year",
                "features": [/* ... */],
                "cta": { /* ... */ },
                "price": 50.00,
                "price_formatted": "$50.00"
            }
        ]
    }
}
```

#### Get All Plans and Regional Pricing

When the `region` parameter is **omitted**, the API returns a consolidated response containing base plan information and a breakdown of pricing for all available regions. This avoids data duplication.

**Example Request:**
```http
GET /api/cloud/plans
```

**Example Response (All Regions):**
```json
{
    "success": true,
    "message": "Operation successful",
    "data": {
        "overview": { /* ... */ },
        "trial_days": 3,
        "free_plan_enabled": false,
        "plans": [
            {
                "id": "monthly",
                "name": "Monthly",
                "interval": "month",
                "features": [/* ... */],
                "cta": { /* ... */ }
            },
            {
                "id": "yearly",
                "name": "Yearly",
                "interval": "year",
                "features": [/* ... */],
                "cta": { /* ... */ }
            }
        ],
        "regions": {
            "us": {
                "name": "United States",
                "currency": "USD",
                "prices": {
                    "monthly": {
                        "price": 5.00,
                        "price_formatted": "$5.00"
                    },
                    "yearly": {
                        "price": 50.00,
                        "price_formatted": "$50.00"
                    }
                }
            },
            "eu": {
                "name": "Europe",
                "currency": "EUR",
                "prices": {
                    "monthly": {
                        "price": 5.00,
                        "price_formatted": "€5.00"
                    },
                    "yearly": {
                        "price": 50.00,
                        "price_formatted": "€50.00"
                    }
                }
            }
        }
    }
}
```

### Get Benefits

```http
GET /api/cloud/benefits
```

**Example Response:**
```json
{
    "overview": {
        "title": "Why Create a Trakli Cloud Account?",
        "description": "..."
    },
    "benefits": [
        {
            "title": "Access Anywhere",
            "description": "..."
        }
    ],
    "trial_days": 3
}
```

## Billing

Billing is provided by [`whilesmart/entitlements-cashier`](https://github.com/whilesmartphp/entitlements-cashier), the Cashier adapter for
[`whilesmart/eloquent-entitlements`](https://github.com/whilesmartphp/eloquent-entitlements). The plugin owns the plan definitions and the
checkout endpoint; the packages own the Stripe customer, the subscription
tables, and the webhook that mirrors Stripe state locally.

Set the Stripe credentials and point a Stripe webhook at `/stripe/webhook`:

```env
STRIPE_KEY=your-publishable-key-here
STRIPE_SECRET=your-secret-key-here
STRIPE_WEBHOOK_SECRET=your-webhook-signing-secret-here
ENTITLEMENTS_CASHIER_SUCCESS_URL=https://app.example.com/billing?checkout=success
ENTITLEMENTS_CASHIER_CANCEL_URL=https://app.example.com/billing?checkout=cancelled
```

Then mirror the configured plans into the entitlements tables and create a
Stripe price for each:

```bash
php artisan migrate
php artisan cloud:sync-plans
```

A plan is created per plan and region, keyed `{plan}-{region}` (`monthly-us`,
`yearly-eu`), because a Stripe price carries a single currency. The price comes
from the amount in `config/cloudplans.php`, so no Stripe price id is kept by
hand; re-run the command after changing an amount and a new Stripe price is
created for it.

`POST /api/v1/cloud/billing/checkout` takes `plan` and `region` and returns the Stripe
Checkout URL. Where Stripe returns the customer afterwards is configured above,
not sent by the client.

### App store purchases

App Store and Play purchases go through RevenueCat and are handled by
[`whilesmart/entitlements-revenuecat`](https://github.com/whilesmartphp/entitlements-revenuecat).
A store subscriber gets the same paid plan as a Stripe subscriber, on every client.

```env
REVENUECAT_PROJECT_ID=your-project-id
REVENUECAT_SECRET_API_KEY=your-v2-secret-key
REVENUECAT_ENVIRONMENT=production
REVENUECAT_WEBHOOK_AUTH="Bearer generate-a-secure-random-string-here"
REVENUECAT_PRODUCTS="your-monthly-product-id:monthly,your-yearly-product-id:yearly"
```

Each server gets its own RevenueCat webhook at
`/api/v1/cloud/webhooks/revenuecat`, with its own Authorization value. Staging
filters on Sandbox events and sets `REVENUECAT_ENVIRONMENT=sandbox`; production
filters on Production events.

`REVENUECAT_PRODUCTS` maps each RevenueCat product id (`prod...`) to a plan id
from `config/cloudplans.php`. Selling a new plan in the app needs only a store
product, its RevenueCat product, and an entry here. A product not listed grants
the monthly plan. Store prices are set in the stores, so a store subscriber gets
the US plan's features. Shared spaces are sold on the web only, because their
price depends on the number of members.

The app logs in to RevenueCat with `store_customer_id` from
`GET /api/v1/cloud/billing/status`, a random id per user. While a store
subscription gives access, `manage_url` points at the store's subscription page
and web checkout answers 409. `revenuecat:sync --all` runs daily to close access
whose expiration webhook was lost.

## Plans and gating

Each plan carries three machine-readable keys alongside its marketing copy:
`feature_keys` (what the plan unlocks), `limits` (`max_wallets`,
`max_categories`, where `null` means unlimited) and `token_allowance` (the AI
meter). `cloud:sync-plans` copies all three onto the plan rows, so the gate
reads the database, not the config, at request time.

With this plugin enabled the core gate is answered from the owner's plan rather
than allowing everything. An owner with no subscription is treated as being on
the free plan, so their limits apply instead of reading as unlimited. Setting
`CLOUD_FREEMODE_ENABLED=true` leaves the permissive default in place and turns
enforcement off entirely.

Gate a route on a feature with the `feature` middleware, which answers 402 with
the reason the plan does not cover it:

```php
Route::middleware('feature:plaid')->group(function () {
    // ...
});
```

The AI token allowance on each plan is counted against the token usage core
already records, so the plugin keeps no counter of its own and the two cannot
drift apart. Usage is measured from the start of the calendar month, whatever
the billing interval, so a yearly plan gets its allowance back every month.
Once an owner is over the allowance, a chat turn answers with a quota message
instead of calling the model.

## Development

### Configuration

Edit `config/cloudplans.php` to modify:
- Plan features
- Benefits
- Trial period
- Region settings

### Adding New Regions

1. Add a new entry to the `regions` array in `config/cloudplans.php`
2. The region key should be a 2-3 letter code (e.g., 'ca' for Canada)
3. Set the name and currency for the region

### Testing

Run the test suite:

```bash
php artisan test
```

## License

This plugin is open-source software licensed under the [MIT License](https://opensource.org/licenses/MIT).


## Billing status and management

Authenticated clients read `GET /api/v1/cloud/billing/status` for subscription state,
paid access, paid-through date, limits, the billing-account flag and monthly AI usage.
`POST /api/v1/cloud/billing/portal` returns the customer portal URL. Checkout return
parameters never grant access. The client waits for billing status to confirm it.

Paid plans include 100,000 input and output tokens per UTC calendar month. Trial
usage shares the same pool. Converting a trial or changing plans does not reset it.
The app and workers use the same Redis cache for owner usage locks.

Free owners can create three wallets and five custom categories. Categories created
before this release and server-seeded defaults are exempt. Downgrades preserve
existing records and their ordinary finance access.
