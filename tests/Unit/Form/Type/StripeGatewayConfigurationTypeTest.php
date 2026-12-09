<?php

declare(strict_types=1);

namespace Tests\FluxSE\SyliusStripePlugin\Unit\Form\Type;

use FluxSE\SyliusStripePlugin\Form\Type\StripeCheckoutGatewayConfigurationType;
use FluxSE\SyliusStripePlugin\Form\Type\StripeGatewayConfigurationType;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyCheckResult;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyPermissionCheckerInterface;
use FluxSE\SyliusStripePlugin\Validator\Constraints\RestrictedApiKeyPermissionsValidator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\ConstraintValidatorFactory;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AllowMockObjectsWithoutExpectations]
final class StripeGatewayConfigurationTypeTest extends TestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        $this->validator = Validation::createValidator();
    }

    public function test_buildForm_registers_enable_express_checkout_field(): void
    {
        $registered = $this->collectRegisteredFields(new StripeGatewayConfigurationType());

        self::assertArrayHasKey('enable_express_checkout', $registered, 'enable_express_checkout field is not registered on the form.');
        self::assertSame(CheckboxType::class, $registered['enable_express_checkout']['type']);
        self::assertFalse($registered['enable_express_checkout']['options']['required']);
        self::assertSame(
            'flux_se_sylius_stripe_plugin.form.gateway_configuration.stripe.enable_express_checkout',
            $registered['enable_express_checkout']['options']['label'],
        );
    }

    public function test_stripe_checkout_form_registers_enable_adaptive_pricing_field(): void
    {
        $registered = $this->collectRegisteredFields(new StripeCheckoutGatewayConfigurationType());

        self::assertArrayHasKey('enable_adaptive_pricing', $registered, 'enable_adaptive_pricing field is not registered for stripe_checkout.');
        self::assertSame(CheckboxType::class, $registered['enable_adaptive_pricing']['type']);
        self::assertFalse($registered['enable_adaptive_pricing']['options']['required']);
        self::assertSame(
            'flux_se_sylius_stripe_plugin.form.gateway_configuration.stripe.enable_adaptive_pricing',
            $registered['enable_adaptive_pricing']['options']['label'],
        );
    }

    public function test_stripe_checkout_form_inherits_base_form_via_get_parent(): void
    {
        self::assertSame(
            StripeGatewayConfigurationType::class,
            (new StripeCheckoutGatewayConfigurationType())->getParent(),
        );
    }

    public function test_base_form_omits_enable_adaptive_pricing_field(): void
    {
        $registered = $this->collectRegisteredFields(new StripeGatewayConfigurationType());

        self::assertArrayNotHasKey('enable_adaptive_pricing', $registered, 'enable_adaptive_pricing field must not be registered on the base form (stripe_web_elements).');
    }

    /**
     * @return array<string, array{type: string, options: array<string, mixed>}>
     */
    private function collectRegisteredFields(\Symfony\Component\Form\FormTypeInterface $type): array
    {
        $registered = [];
        $builder = $this->createMock(FormBuilderInterface::class);
        $builder
            ->method('add')
            ->willReturnCallback(function (string $name, string $type, array $options) use (&$registered, $builder): FormBuilderInterface {
                $registered[$name] = ['type' => $type, 'options' => $options];

                return $builder;
            });

        $type->buildForm($builder, []);

        return $registered;
    }

    #[DataProvider('acceptedSecretKeyProvider')]
    public function test_secret_key_field_accepts_restricted_keys(string $key): void
    {
        $violations = $this->validator->validate($key, $this->secretKeyConstraints());

        self::assertCount(0, $violations, sprintf('Expected "%s" to be accepted.', $key));
    }

    /** @return iterable<string, array{string}> */
    public static function acceptedSecretKeyProvider(): iterable
    {
        yield 'restricted key in test mode' => ['rk_test_abc123'];
        yield 'restricted key in live mode' => ['rk_live_abc123'];
    }

    #[DataProvider('rejectedSecretKeyProvider')]
    public function test_secret_key_field_rejects_invalid_keys(string $key): void
    {
        $violations = $this->validator->validate($key, $this->secretKeyConstraints());

        self::assertGreaterThan(0, $violations->count(), sprintf('Expected "%s" to be rejected.', $key));
    }

    /** @return iterable<string, array{string}> */
    public static function rejectedSecretKeyProvider(): iterable
    {
        yield 'empty string' => [''];
        yield 'standard secret key in test mode' => ['sk_test_abc123'];
        yield 'standard secret key in live mode' => ['sk_live_abc123'];
        yield 'publishable key pasted by mistake' => ['pk_test_abc123'];
        yield 'webhook signing secret pasted by mistake' => ['whsec_abc123'];
        yield 'random text' => ['random'];
        yield 'secret key without environment segment' => ['sk_abc123'];
        yield 'restricted key without environment segment' => ['rk_abc123'];
    }

    #[DataProvider('acceptedPublishableKeyProvider')]
    public function test_publishable_key_field_accepts_publishable_keys(string $key): void
    {
        $violations = $this->validator->validate($key, $this->publishableKeyConstraints());

        self::assertCount(0, $violations, sprintf('Expected "%s" to be accepted.', $key));
    }

    /** @return iterable<string, array{string}> */
    public static function acceptedPublishableKeyProvider(): iterable
    {
        yield 'publishable key in test mode' => ['pk_test_abc123'];
        yield 'publishable key in live mode' => ['pk_live_abc123'];
    }

    #[DataProvider('rejectedPublishableKeyProvider')]
    public function test_publishable_key_field_rejects_invalid_keys(string $key): void
    {
        $violations = $this->validator->validate($key, $this->publishableKeyConstraints());

        self::assertGreaterThan(0, $violations->count(), sprintf('Expected "%s" to be rejected.', $key));
    }

    /** @return iterable<string, array{string}> */
    public static function rejectedPublishableKeyProvider(): iterable
    {
        yield 'empty string' => [''];
        yield 'secret key pasted by mistake' => ['sk_test_abc123'];
        yield 'restricted key pasted by mistake' => ['rk_test_abc123'];
        yield 'webhook signing secret pasted by mistake' => ['whsec_abc123'];
        yield 'random text' => ['random'];
        yield 'publishable key without environment segment' => ['pk_abc123'];
    }

    public function test_malformed_secret_key_only_reports_the_format_error(): void
    {
        $checkedKeys = [];
        $form = $this->createConfigurationForm($checkedKeys, RestrictedKeyCheckResult::invalid());

        $form->submit($this->formData(secretKey: 'sk_live_abc'));

        $errors = $form->get('secret_key')->getErrors();
        self::assertCount(1, $errors);
        self::assertSame('flux_se_sylius_stripe_plugin.stripe.secret_key.invalid_format', $errors[0]->getMessageTemplate());
    }

    /**
     * Sylius validates the gateway config with several groups at once
     * (config/app/sylius_payment.yaml): each error and each Stripe check must happen once.
     *
     * @param list<string> $validationGroups
     */
    #[DataProvider('syliusGatewayValidationGroupsProvider')]
    public function test_secret_key_is_checked_once_with_the_sylius_validation_groups(array $validationGroups): void
    {
        $checkedKeys = [];
        $form = $this->createConfigurationForm(
            $checkedKeys,
            new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED, ['invoice_read']),
            $validationGroups,
        );

        $form->submit($this->formData());

        self::assertSame(['rk_test_abc'], $checkedKeys);
        self::assertCount(1, $form->get('secret_key')->getErrors());
    }

    /** @return iterable<string, array{list<string>}> */
    public static function syliusGatewayValidationGroupsProvider(): iterable
    {
        yield 'stripe_checkout' => [['sylius', 'stripe', 'stripe_checkout']];
        yield 'stripe_web_elements' => [['sylius', 'stripe', 'stripe_web_elements']];
    }

    public function test_secret_key_with_missing_permissions_is_rejected(): void
    {
        $checkedKeys = [];
        $form = $this->createConfigurationForm(
            $checkedKeys,
            new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED, ['invoice_read']),
        );

        $form->submit($this->formData());

        self::assertSame(['rk_test_abc'], $checkedKeys);
        self::assertFalse($form->isValid());
        self::assertSame(
            'flux_se_sylius_stripe_plugin.stripe.secret_key.missing_permissions',
            $form->get('secret_key')->getErrors()[0]->getMessageTemplate(),
        );
    }

    public function test_secret_key_with_extra_permissions_is_accepted(): void
    {
        $checkedKeys = [];
        $form = $this->createConfigurationForm(
            $checkedKeys,
            new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED, [], ['balance_read']),
        );

        $form->submit($this->formData());

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
    }

    #[DataProvider('mismatchingModesProvider')]
    public function test_keys_from_different_stripe_modes_are_rejected(string $publishableKey, string $secretKey): void
    {
        $checkedKeys = [];
        $form = $this->createConfigurationForm($checkedKeys, new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED));

        $form->submit($this->formData(publishableKey: $publishableKey, secretKey: $secretKey));

        self::assertFalse($form->isValid());
        $errors = $form->get('secret_key')->getErrors();
        self::assertCount(1, $errors, 'The mode mismatch must be reported on the secret key field.');
        self::assertSame('flux_se_sylius_stripe_plugin.stripe.secret_key.mode_mismatch', $errors[0]->getMessageTemplate());
    }

    /** @return iterable<string, array{string, string}> */
    public static function mismatchingModesProvider(): iterable
    {
        yield 'test publishable key with live restricted key' => ['pk_test_abc', 'rk_live_abc'];
        yield 'live publishable key with test restricted key' => ['pk_live_abc', 'rk_test_abc'];
    }

    public function test_keys_from_the_same_stripe_mode_are_accepted(): void
    {
        $checkedKeys = [];
        $form = $this->createConfigurationForm($checkedKeys, new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED));

        $form->submit($this->formData(publishableKey: 'pk_live_abc', secretKey: 'rk_live_abc'));

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
    }

    /**
     * @param list<string> $checkedKeys
     * @param list<string> $validationGroups
     *
     * @return FormInterface<mixed>
     */
    private function createConfigurationForm(
        array &$checkedKeys,
        RestrictedKeyCheckResult $result,
        array $validationGroups = ['sylius'],
    ): FormInterface {
        $checker = new class($checkedKeys, $result) implements RestrictedKeyPermissionCheckerInterface {
            /** @param list<string> $checkedKeys */
            public function __construct(private array &$checkedKeys, private readonly RestrictedKeyCheckResult $result)
            {
            }

            public function check(?string $secretKey): ?RestrictedKeyCheckResult
            {
                // Like the real checker: only well-formed Restricted API Keys are sent to Stripe.
                if (null === $secretKey || 1 !== preg_match(StripeGatewayConfigurationType::SECRET_KEY_PATTERN, $secretKey)) {
                    return null;
                }

                $this->checkedKeys[] = $secretKey;

                return $this->result;
            }
        };

        $validator = Validation::createValidatorBuilder()
            ->setConstraintValidatorFactory(new ConstraintValidatorFactory([
                'flux_se_sylius_stripe_restricted_api_key_permissions' => new RestrictedApiKeyPermissionsValidator($checker),
            ]))
            ->getValidator();

        return Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension($validator))
            ->getFormFactory()
            ->create(StripeGatewayConfigurationType::class, null, [
                'validation_groups' => $validationGroups,
            ]);
    }

    /** @return array<string, mixed> */
    private function formData(string $publishableKey = 'pk_test_abc', string $secretKey = 'rk_test_abc'): array
    {
        return [
            'publishable_key' => $publishableKey,
            'secret_key' => $secretKey,
            'webhook_secret_keys' => ['whsec_abc'],
        ];
    }

    /** @return list<NotBlank|Regex> */
    private function secretKeyConstraints(): array
    {
        return [
            new NotBlank(),
            new Regex(pattern: StripeGatewayConfigurationType::SECRET_KEY_PATTERN),
        ];
    }

    /** @return list<NotBlank|Regex> */
    private function publishableKeyConstraints(): array
    {
        return [
            new NotBlank(),
            new Regex(pattern: StripeGatewayConfigurationType::PUBLISHABLE_KEY_PATTERN),
        ];
    }
}
