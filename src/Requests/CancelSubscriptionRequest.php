<?php

declare(strict_types=1);

namespace Subster\PhpSdk\Requests;

use DateTimeInterface;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Traits\Body\HasJsonBody;
use Saloon\Traits\Request\HasConnector;
use Subster\PhpSdk\DataObjects\CancelSubscriptionData;
use Subster\PhpSdk\DataObjects\SubscriptionCancellationData;
use Subster\PhpSdk\SubsterConnector;
use Subster\PhpSdk\Support\DateTimeNormalizer;
use UnexpectedValueException;

class CancelSubscriptionRequest extends Request implements HasBody
{
    use HasConnector;
    use HasJsonBody;

    protected string $connector = SubsterConnector::class;

    protected Method $method = Method::POST;

    public function __construct(
        public readonly string $subscription,
        public readonly CancelSubscriptionData $data,
    ) {}

    public function resolveEndpoint(): string
    {
        return 'subscriptions/'.rawurlencode($this->subscription).'/cancel';
    }

    protected function defaultHeaders(): array
    {
        return $this->data->idempotency_key === null ? [] : ['Idempotency-Key' => $this->data->idempotency_key];
    }

    protected function defaultBody(): array
    {
        $period = $this->data->period_starts_at;

        return [
            'period_starts_at' => $period instanceof DateTimeInterface ? DateTimeNormalizer::serialize($period) : $period,
            ...($this->data->invoice === null ? [] : [
                'invoice' => $this->data->invoice,
                'amount' => $this->data->amount,
                'reason' => $this->data->reason,
            ]),
        ];
    }

    public function createDtoFromResponse(Response $response): SubscriptionCancellationData
    {
        $result = SubscriptionCancellationData::fromSaloon($response->json());

        if ($this->data->invoice === null ? $result->event === null : $result->refund === null) {
            throw new UnexpectedValueException('Subster omitted the cancellation or refund result.');
        }

        return $result;
    }
}
