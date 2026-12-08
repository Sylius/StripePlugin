<?php

declare(strict_types=1);

namespace Tests\FluxSE\SyliusStripePlugin\Unit\DependencyInjection;

use FluxSE\SyliusStripePlugin\Controller\Shop\ExpressCheckout\ConfigurationAction;
use FluxSE\SyliusStripePlugin\Controller\Shop\ExpressCheckout\ConfirmAction;
use FluxSE\SyliusStripePlugin\Controller\Shop\ExpressCheckout\ShippingRatesAction;
use FluxSE\SyliusStripePlugin\DependencyInjection\FluxSESyliusStripeExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

final class FluxSESyliusStripeExtensionTest extends TestCase
{
    private const SHOP_SERVICES = [
        ConfigurationAction::class,
        ShippingRatesAction::class,
        ConfirmAction::class,
        'flux_se.sylius_stripe.twig.extension.express_checkout',
        'flux_se.sylius_stripe.shop.express_checkout.configuration_provider',
        'flux_se.sylius_stripe.shop.provider.after_url',
    ];

    private const HEADLESS_BUNDLES = [
        'SyliusCoreBundle' => 'Sylius\Bundle\CoreBundle\SyliusCoreBundle',
    ];

    private const SHOP_BUNDLES = self::HEADLESS_BUNDLES + [
        'SyliusShopBundle' => 'Sylius\Bundle\ShopBundle\SyliusShopBundle',
    ];

    public function test_it_does_not_register_shop_services_without_the_sylius_shop_bundle(): void
    {
        $container = $this->loadHeadless();

        foreach (self::SHOP_SERVICES as $serviceId) {
            self::assertFalse(
                $container->hasDefinition($serviceId),
                sprintf('Service "%s" should not be registered without SyliusShopBundle.', $serviceId),
            );
        }
    }

    public function test_it_registers_shop_services_with_the_sylius_shop_bundle(): void
    {
        $container = $this->loadWithShop();

        foreach (self::SHOP_SERVICES as $serviceId) {
            self::assertTrue(
                $container->hasDefinition($serviceId),
                sprintf('Service "%s" should be registered with SyliusShopBundle.', $serviceId),
            );
        }
    }

    public function test_it_does_not_reference_shop_services_without_the_sylius_shop_bundle(): void
    {
        $headless = $this->loadHeadless();
        $withShop = $this->loadWithShop();

        $shopOnlyServiceIds = array_diff($this->serviceIds($withShop), $this->serviceIds($headless));

        self::assertNotEmpty($shopOnlyServiceIds, 'The shop integration is expected to register services of its own.');

        self::assertSame(
            [],
            array_values(array_intersect($this->referencedServiceIds($headless), $shopOnlyServiceIds)),
            'Services registered without SyliusShopBundle must not reference services coming from the shop integration.',
        );
    }

    /**
     * @return list<string>
     */
    private function serviceIds(ContainerBuilder $container): array
    {
        return [
            ...array_keys($container->getDefinitions()),
            ...array_keys($container->getAliases()),
        ];
    }

    /**
     * @return list<string>
     */
    private function referencedServiceIds(ContainerBuilder $container): array
    {
        $references = [];

        foreach ($container->getDefinitions() as $definition) {
            $references = [
                ...$references,
                ...$this->collectReferences($definition->getArguments()),
                ...$this->collectReferences($definition->getProperties()),
                ...$this->collectReferences($definition->getFactory()),
                ...$this->collectReferences($definition->getMethodCalls()),
            ];

            $decoratedService = $definition->getDecoratedService();
            if (null !== $decoratedService && is_string($decoratedService[0])) {
                $references[] = $decoratedService[0];
            }

            if ($definition instanceof ChildDefinition) {
                $references[] = $definition->getParent();
            }
        }

        foreach ($container->getAliases() as $alias) {
            $references[] = (string) $alias;
        }

        return array_values(array_unique($references));
    }

    /**
     * @return list<string>
     */
    private function collectReferences(mixed $value): array
    {
        if ($value instanceof Reference) {
            return [(string) $value];
        }

        if (!is_array($value)) {
            return [];
        }

        $references = [];
        foreach ($value as $item) {
            $references = [...$references, ...$this->collectReferences($item)];
        }

        return $references;
    }

    private function loadHeadless(): ContainerBuilder
    {
        return $this->loadWithBundles(self::HEADLESS_BUNDLES);
    }

    private function loadWithShop(): ContainerBuilder
    {
        return $this->loadWithBundles(self::SHOP_BUNDLES);
    }

    /**
     * @param array<string, string> $bundles
     */
    private function loadWithBundles(array $bundles): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);

        (new FluxSESyliusStripeExtension())->load([], $container);

        return $container;
    }
}
