<?php

declare(strict_types=1);

namespace FluxSE\SyliusStripePlugin\Stripe\SecretKey;

interface RestrictedKeyPermissionCheckerInterface
{
    /**
     * Probes the key with harmless read-only Stripe calls. Returns null when
     * the check is disabled or the value is not a Restricted API Key.
     */
    public function check(?string $secretKey): ?RestrictedKeyCheckResult;
}
