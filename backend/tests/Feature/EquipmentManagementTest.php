<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Equipment;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class EquipmentManagementTest extends EquipmentManagementTestCase
{
    /**
     * Verify authorized staff can create equipment using native
     * Laravel endpoints without Express communication.
     */
    #[DataProvider('staffProvider')]
    public function test_staff_can_create_equipment(UserRole $role): void
    {
        $this->authenticateUser($role);

        $payload = $this->equipmentPayload();

        $response = $this->createEquipment($payload);

        $response->assertCreated();

        $equipment = Equipment::query()->sole();

        $response->assertExactJson([
            'message' => 'Equipment added successfully',
            'equipmentId' => $equipment->id,
        ]);

        $this->assertIsInt($response->json('equipmentId'));

        $this->assertDatabaseHas('equipment', $payload);

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Verify creation defaults when optional attributes are omitted.
     */
    #[DataProvider('staffProvider')]
    public function test_creation_preserves_default_values(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $response = $this->createEquipment([
            'name' => 'Projector',
            'asset_tag' => 'PROJ-001',
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('equipment', [
            'id' => $response->json('equipmentId'),
            'name' => 'Projector',
            'asset_tag' => 'PROJ-001',
            'description' => null,
            'location' => null,
            'status' => 'available',
            'equipment_condition' => 'good',
        ]);

        Http::assertNothingSent();
    }

    /**
     * Verify authorized staff can explicitly select supported
     * statuses and conditions during equipment creation.
     */
    #[DataProvider('staffProvider')]
    public function test_creation_accepts_explicit_status_and_condition(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $payload = $this->equipmentPayload([
            'status' => 'maintenance',
            'equipment_condition' => 'damaged',
        ]);

        $response = $this->createEquipment($payload);

        $response->assertCreated();

        $this->assertDatabaseHas('equipment', $payload);

        Http::assertNothingSent();
    }

    /**
     * Verify authorized staff can modify equipment attributes.
     */
    #[DataProvider('staffProvider')]
    public function test_staff_can_update_equipment(UserRole $role): void
    {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'name' => 'Original Camera',
            'asset_tag' => 'OLD-001',
            'status' => 'available',
            'equipment_condition' => 'good',
        ]);

        $payload = $this->equipmentPayload([
            'name' => 'Updated Camera',
            'asset_tag' => 'NEW-001',
            'description' => 'Updated equipment description',
            'location' => 'Room 305',
            'status' => 'maintenance',
            'equipment_condition' => 'poor',
        ]);

        $response = $this->updateEquipment(
            $equipment->id,
            $payload
        );

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Equipment updated successfully',
        ]);

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            ...$payload,
        ]);

        $this->assertDatabaseMissing('equipment', [
            'asset_tag' => 'OLD-001',
        ]);

        $this->assertDatabaseCount('equipment', 1);

        Http::assertNothingSent();
    }

    /**
     * Verify unchanged equipment submissions remain successful.
     */
    #[DataProvider('staffProvider')]
    public function test_unchanged_equipment_update_succeeds(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $payload = $this->equipmentPayload();

        $equipment = Equipment::factory()->create($payload);

        $response = $this->updateEquipment(
            $equipment->id,
            $payload
        );

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Equipment updated successfully',
        ]);

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            ...$payload,
        ]);

        $this->assertDatabaseCount('equipment', 1);

        Http::assertNothingSent();
    }

    /**
     * Verify unrelated modifications retain the stored status
     * when React requests status preservation.
     */
    #[DataProvider('staffProvider')]
    public function test_update_preserves_existing_equipment_status(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'status' => 'maintenance',
            'location' => 'Room 101',
        ]);

        $payload = $this->equipmentPayload([
            'status' => 'available',
            'location' => 'Room 302',
            'preserve_status' => true,
        ]);

        $response = $this->updateEquipment(
            $equipment->id,
            $payload
        );

        $response->assertOk();

        $equipment->refresh();

        $this->assertSame('maintenance', $equipment->status);
        $this->assertSame('Room 302', $equipment->location);

        Http::assertNothingSent();
    }

    /**
     * Verify an explicit false preservation flag permits
     * intentional equipment status changes.
     */
    #[DataProvider('staffProvider')]
    public function test_false_preservation_flag_allows_status_change(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'status' => 'maintenance',
        ]);

        $payload = $this->equipmentPayload([
            'status' => 'retired',
            'preserve_status' => false,
        ]);

        $response = $this->updateEquipment(
            $equipment->id,
            $payload
        );

        $response->assertOk();

        $this->assertSame(
            'retired',
            $equipment->refresh()->status
        );

        Http::assertNothingSent();
    }

    /**
     * Verify optional equipment fields can be cleared.
     */
    #[DataProvider('staffProvider')]
    public function test_update_can_clear_optional_fields(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'description' => 'Existing description',
            'location' => 'Room 101',
        ]);

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'description' => '',
                'location' => '',
            ])
        );

        $response->assertOk();

        $equipment->refresh();

        $this->assertNull($equipment->description);
        $this->assertNull($equipment->location);

        Http::assertNothingSent();
    }

    /**
     * Verify modification of nonexistent equipment returns
     * the existing HTTP 404 error contract.
     */
    #[DataProvider('staffProvider')]
    public function test_update_rejects_missing_equipment(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $response = $this->updateEquipment(
            999999,
            $this->equipmentPayload()
        );

        $response->assertNotFound();

        $response->assertExactJson([
            'error' => 'Equipment not found',
        ]);

        $this->assertDatabaseCount('equipment', 0);

        Http::assertNothingSent();
    }

    /**
     * Verify authorized staff can delete equipment without
     * associated loan history.
     */
    #[DataProvider('staffProvider')]
    public function test_staff_can_delete_equipment(UserRole $role): void
    {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create();

        $response = $this->deleteEquipment($equipment->id);

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Equipment deleted successfully',
        ]);

        $this->assertDatabaseMissing('equipment', [
            'id' => $equipment->id,
        ]);

        $this->assertDatabaseCount('equipment', 0);

        Http::assertNothingSent();
    }

    /**
     * Verify deletion of nonexistent equipment returns
     * the existing HTTP 404 error contract.
     */
    #[DataProvider('staffProvider')]
    public function test_delete_rejects_missing_equipment(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $response = $this->deleteEquipment(999999);

        $response->assertNotFound();

        $response->assertExactJson([
            'error' => 'Equipment not found',
        ]);

        $this->assertDatabaseCount('equipment', 0);

        Http::assertNothingSent();
    }

    /**
     * Verify a complete equipment management lifecycle maintains
     * accurate inventory and preserves unrelated equipment.
     */
    #[DataProvider('staffProvider')]
    public function test_equipment_lifecycle_preserves_inventory_accuracy(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $existing = Equipment::factory()->create([
            'name' => 'Existing Laptop',
            'asset_tag' => 'LAP-001',
        ]);

        $existing->refresh();

        $originalAttributes = $existing->getRawOriginal();

        // Create equipment and verify inventory ordering.
        $creation = $this->createEquipment(
            $this->equipmentPayload()
        );

        $creation->assertCreated();

        $equipmentId = $creation->json('equipmentId');

        $inventory = $this->getInventory();

        $inventory->assertOk();
        $inventory->assertJsonCount(2);
        $inventory->assertJsonPath('0.id', $equipmentId);
        $inventory->assertJsonPath('0.status', 'available');
        $inventory->assertJsonPath('1.id', $existing->id);

        // Modify equipment and verify inventory reflects the change.
        $update = $this->updateEquipment(
            $equipmentId,
            $this->equipmentPayload([
                'name' => 'Updated Digital Camera',
                'status' => 'maintenance',
                'equipment_condition' => 'damaged',
            ])
        );

        $update->assertOk();

        $inventory = $this->getInventory();

        $inventory->assertOk();
        $inventory->assertJsonCount(2);
        $inventory->assertJsonPath('0.id', $equipmentId);
        $inventory->assertJsonPath('0.name', 'Updated Digital Camera');
        $inventory->assertJsonPath('0.status', 'maintenance');
        $inventory->assertJsonPath('0.equipment_condition', 'damaged');

        // Delete equipment and verify remaining inventory.
        $this->deleteEquipment($equipmentId)->assertOk();

        $inventory = $this->getInventory();

        $inventory->assertOk();
        $inventory->assertJsonCount(1);
        $inventory->assertJsonPath('0.id', $existing->id);

        // Verify unrelated equipment remains completely unchanged.
        $this->assertSame(
            $originalAttributes,
            $existing->refresh()->getRawOriginal()
        );

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Provide independent status and condition preservation
     * combinations, including omitted legacy request flags.
     *
     * @return array<string, array{array<string, bool>, string, string}>
     */
    public static function preservationFlagProvider(): array
    {
        return [
            'Both flags omitted' => [
                [],
                'available',
                'excellent',
            ],
            'Preserve status only' => [
                ['preserve_status' => true],
                'maintenance',
                'excellent',
            ],
            'Preserve condition only' => [
                ['preserve_condition' => true],
                'available',
                'damaged',
            ],
            'Preserve both attributes' => [
                [
                    'preserve_status' => true,
                    'preserve_condition' => true,
                ],
                'maintenance',
                'damaged',
            ],
            'Explicitly modify both attributes' => [
                [
                    'preserve_status' => false,
                    'preserve_condition' => false,
                ],
                'available',
                'excellent',
            ],
            'Preserve status and modify condition' => [
                [
                    'preserve_status' => true,
                    'preserve_condition' => false,
                ],
                'maintenance',
                'excellent',
            ],
            'Modify status and preserve condition' => [
                [
                    'preserve_status' => false,
                    'preserve_condition' => true,
                ],
                'available',
                'damaged',
            ],
            'Explicit false status flag only' => [
                ['preserve_status' => false],
                'available',
                'excellent',
            ],
            'Explicit false condition flag only' => [
                ['preserve_condition' => false],
                'available',
                'excellent',
            ],
        ];
    }

    /**
     * Verify status and condition preservation operate independently
     * while unrelated equipment attributes remain editable.
     *
     * @param array<string, bool> $flags
     */
    #[DataProvider('preservationFlagProvider')]
    public function test_status_and_condition_preservation_are_independent(
        array $flags,
        string $expectedStatus,
        string $expectedCondition
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'name' => 'Original Camera',
            'asset_tag' => 'CAM-001',
            'location' => 'Room 101',
            'status' => 'maintenance',
            'equipment_condition' => 'damaged',
        ]);

        $payload = $this->equipmentPayload([
            'name' => 'Updated Camera',
            'location' => 'Room 305',
            'status' => 'available',
            'equipment_condition' => 'excellent',
            ...$flags,
        ]);

        $response = $this->updateEquipment(
            $equipment->id,
            $payload
        );

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Equipment updated successfully',
        ]);

        $equipment->refresh();

        $this->assertSame('Updated Camera', $equipment->name);
        $this->assertSame('Room 305', $equipment->location);
        $this->assertSame($expectedStatus, $equipment->status);

        $this->assertSame(
            $expectedCondition,
            $equipment->equipment_condition
        );

        $this->getInventory()
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.status', $expectedStatus)
            ->assertJsonPath(
                '0.equipment_condition',
                $expectedCondition
            );

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Verify update-only preservation instructions cannot override
     * explicitly selected equipment creation attributes.
     */
    public function test_creation_ignores_preservation_instructions(): void
    {
        $this->authenticateUser();

        $response = $this->createEquipment(
            $this->equipmentPayload([
                'status' => 'maintenance',
                'equipment_condition' => 'damaged',
                'preserve_status' => true,
                'preserve_condition' => true,
            ])
        );

        $response->assertCreated();

        $this->assertDatabaseHas('equipment', [
            'id' => $response->json('equipmentId'),
            'status' => 'maintenance',
            'equipment_condition' => 'damaged',
        ]);

        $this->assertDatabaseCount('equipment', 1);

        Http::assertNothingSent();
    }
}
