<?php

declare(strict_types=1);

namespace FluxSE\SyliusStripePlugin\Stripe\SecretKey;

use FluxSE\SyliusStripePlugin\Form\Type\StripeGatewayConfigurationType;
use Psr\Log\LoggerInterface;
use Stripe\ApiRequestor;
use Stripe\Exception\AuthenticationException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\PermissionException;
use Stripe\HttpClient\ClientInterface;
use Stripe\StripeClient;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Verifies a Restricted API Key (rk_…) against the Sylius Stripe App manifest by
 * running harmless calls that never create or change anything:
 *  - a "required" probe answered with HTTP 403 means a permission is missing,
 *  - an "extra" probe that succeeds means the key grants more than the app does,
 *    which usually indicates a manually created key with broader rights.
 *
 * A probe is declared as `permission name => {path: string, params?: array, method?: "get"|"post"}`:
 *  - "get" (default) reads, e.g. `{path: "/v1/invoices", params: {limit: 1}}`; it proves read access only,
 *  - "post" proves write access without writing: it sends a body missing a required parameter.
 *    Stripe checks the permissions first (403) and only then rejects the parameters (400), so a 400
 *    means the permission is granted. Only use an endpoint where such a body is rejected: an empty
 *    POST on e.g. /v1/customers would create a customer.
 *
 * The probes use their own HTTP client (short timeouts). stripe-php only has a process-wide HTTP client,
 * so it is set for the duration of the probes and the previous one is always restored afterwards.
 *
 * @phpstan-type Probe array{path: string, params?: array<string, mixed>, method?: 'get'|'post'}
 */
final readonly class RestrictedKeyPermissionChecker implements RestrictedKeyPermissionCheckerInterface
{
    private const CACHE_KEY_PREFIX = 'flux_se_sylius_stripe.rak_check.';

    /**
     * The permissions of an existing Restricted API Key can be edited in the Stripe Dashboard:
     * once the merchant fixes them (same key, same cache entry), saving must work again soon.
     */
    private const MISSING_PERMISSIONS_RESULT_TTL = 300;

    /**
     * Remembering that Stripe is unreachable avoids waiting for the timeout again on
     * every re-render of the admin form (validator + template), while still retrying soon.
     */
    private const UNVERIFIED_RESULT_TTL = 60;

    /**
     * @param array<string, Probe> $requiredPermissionProbes
     * @param array<string, Probe> $extraPermissionProbes
     */
    public function __construct(
        private ClientInterface $httpClient,
        private CacheInterface $cache,
        private LoggerInterface $logger,
        private array $requiredPermissionProbes,
        private array $extraPermissionProbes,
        private int $cacheTtl = 86400,
    ) {
    }

    public function check(?string $secretKey): ?RestrictedKeyCheckResult
    {
        if (null === $secretKey) {
            return null;
        }

        if (1 !== preg_match(StripeGatewayConfigurationType::SECRET_KEY_PATTERN, $secretKey)) {
            return null;
        }

        // The key itself never ends up in the cache, only its hash. A plain array is cached
        // (not the result object) so that a change of the class cannot break unserialization.
        $cacheKey = self::CACHE_KEY_PREFIX . hash('sha256', $secretKey);

        /** @var array{status: string, missing: list<string>, extra: list<string>} $cached */
        $cached = $this->cache->get($cacheKey, function (ItemInterface $item) use ($secretKey): array {
            $result = $this->probe($secretKey);
            $item->expiresAfter($this->ttlFor($result));

            $this->log($secretKey, $result);

            return [
                'status' => $result->status,
                'missing' => $result->missingPermissions,
                'extra' => $result->extraPermissions,
            ];
        });

        return new RestrictedKeyCheckResult($cached['status'], $cached['missing'], $cached['extra']);
    }

    private function probe(string $secretKey): RestrictedKeyCheckResult
    {
        $previousHttpClient = ApiRequestor::httpClient();
        ApiRequestor::setHttpClient($this->httpClient);

        try {
            return $this->runProbes(new StripeClient(['api_key' => $secretKey]));
        } finally {
            ApiRequestor::setHttpClient($previousHttpClient);
        }
    }

    private function runProbes(StripeClient $client): RestrictedKeyCheckResult
    {
        $missingPermissions = [];
        foreach ($this->requiredPermissionProbes as $permission => $probe) {
            try {
                $this->call($client, $probe);
            } catch (AuthenticationException) {
                return RestrictedKeyCheckResult::invalid();
            } catch (PermissionException) {
                $missingPermissions[] = $permission;
            } catch (\Throwable $exception) {
                // Only the exception class and message: the full exception carries the key
                // in its stack trace arguments, which error trackers may record.
                $this->logger->warning('Unable to verify the Stripe Restricted API Key permissions.', [
                    'permission' => $permission,
                    'exception_class' => $exception::class,
                    'exception_message' => $exception->getMessage(),
                ]);

                if ([] !== $missingPermissions) {
                    // A permission already proven missing still makes the key unusable.
                    return new RestrictedKeyCheckResult(RestrictedKeyCheckResult::STATUS_VERIFIED, $missingPermissions);
                }

                return RestrictedKeyCheckResult::unverified();
            }
        }

        $extraPermissions = [];
        foreach ($this->extraPermissionProbes as $permission => $probe) {
            try {
                $this->call($client, $probe);
                $extraPermissions[] = $permission;
            } catch (PermissionException) {
                // Expected: the key does not grant this permission.
            } catch (\Throwable) {
                // Nothing proves the key grants this permission, and Stripe is
                // probably unreachable: do not wait for the remaining probes.
                break;
            }
        }

        return new RestrictedKeyCheckResult(
            RestrictedKeyCheckResult::STATUS_VERIFIED,
            $missingPermissions,
            $extraPermissions,
        );
    }

    private function ttlFor(RestrictedKeyCheckResult $result): int
    {
        if ($result->isUnverified()) {
            return min($this->cacheTtl, self::UNVERIFIED_RESULT_TTL);
        }

        // An invalid (revoked, expired) key stays invalid: it is cached like a passing result.
        if ([] !== $result->missingPermissions) {
            return min($this->cacheTtl, self::MISSING_PERMISSIONS_RESULT_TTL);
        }

        return $this->cacheTtl;
    }

    /**
     * @param Probe $probe
     */
    private function call(StripeClient $client, array $probe): void
    {
        $method = $probe['method'] ?? 'get';

        try {
            $client->request($method, $probe['path'], $probe['params'] ?? [], []);
        } catch (InvalidRequestException $exception) {
            // A write probe is rejected on purpose for its incomplete body: the permission check passed.
            if ('post' === $method && 400 === $exception->getHttpStatus()) {
                return;
            }

            throw $exception;
        }
    }

    private function log(string $secretKey, RestrictedKeyCheckResult $result): void
    {
        if (!$result->isBlocking() && [] === $result->extraPermissions) {
            return;
        }

        $message = $result->isInvalid()
            ? 'Stripe rejected the Restricted API Key: it is invalid, expired or revoked.'
            : 'The Stripe Restricted API Key does not match the Sylius Stripe App permissions.';

        // Never log the key: its mode prefix is enough to follow up.
        $this->logger->warning($message, [
            'key_mode' => str_starts_with($secretKey, 'rk_live_') ? 'live' : 'test',
            'status' => $result->status,
            'missing_permissions' => $result->missingPermissions,
            'extra_permissions' => $result->extraPermissions,
        ]);
    }
}
