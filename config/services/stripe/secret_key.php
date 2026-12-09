<?php

declare(strict_types=1);

use FluxSE\SyliusStripePlugin\Stripe\Configurator\StripeConfigurator;
use FluxSE\SyliusStripePlugin\Stripe\Factory\ClientFactory;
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
    // Stripe client with short timeouts, so an unreachable Stripe cannot hang the admin.
    $services->set('flux_se.sylius_stripe.stripe.secret_key.http_client', CurlClient::class)
        ->call('setConnectTimeout', [param('flux_se.sylius_stripe.secret_key.permission_check.connect_timeout')])
        ->call('setTimeout', [param('flux_se.sylius_stripe.secret_key.permission_check.timeout')]);

    $services->set('flux_se.sylius_stripe.stripe.secret_key.configurator', StripeConfigurator::class)
        ->args([
            service('logger'),
            service('flux_se.sylius_stripe.stripe.secret_key.http_client'),
            service('flux_se.sylius_stripe.stripe.secret_key.http_client'),
        ]);

    $services->set('flux_se.sylius_stripe.stripe.secret_key.client_factory', ClientFactory::class)
        ->args([
            param('flux_se.sylius_stripe.stripe.client'),
            service('flux_se.sylius_stripe.stripe.secret_key.configurator'),
        ]);

    $services->set('flux_se.sylius_stripe.stripe.secret_key.restricted_key_permission_checker', RestrictedKeyPermissionChecker::class)
        ->args([
            service('flux_se.sylius_stripe.stripe.secret_key.client_factory'),
            service('cache.app'),
            service('logger'),
            param('flux_se.sylius_stripe.secret_key.required_permission_probes'),
            param('flux_se.sylius_stripe.secret_key.extra_permission_probes'),
            param('flux_se.sylius_stripe.secret_key.permission_check.enabled'),
            param('flux_se.sylius_stripe.secret_key.permission_check.cache_ttl'),
        ]);

    $services->alias(RestrictedKeyPermissionCheckerInterface::class, 'flux_se.sylius_stripe.stripe.secret_key.restricted_key_permission_checker');
};
