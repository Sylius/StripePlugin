<p align="center">
    <a href="https://sylius.com" target="_blank">
        <picture>
          <source media="(prefers-color-scheme: dark)" srcset="https://media.sylius.com/sylius-logo-800-dark.png">
          <source media="(prefers-color-scheme: light)" srcset="https://media.sylius.com/sylius-logo-800.png">
          <img alt="Sylius Logo" src="https://media.sylius.com/sylius-logo-800.png">
        </picture>
    </a>
</p>

<h1 align="center">Stripe Plugin</h1>

<p align="center">
    <a href="https://packagist.org/packages/flux-se/sylius-stripe-plugin"><img src="https://img.shields.io/packagist/v/flux-se/sylius-stripe-plugin.svg?style=flat-square" alt="Latest Version on Packagist"></a>
    <a href="https://packagist.org/packages/flux-se/sylius-stripe-plugin"><img src="https://img.shields.io/packagist/dt/flux-se/sylius-stripe-plugin.svg?style=flat-square" alt="Total Downloads"></a>
    <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square" alt="Software License"></a>
    <a href="https://github.com/Sylius/StripePlugin/actions?query=workflow%3A%22Build%22"><img src="https://github.com/Sylius/StripePlugin/workflows/Build/badge.svg" alt="Build Status"></a>
</p>

<p align="center">
    <a href="https://sylius.com/plugins/" target="_blank">
        <img src="https://sylius.com/assets/badge-official-sylius-plugin.png" width="200" alt="Official Sylius Plugin">
    </a>
</p>

<p align="center">
    Official integration of 
    <a href="https://stripe.com/" target="_blank">Stripe</a> 
    with 
    <a href="https://sylius.com" target="_blank">Sylius</a>.
</p>

<p align="center">This plugin enables Stripe Checkout and Stripe Web Elements payment gateways with built-in support for Apple Pay, Google Pay, Link and other Stripe payment methods.</p>

---

## Documentation

📖 Full documentation is available here:
👉 [Stripe Plugin Documentation](https://docs.sylius.com/stripe-plugin)

## Headless installations

Express Checkout is part of the shop integration: its services, its controllers and its Twig
extension are only registered when `SyliusShopBundle` is enabled. An application running without
that bundle gets a fully working container and all the Stripe gateways, but no Express Checkout.

Such an application must **not** import the Express Checkout routing:

```yaml
# config/routes.yaml - only when SyliusShopBundle is enabled
sylius_stripe_express_checkout_shop:
    resource: "@FluxSESyliusStripePlugin/config/routes/shop_express_checkout.yaml"
```

Importing it anyway leaves routes pointing at controllers which are not registered, and a request
to one of them fails with:

> Controller "FluxSE\SyliusStripePlugin\Controller\Shop\ExpressCheckout\ConfigurationAction"
> has required constructor arguments and does not exist in the container.

For the same reason `@FluxSESyliusStripePlugin/shop/express_checkout/_button.html.twig` and the
`sylius_stripe_is_express_checkout_available()` Twig function it uses are unavailable without
`SyliusShopBundle`.

## Security issues

If you think that you have found a security issue, please do not use the issue tracker and do not post it publicly.
Instead, all security issues must be sent to `security@sylius.com`

## Community

For online communication, we invite you to chat with us and other users on [Sylius Slack](https://sylius.com/slack).

## Authors

This plugin was originally created by:

<a href="https://harman.com" target="_blank"><img src="docs/assets/harman-logo.svg" alt="Harman Professional, Inc." height="40"></a>
&nbsp;&nbsp;
<a href="https://flux.audio" target="_blank"><img src="docs/assets/flux-logo.svg" alt="Flux:: Sound and Picture Development" height="40"></a>

Kudos to [Prometee](https://github.com/Prometee) and [all contributors](../../contributors) 🙏

## License

This plugin is released under the [MIT License](LICENSE).

## Telemetry

This plugin enforces telemetry data collection when used with Sylius.
Details are described in [TELEMETRY_POLICY.md](./TELEMETRY_POLICY.md).
