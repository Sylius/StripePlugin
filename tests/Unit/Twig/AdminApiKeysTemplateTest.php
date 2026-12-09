<?php

declare(strict_types=1);

namespace Tests\FluxSE\SyliusStripePlugin\Unit\Twig;

use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyCheckResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Renders the admin API keys template with stubbed Sylius/Symfony helpers, to check
 * which permission-check alert a given checker result produces.
 */
final class AdminApiKeysTemplateTest extends TestCase
{
    /**
     * @return iterable<string, array{RestrictedKeyCheckResult, string, string, string}>
     */
    public static function provideResults(): iterable
    {
        yield 'invalid' => [RestrictedKeyCheckResult::invalid(), 'invalid', 'alert-danger', 'secret_key_invalid'];
        yield 'missing permissions' => [new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED, ['invoice_read']), 'missing-permissions', 'alert-danger', 'secret_key_missing_permissions'];
        yield 'unverified' => [RestrictedKeyCheckResult::unverified(), 'unverified', 'alert-warning', 'secret_key_unverified'];
        yield 'extra permissions' => [new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED, [], ['balance_read']), 'extra-permissions', 'alert-warning', 'secret_key_extra_permissions_warning'];
    }

    #[DataProvider('provideResults')]
    public function testItShowsTheAlertMatchingTheCheckResult(RestrictedKeyCheckResult $result, string $expectedType, string $expectedClass, string $expectedMessage): void
    {
        $html = $this->render($result);

        self::assertSame(1, substr_count($html, 'secret-key-permission-check'));
        self::assertStringContainsString('data-test-secret-key-permission-check="' . $expectedType . '"', $html);
        self::assertStringContainsString($expectedClass, $html);
        self::assertStringContainsString('stripe.info.' . $expectedMessage, $html);
    }

    public function testItShowsNoAlertForAKeyMatchingTheApp(): void
    {
        $html = $this->render(new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED));

        self::assertStringNotContainsString('secret-key-permission-check', $html);
    }

    public function testItShowsNoAlertWhenTheFieldAlreadyHasErrors(): void
    {
        $html = $this->render(RestrictedKeyCheckResult::invalid(), ['some error']);

        self::assertStringNotContainsString('secret-key-permission-check', $html);
    }

    /**
     * @param list<string> $fieldErrors
     */
    private function render(RestrictedKeyCheckResult $result, array $fieldErrors = []): string
    {
        $twig = new Environment(new FilesystemLoader(\dirname(__DIR__, 3) . '/templates'), ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $id): string => $id));
        $twig->addFunction(new TwigFunction('sylius_stripe_restricted_key_check', static fn (): RestrictedKeyCheckResult => $result));
        $twig->addFunction(new TwigFunction('sylius_stripe_is_legacy_secret_key', static fn (): bool => false));
        $twig->addFunction(new TwigFunction('sylius_test_form_attribute', static fn (): array => []));
        $twig->addFunction(new TwigFunction(
            'sylius_test_html_attribute',
            static fn (string $name, ?string $value = null): string => \sprintf('data-test-%s="%s"', $name, $value ?? ''),
            ['is_safe' => ['html']],
        ));
        $twig->addFunction(new TwigFunction('ux_icon', static fn (): string => '', ['is_safe' => ['html']]));
        foreach (['form_row', 'form_label', 'form_widget', 'form_errors'] as $formFunction) {
            $twig->addFunction(new TwigFunction($formFunction, static fn (): string => ''));
        }

        $field = static fn (string $value, array $errors = []): array => ['vars' => ['value' => $value, 'errors' => $errors]];

        return $twig->render('admin/payment_method/form/api_keys.html.twig', [
            'hookable_metadata' => ['context' => ['form' => ['gatewayConfig' => ['config' => [
                'publishable_key' => $field('pk_test_123'),
                'secret_key' => $field('rk_test_123', $fieldErrors),
            ]]]]],
        ]);
    }
}
