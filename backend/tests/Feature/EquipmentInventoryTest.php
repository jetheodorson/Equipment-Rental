<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EquipmentInventoryTest extends TestCase
{
    /**
     * Prepare an isolated Laravel inventory testing environment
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
    private function authenticateUser(
        UserRole $role = UserRole::Borrower
    ): User {
        $user = User::factory()->create([
            'role' => $role->value,
            'is_active' => true,
        ]);

        $this->actingAs($user, 'web');

        return $user;
    }

    /**
     * Retrieve inventory using the existing React request contract.
     */
    private function getInventory(): TestResponse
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

    /**
     * Provide every recognized application role.
     *
     * @return array<string, array{UserRole}>
     */
    public static function roleProvider(): array
    {
        return [
            'Borrower' => [UserRole::Borrower],
            'Lab Staff' => [UserRole::LabStaff],
            'Department Lead' => [UserRole::DepartmentLead],
        ];
    }

    /**
     * Verify all recognized roles can retrieve native inventory
     * without communicating with Express.
     */
    #[DataProvider('roleProvider')]
    public function test_active_roles_can_retrieve_inventory(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'name' => 'Inventory Camera',
            'asset_tag' => 'INV-001',
            'status' => 'available',
        ]);

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonCount(1);

        $response->assertJsonPath('0.id', $equipment->id);
        $response->assertJsonPath('0.name', 'Inventory Camera');
        $response->assertJsonPath('0.asset_tag', 'INV-001');
        $response->assertJsonPath('0.status', 'available');

        Http::assertNothingSent();
    }

    /**
     * Preserve the existing empty JSON array response.
     */
    public function test_empty_inventory_returns_empty_json_array(): void
    {
        $this->authenticateUser();

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertExactJson([]);

        $this->assertSame('[]', $response->getContent());

        Http::assertNothingSent();
    }

    /**
     * Preserve the complete Express inventory response contract,
     * including field names, values, and database timestamps.
     */
    public function test_inventory_preserves_existing_api_response(): void
    {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'name' => 'Digital Camera',
            'asset_tag' => 'CAM-001',
            'description' => 'Digital photography equipment',
            'location' => 'Room 204',
            'status' => 'available',
            'equipment_condition' => 'excellent',
        ]);

        $equipment->refresh();

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertExactJson([
            [
                'id' => $equipment->id,
                'name' => 'Digital Camera',
                'asset_tag' => 'CAM-001',
                'description' => 'Digital photography equipment',
                'location' => 'Room 204',
                'status' => 'available',
                'equipment_condition' => 'excellent',
                'created_at' => $equipment->getRawOriginal('created_at'),
                'updated_at' => $equipment->getRawOriginal('updated_at'),
            ],
        ]);

        Http::assertNothingSent();
    }

    /**
     * Preserve JSON field types required by the React frontend.
     */
    public function test_inventory_preserves_response_data_types(): void
    {
        $this->authenticateUser();

        Equipment::factory()->create();

        $response = $this->getInventory();

        $response->assertOk();

        $item = $response->json('0');

        $this->assertIsArray($item);
        $this->assertCount(9, $item);

        $this->assertIsInt($item['id']);
        $this->assertIsString($item['name']);
        $this->assertIsString($item['asset_tag']);
        $this->assertIsString($item['description']);
        $this->assertIsString($item['location']);
        $this->assertIsString($item['status']);
        $this->assertIsString($item['equipment_condition']);
        $this->assertIsString($item['created_at']);
        $this->assertIsString($item['updated_at']);

        Http::assertNothingSent();
    }

    /**
     * Preserve nullable equipment descriptions and locations.
     */
    public function test_inventory_preserves_nullable_fields(): void
    {
        $this->authenticateUser();

        Equipment::factory()->create([
            'description' => null,
            'location' => null,
        ]);

        $response = $this->getInventory();

        $response->assertOk();

        $item = $response->json('0');

        $this->assertArrayHasKey('description', $item);
        $this->assertArrayHasKey('location', $item);

        $this->assertNull($item['description']);
        $this->assertNull($item['location']);

        Http::assertNothingSent();
    }

    /**
     * Preserve the MySQL timestamp format previously returned
     * by Express without timezone or ISO-8601 conversion.
     */
    public function test_inventory_preserves_mysql_timestamp_format(): void
    {
        $this->authenticateUser();

        Equipment::factory()->create([
            'created_at' => '2026-01-15 08:30:45',
            'updated_at' => '2026-02-20 14:25:30',
        ]);

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonPath(
            '0.created_at',
            '2026-01-15 08:30:45'
        );

        $response->assertJsonPath(
            '0.updated_at',
            '2026-02-20 14:25:30'
        );

        Http::assertNothingSent();
    }

    /**
     * Preserve descending equipment ID ordering.
     */
    public function test_inventory_is_ordered_by_descending_id(): void
    {
        $this->authenticateUser();

        $equipment = Equipment::factory()
            ->count(10)
            ->create();

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonCount(10);

        $expectedIds = $equipment
            ->pluck('id')
            ->sortDesc()
            ->values()
            ->all();

        $this->assertSame(
            $expectedIds,
            array_column($response->json(), 'id')
        );

        Http::assertNothingSent();
    }

    /**
     * Verify complete inventory retrieval without implicit
     * pagination, filtering, or duplicate records.
     */
    public function test_inventory_returns_all_equipment_records(): void
    {
        $this->authenticateUser();

        $equipment = Equipment::factory()
            ->count(50)
            ->create();

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonCount(50);

        $actualIds = array_column($response->json(), 'id');

        $this->assertCount(50, array_unique($actualIds));

        $this->assertEqualsCanonicalizing(
            $equipment->pluck('id')->all(),
            $actualIds
        );

        Http::assertNothingSent();
    }

    /**
     * Preserve searchable equipment text, including Unicode,
     * punctuation, and special characters.
     */
    public function test_inventory_preserves_searchable_text(): void
    {
        $this->authenticateUser();

        Equipment::factory()->create([
            'name' => 'Caméra numérique & Tripod',
            'asset_tag' => 'CAM-2026-001',
            'description' => 'Camera with 18-55mm lens & carrying case.',
            'location' => 'Building A - Room 204',
        ]);

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonPath(
            '0.name',
            'Caméra numérique & Tripod'
        );

        $response->assertJsonPath(
            '0.asset_tag',
            'CAM-2026-001'
        );

        $response->assertJsonPath(
            '0.description',
            'Camera with 18-55mm lens & carrying case.'
        );

        $response->assertJsonPath(
            '0.location',
            'Building A - Room 204'
        );

        Http::assertNothingSent();
    }

    /**
     * Verify repeated inventory retrieval leaves existing
     * equipment, user, and loan records unchanged.
     */
    public function test_inventory_retrieval_preserves_database_records(): void
    {
        $borrower = $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'status' => 'checked_out',
        ]);

        Equipment::factory()->create([
            'status' => 'available',
        ]);

        Loan::factory()->create([
            'borrower_id' => $borrower->id,
            'equipment_id' => $equipment->id,
        ]);

        $before = $this->databaseSnapshot();

        $this->getInventory()->assertOk();
        $this->getInventory()->assertOk();
        $this->getInventory()->assertOk();

        $this->assertSame(
            $before,
            $this->databaseSnapshot()
        );

        Http::assertNothingSent();
    }

    /**
     * Capture complete application records for read-only
     * inventory verification.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function databaseSnapshot(): array
    {
        $snapshot = [];

        foreach (['users', 'equipment', 'loans'] as $table) {
            $snapshot[$table] = DB::table($table)
                ->orderBy('id')
                ->get()
                ->map(static fn (object $record): array => (array) $record)
                ->all();
        }

        return $snapshot;
    }
}
