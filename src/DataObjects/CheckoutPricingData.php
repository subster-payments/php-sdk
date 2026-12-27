<?php

declare(strict_types=1);

namespace Subster\PhpSdk\DataObjects;

use InvalidArgumentException;
use Subster\PhpSdk\Concerns\Data;
use Subster\PhpSdk\Enums\Currency;

class CheckoutPricingData extends Data
{
    /** @param list<CheckoutPricingItemData> $items */
    public function __construct(
        public readonly string $customer,
        public readonly array $items,
        public readonly int $subtotal_amount_minor,
        public readonly int $discount_amount_minor,
        public readonly int $total_amount_minor,
        public readonly Currency $currency,
        public readonly ?CheckoutPricingPromotionCodeData $promotion_code,
    ) {
        if (count($items) !== 1 || ! isset($items[0]) || ! $items[0] instanceof CheckoutPricingItemData
            || $items[0]->quantity < 1 || $items[0]->unit_amount_minor < 1
            || $items[0]->quantity * $items[0]->unit_amount_minor !== $subtotal_amount_minor
            || $discount_amount_minor < 0 || $total_amount_minor < 1
            || $subtotal_amount_minor - $discount_amount_minor !== $total_amount_minor
            || ($promotion_code === null) !== ($discount_amount_minor === 0)) {
            throw new InvalidArgumentException('Invalid checkout pricing.');
        }
    }

    public static function from(array $data = []): static
    {
        $data['items'] = array_map(
            fn (array|CheckoutPricingItemData $item): CheckoutPricingItemData => is_array($item) ? CheckoutPricingItemData::from($item) : $item,
            $data['items'] ?? [],
        );

        return parent::from($data);
    }

    public static function fromSaloon(array $response): self
    {
        return self::from($response);
    }
}
