<?php

namespace Tests\Unit;

use App\Services\AuthBridgeSigner;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AuthBridgeSignerTest extends TestCase
{
    private AuthBridgeSigner $signer;

    protected function setUp(): void
    {
        parent::setUp();

        // Deterministic testing credentials for cross-language verification.
        config([
            'auth_bridge.enabled' => true,
            'auth_bridge.url' => 'http://app:3000',
            'auth_bridge.secret' => str_repeat('ab', 32),
            'auth_bridge.connect_timeout' => 3,
            'auth_bridge.timeout' => 10,
        ]);

        $this->signer = app(AuthBridgeSigner::class);
    }

    /**
     * Return the shared Laravel and Express signing fixture.
     */
    private function signingFixture(): array
    {
        return [
            'method' => 'GET',
            'target' => '/equipment',
            'userId' => 42,
            'timestamp' => 1800000000,
            'nonce' => str_repeat('cd', 16),
            'body' => '',
        ];
    }

    public function test_signature_matches_verified_node_signature(): void
    {
        $signature = $this->signer->sign(
            ...$this->signingFixture()
        );

        $this->assertSame(
            '9150df4e5fd1fbd2c8064792da4d30bd650823395a50698f390c53e9dc71b2a5',
            $signature
        );
    }

    public function test_identical_requests_produce_identical_signatures(): void
    {
        $fixture = $this->signingFixture();

        $first = $this->signer->sign(...$fixture);
        $second = $this->signer->sign(...$fixture);

        $this->assertSame($first, $second);
    }

    public function test_signature_has_expected_hexadecimal_format(): void
    {
        $signature = $this->signer->sign(
            ...$this->signingFixture()
        );

        $this->assertMatchesRegularExpression(
            '/\A[a-f0-9]{64}\z/',
            $signature
        );
    }

    #[DataProvider('modifiedRequestProvider')]
    public function test_request_changes_produce_different_signatures(
        string $field,
        mixed $value
    ): void {
        $original = $this->signingFixture();
        $modified = $original;

        $modified[$field] = $value;

        $this->assertNotSame(
            $this->signer->sign(...$original),
            $this->signer->sign(...$modified)
        );
    }

    public static function modifiedRequestProvider(): array
    {
        return [
            'HTTP method' => ['method', 'POST'],
            'resource path' => ['target', '/users'],
            'resource identifier' => ['target', '/equipment/12'],
            'query string' => ['target', '/equipment?page=2'],
            'authenticated user' => ['userId', 43],
            'timestamp' => ['timestamp', 1800000001],
            'nonce' => ['nonce', str_repeat('ef', 16)],
            'JSON body' => ['body', '{"name":"Camera"}'],
            'empty JSON object' => ['body', '{}'],
            'body whitespace' => ['body', ' '],
        ];
    }

    public function test_different_secrets_produce_different_signatures(): void
    {
        $fixture = $this->signingFixture();

        $original = $this->signer->sign(...$fixture);

        config([
            'auth_bridge.secret' => str_repeat('ef', 32),
        ]);

        $modified = $this->signer->sign(...$fixture);

        $this->assertNotSame($original, $modified);
    }

    public function test_request_body_bytes_are_preserved(): void
    {
        $first = $this->signingFixture();
        $second = $this->signingFixture();

        $first['method'] = 'POST';
        $second['method'] = 'POST';

        $first['body'] = '{"name":"Camera"}';
        $second['body'] = '{"name": "Camera"}';

        $this->assertNotSame(
            $this->signer->sign(...$first),
            $this->signer->sign(...$second)
        );
    }

    public function test_generated_headers_contain_required_attributes(): void
    {
        $this->freezeTime();

        $headers = $this->signer->headers(
            'GET',
            '/equipment',
            42
        );

        $this->assertCount(5, $headers);

        $this->assertSame('v1', $headers['X-Bridge-Version']);
        $this->assertSame('42', $headers['X-Bridge-User-Id']);

        $this->assertSame(
            (string) now()->getTimestamp(),
            $headers['X-Bridge-Timestamp']
        );

        $this->assertMatchesRegularExpression(
            '/\A[a-f0-9]{32}\z/',
            $headers['X-Bridge-Nonce']
        );

        $this->assertMatchesRegularExpression(
            '/\A[a-f0-9]{64}\z/',
            $headers['X-Bridge-Signature']
        );
    }

    public function test_generated_headers_contain_valid_signature(): void
    {
        $body = '{"name":"Camera"}';

        $headers = $this->signer->headers(
            'POST',
            '/equipment',
            42,
            $body
        );

        $expected = $this->signer->sign(
            'POST',
            '/equipment',
            42,
            (int) $headers['X-Bridge-Timestamp'],
            $headers['X-Bridge-Nonce'],
            $body
        );

        $this->assertSame(
            $expected,
            $headers['X-Bridge-Signature']
        );
    }

    public function test_each_request_generates_a_unique_nonce(): void
    {
        $this->freezeTime();

        $first = $this->signer->headers('GET', '/equipment', 42);
        $second = $this->signer->headers('GET', '/equipment', 42);

        $this->assertSame(
            $first['X-Bridge-Timestamp'],
            $second['X-Bridge-Timestamp']
        );

        $this->assertNotSame(
            $first['X-Bridge-Nonce'],
            $second['X-Bridge-Nonce']
        );

        $this->assertNotSame(
            $first['X-Bridge-Signature'],
            $second['X-Bridge-Signature']
        );
    }

    public function test_generated_headers_do_not_expose_credentials(): void
    {
        $headers = $this->signer->headers(
            'GET',
            '/equipment',
            42
        );

        $this->assertStringNotContainsString(
            config('auth_bridge.secret'),
            json_encode($headers, JSON_THROW_ON_ERROR)
        );

        $this->assertArrayNotHasKey('Cookie', $headers);
        $this->assertArrayNotHasKey('Authorization', $headers);
        $this->assertArrayNotHasKey('X-Bridge-Secret', $headers);
        $this->assertArrayNotHasKey('X-Bridge-Role', $headers);
    }

    #[DataProvider('validMethodProvider')]
    public function test_supported_http_methods_are_accepted(
        string $method
    ): void {
        $fixture = $this->signingFixture();

        $fixture['method'] = $method;

        $signature = $this->signer->sign(...$fixture);

        $this->assertMatchesRegularExpression(
            '/\A[a-f0-9]{64}\z/',
            $signature
        );
    }

    public static function validMethodProvider(): array
    {
        return [
            'GET' => ['GET'],
            'POST' => ['POST'],
            'PUT' => ['PUT'],
            'PATCH' => ['PATCH'],
            'DELETE' => ['DELETE'],
        ];
    }

    #[DataProvider('invalidMethodProvider')]
    public function test_invalid_http_methods_are_rejected(
        string $method
    ): void {
        $fixture = $this->signingFixture();

        $fixture['method'] = $method;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Invalid authentication bridge HTTP method.'
        );

        $this->signer->sign(...$fixture);
    }

    public static function invalidMethodProvider(): array
    {
        return [
            'empty' => [''],
            'lowercase' => ['get'],
            'mixed capitalization' => ['Post'],
            'HEAD' => ['HEAD'],
            'OPTIONS' => ['OPTIONS'],
            'TRACE' => ['TRACE'],
            'CONNECT' => ['CONNECT'],
            'surrounding whitespace' => [' GET '],
            'newline' => ["GET\n"],
        ];
    }

    #[DataProvider('invalidTargetProvider')]
    public function test_invalid_request_targets_are_rejected(
        string $target
    ): void {
        $fixture = $this->signingFixture();

        $fixture['target'] = $target;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Invalid authentication bridge request target.'
        );

        $this->signer->sign(...$fixture);
    }

    public static function invalidTargetProvider(): array
    {
        return [
            'empty target' => [''],
            'missing leading slash' => ['equipment'],
            'absolute URL' => ['https://example.com/equipment'],
            'protocol-relative URL' => ['//example.com/equipment'],
            'backslash' => ['/equipment\\history'],
            'fragment' => ['/equipment#history'],
            'embedded space' => ['/equipment history'],
            'newline' => ["/equipment\n"],
            'carriage return' => ["/equipment\r"],
            'tab' => ["/equipment\t"],
            'null byte' => ["/equipment\0"],
            'delete character' => ["/equipment\x7F"],
        ];
    }

    #[DataProvider('invalidUserIdProvider')]
    public function test_invalid_user_identifiers_are_rejected(
        int $userId
    ): void {
        $fixture = $this->signingFixture();

        $fixture['userId'] = $userId;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Invalid authentication bridge user identifier.'
        );

        $this->signer->sign(...$fixture);
    }

    public static function invalidUserIdProvider(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
        ];
    }

    #[DataProvider('invalidTimestampProvider')]
    public function test_invalid_timestamps_are_rejected(
        int $timestamp
    ): void {
        $fixture = $this->signingFixture();

        $fixture['timestamp'] = $timestamp;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Invalid authentication bridge timestamp.'
        );

        $this->signer->sign(...$fixture);
    }

    public static function invalidTimestampProvider(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
        ];
    }

    #[DataProvider('invalidNonceProvider')]
    public function test_invalid_nonces_are_rejected(
        string $nonce
    ): void {
        $fixture = $this->signingFixture();

        $fixture['nonce'] = $nonce;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Invalid authentication bridge nonce.'
        );

        $this->signer->sign(...$fixture);
    }

    public static function invalidNonceProvider(): array
    {
        return [
            'empty' => [''],
            'short' => [str_repeat('a', 31)],
            'long' => [str_repeat('a', 33)],
            'uppercase' => [str_repeat('A', 32)],
            'non-hexadecimal' => [str_repeat('z', 32)],
            'whitespace' => [str_repeat(' ', 32)],
            'trailing newline' => [str_repeat('a', 32)."\n"],
            'leading whitespace' => [' '.str_repeat('a', 32)],
        ];
    }

    public function test_disabled_bridge_prevents_signing(): void
    {
        config(['auth_bridge.enabled' => false]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Authentication bridge is disabled.'
        );

        $this->signer->sign(...$this->signingFixture());
    }

    public function test_invalid_secret_prevents_signing(): void
    {
        config(['auth_bridge.secret' => 'invalid']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Invalid authentication bridge secret.'
        );

        $this->signer->sign(...$this->signingFixture());
    }

    public function test_invalid_destination_prevents_signing(): void
    {
        config(['auth_bridge.url' => 'https://example.com']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Invalid authentication bridge destination.'
        );

        $this->signer->sign(...$this->signingFixture());
    }

    public function test_invalid_timeout_prevents_signing(): void
    {
        config(['auth_bridge.timeout' => 0]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Invalid authentication bridge timeout configuration.'
        );

        $this->signer->sign(...$this->signingFixture());
    }
}
