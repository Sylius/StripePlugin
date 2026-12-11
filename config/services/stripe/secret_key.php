<?php

declare(strict_types=1);

use FluxSE\SyliusStripePlugin\Stripe\SecretKey\LegacyKeyDetector;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\LegacyKeyDetectorInterface;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\LegacyStripePaymentMethodsProvider;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\LegacyStripePaymentMethodsProviderInterface;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyPermissionChecker;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyPermissionCheckerInterface;
use Stripe\HttpClient\CurlClient;
use Sylius\Bundle\PaymentBundle\Provider\GatewayFactoryNameProviderInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $container->parameters()
        // Scopes granted by the Sylius Stripe App manifest; Stripe answers HTTP 403 when one is missing.
        // "_write" scopes are probed with an empty POST that Stripe rejects for its missing parameters
        // (HTTP 400, nothing is created): Stripe checks permissions first, so it proves write access.
        // "_read" scopes are probed with a list request (limit=1). See RestrictedKeyPermissionChecker.
        ->set('flux_se.sylius_stripe.secret_key.required_permission_probes', [
            'payment_intent_write' => ['path' => '/v1/payment_intents', 'method' => 'post'],
            'checkout_session_write' => ['path' => '/v1/checkout/sessions', 'method' => 'post'],
            // Not /v1/refunds: Stripe validates its parameters before the permissions, so a
            // read-only key gets a 400 there too. An empty POST /v1/charges is checked first.
            'charge_write' => ['path' => '/v1/charges', 'method' => 'post'],
            'event_read' => ['path' => '/v1/events', 'params' => ['limit' => 1]],
            'invoice_read' => ['path' => '/v1/invoices', 'params' => ['limit' => 1]],
            // Read by expanding Checkout Session and PaymentIntent fields (customer, payment_method,
            // subscription, invoice/subscription discounts).
            'customer_read' => ['path' => '/v1/customers', 'params' => ['limit' => 1]],
            'payment_method_read' => ['path' => '/v1/payment_methods', 'params' => ['limit' => 1]],
            'subscription_read' => ['path' => '/v1/subscriptions', 'params' => ['limit' => 1]],
            'coupon_read' => ['path' => '/v1/coupons', 'params' => ['limit' => 1]],
            // Not probed: setup_intent_read (every key can list SetupIntents, so a probe cannot tell),
            // source_read (legacy API without a list endpoint) and connected_account_read (not used
            // by the plugin, and only granted since app version 1.1.0).
        ])
        // Resources a Sylius Stripe App key cannot read: a key able to read them was most
        // likely created manually with broader rights than the plugin needs. Only add a probe
        // after checking that a real App key gets a 403 on it: App keys can read e.g.
        // customers, products and subscriptions, which would make every merchant see a warning.
        ->set('flux_se.sylius_stripe.secret_key.extra_permission_probes', [
            'balance_read' => ['path' => '/v1/balance'],
        ])
        ->set('flux_se.sylius_stripe.secret_key.permission_check.connect_timeout', 3)
        ->set('flux_se.sylius_stripe.secret_key.permission_check.timeout', 5)
    ;

    $services = $container->services();

    $services->set('flux_se.sylius_stripe.stripe.secret_key.legacy_key_detector', LegacyKeyDetector::class);

    $services->alias(LegacyKeyDetectorInterface::class, 'flux_se.sylius_stripe.stripe.secret_key.legacy_key_detector');

    $services->set('flux_se.sylius_stripe.stripe.secret_key.legacy_stripe_payment_methods', LegacyStripePaymentMethodsProvider::class)
        ->args([
            service('sylius.repository.payment_method'),
            service(GatewayFactoryNameProviderInterface::class),
            service(LegacyKeyDetectorInterface::class),
            param('flux_se.sylius_stripe.factories'),
        ]);

    $services->alias(LegacyStripePaymentMethodsProviderInterface::class, 'flux_se.sylius_stripe.stripe.secret_key.legacy_stripe_payment_methods');

    // The probes run while an admin form is submitted or rendered: they get their own
    // Stripe HTTP client with short timeouts, so an unreachable Stripe cannot hang the admin.
    // The checker sets it only for the duration of the probes and restores the previous one.
    $services->set('flux_se.sylius_stripe.stripe.secret_key.http_client', CurlClient::class)
        ->call('setConnectTimeout', [param('flux_se.sylius_stripe.secret_key.permission_check.connect_timeout')])
        ->call('setTimeout', [param('flux_se.sylius_stripe.secret_key.permission_check.timeout')]);

    $services->set('flux_se.sylius_stripe.stripe.secret_key.restricted_key_permission_checker', RestrictedKeyPermissionChecker::class)
        ->args([
            service('flux_se.sylius_stripe.stripe.secret_key.http_client'),
            service('cache.app'),
            service('logger'),
            param('flux_se.sylius_stripe.secret_key.required_permission_probes'),
            param('flux_se.sylius_stripe.secret_key.extra_permission_probes'),
            param('flux_se.sylius_stripe.secret_key.permission_check.cache_ttl'),
        ]);

    $services->alias(RestrictedKeyPermissionCheckerInterface::class, 'flux_se.sylius_stripe.stripe.secret_key.restricted_key_permission_checker');
};
