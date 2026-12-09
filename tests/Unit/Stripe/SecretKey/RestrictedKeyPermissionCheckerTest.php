<?php

declare(strict_types=1);

namespace Tests\FluxSE\SyliusStripePlugin\Unit\Stripe\SecretKey;

use FluxSE\SyliusStripePlugin\Stripe\Factory\ClientFactoryInterface;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyCheckResult;
use FluxSE\SyliusStripePlugin\Stripe\SecretKey\RestrictedKeyPermissionChecker;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;
use Stripe\StripeClient;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[AllowMockObjectsWithoutExpectations]
final class RestrictedKeyPermissionCheckerTest extends TestCase
{
    private const REQUIRED_PROBES = [
        'payment_intent_write' => ['path' => '/v1/payment_intents', 'method' => 'post'],
        'checkout_session_write' => ['path' => '/v1/checkout/sessions', 'method' => 'post'],
        'invoice_read' => ['path' => '/v1/invoices', 'params' => ['limit' => 1]],
    ];

    private const EXTRA_PROBES = [
        'balance_read' => ['path' => '/v1/balance'],
        'customer_read' => ['path' => '/v1/customers', 'params' => ['limit' => 1]],
    ];

    private FakeStripeHttpClient $httpClient;

    protected function setUp(): void
    {
        $this->httpClient = new FakeStripeHttpClient();
        ApiRequestor::setHttpClient($this->httpClient);
    }

    protected function tearDown(): void
    {
        $curlClient = CurlClient::instance();
        \assert($curlClient instanceof ClientInterface);
        ApiRequestor::setHttpClient($curlClient);
    }

    public function test_a_key_matching_the_app_manifest_is_verified_without_warnings(): void
    {
        $this->httpClient->deny('/v1/balance', '/v1/customers');

        $result = $this->createChecker()->check('rk_test_app');

        self::assertNotNull($result);
        self::assertSame(RestrictedKeyCheckResult::STATUS_VERIFIED, $result->status);
        self::assertSame([], $result->missingPermissions);
        self::assertSame([], $result->extraPermissions);
        self::assertFalse($result->isBlocking());
        self::assertFalse($result->hasWarnings());
        self::assertSame(
            ['POST /v1/payment_intents', 'POST /v1/checkout/sessions', 'GET /v1/invoices', 'GET /v1/balance', 'GET /v1/customers'],
            $this->httpClient->requests,
        );
    }

    public function test_a_denied_required_probe_is_reported_as_a_missing_permission(): void
    {
        $this->httpClient->deny('/v1/invoices', '/v1/balance', '/v1/customers');

        $result = $this->createChecker()->check('rk_live_incomplete');

        self::assertNotNull($result);
        self::assertSame(['invoice_read'], $result->missingPermissions);
        self::assertTrue($result->isBlocking());
    }

    public function test_a_successful_extra_probe_is_reported_as_an_extra_permission(): void
    {
        $this->httpClient->deny('/v1/customers');

        $result = $this->createChecker()->check('rk_live_broad');

        self::assertNotNull($result);
        self::assertSame(['balance_read'], $result->extraPermissions);
        self::assertFalse($result->isBlocking());
        self::assertTrue($result->hasWarnings());
    }

    public function test_a_key_rejected_by_stripe_is_invalid(): void
    {
        $this->httpClient->unauthenticated = true;

        $result = $this->createChecker()->check('rk_test_revoked');

        self::assertNotNull($result);
        self::assertTrue($result->isInvalid());
        self::assertTrue($result->isBlocking());
        self::assertSame(['POST /v1/payment_intents'], $this->httpClient->requests, 'Probing must stop at the first 401.');
    }

    public function test_an_unreachable_stripe_leaves_the_key_unverified(): void
    {
        $this->httpClient->failure = new \RuntimeException('Network down');
        $checker = $this->createChecker();

        $result = $checker->check('rk_test_offline');

        self::assertNotNull($result);
        self::assertTrue($result->isUnverified());
        self::assertFalse($result->isBlocking());
        self::assertTrue($result->hasWarnings());
        self::assertSame(['POST /v1/payment_intents'], $this->httpClient->requests, 'Probing must stop at the first transport error.');

        // Remembered briefly: re-rendering the admin form must not wait for the timeout again.
        $checker->check('rk_test_offline');
        self::assertSame(1, $this->httpClient->requestCount());
    }

    public function test_a_denied_write_probe_is_reported_as_a_missing_permission(): void
    {
        $this->httpClient->deny('/v1/checkout/sessions', '/v1/balance', '/v1/customers');

        $result = $this->createChecker()->check('rk_test_read_only_sessions');

        self::assertNotNull($result);
        self::assertSame(['checkout_session_write'], $result->missingPermissions);
        self::assertTrue($result->isBlocking());
    }

    public function test_a_write_probe_not_rejected_for_its_parameters_leaves_the_key_unverified(): void
    {
        $this->httpClient->notFound('/v1/payment_intents');

        $result = $this->createChecker()->check('rk_test_app');

        self::assertNotNull($result);
        self::assertTrue($result->isUnverified(), 'Only a 400 proves the write permission: a 404 proves nothing.');
    }

