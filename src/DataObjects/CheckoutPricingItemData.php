<?php

declare(strict_types=1);

namespace Subster\PhpSdk\DataObjects;

use Subster\PhpSdk\Concerns\Data;

class CheckoutPricingItemData extends Data
{
    public function __construct(
        public readonly string $plan,
        public readonly int $quantity,
        public readonly int $unit_amount_minor,
    ) {}
}
