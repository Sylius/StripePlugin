<?php

declare(strict_types=1);

namespace FluxSE\SyliusStripePlugin\Validator\Constraints;

use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyPermissionCheckerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class RestrictedApiKeyPermissionsValidator extends ConstraintValidator
{
    public function __construct(
        private readonly RestrictedKeyPermissionCheckerInterface $restrictedKeyPermissionChecker,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof RestrictedApiKeyPermissions) {
            throw new UnexpectedTypeException($constraint, RestrictedApiKeyPermissions::class);
        }

        if (null === $value || '' === $value) {
            return;
        }

        if (!is_string($value)) {
            throw new UnexpectedTypeException($value, 'string');
        }

        $result = $this->restrictedKeyPermissionChecker->check($value);
        if (null === $result || !$result->isBlocking()) {
            return;
        }

        if ($result->isInvalid()) {
            $this->context->buildViolation($constraint->invalidKeyMessage)->addViolation();

            return;
        }

        $this->context->buildViolation($constraint->missingPermissionsMessage)
            ->setParameter('%permissions%', implode(', ', $result->missingPermissions))
            ->addViolation();
    }
}
