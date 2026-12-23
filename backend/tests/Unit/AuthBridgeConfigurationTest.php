<?php

namespace Tests\Unit;

use App\Services\AuthBridgeConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AuthBridgeConfigurationTest extends TestCase
{
    private AuthBridgeConfiguration $bridge;

    protected function setUp(): void
    {
        parent::setUp();

        // Supply isolated configuration without requiring real credentials.
        config([
            'auth_bridge.enabled' => true,
            'auth_bridge.url' => 'http://app:3000',
            'auth_bridge.secret' => bin2hex(random_bytes(32)),
            'auth_bridge.connect_timeout' => 3,
            'auth_bridge.timeout' => 10,
        ]);

        $this->bridge = new AuthBridgeConfiguration();
    }

    public function test_valid_configuration_is_accepted(): void
    {
        $this->assertTrue($this->bridge->isEnabled());

        $this->bridge->validate();
    }

    #[DataProvider('disabledBridgeProvider')]
    public function test_bridge_requires_explicit_boolean_enablement(
        mixed $enabled
    ): void {
        config(['auth_bridge.enabled' => $enabled]);

        $this->assertFalse($this->bridge->isEnabled());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Authentication bridge is disabled.'
        );

        $this->bridge->validate();
    }

    public static function disabledBridgeProvider(): array
    {
        return [
            'disabled' => [false],
            'missing' => [null],
            'integer' => [1],
            'string true' => ['true'],
            'string false' => ['false'],
            'empty string' => [''],
            'array' => [[]],
        ];
    }

    #[DataProvider('invalidDestinationProvider')]
    public function test_invalid_destinations_are_rejected(
        mixed $url
    ): void {
        config(['auth_bridge.url' => $url]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Invalid authentication bridge destination.'
        );

        $this->bridge->validate();
    }

    public static function invalidDestinationProvider(): array
    {
        return [
            'missing destination' => [null],
            'empty destination' => [''],
            'external destination' => ['https://example.com'],
            'localhost destination' => ['http://localhost:3000'],
            'incorrect port' => ['http://app:8000'],
            'incorrect protocol' => ['https://app:3000'],
            'unexpected path' => ['http://app:3000/login'],
            'trailing slash' => ['http://app:3000/'],
            'unexpected query' => ['http://app:3000?test=1'],
            'surrounding whitespace' => [' http://app:3000 '],
            'non-string destination' => [123],
        ];
    }

    #[DataProvider('invalidSecretProvider')]
    public function test_invalid_secrets_are_rejected(
        mixed $secret
    ): void {
        config(['auth_bridge.secret' => $secret]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Invalid authentication bridge secret.'
        );

        $this->bridge->validate();
    }

    public static function invalidSecretProvider(): array
    {
        return [
            'missing secret' => [null],
            'empty secret' => [''],
            'whitespace only' => [str_repeat(' ', 64)],
            'short secret' => [str_repeat('a', 63)],
            'long secret' => [str_repeat('a', 65)],
            'non-hexadecimal secret' => [str_repeat('z', 64)],
            'leading whitespace' => [' '.str_repeat('a', 64)],
            'trailing whitespace' => [str_repeat('a', 64).' '],
            'trailing newline' => [str_repeat('a', 64)."\n"],
            'integer secret' => [12345],
            'boolean secret' => [true],
            'array secret' => [[]],
        ];
    }

    #[DataProvider('invalidTimeoutProvider')]
    public function test_invalid_timeouts_are_rejected(
        mixed $connectTimeout,
        mixed $timeout
    ): void {
        config([
            'auth_bridge.connect_timeout' => $connectTimeout,
            'auth_bridge.timeout' => $timeout,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Invalid authentication bridge timeout configuration.'
        );

        $this->bridge->validate();
    }

    public static function invalidTimeoutProvider(): array
    {
        return [
            'zero connection timeout' => [0, 10],
            'negative connection timeout' => [-1, 10],
            'excessive connection timeout' => [11, 15],
            'missing connection timeout' => [null, 10],
            'string connection timeout' => ['3', 10],
            'fractional connection timeout' => [1.5, 10],
            'zero request timeout' => [3, 0],
            'negative request timeout' => [3, -1],
            'excessive request timeout' => [3, 31],
            'missing request timeout' => [3, null],
            'string request timeout' => [3, '10'],
            'fractional request timeout' => [3, 10.5],
            'request shorter than connection' => [5, 4],
        ];
    }

    #[DataProvider('validTimeoutProvider')]
    public function test_valid_timeout_boundaries_are_accepted(
        int $connectTimeout,
        int $timeout
    ): void {
        config([
            'auth_bridge.connect_timeout' => $connectTimeout,
            'auth_bridge.timeout' => $timeout,
        ]);

        $this->bridge->validate();

        $this->assertTrue($this->bridge->isEnabled());
    }

    public static function validTimeoutProvider(): array
    {
        return [
            'minimum timeouts' => [1, 1],
            'maximum timeouts' => [10, 30],
            'equal timeouts' => [5, 5],
            'default timeouts' => [3, 10],
        ];
    }

    public function test_validation_errors_do_not_expose_secrets(): void
    {
        $secret = 'confidential-invalid-test-secret';

        config(['auth_bridge.secret' => $secret]);

        try {
            $this->bridge->validate();

            $this->fail('Invalid secret was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString(
                $secret,
                $exception->getMessage()
            );

            $this->assertSame(
                'Invalid authentication bridge secret.',
                $exception->getMessage()
            );
        }
    }
}
