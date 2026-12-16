<?php

declare(strict_types=1);

namespace FluxSE\SyliusStripePlugin\Validator\Constraints;

use Symfony\Component\Validator\Constraint;

/**
 * Refuses a Restricted API Key that Stripe rejects or that lacks a permission
 * the plugin needs. Extra permissions are only reported as a warning in the admin.
 */
final class RestrictedApiKeyPermissions extends Constraint
{
    public string $invalidKeyMessage = 'flux_se_sylius_stripe_plugin.stripe.secret_key.invalid_key';

    public string $missingPermissionsMessage = 'flux_se_sylius_stripe_plugin.stripe.secret_key.missing_permissions';

    public function validatedBy(): string
    {
        return 'flux_se_sylius_stripe_restricted_api_key_permissions';
    }
}
