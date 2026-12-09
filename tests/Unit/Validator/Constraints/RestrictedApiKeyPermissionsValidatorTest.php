<?php

declare(strict_types=1);

namespace Tests\FluxSE\SyliusStripePlugin\Unit\Validator\Constraints;

use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyCheckResult;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyPermissionCheckerInterface;
use FluxSE\SyliusStripePlugin\Validator\Constraints\RestrictedApiKeyPermissions;
use FluxSE\SyliusStripePlugin\Validator\Constraints\RestrictedApiKeyPermissionsValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<RestrictedApiKeyPermissionsValidator>
 */
final class RestrictedApiKeyPermissionsValidatorTest extends ConstraintValidatorTestCase
{
    private ?RestrictedKeyCheckResult $result = null;

    protected function createValidator(): RestrictedApiKeyPermissionsValidator
    {
        $checker = new class($this) implements RestrictedKeyPermissionCheckerInterface {
            public function __construct(private readonly RestrictedApiKeyPermissionsValidatorTest $test)
            {
            }

            public function check(?string $secretKey): ?RestrictedKeyCheckResult
            {
                return $this->test->currentResult();
            }
        };

        return new RestrictedApiKeyPermissionsValidator($checker);
    }

    public function currentResult(): ?RestrictedKeyCheckResult
    {
        return $this->result;
    }

    #[DataProvider('nonBlockingResultProvider')]
    public function test_it_accepts_keys_that_are_not_blocking(?RestrictedKeyCheckResult $result): void
    {
        $this->result = $result;

        $this->validator->validate('rk_test_abc', new RestrictedApiKeyPermissions());

        $this->assertNoViolation();
    }

    /** @return iterable<string, array{?RestrictedKeyCheckResult}> */
    public static function nonBlockingResultProvider(): iterable
    {
        yield 'check disabled' => [null];
        yield 'verified' => [new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED)];
        yield 'extra permissions only warn' => [new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED, [], ['balance_read'])];
        yield 'Stripe unreachable' => [RestrictedKeyCheckResult::unverified()];
    }

    public function test_it_rejects_a_key_missing_permissions(): void
    {
        $this->result = new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED, ['event_read', 'invoice_read']);
        $constraint = new RestrictedApiKeyPermissions();

        $this->validator->validate('rk_test_abc', $constraint);

        $this->buildViolation($constraint->missingPermissionsMessage)
            ->setParameter('%permissions%', 'event_read, invoice_read')
            ->assertRaised();
    }

    public function test_it_rejects_a_key_refused_by_stripe(): void
    {
        $this->result = RestrictedKeyCheckResult::invalid();
        $constraint = new RestrictedApiKeyPermissions();

        $this->validator->validate('rk_test_abc', $constraint);

        $this->buildViolation($constraint->invalidKeyMessage)->assertRaised();
    }

    public function test_it_ignores_empty_values(): void
    {
        $this->result = RestrictedKeyCheckResult::invalid();

        $this->validator->validate(null, new RestrictedApiKeyPermissions());
        $this->validator->validate('', new RestrictedApiKeyPermissions());

        $this->assertNoViolation();
    }
}
