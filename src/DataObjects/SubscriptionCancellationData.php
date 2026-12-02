<?php

declare(strict_types=1);

namespace Subster\PhpSdk\DataObjects;

use Subster\PhpSdk\Concerns\Data;
use Subster\PhpSdk\Enums\WebhookEndpointEvent;
use UnexpectedValueException;

class SubscriptionCancellationData extends Data
{
    /**
     * @param  array<string, mixed>|null  $data
     */
    public function __construct(
        public readonly ?WebhookEndpointEvent $event,
        public readonly ?array $data,
        public readonly ?RefundData $refund,
    ) {}

    /**
     * @param  array<string, mixed>  $response
     */
    public static function fromSaloon(array $response): self
    {
        $snapshot = $response['subscription_event'] ?? null;
        $eventName = is_array($snapshot) ? ($snapshot['event'] ?? null) : null;
        $event = is_string($eventName) ? WebhookEndpointEvent::tryFrom($eventName) : null;
        $data = is_array($snapshot) ? ($snapshot['data'] ?? null) : null;
        $refund = $response['refund'] ?? null;

        if ($snapshot !== null && ( ! in_array($event, [WebhookEndpointEvent::SubscriptionCanceled, WebhookEndpointEvent::SubscriptionEnded], true)
            || ! is_array($data))) {
            throw new UnexpectedValueException('Subster returned an invalid subscription cancellation event.');
        }

        if ($refund !== null && ! is_array($refund)) {
            throw new UnexpectedValueException('Subster returned an invalid cancellation refund.');
        }

        return new self($event, $data, $refund === null ? null : RefundData::fromSaloon($refund));
    }
}
