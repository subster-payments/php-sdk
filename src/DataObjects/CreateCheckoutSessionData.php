<?php

declare(strict_types=1);

namespace Subster\PhpSdk\DataObjects;

use Subster\PhpSdk\Concerns\Data;
use Subster\PhpSdk\Enums\Currency;
use Subster\PhpSdk\Enums\PaymentStrategy;

class CreateCheckoutSessionData extends Data
{
    /**
     * @param  array<int, array{plan: string, quantity?: int|null}|CreateCheckoutSessionItemData>  $items
     */
    public function __construct(
        public readonly string $customer,
        public readonly array $items,
        public readonly string $success_url,
        public readonly ?string $cancel_url = null,
        public readonly ?CreateCheckoutSessionSubscriptionData $subscription_data = null,
        public readonly ?string $promotion_code = null,
        public readonly ?PaymentStrategy $payment_strategy = null,
        public readonly ?string $idempotency_key = null,
        public readonly ?int $expected_amount_minor = null,
        public readonly ?Currency $expected_currency = null,
        public readonly ?int $expected_subtotal_amount_minor = null,
    ) {}
}
