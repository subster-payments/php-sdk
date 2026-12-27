<?php

declare(strict_types=1);

namespace Subster\PhpSdk\Concerns;

trait SerializesCheckoutPurchase
{
    protected function items(): array
    {
        return array_map(
            fn (mixed $item): mixed => $this->normalizeItem($item),
            $this->data->items,
        );
    }

    protected function normalizeItem(mixed $item): mixed
    {
        if ($item instanceof Data) {
            $item = $item->toArray();
        }

        if (is_array($item) && array_key_exists('quantity', $item) && $item['quantity'] === null) {
            unset($item['quantity']);
        }

        return $item;
    }

    protected function promotionCode(): ?string
    {
        if ($this->data->promotion_code === null) {
            return null;
        }

        $code = preg_replace('/^\s+|\s+$/u', '', $this->data->promotion_code) ?? $this->data->promotion_code;

        return $code === '' ? null : $code;
    }
}
