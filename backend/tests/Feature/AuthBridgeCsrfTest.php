<?php

namespace Tests\Feature;

use App\Models\Equipment;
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
     * The final write migrated from the bridge still requires CSRF protection.
     */
    public static function resourceProvider(): array
    {
        return [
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
    public function test_valid_csrf_tokens_reach_native_return_validation(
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

        $response->assertStatus(400)->assertExactJson([
            'error' => 'A valid return condition is required.',
        ]);

        Http::assertNothingSent();
    }

    /**
     * Confirm authenticated read-only native requests remain
     * available without CSRF tokens.
     */
    public function test_equipment_history_does_not_require_csrf(): void
    {
        $this->assertIsolatedTestDatabase();
        $this->resetIsolatedTestDatabase();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $item = Equipment::factory()->create();

        $this->get("/api/equipment/{$item->id}/history", ['Accept' => 'application/json'])
            ->assertOk()->assertExactJson([]);
        Http::assertNothingSent();
    }
}
