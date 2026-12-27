---
name: subster-php-sdk
description: Integrate the official Subster PHP SDK in Laravel applications. Use when building or changing Subster billing, payments, hosted checkout, promotion codes, billing portal, subscription plan changes, usage-based billing snapshots, paid invoice and discount sync, or customer synchronization with subster-payments/php-sdk.
---

# Subster PHP SDK

## Core Rules

- Prefer `subster-payments/php-sdk` over raw HTTP when the SDK exposes the needed endpoint.
- Keep Subster API keys in environment-backed Laravel config. Never hard-code tokens in source code, tests, prompts, or docs.
- Use `Subster\PhpSdk\SubsterConnector` as the SDK entrypoint.
- Check the installed SDK version and public DTOs before assuming fields or methods exist.
- In SDK v2, finite API values are backed enum cases under `Subster\PhpSdk\Enums`; compare response DTO fields such as status and event to enum cases, not raw strings.
- In SDK v2, response dates are native `DateTimeImmutable`, invoice discount coupon identifiers use `api_identifier`, and subscription plan change checkout redirects use `$change->checkout_url`.
- Preserve compatibility within the installed major version: do not remove raw-array support where it already exists, and do not change public DTO constructor order in a breaking way.
- Do not invent coupon or promotion-code CRUD through the SDK unless Subster exposes versioned API endpoints for it. Coupon management is currently an admin UI workflow.
- Do not invent a webhook helper. This SDK currently covers API client workflows; consult the official API docs for webhook payload contracts.
- When the API contract is unclear, check https://subster.ru/docs/api#/ before changing application behavior.

## Installation Check

Confirm the application requires the package:

```bash
composer require subster-payments/php-sdk
```

Use an environment variable for the API token:

```dotenv
SUBSTER_API_KEY=
```

Read it through Laravel config, for example `config/services.php`:

```php
'subster' => [
    'api_key' => env('SUBSTER_API_KEY'),
],
```

Create the connector from config:

```php
use Subster\PhpSdk\SubsterConnector;

$subster = new SubsterConnector(config('services.subster.api_key'));
```

If several classes need the connector, wrap connector creation in a small application service or container binding instead of repeating env/config reads across controllers, jobs, and actions.

## Customer And Checkout

Use the SDK to create or reuse a Subster customer, then create a hosted checkout session.

```php
use Subster\PhpSdk\DataObjects\CreateCheckoutSessionData;
use Subster\PhpSdk\DataObjects\CreateCustomerData;

$customer = $subster->customers()->create(
    CreateCustomerData::from([
        'email' => $user->email,
        'name' => $user->name,
    ])
);

$promotionCode = trim((string) $request->input('promotion_code', ''));
$promotionCode = $promotionCode === '' ? null : $promotionCode;

$session = $subster->checkoutSessions()->create(
    CreateCheckoutSessionData::from([
        'customer' => $customer->id,
        'items' => [
            [
                'plan' => $substerPlanId,
            ],
        ],
        'success_url' => route('billing.success'),
        'cancel_url' => route('billing.cancel'),
        'promotion_code' => $promotionCode,
    ])
);

return redirect()->away($session->url);
```

Pass `promotion_code` only when the customer supplied a code. The SDK omits `null` and blank promotion codes from the request body; validation failures from Subster should be shown as checkout errors.

For one-time purchases, call `checkoutSessions()->preview(new PreviewCheckoutSessionData($customer, $items, $code))`. Preview does not reserve a discount. Display the integer minor-unit totals. After explicit confirmation, pass the same purchase with `expected_amount_minor`, `expected_currency` (Currency enum) and optionally `expected_subtotal_amount_minor` to create. Use one stable idempotency key per order. Compare `pricing` on creation and polling with the confirmed values and verify the completed webhook's `data.pricing`. Older sessions can omit pricing.

Use `CheckoutErrorData::fromException($exception)` for Saloon RequestException. On price changes or an invalid code, present the new price for confirmation. Keep saved codes on transport errors and 5xx responses, and retry an uncertain creation with identical input and key.

Use `checkoutSessions()->get($sessionId)` when the application needs to poll or verify checkout status server-side.

## Checkout Items

Checkout `items` may be raw arrays or `CreateCheckoutSessionItemData` objects. Keep both styles working in application code unless there is a local reason to standardize.

```php
use Subster\PhpSdk\DataObjects\CreateCheckoutSessionItemData;

'items' => [
    CreateCheckoutSessionItemData::from([
        'plan' => $oneTimePlanId,
        'quantity' => 5,
    ]),
],
```

Use `quantity` for one-time package purchases or the initial invoice quantity for a usage-based recurring price. If `quantity` is omitted, Subster treats the item as quantity `1`.

## Billing Portal

Use billing portal sessions when customers should manage their subscription, payment method, or invoices in Subster-hosted UI.

