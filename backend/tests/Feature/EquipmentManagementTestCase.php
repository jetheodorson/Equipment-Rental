<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class EquipmentManagementTestCase extends TestCase
{
    /**
     * Prepare an isolated Laravel equipment management environment
     * without transitional Express forwarding.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedTestDatabase();

        $this->resetIsolatedTestDatabase();

        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();

        config(['auth_bridge.enabled' => false]);

        Http::preventStrayRequests();
        Http::fake();
    }

    /**
     * Authenticate an active application account.
     */
    protected function authenticateUser(
        UserRole $role = UserRole::LabStaff
    ): User {
        $user = User::factory()->create([
            'role' => $role->value,
            'is_active' => true,
        ]);

        $this->actingAs($user, 'web');

        return $user;
    }

    /**
     * Provide both equipment management roles.
     *
     * @return array<string, array{UserRole}>
     */
    public static function staffProvider(): array
    {
        return [
            'Lab Staff' => [UserRole::LabStaff],
            'Department Lead' => [UserRole::DepartmentLead],
        ];
    }

    /**
     * Build a valid equipment management request payload.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected function equipmentPayload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Digital Camera',
            'asset_tag' => 'CAM-001',
            'description' => 'Digital photography equipment',
            'location' => 'Room 204',
            'status' => 'available',
            'equipment_condition' => 'good',
        ], $overrides);
    }

    /**
     * Submit a native Laravel equipment creation request.
     *
     * @param array<string, mixed> $payload
     */
    protected function createEquipment(array $payload): TestResponse
    {
        return $this->postJson('/api/equipment', $payload);
    }

    /**
     * Submit a native Laravel equipment modification request.
     *
     * @param array<string, mixed> $payload
     */
    protected function updateEquipment(
        int $id,
        array $payload
    ): TestResponse {
        return $this->putJson("/api/equipment/{$id}", $payload);
    }

    /**
     * Submit an equipment deletion request without a request body,
     * matching the existing React API client.
     */
    protected function deleteEquipment(int $id): TestResponse
    {
        return $this->call(
            'DELETE',
            "/api/equipment/{$id}",
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            ''
        );
    }

    /**
     * Retrieve native equipment inventory after management operations.
     */
    protected function getInventory(): TestResponse
    {
        return $this->call(
            'GET',
            '/api/equipment',
            [],
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
            ''
        );
    }
}
