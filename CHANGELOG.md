# Changelog

All notable changes to `subster-payments/php-sdk` will be documented in this file.

## v2.7.0 - 2026-12-28

- Added `checkoutSessions()->preview()` for one-time purchases with optional promotion codes and typed pricing in integer minor units.
- Added optional `expected_amount_minor`, `expected_currency` and `expected_subtotal_amount_minor` to checkout creation. Confirmed sessions include nullable `pricing` on create and status responses.
- Added `CheckoutErrorData::fromException()` and `CheckoutErrorCode` for Saloon errors, including the current pricing when available.

## v2.6.0 - 2026-12-02

- Added `subscriptions()->cancel()` to stop subscription renewal for an expected billing period, with an optional refund of the latest payment.
- Added typed cancellation results with the subscription event and its payload, plus a nullable `RefundData` for confirmed, pending, or failed refunds.
- Sends refund idempotency keys through the `Idempotency-Key` header.

## v2.5.0 - 2026-08-31

- Added `subscriptions()->previewPlanChange()` with typed preview request and persisted quote response data objects.
- Added optional `quote` confirmation support to `ChangeSubscriptionPlanData` and the `change-plan` request body.
- Added native `DateTimeImmutable` quote timestamps plus backed enums for mode, proration behavior, payment strategy, and currency.
- Preserved old positional and named `ChangeSubscriptionPlanData` constructor calls by appending the new nullable field.

## v2.4.1 - 2026-08-10

- Fixed `CreateInvoiceRefundData::from()` hydration for raw payloads that use the canonical `idempotency_key` field while preserving the existing camel-case constructor API.

## v2.4.0 - 2026-08-08

- Added `invoices()->refund(string $invoice, CreateInvoiceRefundData $data): RefundData` for full and partial refunds.
- Added typed refund status and invoice refund summary enums, refund DTO hydration, and `refund.succeeded` webhook event support.
- Added optional refund aggregates and refund history to `InvoiceData`; when older API responses omit them, the SDK uses `null` for status, refundable amount, and history, plus `false` and `0.0` for pending and refunded amounts.
- Sends refund idempotency keys only through the `Idempotency-Key` header.

## v2.3.0 - 2026-07-20

- Added `checkoutSessions()->cancel(string $session): CheckoutSessionStatusData` for idempotent cancellation of unpaid checkout sessions.
- Added the typed `DELETE checkout/session/{session}` Saloon request and response DTO hydration.
- Preserved existing checkout creation and polling APIs without signature changes.

## v2.2.0 - 2026-07-19

- Added typed nullable `payment_attempt_state` to checkout creation, checkout status, and subscription plan-change responses.
- Added nullable invoice `amount` and `currency` snapshots to checkout response DTOs, plus nullable `currency` to plan-change results.
- Preserved compatibility with older Subster responses by leaving all new fields `null` when they are absent.

## v2.1.0 - 2026-07-18

- Added `PaymentStrategy::DefaultThenCheckout` for checkout creation and subscription plan changes.
- Added idempotency keys for checkout creation and subscription plan changes through the `Idempotency-Key` request header.
- Added typed `payment_state`, nullable `checkout_url`, and synchronous `applied` plan-change results.
- Added `BillingPortalFlow::PaymentRecovery` for direct card recovery sessions.
- Added canceled and expired checkout terminal statuses plus `checkout.session.closed` webhook support.
- Preserved the legacy string type and hosted checkout hydration of `CheckoutSessionData::$url` plus existing DTO construction defaults.
- Preserved the existing connector base URL, Bearer authentication, and 300-second request timeout.

## v2.0.2 - 2026-07-07

- Changed customer creation so `email` is optional and null customer emails are omitted from create request bodies.
- Changed `CustomerData::$email` and `InvoiceCustomerData::$email` to nullable.

## v2.0.1 - 2026-07-03

- Replaced public response date DTO types from `Carbon\CarbonImmutable` with native `DateTimeImmutable`.
- Removed the direct `nesbot/carbon` runtime dependency from the SDK.
- Kept request date inputs compatible with `DateTimeInterface|string|null`; date-only strings are still preserved as strings.

## v2.0.0 - 2026-07-03

- Renamed the Composer package from `subster/php-sdk` to `subster-payments/php-sdk`.
- Added checkout promotion code support and typed invoice discount data.
- Added strict backed enum DTO fields for finite API values such as invoice status, checkout status, webhook event, plan type, pricing model, coupon discount type and duration, subscription plan change mode and proration behavior, trial interval, subscription status, and currency.
- Breaking change: finite DTO string fields now hydrate as `Subster\PhpSdk\Enums\*` cases. Use enum cases for direct DTO construction and compare response fields with enum cases instead of raw strings.
- Breaking change: response dates now hydrate as `Carbon\CarbonImmutable`.
- Breaking change: `SubscriptionPlanChangeData` now exposes the plan change `id` plus nullable `checkout_session` and `checkout_url` fields.
- Breaking change: invoice discount coupons now expose `api_identifier` instead of `api_id`.
- Changed request date inputs such as invoice paid-at filters and subscription usage `occurred_at` to accept `DateTimeInterface|string|null`.
- Changed `CustomerData::$name` to nullable and omitted null customer names from create requests.

## v1.0.2 - 2026-07-03

- Removed the accidental `livewire/blaze` runtime dependency.

## v1.0.1 - 2026-07-03

- Added repo-local AI skills for SDK development and release workflows.
- Added a Laravel Boost skill for Subster PHP SDK integration guidance.

## v1.0.0 - 2026-07-03

- Removed a stray debug call from customer updates.
- Added paid invoice listing with embedded customer, subscription, and invoice item data.
- Added optional checkout item quantity support via raw item arrays and `CreateCheckoutSessionItemData`.
- Added usage-based subscription usage event recording via `subscriptions()->recordUsage()`.
- Added optional `proration_behavior` support to subscription plan changes.
- Added nullable `pricing_model` to invoice item data.
- Documented initial checkout quantity for usage-based recurring prices.
