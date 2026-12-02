<?php

declare(strict_types=1);

namespace Subster\PhpSdk\DataObjects;

use DateTimeInterface;
use InvalidArgumentException;
use Subster\PhpSdk\Concerns\Data;

class CancelSubscriptionData extends Data
{
    public function __construct(
        public readonly DateTimeInterface|string $period_starts_at,
        public readonly ?string $invoice = null,
        public readonly ?float $amount = null,
        public readonly ?string $reason = null,
        public readonly ?string $idempotency_key = null,
    ) {
        $refundFields = [$invoice, $amount, $reason, $idempotency_key];
        $providedFields = array_filter($refundFields, static fn (mixed $value): bool => $value !== null);

        if ($providedFields !== [] && count($providedFields) !== count($refundFields)) {
            throw new InvalidArgumentException('Cancellation with a refund requires an invoice, amount, reason and idempotency key.');
        }
    }
}
