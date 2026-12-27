<?php

declare(strict_types=1);

namespace Subster\PhpSdk\DataObjects;

use DateTimeImmutable;
use Subster\PhpSdk\Concerns\Data;
use Subster\PhpSdk\Support\DateTimeNormalizer;

class CheckoutPricingPromotionCodeData extends Data
{
    public function __construct(
        public readonly string $id,
        public readonly string $code,
        public readonly ?DateTimeImmutable $expires_at,
    ) {}

    public static function from(array $data = []): static
    {
        if (isset($data['expires_at'])) {
            $data['expires_at'] = DateTimeNormalizer::parse($data['expires_at']);
        }

        return parent::from($data);
    }
}
