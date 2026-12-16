<?php

declare(strict_types=1);

namespace Tests\FluxSE\SyliusStripePlugin\Behat\Mocker;

use FluxSE\SyliusStripePlugin\Form\Type\StripeGatewayConfigurationType;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyCheckResult;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyPermissionCheckerInterface;

/**
 * Replaces the real checker in Behat, which would call Stripe: the result is read from the
 * key itself, e.g. "rk_test_MISSING_invoice_read" or "rk_test_EXTRA_balance_read".
 * Any other well-formed key matches the Sylius Stripe App permissions.
 */
final class FakeRestrictedKeyPermissionChecker implements RestrictedKeyPermissionCheckerInterface
{
    public function check(?string $secretKey): ?RestrictedKeyCheckResult
    {
        if (null === $secretKey || 1 !== preg_match(StripeGatewayConfigurationType::SECRET_KEY_PATTERN, $secretKey)) {
            return null;
        }

        if (str_contains($secretKey, '_INVALID')) {
            return RestrictedKeyCheckResult::invalid();
        }

        if (1 === preg_match('/_MISSING_([a-z_]+)$/', $secretKey, $matches)) {
            return new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED, [$matches[1]]);
        }

        if (1 === preg_match('/_EXTRA_([a-z_]+)$/', $secretKey, $matches)) {
            return new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED, [], [$matches[1]]);
        }

        return new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED);
    }
}
