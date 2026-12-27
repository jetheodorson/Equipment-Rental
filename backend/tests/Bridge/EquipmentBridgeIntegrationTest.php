<?php

namespace Tests\Bridge;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class EquipmentBridgeIntegrationTest extends BridgeTestCase
{
    private array $createdUserIds = [];

    private array $createdAssetTags = [];

    /**
     * Remove only records created by this integration suite.
     */
    protected function tearDown(): void
    {
        try {
            if ($this->createdAssetTags !== [] || $this->createdUserIds !== []) {
                $this->assertIsolatedBridgeDatabase();

                if ($this->createdAssetTags !== []) {
                    DB::table('equipment')
                        ->whereIn('asset_tag', $this->createdAssetTags)
                        ->delete();
                }

                if ($this->createdUserIds !== []) {
                    DB::table('users')
                        ->whereIn('id', $this->createdUserIds)
                        ->delete();
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function authenticateUser(string $role): void
    {
        $user = User::factory()->create([
            'role' => $role,
            'is_active' => true,
        ]);

        $this->createdUserIds[] = $user->id;

        $this->actingAs($user, 'web');
    }

    private function equipmentPayload(): array
    {
        $assetTag = 'BRIDGE-'.bin2hex(random_bytes(12));

        $this->createdAssetTags[] = $assetTag;

        return [
            'name' => 'Integration Test Camera',
            'asset_tag' => $assetTag,
            'description' => 'Temporary bridge integration equipment',
            'location' => 'Testing Room 101',
            'status' => 'available',
            'equipment_condition' => 'good',
        ];
    }

    public static function staffProvider(): array
    {
        return [
            'Lab Staff' => ['lab_staff'],
            'Department Lead' => ['department_lead'],
        ];
    }

    #[DataProvider('staffProvider')]
    public function test_staff_can_create_equipment(string $role): void
    {
        $this->authenticateUser($role);

        $payload = $this->equipmentPayload();

        $response = $this->postJson('/api/equipment', $payload);

        $response->assertCreated();

        $response->assertJson([
            'message' => 'Equipment added successfully',
        ]);

        $this->assertIsInt($response->json('equipmentId'));

        $this->assertDatabaseHas('equipment', [
            'id' => $response->json('equipmentId'),
            ...$payload,
        ]);
    }

    #[DataProvider('staffProvider')]
    public function test_staff_can_update_equipment(string $role): void
    {
        $this->authenticateUser($role);

        $payload = $this->equipmentPayload();

        $id = DB::table('equipment')->insertGetId($payload);

        $updated = [
            ...$payload,
            'name' => 'Updated Integration Camera',
            'location' => 'Testing Room 202',
            'status' => 'maintenance',
            'equipment_condition' => 'fair',
        ];

        $response = $this->putJson(
            "/api/equipment/{$id}",
            $updated
        );

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Equipment updated successfully',
        ]);

        $this->assertDatabaseHas('equipment', [
            'id' => $id,
            ...$updated,
        ]);
    }

    /**
     * Verify unrelated equipment edits preserve the stored database
     * status when the inventory response contains a calculated status.
     */
    #[DataProvider('staffProvider')]
    public function test_staff_can_preserve_existing_equipment_status(
        string $role
    ): void {
        $this->authenticateUser($role);

        $payload = [
            ...$this->equipmentPayload(),
            'status' => 'available',
        ];

        $id = DB::table('equipment')->insertGetId($payload);

        $response = $this->putJson("/api/equipment/{$id}", [
            ...$payload,
            'location' => 'Updated Inventory Room',
            'status' => 'checked_out',
            'preserve_status' => true,
        ]);

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Equipment updated successfully',
        ]);

        $this->assertDatabaseHas('equipment', [
            'id' => $id,
            'location' => 'Updated Inventory Room',
            'status' => 'available',
        ]);
    }

