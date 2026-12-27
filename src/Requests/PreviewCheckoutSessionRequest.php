<?php

declare(strict_types=1);

namespace Subster\PhpSdk\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Traits\Body\HasJsonBody;
use Saloon\Traits\Request\HasConnector;
use Subster\PhpSdk\Concerns\SerializesCheckoutPurchase;
use Subster\PhpSdk\DataObjects\CheckoutPricingData;
use Subster\PhpSdk\DataObjects\PreviewCheckoutSessionData;
use Subster\PhpSdk\SubsterConnector;

class PreviewCheckoutSessionRequest extends Request implements HasBody
{
    use HasConnector;
    use HasJsonBody;
    use SerializesCheckoutPurchase;

    protected string $connector = SubsterConnector::class;

    protected Method $method = Method::POST;

    public function __construct(public readonly PreviewCheckoutSessionData $data) {}

    public function resolveEndpoint(): string
    {
        return 'checkout/session/preview';
    }

    protected function defaultBody(): array
    {
        $promotionCode = $this->promotionCode();

        return [
            'customer' => $this->data->customer,
            'items' => $this->items(),
            ...($promotionCode !== null ? ['promotion_code' => $promotionCode] : []),
        ];
    }

    public function createDtoFromResponse(Response $response): CheckoutPricingData
    {
        return CheckoutPricingData::fromSaloon($response->json());
    }
}
