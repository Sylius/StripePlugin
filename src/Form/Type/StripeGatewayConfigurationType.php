<?php

declare(strict_types=1);

namespace FluxSE\SyliusStripePlugin\Form\Type;

use FluxSE\SyliusStripePlugin\Validator\Constraints\RestrictedApiKeyPermissions;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\UX\LiveComponent\Form\Type\LiveCollectionType;

final class StripeGatewayConfigurationType extends AbstractType
{
    public const SECRET_KEY_PATTERN = '/^rk_(test|live)_/';

    public const PUBLISHABLE_KEY_PATTERN = '/^pk_(test|live)_/';

    private const VALIDATION_GROUPS = [
        'sylius',
        'stripe_checkout',
        'stripe_web_elements',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('publishable_key', TextType::class, [
                'label' => 'flux_se_sylius_stripe_plugin.form.gateway_configuration.stripe.publishable_key',
                'attr' => [
                    'placeholder' => 'pk_',
                ],
                'constraints' => [
                    new NotBlank(
                        message: 'flux_se_sylius_stripe_plugin.stripe.publishable_key.not_blank',
                        groups: [
                            'sylius',
                            'stripe_checkout',
                            'stripe_web_elements',
                        ],
                    ),
                    new Regex(
                        pattern: self::PUBLISHABLE_KEY_PATTERN,
                        message: 'flux_se_sylius_stripe_plugin.stripe.publishable_key.invalid_format',
                        groups: [
                            'sylius',
                            'stripe_checkout',
                            'stripe_web_elements',
                        ],
                    ),
                ],
            ])
            ->add('secret_key', TextType::class, [
                'label' => 'flux_se_sylius_stripe_plugin.form.gateway_configuration.stripe.secret_key',
                'attr' => [
                    'placeholder' => 'rk_',
                ],
                'constraints' => [
                    // Not wrapped in Sequentially: a Composite constraint is validated once per matching
                    // group and the gateway config is validated with several of them, which would duplicate
                    // every error and every Stripe call. A malformed key is never sent to Stripe anyway:
                    // the permission checker ignores values not matching SECRET_KEY_PATTERN.
                    new NotBlank(
                        message: 'flux_se_sylius_stripe_plugin.stripe.secret_key.not_blank',
                        groups: self::VALIDATION_GROUPS,
                    ),
                    new Regex(
                        pattern: self::SECRET_KEY_PATTERN,
                        message: 'flux_se_sylius_stripe_plugin.stripe.secret_key.invalid_format',
                        groups: self::VALIDATION_GROUPS,
                    ),
                    new RestrictedApiKeyPermissions(groups: self::VALIDATION_GROUPS),
                ],
            ])
            ->add('use_authorize', CheckboxType::class, [
                'required' => false,
                'label' => 'flux_se_sylius_stripe_plugin.form.gateway_configuration.stripe.use_authorize',
            ])
            ->add('enable_express_checkout', CheckboxType::class, [
                'required' => false,
                'label' => 'flux_se_sylius_stripe_plugin.form.gateway_configuration.stripe.enable_express_checkout',
            ])
            ->add('webhook_secret_keys', LiveCollectionType::class, [
                'label' => 'flux_se_sylius_stripe_plugin.form.gateway_configuration.stripe.webhook_secret_keys',
                'allow_add' => true,
                'allow_delete' => true,
                'delete_empty' => true,
                'button_delete_options' => [
                    'label' => 'sylius.ui.delete',
                    'translation_domain' => 'messages',
                ],
                'button_add_options' => [
                    'label' => 'sylius.ui.add',
                ],
                'error_bubbling' => false,
                'constraints' => [
                    new NotBlank(
                        message: 'flux_se_sylius_stripe_plugin.stripe.webhook_secret_keys.not_blank',
                        groups: [
                            'sylius',
                            'stripe_checkout',
                            'stripe_web_elements',
                        ],
                    ),
                ],
                'entry_options' => [
                    'label' => false,
                    'translation_domain' => false,
                    'attr' => [
                        'placeholder' => 'whsec_',
                    ],
                ],
            ])
            ->add('stripe_appearance', StripeAppearanceType::class, [
                'label' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('constraints', [
            new Callback(
                callback: [self::class, 'validateKeysMode'],
                groups: self::VALIDATION_GROUPS,
            ),
        ]);
    }

    /**
     * The publishable key and the Restricted API Key must both come from the
     * same Stripe mode: each mode of the Sylius Stripe App has its own pair.
     */
    public static function validateKeysMode(mixed $config, ExecutionContextInterface $context): void
    {
        if (!is_array($config)) {
            return;
        }

        $publishableKey = $config['publishable_key'] ?? null;
        $secretKey = $config['secret_key'] ?? null;
        if (!is_string($publishableKey) || !is_string($secretKey)) {
            return;
        }

        if (
            1 !== preg_match(self::PUBLISHABLE_KEY_PATTERN, $publishableKey, $publishableKeyMatches) ||
            1 !== preg_match(self::SECRET_KEY_PATTERN, $secretKey, $secretKeyMatches)
        ) {
            // Format errors are already reported on each field.
            return;
        }

        if ($publishableKeyMatches[1] === $secretKeyMatches[1]) {
            return;
        }

        $context->buildViolation('flux_se_sylius_stripe_plugin.stripe.secret_key.mode_mismatch')
            ->atPath('[secret_key]')
            ->addViolation();
    }
}
