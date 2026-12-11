<?php

declare(strict_types=1);

namespace FluxSE\SyliusStripePlugin\Twig\Extension;

use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyPermissionCheckerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class RestrictedKeyExtension extends AbstractExtension
{
    public function __construct(
        private readonly RestrictedKeyPermissionCheckerInterface $restrictedKeyPermissionChecker,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction(
                'sylius_stripe_restricted_key_check',
                $this->restrictedKeyPermissionChecker->check(...),
            ),
        ];
    }
}
