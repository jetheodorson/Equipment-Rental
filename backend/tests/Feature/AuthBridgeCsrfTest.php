<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthBridgeCsrfTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue(app()->environment('testing'));

        // Enable actual CSRF middleware verification during testing.
        $this->app->bind(
            PreventRequestForgery::class,
            function ($app) {
                return new class(
                    $app,
                    $app->make('encrypter')
                ) extends PreventRequestForgery {
                    protected function runningUnitTests(): bool
                    {
                        return false;
                    }
                };
            }
        );

        config([
            'auth_bridge.enabled' => true,
            'auth_bridge.url' => 'http://app:3000',
            'auth_bridge.secret' => str_repeat('ab', 32),
            'auth_bridge.connect_timeout' => 3,
            'auth_bridge.timeout' => 10,
        ]);

        Http::preventStrayRequests();

        Http::fake([
            'http://app:3000/*' => Http::response([
                'success' => true,
            ], 200),
        ]);

        // Authenticate an authorized administrative account.
        $user = new User();

        $user->forceFill([
            'id' => 42,
            'name' => 'CSRF Integration Test',
            'email' => 'csrf@example.com',
            'role' => 'department_lead',
            'is_active' => true,
        ]);

        $this->actingAs($user, 'web');
    }

    /**
     * All state-changing transitional resource endpoints.
     */
    public static function resourceProvider(): array
    {
        return [
            'create equipment' => ['POST', '/api/equipment'],
            'update equipment' => ['PUT', '/api/equipment/1'],
            'delete equipment' => ['DELETE', '/api/equipment/1'],
            'create user' => ['POST', '/api/users'],
            'update user' => ['PUT', '/api/users/1'],
            'delete user' => ['DELETE', '/api/users/1'],
            'checkout equipment' => ['POST', '/api/loans/checkout'],
            'return equipment' => ['PATCH', '/api/loans/1/return'],
        ];
    }

    /**
     * Reject authenticated state-changing requests without tokens.
     */
    #[DataProvider('resourceProvider')]
    public function test_missing_csrf_tokens_are_rejected(
        string $method,
        string $target
    ): void {
        $response = $this->json($method, $target, [
            'test' => true,
        ]);

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        Http::assertNothingSent();
    }

    /**
     * Reject incorrect plaintext CSRF headers.
     */
    #[DataProvider('resourceProvider')]
    public function test_invalid_csrf_tokens_are_rejected(
        string $method,
        string $target
    ): void {
        $response = $this->withHeader(
            'X-CSRF-TOKEN',
            'invalid-csrf-token'
        )->json($method, $target, [
            'test' => true,
        ]);

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        Http::assertNothingSent();
    }

    /**
     * Reject malformed encrypted Sanctum CSRF headers.
     */
    #[DataProvider('resourceProvider')]
    public function test_malformed_xsrf_headers_are_rejected(
        string $method,
        string $target
    ): void {
        $response = $this->withHeader(
            'X-XSRF-TOKEN',
            'invalid-encrypted-token'
        )->json($method, $target, [
            'test' => true,
        ]);

        $response->assertStatus(419);

        $response->assertExactJson([
            'error' => 'CSRF token mismatch.',
        ]);

        Http::assertNothingSent();
    }

    /**
     * Permit authenticated requests with matching session tokens.
     */
    #[DataProvider('resourceProvider')]
    public function test_valid_csrf_tokens_allow_forwarding(
        string $method,
        string $target
    ): void {
        $token = bin2hex(random_bytes(20));

        $response = $this->withSession([
            '_token' => $token,
        ])->withHeader(
            'X-CSRF-TOKEN',
            $token
        )->json($method, $target, [
            'test' => true,
        ]);

        $response->assertOk();

        $response->assertExactJson([
            'success' => true,
        ]);

        Http::assertSentCount(1);
    }

    /**
     * Confirm authenticated read-only bridge requests remain
     * available without CSRF tokens.
     */
    public function test_user_retrieval_does_not_require_csrf(): void
    {
        $response = $this->call(
            'GET',
            '/api/users',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            ''
        );

        $response->assertOk();

        Http::assertSentCount(1);
    }
}
