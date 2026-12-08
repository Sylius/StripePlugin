<?php

declare(strict_types=1);

use FluxSE\SyliusStripePlugin\ExpressCheckout\ExpressCheckoutAvailabilityCheckerInterface;
use FluxSE\SyliusStripePlugin\Twig\Extension\ExpressCheckoutExtension;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('flux_se.sylius_stripe.twig.extension.express_checkout', ExpressCheckoutExtension::class)
        ->args([
            service(ExpressCheckoutAvailabilityCheckerInterface::class),
        ])
        ->tag('twig.extension');
};
