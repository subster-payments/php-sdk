<?php

declare(strict_types=1);

use Saloon\Enums\Method;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;
use Subster\PhpSdk\DataObjects\CancelSubscriptionData;
use Subster\PhpSdk\Enums\RefundStatus;
use Subster\PhpSdk\Enums\WebhookEndpointEvent;
use Subster\PhpSdk\Requests\CancelSubscriptionRequest;
use Subster\PhpSdk\SubsterConnector;

it('cancels renewal with the period and no refund fields or idempotency header', function (): void {
    [$connector, $mockClient] = subscriptionCancellationConnector([
        'subscription_event' => subscriptionCancellationEvent(),
        'refund' => null,
    ]);

    $result = $connector->subscriptions()->cancel('sub/id', new CancelSubscriptionData(
        period_starts_at: new DateTimeImmutable('2026-12-01T07:00:00+07:00'),
    ));

    $mockClient->assertSent(fn (Request $request): bool => $request instanceof CancelSubscriptionRequest
        && $request->getMethod() === Method::POST
        && $request->resolveEndpoint() === 'subscriptions/sub%2Fid/cancel'
        && $request->body()->all() === ['period_starts_at' => '2026-12-01T00:00:00+00:00']
        && ! array_key_exists('Idempotency-Key', $request->headers()->all()));
    expect($result->event)->toBe(WebhookEndpointEvent::SubscriptionCanceled)
        ->and($result->data)->toBe(subscriptionCancellationEvent()['data'])
        ->and($result->refund)->toBeNull();
});

it('sends cancellation refund data and hydrates each successful API response', function (string $status, int $httpStatus, ?string $event): void {
    [$connector, $mockClient] = subscriptionCancellationConnector([
        'subscription_event' => $event === null ? null : subscriptionCancellationEvent($event),
        'refund' => subscriptionCancellationRefund($status),
    ], $httpStatus);

    $result = $connector->subscriptions()->cancel('subscription-id', CancelSubscriptionData::from([
        'period_starts_at' => '2026-12-01T00:00:00Z',
        'invoice' => 'invoice-id',
        'amount' => 500,
        'reason' => 'Customer request',
        'idempotency_key' => 'cancel-refund-id',
    ]));

    $mockClient->assertSent(fn (Request $request): bool => $request instanceof CancelSubscriptionRequest
        && $request->body()->all() === [
            'period_starts_at' => '2026-12-01T00:00:00Z',
            'invoice' => 'invoice-id',
            'amount' => 500.0,
            'reason' => 'Customer request',
        ]
        && $request->headers()->get('Idempotency-Key') === 'cancel-refund-id');

    expect($result->event)->toBe($event === null ? null : WebhookEndpointEvent::from($event))
        ->and($result->data)->toBe($event === null ? null : subscriptionCancellationEvent($event)['data'])
        ->and($result->refund->status)->toBe(RefundStatus::from($status))
        ->and($result->refund->idempotency_key)->toBe('cancel-refund-id');
})->with([
    'pending' => ['pending', 202, 'subscription.canceled'],
    'succeeded' => ['succeeded', 200, 'subscription.ended'],
    'failed replay without a cancellation snapshot' => ['failed', 200, null],
]);

it('requires all refund fields before constructing a combined cancellation', function (): void {
    expect(fn () => new CancelSubscriptionData(
        period_starts_at: '2026-12-01T00:00:00Z',
        invoice: 'invoice-id',
        reason: 'Customer request',
        idempotency_key: 'cancel-refund-id',
    ))->toThrow(InvalidArgumentException::class);
});

it('rejects an unusable cancellation response', function (?array $event): void {
    [$connector] = subscriptionCancellationConnector(['subscription_event' => $event, 'refund' => null]);

    expect(fn () => $connector->subscriptions()->cancel('subscription-id', new CancelSubscriptionData('2026-12-01T00:00:00Z')))
        ->toThrow(UnexpectedValueException::class);
})->with([
    'missing result' => [null],
    'invalid event' => [['event' => 'subscription.resumed', 'data' => []]],
    'missing event data' => [['event' => 'subscription.canceled']],
]);

it('preserves the status and provider code when cancellation conflicts', function (): void {
    [$connector] = subscriptionCancellationConnector(['code' => 'payment_in_progress'], 409);

    try {
        $connector->subscriptions()->cancel('subscription-id', new CancelSubscriptionData('2026-12-01T00:00:00Z'));
        $this->fail('Expected a request exception');
    } catch (RequestException $exception) {
        expect($exception->getStatus())->toBe(409)
            ->and($exception->getResponse()->json('code'))->toBe('payment_in_progress');
    }
});

/** @return array{SubsterConnector, MockClient} */
function subscriptionCancellationConnector(array $response, int $status = 200): array
{
    $mockClient = new MockClient([
        CancelSubscriptionRequest::class => MockResponse::make($response, $status),
    ]);
    $connector = new SubsterConnector('test-token', 'https://subster.test/api/v1/');
    $connector->withMockClient($mockClient);

    return [$connector, $mockClient];
}

function subscriptionCancellationEvent(string $event = 'subscription.canceled'): array
{
    return [
        'event' => $event,
        'data' => [
            'subscription' => 'subscription-id',
            'customer' => 'customer-id',
            'plan' => 'plan-id',
            'starts_at' => '2026-12-01T00:00:00Z',
            'ends_at' => '2027-01-01T00:00:00Z',
        ],
    ];
}

function subscriptionCancellationRefund(string $status): array
{
    return [
        'id' => 'refund-id',
        'status' => $status,
        'source' => 'api',
        'invoice' => 'invoice-id',
        'charge' => 'charge-id',
        'amount' => 500.0,
        'currency' => 'RUB',
        'idempotency_key' => 'cancel-refund-id',
        'created_at' => '2026-12-02T10:00:00Z',
        'updated_at' => '2026-12-02T10:00:00Z',
    ];
}