```php
use Subster\PhpSdk\DataObjects\CreateBillingPortalSessionData;

$portalSession = $subster->billingPortalSessions()->create(
    CreateBillingPortalSessionData::from([
        'customer' => $substerCustomerId,
        'return_url' => route('billing.index'),
    ])
);

return redirect()->away($portalSession->url);
```

## Subscription Plan Changes

Use `subscriptions()->changePlan()` for subscription upgrades, downgrades, and package changes.

```php
use Subster\PhpSdk\DataObjects\ChangeSubscriptionPlanData;
use Subster\PhpSdk\Enums\SubscriptionPlanChangeMode;

$change = $subster->subscriptions()->changePlan(
    $substerSubscriptionId,
    ChangeSubscriptionPlanData::from([
        'plan' => $targetPlanId,
        'success_url' => route('billing.success'),
        'cancel_url' => route('billing.cancel'),
    ])
);

if ($change->mode === SubscriptionPlanChangeMode::Checkout && $change->checkout_url !== null) {
    return redirect()->away($change->checkout_url);
}
```

Subster prorates immediate upgrades by default. For prepaid package plans where the customer should pay the full target plan amount, pass `proration_behavior` as `SubscriptionPlanChangeProrationBehavior::None`.

## Usage-Based Billing

For usage-based recurring subscriptions, pass the initial `quantity` during checkout and record later absolute usage snapshots with `recordUsage()`. The value is the current snapshot, not a delta.

```php
use Subster\PhpSdk\DataObjects\RecordSubscriptionUsageEventData;

$event = $subster->subscriptions()->recordUsage(
    $substerSubscriptionId,
    RecordSubscriptionUsageEventData::from([
        'quantity' => $currentSeatCount,
        'occurred_at' => now(),
        'idempotency_key' => 'subscription-'.$substerSubscriptionId.'-'.now()->toDateString(),
        'metadata' => ['source' => 'laravel-app'],
    ])
);
```

Prefer stable idempotency keys for retryable jobs so repeated attempts do not create duplicate usage records.

## Paid Invoices

Use `invoices()->all()` to sync paid invoices. Filter by customer, subscription, and paid date range when possible.

```php
use Subster\PhpSdk\DataObjects\ListInvoicesData;

$invoices = $subster->invoices()->all(ListInvoicesData::from([
    'customer' => $substerCustomerId,
    'paid_at_gte' => now()->startOfMonth()->toDateString(),
    'paid_at_lte' => now()->endOfMonth()->toDateString(),
    'limit' => 100,
]));

foreach ($invoices->data as $invoice) {
    // $invoice->customer, $invoice->subscription, $invoice->items, and discount fields are included.
}
```

If `$invoices->has_more` is true, request the next page with the last invoice id as `starting_after`.

`paid_at_gte`, `paid_at_lte`, and usage event `occurred_at` accept `DateTimeInterface` or strings. Date-only strings are preserved for calendar filters.

Invoice DTOs include discount-aware amounts:

- `$invoice->amount` is the final paid amount.
- `$invoice->status`, `$invoice->currency`, item `type`, item `pricing_model`, discount coupon type, discount coupon duration, and discount currency are enum cases in SDK v2.
- `$invoice->subtotal_amount` is the amount before discount. Older API responses hydrate this from `amount`.
- `$invoice->discount_amount` is `0.0` when there is no discount.
- `$invoice->discount` is `null` without a discount, otherwise it contains the typed discount snapshot with `coupon`, `promotion_code`, `subtotal_amount`, `discount_amount`, `total_amount`, and `currency`; coupon API identifiers are exposed as `$invoice->discount->coupon->api_identifier`.

## Laravel Implementation Guidance

- Put write workflows in focused actions, jobs, or services that can be tested without calling the real Subster API.
- Store Subster IDs on local models explicitly, for example customer, subscription, checkout session, or invoice identifiers.
- Use named routes for `success_url`, `cancel_url`, and `return_url`.
- Treat payment state changes as external-system boundaries: validate local ownership before redirecting or applying updates.
- For tests, fake the application service boundary. If the app already uses Saloon Laravel integration, Saloon fakes may also be appropriate.

## Release-Safe SDK Changes

When changing the SDK itself:

- Follow the existing pattern: DataObject, Request, Resource method, typed response DTO, and Pest coverage.
- Keep request payload tests exact, especially for nullable fields that should be omitted.
- Within a major version, append new public DTO constructor parameters with safe defaults instead of inserting them before existing parameters.
- In SDK v2, type finite public API values as backed enum cases in DTOs and serialize them to backing values at request boundaries.
- Hydrate additive response fields with backward-compatible fallbacks when older API responses omit them.
- Do not add coupon or promotion-code management methods until the backend exposes public `/api/v1` endpoints for them.
- Update `README.md` and `CHANGELOG.md` for new public SDK behavior.
- Run `composer pint` after PHP edits and `composer test` before finishing.
