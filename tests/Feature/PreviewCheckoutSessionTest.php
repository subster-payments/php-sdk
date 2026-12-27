<?php

declare(strict_types=1);

use Saloon\Enums\Method;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;
use Subster\PhpSdk\DataObjects\CheckoutErrorData;
use Subster\PhpSdk\DataObjects\CheckoutPricingData;
use Subster\PhpSdk\DataObjects\CheckoutPricingItemData;
use Subster\PhpSdk\DataObjects\CreateCheckoutSessionData;
use Subster\PhpSdk\DataObjects\CreateCheckoutSessionItemData;
use Subster\PhpSdk\DataObjects\PreviewCheckoutSessionData;
use Subster\PhpSdk\Enums\CheckoutErrorCode;
use Subster\PhpSdk\Enums\Currency;
use Subster\PhpSdk\Requests\CreateCheckoutSessionRequest;
use Subster\PhpSdk\Requests\GetCheckoutSessionRequest;
use Subster\PhpSdk\Requests\PreviewCheckoutSessionRequest;
use Subster\PhpSdk\SubsterConnector;

beforeEach(function () {
    $this->connector = new SubsterConnector('test-token', 'https://subster.test/api/v1/');
    $this->pricing = [
        'customer' => 'buyer',
        'items' => [['plan' => 'plan', 'quantity' => 5, 'unit_amount_minor' => 350]],
        'subtotal_amount_minor' => 1750, 'discount_amount_minor' => 263, 'total_amount_minor' => 1487,
        'currency' => 'RUB', 'promotion_code' => ['id' => 'promo', 'code' => 'SAVE15', 'expires_at' => '2027-04-01T00:00:00Z'],
    ];
});

it('previews a single purchase and hydrates integer minor units', function () {
    $mock = new MockClient([PreviewCheckoutSessionRequest::class => MockResponse::make($this->pricing)]);
    $this->connector->withMockClient($mock);
    $preview = $this->connector->checkoutSessions()->preview(new PreviewCheckoutSessionData(
        'buyer', [new CreateCheckoutSessionItemData('plan', 5)], ' SAVE15 ',
    ));
    $mock->assertSent(fn (Request $request): bool => $request instanceof PreviewCheckoutSessionRequest
        && $request->getMethod() === Method::POST && $request->resolveEndpoint() === 'checkout/session/preview'
        && $request->body()->all() === ['customer' => 'buyer', 'items' => [['plan' => 'plan', 'quantity' => 5]], 'promotion_code' => 'SAVE15']
        && $request->headers()->get('Idempotency-Key') === null);
    expect($preview)->toBeInstanceOf(CheckoutPricingData::class)
        ->and($preview->currency)->toBe(Currency::RUB)
        ->and($preview->items[0])->toBeInstanceOf(CheckoutPricingItemData::class)
        ->and($preview->items[0]->unit_amount_minor)->toBe(350)
        ->and($preview->total_amount_minor)->toBe(1487)
        ->and($preview->promotion_code->code)->toBe('SAVE15')
        ->and($preview->promotion_code->expires_at)->toBeInstanceOf(DateTimeImmutable::class)
        ->and($preview->promotion_code->expires_at->getTimestamp())->toBe(strtotime('2027-04-01T00:00:00Z'));
});

it('omits optional fields for an undiscounted preview', function () {
    $mock = new MockClient([PreviewCheckoutSessionRequest::class => MockResponse::make([
        'promotion_code' => null, 'discount_amount_minor' => 0, 'total_amount_minor' => 1750,
    ] + $this->pricing)]);
    $this->connector->withMockClient($mock);
    $preview = $this->connector->checkoutSessions()->preview(PreviewCheckoutSessionData::from([
        'customer' => 'buyer', 'items' => [['plan' => 'plan', 'quantity' => null]], 'promotion_code' => '  ',
    ]));
    $mock->assertSent(fn (Request $request): bool => $request->body()->all() === ['customer' => 'buyer', 'items' => [['plan' => 'plan']]]);
    expect($preview->promotion_code)->toBeNull()->and($preview->discount_amount_minor)->toBe(0);
});

it('confirms pricing with an idempotency header and returns the same pricing on status', function () {
    $mock = new MockClient([
        CreateCheckoutSessionRequest::class => MockResponse::make(['id' => 'checkout', 'pricing' => $this->pricing]),
        GetCheckoutSessionRequest::class => MockResponse::make(['id' => 'checkout', 'status' => 'completed', 'pricing' => $this->pricing, 'data' => ['pricing' => $this->pricing]]),
    ]);
    $this->connector->withMockClient($mock);
    $body = [
        'customer' => 'buyer', 'items' => [['plan' => 'plan', 'quantity' => 5]], 'success_url' => 'https://example.test/return',
        'promotion_code' => 'SAVE15', 'expected_amount_minor' => 1487, 'expected_currency' => 'RUB', 'expected_subtotal_amount_minor' => 1750,
    ];
    $session = $this->connector->checkoutSessions()->create(CreateCheckoutSessionData::from($body + ['idempotency_key' => 'order-1']));
    $mock->assertSent(fn (Request $request): bool => $request->body()->all() === $body && $request->headers()->get('Idempotency-Key') === 'order-1');
    $status = $this->connector->checkoutSessions()->get($session->id);
    expect($session->pricing->total_amount_minor)->toBe(1487)
        ->and($status->pricing)->toEqual($session->pricing)->and($status->data['pricing'])->toBe($this->pricing);
});

it('keeps Saloon exceptions and decodes a checkout rejection', function (int $status, string $code) {
    $body = ['code' => $code, 'message' => 'Rejected', 'current_pricing' => $this->pricing, 'minimum_amount_minor' => 5000];
    $this->connector->withMockClient(new MockClient([MockResponse::make($body, $status)]));
    try {
        $this->connector->checkoutSessions()->preview(new PreviewCheckoutSessionData('buyer', [['plan' => 'plan']]));
        $this->fail('Expected a request exception');
    } catch (RequestException $exception) {
        $error = CheckoutErrorData::fromException($exception);
        expect($error->code)->toBe(CheckoutErrorCode::tryFrom($code))->and($error->raw_code)->toBe($code)
            ->and($error->status)->toBe($status)->and($error->current_pricing->total_amount_minor)->toBe(1487)
            ->and($error->minimum_amount_minor)->toBe(5000);
    }
})->with([[409, 'price_changed'], [422, 'promotion_code_minimum_amount'], [422, 'promotion_code_expired'], [503, 'service_unavailable'], [422, 'future_reason']]);

it('preserves status on non-JSON and malformed service errors', function (string|array $body) {
    $this->connector->withMockClient(new MockClient([MockResponse::make($body, 502)]));
    try {
        $this->connector->checkoutSessions()->preview(new PreviewCheckoutSessionData('buyer', [['plan' => 'plan']]));
        $this->fail('Expected a request exception');
    } catch (RequestException $exception) {
        $error = CheckoutErrorData::fromException($exception);
        expect($error->status)->toBe(502)->and($error->code)->toBeNull()->and($error->current_pricing)->toBeNull();
    }
})->with([['Bad gateway'], [['code' => 23, 'current_pricing' => ['total_amount_minor' => '100']]]]);

it('refuses to silently truncate a malformed total', function () {
    expect(fn () => CheckoutPricingData::fromSaloon(['total_amount_minor' => 1487.5] + $this->pricing))->toThrow(TypeError::class);
});
