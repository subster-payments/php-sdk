<?php

declare(strict_types=1);

namespace Subster\PhpSdk\DataObjects;

use Saloon\Exceptions\Request\RequestException;
use Subster\PhpSdk\Concerns\Data;
use Subster\PhpSdk\Enums\CheckoutErrorCode;
use Subster\PhpSdk\Enums\Currency;
use Throwable;

class CheckoutErrorData extends Data
{
    public function __construct(
        public readonly int $status,
        public readonly ?CheckoutErrorCode $code,
        public readonly ?string $raw_code,
        public readonly ?string $message,
        public readonly ?CheckoutPricingData $current_pricing,
        public readonly ?int $minimum_amount_minor,
        public readonly ?Currency $currency,
        public readonly ?int $expected_amount_minor,
        public readonly ?Currency $expected_currency,
    ) {}

    public static function fromException(RequestException $exception): self
    {
        $response = $exception->getResponse();
        $body = json_decode($response->body(), true);
        $rawCode = is_string($body['code'] ?? null) ? $body['code'] : null;
        $pricing = null;
        if (is_array($body['current_pricing'] ?? null)) {
            try {
                $pricing = CheckoutPricingData::fromSaloon($body['current_pricing']);
            } catch (Throwable) {
                // A malformed optional snapshot must not hide the original API error.
            }
        }

        return new self(
            status: $response->status(),
            code: $rawCode !== null ? CheckoutErrorCode::tryFrom($rawCode) : null,
            raw_code: $rawCode,
            message: is_string($body['message'] ?? null) ? $body['message'] : null,
            current_pricing: $pricing,
            minimum_amount_minor: is_int($body['minimum_amount_minor'] ?? null) ? $body['minimum_amount_minor'] : null,
            currency: is_string($body['currency'] ?? null) ? Currency::tryFrom($body['currency']) : null,
            expected_amount_minor: is_int($body['expected_amount_minor'] ?? null) ? $body['expected_amount_minor'] : null,
            expected_currency: is_string($body['expected_currency'] ?? null) ? Currency::tryFrom($body['expected_currency']) : null,
        );
    }
}