    /**
     * Verify an equipment status changed after inventory retrieval
     * remains intact when staff save unrelated information.
     */
    #[DataProvider('staffProvider')]
    public function test_unrelated_edits_preserve_subsequent_status_changes(
        string $role
    ): void {
        $this->authenticateUser($role);

        $payload = [
            ...$this->equipmentPayload(),
            'status' => 'available',
        ];

        $id = DB::table('equipment')->insertGetId($payload);

        // Simulate a status change after the edit form was opened.
        DB::table('equipment')
            ->where('id', $id)
            ->update(['status' => 'maintenance']);

        $response = $this->putJson("/api/equipment/{$id}", [
            ...$payload,
            'description' => 'Updated equipment information',
            'preserve_status' => true,
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('equipment', [
            'id' => $id,
            'description' => 'Updated equipment information',
            'status' => 'maintenance',
        ]);
    }

    /**
     * Verify explicit status changes remain supported.
     */
    #[DataProvider('staffProvider')]
    public function test_staff_can_explicitly_change_equipment_status(
        string $role
    ): void {
        $this->authenticateUser($role);

        $payload = [
            ...$this->equipmentPayload(),
            'status' => 'available',
        ];

        $id = DB::table('equipment')->insertGetId($payload);

        $response = $this->putJson("/api/equipment/{$id}", [
            ...$payload,
            'status' => 'retired',
            'preserve_status' => false,
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('equipment', [
            'id' => $id,
            'status' => 'retired',
        ]);
    }

    #[DataProvider('staffProvider')]
    public function test_staff_can_delete_equipment(string $role): void
    {
        $this->authenticateUser($role);

        $payload = $this->equipmentPayload();

        $id = DB::table('equipment')->insertGetId($payload);

        $response = $this->deleteJson("/api/equipment/{$id}");

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Equipment deleted successfully',
        ]);

        $this->assertDatabaseMissing('equipment', [
            'id' => $id,
        ]);
    }

    public function test_equipment_defaults_are_preserved(): void
    {
        $this->authenticateUser('lab_staff');

        $payload = $this->equipmentPayload();

        $response = $this->postJson('/api/equipment', [
            'name' => $payload['name'],
            'asset_tag' => $payload['asset_tag'],
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('equipment', [
            'asset_tag' => $payload['asset_tag'],
            'status' => 'available',
            'equipment_condition' => 'good',
            'description' => null,
            'location' => null,
        ]);
    }

    public function test_duplicate_asset_tags_are_rejected(): void
    {
        $this->authenticateUser('lab_staff');

        $payload = $this->equipmentPayload();

        DB::table('equipment')->insert($payload);

        $response = $this->postJson('/api/equipment', $payload);

        $response->assertStatus(409);

        $response->assertExactJson([
            'error' => 'Asset tag already exists',
        ]);

        $this->assertSame(
            1,
            DB::table('equipment')
                ->where('asset_tag', $payload['asset_tag'])
                ->count()
        );
    }

    public function test_invalid_equipment_status_is_rejected(): void
    {
        $this->authenticateUser('lab_staff');

        $payload = $this->equipmentPayload();

        $payload['status'] = 'invalid';

        $response = $this->postJson('/api/equipment', $payload);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Invalid equipment status',
        ]);

        $this->assertDatabaseMissing('equipment', [
            'asset_tag' => $payload['asset_tag'],
        ]);
    }

    public function test_invalid_equipment_condition_is_rejected(): void
    {
        $this->authenticateUser('department_lead');

        $payload = $this->equipmentPayload();

        $payload['equipment_condition'] = 'invalid';

        $response = $this->postJson('/api/equipment', $payload);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Invalid equipment condition',
        ]);

        $this->assertDatabaseMissing('equipment', [
            'asset_tag' => $payload['asset_tag'],
        ]);
    }

    public function test_borrower_cannot_create_equipment(): void
    {
        $this->authenticateUser('borrower');

        $payload = $this->equipmentPayload();

        $this->postJson('/api/equipment', $payload)
            ->assertForbidden();

        $this->assertDatabaseMissing('equipment', [
            'asset_tag' => $payload['asset_tag'],
        ]);
    }

