<?php

declare(strict_types=1);

namespace Subster\PhpSdk\DataObjects;

use Subster\PhpSdk\Concerns\Data;

class PreviewCheckoutSessionData extends Data
{
    /** @param array<int, array{plan: string, quantity?: int|null}|CreateCheckoutSessionItemData> $items */
    public function __construct(
        public readonly string $customer,
        public readonly array $items,
        public readonly ?string $promotion_code = null,
    ) {}
}
