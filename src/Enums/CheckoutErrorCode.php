<?php

declare(strict_types=1);

namespace Subster\PhpSdk\Enums;

enum CheckoutErrorCode: string
{
    case PromotionCodeNotFound = 'promotion_code_not_found';
    case PromotionCodeExpired = 'promotion_code_expired';
    case PromotionCodeInactive = 'promotion_code_inactive';
    case PromotionCodeNotStarted = 'promotion_code_not_started';
    case PromotionCodeNotApplicable = 'promotion_code_not_applicable';
    case PromotionCodeMinimumAmount = 'promotion_code_minimum_amount';
    case PromotionCodeLimitReached = 'promotion_code_limit_reached';
    case PromotionCodeNoDiscount = 'promotion_code_no_discount';
    case CustomerNotFound = 'customer_not_found';
    case PlanNotFound = 'plan_not_found';
    case UnsupportedPlanType = 'unsupported_plan_type';
    case AmountNotPayable = 'amount_not_payable';
    case IdempotencyConflict = 'idempotency_conflict';
    case PriceChanged = 'price_changed';
    case ServiceUnavailable = 'service_unavailable';
    case ValidationFailed = 'validation_failed';
}
