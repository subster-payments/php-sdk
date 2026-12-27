# Subster PHP SDK

Официальный PHP SDK для [Subster](https://subster.ru/) — сервиса для приема платежей, автоплатежей и управления подписками. SDK помогает работать с Subster API из PHP-кода: создавать клиентов, запускать hosted checkout, открывать billing portal, менять тарифы подписок, передавать usage-based использование и получать оплаченные счета.

Полный контракт API, параметры запросов и ответы доступны в [официальной API-документации](https://subster.ru/docs/api#/).

## Быстрые ссылки

- [Сайт продукта](https://subster.ru/)
- [API-документация](https://subster.ru/docs/api#/)
- [Changelog](CHANGELOG.md)
- [License](LICENSE.md)

## Требования

- PHP 8.1 или выше.
- Composer.

## Установка

```bash
composer require subster-payments/php-sdk:^2.4
```

### Переход со старого имени пакета

Если в проекте уже установлен пакет `subster/php-sdk`, замените его на новое имя:

```bash
composer remove subster/php-sdk --no-update
composer require subster-payments/php-sdk:^2.4 -W
```

Namespace SDK остается прежним: `Subster\PhpSdk`.

### Переход с v1 на v2

В v2 конечные значения API гидрируются в backed enum-ы SDK. Например, `$invoice->status` теперь возвращает `Subster\PhpSdk\Enums\InvoiceStatus::Paid`, а не строку `'paid'`. При создании DTO через `::from()` можно передавать как enum case, так и backing value; при прямом вызове constructor передавайте enum case.

Response dates теперь возвращаются как native `DateTimeImmutable`, без runtime-зависимости SDK от Carbon. `SubscriptionPlanChangeData` использует поля `$id`, `$checkout_session`, `$checkout_url`, а discount coupon field называется `$api_identifier`.

## Laravel Boost и AI skills

Пакет поставляется с Laravel Boost skill для AI-ассистентов. Если в вашем Laravel-приложении установлен [Laravel Boost](https://laravel.com/docs/boost), обновите skills после установки SDK:

```bash
php artisan boost:install --skills
```

После этого AI-ассистент сможет использовать контекст Subster PHP SDK при задачах интеграции платежей, checkout, billing portal, подписок, usage-based billing и оплаченных счетов.

## Быстрый старт

Получите API-ключ в Subster и создайте клиент SDK. Ключ передается в API как Bearer token.

```php
use Subster\PhpSdk\SubsterConnector;

$subster = new SubsterConnector('your-api-key');
```

Минимальный сценарий интеграции обычно состоит из двух шагов: создать клиента Subster и отправить его на hosted checkout для оплаты тарифа. Email клиента можно не передавать, если в вашем приложении его еще нет; Subster запросит email для чека на платежной странице или в billing portal при добавлении карты.

```php
use Subster\PhpSdk\DataObjects\CreateCheckoutSessionData;
use Subster\PhpSdk\DataObjects\CreateCustomerData;

$customer = $subster->customers()->create(
    CreateCustomerData::from([
        'email' => 'customer@example.ru',
        'name' => 'Иван Петров',
    ])
);

$session = $subster->checkoutSessions()->create(
    CreateCheckoutSessionData::from([
        'customer' => $customer->id,
        'items' => [
            [
                'plan' => 'your-plan-id',
            ],
        ],
        'success_url' => 'https://example.ru/billing/success',
        'cancel_url' => 'https://example.ru/billing/cancel',
    ])
);

if ($session->checkout_url !== null) {
    // Redirect the customer to $session->checkout_url.
}
```

## Основные сценарии

### Клиенты

Создавайте и обновляйте клиентов аккаунта перед оформлением платежей.

```php
use Subster\PhpSdk\DataObjects\CreateCustomerData;
use Subster\PhpSdk\DataObjects\UpdateCustomerData;

$customer = $subster->customers()->create(
    CreateCustomerData::from([
        'email' => 'customer@example.ru',
        'name' => 'Иван Петров',
    ])
);

$customerWithoutEmail = $subster->customers()->create(
    CreateCustomerData::from([
        'name' => 'Клиент без email',
    ])
);

$updatedCustomer = $subster->customers()->update(
    UpdateCustomerData::from([
        'id' => $customer->id,
        'name' => 'Иван Сергеевич Петров',
    ])
);
```

Если email передан как `null` или не указан, SDK не отправит поле `email` в запросе создания клиента. В обновлении клиента `email: null` также означает “не менять email”.

### Checkout-сессии

Checkout-сессия возвращает URL платежной страницы Subster. В `items` сейчас передается тариф `plan`; для разовых оплат и usage-based тарифов можно указать `quantity`.

```php
use Subster\PhpSdk\DataObjects\CreateCheckoutSessionData;
use Subster\PhpSdk\DataObjects\CreateCheckoutSessionItemData;

$session = $subster->checkoutSessions()->create(
    CreateCheckoutSessionData::from([
        'customer' => 'customer-id',
        'items' => [
            CreateCheckoutSessionItemData::from([
                'plan' => 'your-one-time-plan-id',
                'quantity' => 5,
            ]),
        ],
        'success_url' => 'https://example.ru/billing/success',
        'cancel_url' => 'https://example.ru/billing/cancel',
    ])
);
```

Raw arrays также поддерживаются:

```php
'items' => [
    [
        'plan' => 'your-one-time-plan-id',
        'quantity' => 5,
    ],
],
```

Если на checkout нужно сразу применить промокод, передайте `promotion_code`:

```php
$session = $subster->checkoutSessions()->create(
    CreateCheckoutSessionData::from([
        'customer' => 'customer-id',
        'items' => [
            [
                'plan' => 'your-plan-id',
            ],
        ],
        'promotion_code' => 'SUMMER25',
        'success_url' => 'https://example.ru/billing/success',
    ])
);
```

### Подтверждение цены разовой покупки

Сначала обновите Subster. Старый сервер может проигнорировать ожидаемую сумму. Для оплаты через hosted checkout, включая переход на форму после попытки списания с карты, настройте [CloudPayments Check](https://developers.cloudpayments.ru/#check) на терминале. Направляйте подписанные POST-запросы в формате `application/x-www-form-urlencoded` на `/api/callbacks/cloudpayments/check` сервера Subster. Проверьте подтверждение и отказ на тестовом терминале до включения функции у клиентов SDK. Без Check платёж может пройти у провайдера, а Subster не сможет автоматически подтвердить его по этой сессии.

Запрашивайте расчёт для существующего клиента и одного разового тарифа при каждом изменении количества или кода. Запрос не создаёт счёт и не резервирует скидку.

```php
use Subster\PhpSdk\DataObjects\PreviewCheckoutSessionData;

$pricing = $subster->checkoutSessions()->preview(new PreviewCheckoutSessionData(
    customer: $customerId,
    items: [['plan' => $planId, 'quantity' => 100]],
    promotion_code: 'SAVE10',
));
```

Покажите покупателю `subtotal_amount_minor`, `discount_amount_minor` и `total_amount_minor`. Все три поля и `items[0]->unit_amount_minor` содержат целое число копеек для RUB. Валюта доступна через `$pricing->currency->value`. Без кода `promotion_code` равен `null`. Для действующего кода доступны `id`, `code` и `expires_at` (`DateTimeImmutable` в UTC или `null`). Скидка учитывает минимальный платёж 1 ₽.

После явного подтверждения используйте сохранённый на сервере расчёт и уникальный ключ операции. Пара `expected_amount_minor` и `expected_currency` обязательна для проверки цены. Поле `expected_subtotal_amount_minor` дополнительно фиксирует сумму до скидки.

```php
use Subster\PhpSdk\DataObjects\CreateCheckoutSessionData;
use Subster\PhpSdk\Enums\PaymentStrategy;

$item = $pricing->items[0];
$session = $subster->checkoutSessions()->create(new CreateCheckoutSessionData(
    customer: $pricing->customer,
    items: [['plan' => $item->plan, 'quantity' => $item->quantity]],
    success_url: 'https://example.ru/billing/success',
    promotion_code: $pricing->promotion_code?->code,
    payment_strategy: PaymentStrategy::DefaultThenCheckout,
    idempotency_key: $orderId,
    expected_amount_minor: $pricing->total_amount_minor,
    expected_currency: $pricing->currency,
    expected_subtotal_amount_minor: $pricing->subtotal_amount_minor,
));
```

Для перехода к форме без попытки списания с карты используйте `PaymentStrategy::HostedCheckout`. В обоих случаях проверка выполняется до списания. На странице оплаты подтверждённую скидку изменить нельзя. Сверяйте `$session->pricing` и результат `checkoutSessions()->get($session->id)->pricing` с сохранённым расчётом. Для оплаченной разовой покупки тот же расчёт доступен в `data.pricing` события `checkout.session.completed`. Для старых сессий свойство `pricing` равно `null`.

Ошибки HTTP остаются исключениями Saloon. В обработчике `catch (\Saloon\Exceptions\Request\RequestException $e)` вызовите `$error = \Subster\PhpSdk\DataObjects\CheckoutErrorData::fromException($e)`. Поле `code` содержит `CheckoutErrorCode` или `null` для неизвестного ответа. Доступны также `raw_code`, `status` и `message`.

- При `price_changed` (409) покажите `$error->current_pricing` и заново запросите подтверждение с новым ключом операции.
- При отклонении кода (422) используйте `current_pricing` для показа полной цены. Не списывайте её автоматически. Для `promotion_code_minimum_amount` доступен `minimum_amount_minor`. При `customer_not_found` сначала создайте или найдите клиента в нужном аккаунте.
- После таймаута (`FatalRequestException`), ошибки 5xx или неизвестного ответа сохраняйте код. Повторяйте создание с теми же параметрами и ключом. Изменение параметров уже созданной сессии даст `idempotency_conflict`.

Статус checkout-сессии можно получить по ее ID:

```php
$status = $subster->checkoutSessions()->get('checkout-session-id');
```

Неоплаченную checkout-сессию без обрабатываемой транзакции можно безопасно отменить. Повторный запрос для уже отменённой или истёкшей сессии возвращает то же terminal-состояние:

```php
$status = $subster->checkoutSessions()->cancel('checkout-session-id');
```

Для оплаченной, завершённой или обрабатываемой сессии Subster вернёт конфликт API, а SDK выбросит `RequestException`. Перед созданием замещающей оплаты дождитесь подтверждённого статуса `Canceled` или `Expired`.

Чтобы сначала попытаться списать оплату с основной карты, а при отказе продолжить через тот же hosted checkout, передайте стратегию и устойчивый ключ операции:

```php
use Subster\PhpSdk\Enums\CheckoutPaymentAttemptState;
use Subster\PhpSdk\Enums\CheckoutPaymentState;
use Subster\PhpSdk\Enums\PaymentStrategy;

$session = $subster->checkoutSessions()->create(
    CreateCheckoutSessionData::from([
        'customer' => 'customer-id',
        'items' => [['plan' => 'your-one-time-plan-id', 'quantity' => 5]],
        'success_url' => 'https://example.ru/billing/success',
        'cancel_url' => 'https://example.ru/billing/cancel',
        'payment_strategy' => PaymentStrategy::DefaultThenCheckout,
        'idempotency_key' => 'top-up:customer-id:operation-id',
    ])
);

if ($session->payment_state === CheckoutPaymentState::Paid) {
    // Оплата и применение операции завершены синхронно.
} elseif ($session->payment_attempt_state === CheckoutPaymentAttemptState::NotAttempted && $session->checkout_url !== null) {
    // Пригодной основной карты нет — сразу откройте checkout_url.
} elseif ($session->payment_attempt_state === CheckoutPaymentAttemptState::Failed && $session->checkout_url !== null) {
    // Списание подтверждённо отклонено — предложите тот же checkout_url для другой карты.
} elseif ($session->payment_attempt_state === CheckoutPaymentAttemptState::Processing) {
    // Результат списания уточняется — опрашивайте эту же сессию и не создавайте новую.
}
```

`$session->amount` и `$session->currency` содержат фактическую сумму и валюту созданного invoice. У старого Subster новые поля, включая `$session->payment_attempt_state`, остаются `null`; SDK не угадывает причину по наличию URL.

Для hosted checkout `$session->url` остается совместимым строковым alias URL оплаты. Новый код должен использовать nullable `$session->checkout_url`: при синхронной оплате перенаправление не требуется, поэтому `checkout_url` равен `null`, а legacy `url` — пустой строке.

Повторяйте запрос только с тем же idempotency key и теми же параметрами операции.

При опросе checkout-сессии обрабатывайте `Canceled` и `Expired` как terminal-состояния без оплаты. Для обоих состояний Subster возвращает событие `WebhookEndpointEvent::CheckoutSessionClosed` и исходный статус в payload:

```php
use Subster\PhpSdk\Enums\CheckoutSessionStatus;
use Subster\PhpSdk\Enums\WebhookEndpointEvent;

$status = $subster->checkoutSessions()->get('checkout-session-id');

if (in_array($status->status, [CheckoutSessionStatus::Canceled, CheckoutSessionStatus::Expired], true)) {
    assert($status->event === WebhookEndpointEvent::CheckoutSessionClosed);
}
```

### Платный trial

Для подписок можно передать данные trial в `subscription_data`. Допустимые единицы длительности: `hour`, `day`, `week`, `month`, `year`.

```php
use Subster\PhpSdk\DataObjects\CheckoutSessionTrialData;
use Subster\PhpSdk\DataObjects\CheckoutSessionTrialDurationData;
use Subster\PhpSdk\DataObjects\CreateCheckoutSessionData;
use Subster\PhpSdk\DataObjects\CreateCheckoutSessionSubscriptionData;
use Subster\PhpSdk\Enums\CheckoutSessionTrialInterval;

$session = $subster->checkoutSessions()->create(
    CreateCheckoutSessionData::from([
        'customer' => 'customer-id',
        'items' => [
            [
                'plan' => 'your-recurring-plan-id',
            ],
        ],
        'subscription_data' => CreateCheckoutSessionSubscriptionData::from([
            'trial' => CheckoutSessionTrialData::from([
                'amount' => 100,
                'duration' => CheckoutSessionTrialDurationData::from([
                    'unit' => CheckoutSessionTrialInterval::Day,
                    'count' => 14,
                ]),
            ]),
        ]),
        'success_url' => 'https://example.ru/billing/success',
        'cancel_url' => 'https://example.ru/billing/cancel',
    ])
);
```

### Billing portal

Billing portal позволяет клиенту управлять подпиской, способом оплаты и счетами через hosted-страницу Subster.

```php
use Subster\PhpSdk\DataObjects\CreateBillingPortalSessionData;

$portalSession = $subster->billingPortalSessions()->create(
    CreateBillingPortalSessionData::from([
        'customer' => 'customer-id',
        'return_url' => 'https://example.ru/billing',
    ])
);

// Redirect the customer to $portalSession->url.
```

Для восстановления просроченного продления можно открыть сразу добавление новой основной карты. Subster немедленно повторит оплату и вернет пользователя по `return_url`:

```php
use Subster\PhpSdk\Enums\BillingPortalFlow;

$portalSession = $subster->billingPortalSessions()->create(
    CreateBillingPortalSessionData::from([
        'customer' => 'customer-id',
        'return_url' => 'https://example.ru/billing/recovered',
        'flow' => BillingPortalFlow::PaymentRecovery,
    ])
);
```

### Отмена продления подписки

Передайте начало текущего периода из Subster. Обычная отмена отключает автопродление и сохраняет доступ до конца оплаченного периода.

```php
use Subster\PhpSdk\DataObjects\CancelSubscriptionData;

$result = $subster->subscriptions()->cancel('subscription-id', new CancelSubscriptionData(
    period_starts_at: $currentPeriodStartsAt,
));
```

Чтобы вместе с отменой вернуть доступный остаток последнего платежа, укажите ID инвойса, сумму, причину и ключ операции.

```php
$result = $subster->subscriptions()->cancel('subscription-id', new CancelSubscriptionData(
    period_starts_at: $currentPeriodStartsAt,
    invoice: 'invoice-id',
    amount: 500.00,
    reason: 'Customer request',
    idempotency_key: 'cancellation-refund-operation-id',
));
```

При повторе используйте те же параметры и ключ. `$result->refund` содержит `RefundData` с типизированным статусом возврата. `$result->event` и `$result->data` содержат тип события и данные подписки, когда API их возвращает. Ошибки API, включая конфликты `409`, передаются через Saloon `RequestException`.

### Смена тарифа подписки

Перед сменой тарифа вызовите `previewPlanChange`: Subster вернет точную котировку, действующую 15 минут. Покажите сумму пользователю и передайте ID котировки в отдельный подтверждающий `changePlan` с устойчивым ключом идемпотентности.

```php
use Subster\PhpSdk\DataObjects\ChangeSubscriptionPlanData;
use Subster\PhpSdk\DataObjects\PreviewSubscriptionPlanChangeData;
use Subster\PhpSdk\Enums\SubscriptionPlanChangeMode;
use Subster\PhpSdk\Enums\PaymentStrategy;

$quote = $subster->subscriptions()->previewPlanChange(
    'subscription-id',
    PreviewSubscriptionPlanChangeData::from([
        'plan' => 'target-plan-id',
        'payment_strategy' => PaymentStrategy::DefaultThenCheckout,
    ])
);

// Покажите $quote->amount_due, $quote->credit_amount, $quote->currency,
// $quote->target_recurring_amount, $quote->effective_at и $quote->expires_at.

$change = $subster->subscriptions()->changePlan(
    'subscription-id',
    ChangeSubscriptionPlanData::from([
        'plan' => 'target-plan-id',
        'quote' => $quote->id,
        'success_url' => 'https://example.ru/billing/success',
        'cancel_url' => 'https://example.ru/billing/cancel',
        'payment_strategy' => PaymentStrategy::DefaultThenCheckout,
        'idempotency_key' => 'plan-change:subscription-id:operation-id',
    ])
);

if ($change->applied) {
    // Сохраненная карта была успешно списана, тариф уже изменен.
} elseif ($change->mode === SubscriptionPlanChangeMode::Checkout && $change->checkout_url !== null) {
    // Redirect the customer to $change->checkout_url.
}
```

Если подтверждение вернуло `quote_expired` или `quote_stale`, запросите новую котировку, снова покажите ее пользователю и дождитесь нового явного подтверждения. Не повторяйте оплату автоматически. Для безопасного повтора неоднозначного подтверждения используйте тот же ID котировки, те же поля и тот же `idempotency_key`.

По умолчанию Subster делает перерасчет при немедленном upgrade и учитывает неиспользованное время текущего периода. Для тарифов-пакетов, где клиент должен оплатить полную стоимость нового тарифа, передайте `SubscriptionPlanChangeProrationBehavior::None`.

```php
use Subster\PhpSdk\Enums\SubscriptionPlanChangeProrationBehavior;

$quote = $subster->subscriptions()->previewPlanChange(
    'subscription-id',
    PreviewSubscriptionPlanChangeData::from([
        'plan' => 'larger-package-plan-id',
        'proration_behavior' => SubscriptionPlanChangeProrationBehavior::None,
    ])
);
```

### Usage-based подписки

Для usage-based подписок сначала передайте стартовое `quantity` при создании checkout-сессии. Для последующих периодов фиксируйте текущее значение использования через `recordUsage`. `quantity` — это абсолютный snapshot использования, а не дельта.

```php
use Subster\PhpSdk\DataObjects\CreateCheckoutSessionData;
use Subster\PhpSdk\DataObjects\RecordSubscriptionUsageEventData;

$session = $subster->checkoutSessions()->create(
    CreateCheckoutSessionData::from([
        'customer' => 'customer-id',
        'items' => [
            [
                'plan' => 'your-usage-based-plan-id',
                'quantity' => 20,
            ],
        ],
        'success_url' => 'https://example.ru/billing/success',
        'cancel_url' => 'https://example.ru/billing/cancel',
    ])
);

$event = $subster->subscriptions()->recordUsage(
    'subscription-id',
    RecordSubscriptionUsageEventData::from([
        'quantity' => 35,
        'occurred_at' => now(),
        'idempotency_key' => 'tenant-users-2026-01-16',
        'metadata' => ['source' => 'tenant-admin'],
    ])
);
```

### Оплаченные счета

Получайте оплаченные счета с фильтрами по клиенту, подписке и дате оплаты. Ответ включает данные клиента, подписки и позиции счета.

```php
use Subster\PhpSdk\DataObjects\ListInvoicesData;
use Subster\PhpSdk\Enums\InvoiceStatus;

$invoices = $subster->invoices()->all(ListInvoicesData::from([
    'customer' => 'customer-id',
    'paid_at_gte' => '2026-01-01',
    'paid_at_lte' => '2026-01-31',
    'limit' => 10,
]));

foreach ($invoices->data as $invoice) {
    // $invoice->customer, $invoice->subscription, and $invoice->items are included.
    // $invoice->subtotal_amount, $invoice->discount_amount, and $invoice->discount show applied discounts.

    if ($invoice->status === InvoiceStatus::Paid) {
        // Sync paid invoice state.
    }
}
```

`paid_at_gte`, `paid_at_lte` и `occurred_at` принимают `DateTimeInterface` или строку. Date-only строки вроде `2026-01-31` остаются строками, поэтому подходят для календарных фильтров.

Если `$invoices->has_more` равен `true`, запросите следующую страницу с ID последнего счета:

```php
$nextPage = $subster->invoices()->all(ListInvoicesData::from([
    'starting_after' => $invoices->data->items[array_key_last($invoices->data->items)]->id,
]));
```

Поля `$invoice->subtotal_amount`, `$invoice->discount_amount` и `$invoice->discount` показывают примененную скидку. Если скидки нет, `$invoice->discount_amount` равен `0.0`, а `$invoice->discount` равен `null`.

```php
if ($invoice->discount) {
    echo $invoice->discount->promotion_code->code;
    echo $invoice->discount->coupon->name;
    echo $invoice->discount->coupon->api_identifier;
}
```

Позиции счета содержат nullable поле `$item->pricing_model`. Для usage-based счетов metadata может включать детали backend meter и snapshot использования, по которому был сформирован счет.

### Возвраты

Полный или частичный возврат создаётся для оплаченного счета. Один ключ идемпотентности всегда должен описывать одну и ту же операцию; SDK передаёт его только в заголовке `Idempotency-Key`.

```php
use Subster\PhpSdk\DataObjects\CreateInvoiceRefundData;
use Subster\PhpSdk\Enums\RefundStatus;

$refund = $subster->invoices()->refund(
    'invoice-id',
    new CreateInvoiceRefundData(
        amount: 500.00,
        reason: 'Возврат по обращению клиента',
        idempotencyKey: 'refund:local-operation-id',
    ),
);

if ($refund->status === RefundStatus::Pending) {
    // Результат платёжного провайдера пока неизвестен: повторяйте тот же запрос с тем же ключом.
}
```

Чтобы вернуть весь доступный остаток, не передавайте `amount`. Ответы `200`, `201` и `202` гидрируются в `RefundData`; ошибки API (`409`, `422` и другие) выбрасывают Saloon `RequestException`.

Ответ списка счетов может не содержать агрегаты возвратов. В этом случае SDK безопасно гидрирует `$invoice->refund_status`, `$invoice->refundable_amount` и `$invoice->refunds` как `null`, а `$invoice->has_pending_refund` и `$invoice->refunded_amount` — как `false` и `0.0` соответственно.

## Ошибки и полный API-контракт

SDK использует Saloon и выбрасывает исключения для неуспешных HTTP-ответов. Для обработки ошибок ориентируйтесь на статус API-ответа и тело ошибки Subster.

Полный список endpoint-ов, обязательные поля, форматы дат, варианты валидационных ошибок и webhook-сценарии смотрите в [официальной API-документации](https://subster.ru/docs/api#/).

## Тесты

```bash
composer test
```

## Changelog

Список изменений находится в [CHANGELOG](CHANGELOG.md).

## License

The MIT License (MIT). See [License File](LICENSE.md) for more information.
