<?php

declare(strict_types=1);

namespace FluxSE\SyliusStripePlugin\Stripe\SecretKey;

/**
 * Outcome of probing a Stripe Restricted API Key against the permissions
 * granted by the Sylius Stripe App manifest.
 */
final readonly class RestrictedKeyCheckResult
{
    public const STATUS_VERIFIED = 'verified';

    /** Stripe rejected the key itself (HTTP 401): revoked, expired or mistyped. */
    public const STATUS_INVALID = 'invalid';

    /** Stripe could not be reached or answered unexpectedly: nothing is known about the key. */
    public const STATUS_UNVERIFIED = 'unverified';

    /**
     * @param list<string> $missingPermissions Required permissions the key does not grant
     * @param list<string> $extraPermissions Permissions outside the app manifest the key does grant
     */
    public function __construct(
        public string $status,
        public array $missingPermissions = [],
        public array $extraPermissions = [],
    ) {
    }

    public static function invalid(): self
    {
        return new self(self::STATUS_INVALID);
    }

    public static function unverified(): self
    {
        return new self(self::STATUS_UNVERIFIED);
    }

    public function isInvalid(): bool
    {
        return self::STATUS_INVALID === $this->status;
    }

    public function isUnverified(): bool
    {
        return self::STATUS_UNVERIFIED === $this->status;
    }

    /** The plugin cannot work with this key: saving it must be refused. */
    public function isBlocking(): bool
    {
        return $this->isInvalid() || [] !== $this->missingPermissions;
    }

    /** The key works, but it is broader than the app grants or could not be checked. */
    public function hasWarnings(): bool
    {
        return $this->isUnverified() || [] !== $this->extraPermissions;
    }
}