    public function test_borrower_cannot_update_equipment(): void
    {
        $this->authenticateUser('borrower');

        $payload = $this->equipmentPayload();

        $id = DB::table('equipment')->insertGetId($payload);

        $this->putJson("/api/equipment/{$id}", [
            ...$payload,
            'name' => 'Unauthorized modification',
        ])->assertForbidden();

        $this->assertDatabaseHas('equipment', [
            'id' => $id,
            ...$payload,
        ]);
    }

    public function test_borrower_cannot_delete_equipment(): void
    {
        $this->authenticateUser('borrower');

        $payload = $this->equipmentPayload();

        $id = DB::table('equipment')->insertGetId($payload);

        $this->deleteJson("/api/equipment/{$id}")
            ->assertForbidden();

        $this->assertDatabaseHas('equipment', [
            'id' => $id,
            ...$payload,
        ]);
    }

    /**
     * Verify the complete equipment management lifecycle operates
     * independently of Express forwarding while using the shared
     * integration database.
     */
    #[DataProvider('staffProvider')]
    public function test_native_equipment_management_with_bridge_disabled(
        string $role
    ): void {
        $this->authenticateUser($role);

        $bridgeEnabled = config('auth_bridge.enabled');

        try {
            config(['auth_bridge.enabled' => false]);

            Http::preventStrayRequests();
            Http::fake();

            $payload = $this->equipmentPayload();

            // Create equipment through native Laravel.
            $creation = $this->postJson('/api/equipment', $payload);

            $creation->assertCreated();

            $equipmentId = $creation->json('equipmentId');

            $this->assertIsInt($equipmentId);

            $this->assertDatabaseHas('equipment', [
                'id' => $equipmentId,
                ...$payload,
            ]);

            // Modify equipment through native Laravel.
            $updated = [
                ...$payload,
                'name' => 'Updated Native Integration Camera',
                'location' => 'Native Testing Room 202',
                'status' => 'maintenance',
                'equipment_condition' => 'damaged',
            ];

            $this->putJson(
                "/api/equipment/{$equipmentId}",
                $updated
            )->assertOk()->assertExactJson([
                'message' => 'Equipment updated successfully',
            ]);

            $this->assertDatabaseHas('equipment', [
                'id' => $equipmentId,
                ...$updated,
            ]);

            // Simulate an unrelated edit using outdated form values.
            $this->putJson("/api/equipment/{$equipmentId}", [
                ...$payload,
                'name' => 'Updated Native Integration Camera',
                'location' => 'Native Testing Room 303',
                'preserve_status' => true,
                'preserve_condition' => true,
            ])->assertOk();

            $this->assertDatabaseHas('equipment', [
                'id' => $equipmentId,
                'location' => 'Native Testing Room 303',
                'status' => 'maintenance',
                'equipment_condition' => 'damaged',
            ]);

            // Verify native inventory reflects the persisted values.
            $inventory = $this->call(
                'GET',
                '/api/equipment',
                [],
                [],
                [],
                ['HTTP_ACCEPT' => 'application/json'],
                ''
            );

            $inventory->assertOk();

            $inventory->assertJsonFragment([
                'id' => $equipmentId,
                'location' => 'Native Testing Room 303',
                'status' => 'maintenance',
                'equipment_condition' => 'damaged',
            ]);

            // Delete equipment without Express communication.
            $this->call(
                'DELETE',
                "/api/equipment/{$equipmentId}",
                [],
                [],
                [],
                ['HTTP_ACCEPT' => 'application/json'],
                ''
            )->assertOk()->assertExactJson([
                'message' => 'Equipment deleted successfully',
            ]);

            $this->assertDatabaseMissing('equipment', [
                'id' => $equipmentId,
            ]);

            Http::assertNothingSent();
        } finally {
            config(['auth_bridge.enabled' => $bridgeEnabled]);
        }
    }
}