    public function test_a_missing_permission_still_blocks_when_a_later_probe_fails(): void
    {
        $this->httpClient->deny('/v1/payment_intents');
        $this->httpClient->failOn('/v1/checkout/sessions');

        $result = $this->createChecker()->check('rk_live_incomplete');

        self::assertNotNull($result);
        self::assertSame(['payment_intent_write'], $result->missingPermissions);
        self::assertTrue($result->isBlocking());
    }

    public function test_it_stops_probing_extra_permissions_when_stripe_becomes_unreachable(): void
    {
        $this->httpClient->failOn('/v1/balance');

        $result = $this->createChecker()->check('rk_test_app');

        self::assertNotNull($result);
        self::assertSame([], $result->extraPermissions);
        self::assertNotContains('GET /v1/customers', $this->httpClient->requests);
    }

    public function test_a_verified_result_is_cached(): void
    {
        $this->httpClient->deny('/v1/balance', '/v1/customers');
        $checker = $this->createChecker();

        $checker->check('rk_test_app');
        $requestCount = count($this->httpClient->requests);
        $checker->check('rk_test_app');

        self::assertCount($requestCount, $this->httpClient->requests);
    }

    #[DataProvider('notCheckedValueProvider')]
    public function test_it_does_not_call_stripe_for_values_that_are_not_restricted_keys(?string $value): void
    {
        self::assertNull($this->createChecker()->check($value));
        self::assertSame([], $this->httpClient->requests);
    }

    /** @return iterable<string, array{?string}> */
    public static function notCheckedValueProvider(): iterable
    {
        yield 'null' => [null];
        yield 'legacy secret key' => ['sk_live_abc'];
        yield 'publishable key' => ['pk_test_abc'];
        yield 'restricted key without mode' => ['rk_abc'];
    }

    public function test_it_does_nothing_when_disabled(): void
    {
        self::assertNull($this->createChecker(enabled: false)->check('rk_test_app'));
        self::assertSame([], $this->httpClient->requests);
    }

    private function createChecker(bool $enabled = true): RestrictedKeyPermissionChecker
    {
        $clientFactory = $this->createMock(ClientFactoryInterface::class);
        $clientFactory
            ->method('createNew')
            ->willReturnCallback(static function (array $config): StripeClient {
                $apiKey = $config['api_key'] ?? null;
                self::assertIsString($apiKey);

                return new StripeClient(['api_key' => $apiKey]);
            });

        return new RestrictedKeyPermissionChecker(
            $clientFactory,
            new ArrayAdapter(),
            new NullLogger(),
            self::REQUIRED_PROBES,
            self::EXTRA_PROBES,
            $enabled,
        );
    }
}

/**
 * Answers like Stripe: 403 for denied paths, 401 for every request once the key is marked as
 * unauthenticated, 400 (missing parameter) for an empty POST, 200 with an empty list otherwise.
 *
 * @internal
 */
final class FakeStripeHttpClient implements ClientInterface
{
    /** @var list<string> */
    public array $requests = [];

    public bool $unauthenticated = false;

    public ?\Throwable $failure = null;

    /** @var list<string> */
    private array $deniedPaths = [];

    private ?string $failingPath = null;

    private ?string $notFoundPath = null;

    public function requestCount(): int
    {
        return count($this->requests);
    }

    public function failOn(string $path): void
    {
        $this->failingPath = $path;
    }

    public function notFound(string $path): void
    {
        $this->notFoundPath = $path;
    }

    public function deny(string ...$paths): void
    {
        $this->deniedPaths = array_values($paths);
    }

    /**
     * @param string $method
     * @param string $absUrl
     * @param array<array-key, mixed> $headers
     * @param array<array-key, mixed> $params
     * @param bool $hasFile
     *
     * @return array{0: string, 1: int, 2: array<string, string>}
     */
    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = (string) parse_url($absUrl, \PHP_URL_PATH);
        $this->requests[] = strtoupper($method) . ' ' . $path;

        if (null !== $this->failure) {
            throw $this->failure;
        }

        if ($path === $this->failingPath) {
            throw new \RuntimeException('Network down');
        }

        if ($this->unauthenticated) {
            return [$this->error('Invalid API Key provided'), 401, []];
        }

        if (in_array($path, $this->deniedPaths, true)) {
            return [$this->error('The provided key does not have the required permissions for this endpoint'), 403, []];
        }

        if ($path === $this->notFoundPath) {
            return [$this->error('Unrecognized request URL'), 404, []];
        }

        if ('POST' === strtoupper($method)) {
            return [$this->error('Missing required param: amount.'), 400, []];
        }

        if ('/v1/balance' === $path) {
            return ['{"object":"balance","available":[],"pending":[]}', 200, []];
        }

        return ['{"object":"list","data":[],"has_more":false}', 200, []];
    }

    private function error(string $message): string
    {
        return json_encode(['error' => ['type' => 'invalid_request_error', 'message' => $message]], \JSON_THROW_ON_ERROR);
    }
}
