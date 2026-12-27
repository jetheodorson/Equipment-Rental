<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthBridgeRouteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'auth_bridge.enabled' => true,
            'auth_bridge.url' => 'http://app:3000',
            'auth_bridge.secret' => str_repeat('ab', 32),
            'auth_bridge.connect_timeout' => 3,
            'auth_bridge.timeout' => 10,
        ]);

        Http::fake([
            'http://app:3000/*' => Http::response([
                'success' => true,
            ], 200),
        ]);
    }

    /**
     * Establish an authenticated account without database writes.
     */
    private function authenticateUser(string $role): void
    {
        $user = new User();

        $user->forceFill([
            'id' => 42,
            'name' => 'Bridge Route Test',
            'email' => 'bridge-route@example.com',
            'role' => $role,
            'is_active' => true,
        ]);

        $this->actingAs($user, 'web');
    }

    /**
     * Define every transitional endpoint and its permitted roles.
     */
    public static function endpointProvider(): array
    {
        $all = ['borrower', 'lab_staff', 'department_lead'];
        $staff = ['lab_staff', 'department_lead'];
        $borrower = ['borrower'];

        return [
            'browse equipment' => ['GET', '/equipment', $all],
            'equipment history' => ['GET', '/equipment/1/history', $staff],
            'create equipment' => ['POST', '/equipment', $staff],
            'update equipment' => ['PUT', '/equipment/1', $staff],
            'delete equipment' => ['DELETE', '/equipment/1', $staff],
            'view users' => ['GET', '/users', $staff],
            'create user' => ['POST', '/users', $staff],
            'update user' => ['PUT', '/users/1', $staff],
            'delete user' => ['DELETE', '/users/1', $staff],
            'personal loans' => ['GET', '/loans/my', $borrower],
            'all loans' => ['GET', '/loans', $staff],
            'active loans' => ['GET', '/loans/active', $staff],
            'overdue loans' => ['GET', '/loans/overdue', $staff],
            'checkout options' => ['GET', '/loans/checkout-options', $staff],
            'borrower loans' => ['GET', '/loans/borrower/1', $staff],
            'borrower history' => ['GET', '/loans/borrower/history/1', $staff],
            'checkout equipment' => ['POST', '/loans/checkout', $staff],
            'return equipment' => ['PATCH', '/loans/1/return', $staff],
        ];
    }

    /**
     * Generate independent authorization cases for all three roles.
     */
    public static function roleProvider(): array
    {
        $cases = [];

        foreach (self::endpointProvider() as $name => $endpoint) {
            [$method, $target, $allowedRoles] = $endpoint;

            foreach (['borrower', 'lab_staff', 'department_lead'] as $role) {
                $cases["{$role}: {$name}"] = [
                    $method,
                    $target,
                    $role,
                    in_array($role, $allowedRoles, true),
                ];
            }
        }

        return $cases;
    }

    /**
     * Verify guests cannot reach any protected Express resource.
     */
    #[DataProvider('endpointProvider')]
    public function test_guests_cannot_access_protected_resources(
        string $method,
        string $target,
        array $allowedRoles
    ): void {
        $response = $this->call(
            $method,
            '/api'.$target,
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json']
        );

        $response->assertStatus(401);

        Http::assertNothingSent();
    }

    /**
     * Verify Laravel authorization and exact Express forwarding
     * destinations for every registered resource and role.
     */
    #[DataProvider('roleProvider')]
    public function test_resource_authorization_by_role(
        string $method,
        string $target,
        string $role,
        bool $allowed
    ): void {
        $this->authenticateUser($role);

        $body = in_array($method, ['POST', 'PUT', 'PATCH'], true)
            ? '{"test":true}'
            : '';

        $response = $this->call(
            $method,
            '/api'.$target,
            [],
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
            ],
            $body
        );

        if (! $allowed) {
            $response->assertStatus(403);

            Http::assertNothingSent();

            return;
        }

        $response->assertOk();

        $response->assertExactJson([
            'success' => true,
        ]);

        Http::assertSentCount(1);

        Http::assertSent(
            function (ClientRequest $request) use (
                $method,
                $target,
                $body
            ): bool {
                return $request->method() === $method
                    && $request->url() === 'http://app:3000'.$target
                    && $request->body() === $body
                    && $request->hasHeader('X-Bridge-User-Id', '42')
                    && $request->hasHeader('X-Bridge-Version', 'v1')
                    && $request->hasHeader('X-Bridge-Signature')
                    && $request->hasHeader('X-Bridge-Nonce')
                    && $request->hasHeader('X-Bridge-Timestamp');
            }
        );
    }
}
