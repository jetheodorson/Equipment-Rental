<?php

namespace Tests\Bridge;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class AuthBridgeIntegrationTest extends BridgeTestCase
{
    private array $createdUserIds = [];

    /**
     * Remove only accounts created by this integration suite.
     */
    protected function tearDown(): void
    {
        try {
            if ($this->createdUserIds !== []) {
                $this->assertIsolatedBridgeDatabase();

                DB::table('users')
                    ->whereIn('id', $this->createdUserIds)
                    ->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    /**
     * Create a persistent account visible to both backends.
     */
    private function createBridgeUser(string $role): User
    {
        $user = User::factory()->create([
            'role' => $role,
            'is_active' => true,
        ]);

        $this->createdUserIds[] = $user->id;

        return $user;
    }

    public function test_bridge_database_contains_required_tables(): void
    {
        foreach ([
            'users',
            'equipment',
            'loans',
            'auth_bridge_nonces',
            'migrations',
            'schema_migrations',
            'app_setup',
        ] as $table) {
            $this->assertTrue(
                Schema::hasTable($table),
                "Missing integration table: {$table}"
            );
        }
    }

    public function test_laravel_can_reach_internal_express_server(): void
    {
        $response = Http::acceptJson()
            ->withoutRedirecting()
            ->connectTimeout(3)
            ->timeout(10)
            ->get('http://app:3000/health');

        $this->assertSame(200, $response->status());
        $this->assertSame('up', $response->json('app'));
        $this->assertSame('up', $response->json('database'));
    }

    /**
     * Reject unauthenticated native inventory requests without
     * communicating with the transitional Express backend.
     */
    public function test_guest_cannot_access_equipment(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $response = $this->call(
            'GET',
            '/api/equipment',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            ''
        );

        $response->assertStatus(401);

        Http::assertNothingSent();
    }

    /**
     * Verify native Laravel inventory retrieval remains functional
     * when transitional Express forwarding is disabled.
     */
    public function test_borrower_can_retrieve_equipment_without_bridge(): void
    {
        $user = $this->createBridgeUser('borrower');

        $this->actingAs($user, 'web');

        // Disable forwarding after integration isolation is verified.
        config(['auth_bridge.enabled' => false]);

        Http::preventStrayRequests();
        Http::fake();

        $expectedIds = DB::table('equipment')
            ->orderByDesc('id')
            ->pluck('id')
            ->all();

        $response = $this->call(
            'GET',
            '/api/equipment',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            ''
        );

        $response->assertOk();

        $this->assertIsArray($response->json());

        $this->assertSame(
            $expectedIds,
            array_column($response->json(), 'id')
        );

        Http::assertNothingSent();
    }

    public function test_borrower_can_retrieve_personal_loans_without_bridge(): void
    {
        $user = $this->createBridgeUser('borrower');

        $this->actingAs($user, 'web');

        config(['auth_bridge.enabled' => false]);
        Http::preventStrayRequests();
        Http::fake();

        $response = $this->call(
            'GET',
            '/api/loans/my',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            ''
        );

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'You currently have no active loans.',
            'loans' => [],
        ]);
        Http::assertNothingSent();
    }

    public function test_lab_staff_can_retrieve_users(): void
    {
        $user = $this->createBridgeUser('lab_staff');

        $this->actingAs($user, 'web');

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

        $this->assertIsArray($response->json());
    }

    public function test_department_lead_can_retrieve_active_loans(): void
    {
        $user = $this->createBridgeUser('department_lead');

        $this->actingAs($user, 'web');

        $response = $this->call(
            'GET',
            '/api/loans/active',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            ''
        );

        $response->assertOk();

        $this->assertIsArray($response->json());
    }

    public function test_borrower_cannot_access_user_management(): void
    {
        $user = $this->createBridgeUser('borrower');

        $this->actingAs($user, 'web');

        $response = $this->call(
            'GET',
            '/api/users',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            ''
        );

        $response->assertStatus(403);
    }
}
