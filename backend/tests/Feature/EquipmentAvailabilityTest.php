<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EquipmentAvailabilityTest extends TestCase
{
    private User $borrower;

    /**
     * Prepare isolated inventory availability testing.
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

        $this->borrower = User::factory()->create([
            'role' => 'borrower',
            'is_active' => true,
        ]);

        $this->actingAs($this->borrower, 'web');
    }

    /**
     * Retrieve inventory through the native Laravel endpoint.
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
     * Create an active loan without changing equipment status.
     */
    private function createActiveLoan(Equipment $equipment): Loan
    {
        return Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'borrower_id' => $this->borrower->id,
            'return_date' => null,
        ]);
    }

    /**
     * Create a completed historical loan.
     */
    private function createReturnedLoan(Equipment $equipment): Loan
    {
        return Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'borrower_id' => $this->borrower->id,
            'checkout_date' => now()->subDays(14)->startOfSecond(),
            'due_date' => now()->subDays(7)->toDateString(),
            'return_date' => now()->subDays(8)->startOfSecond(),
            'return_condition' => 'good',
        ]);
    }

    /**
     * Define expected inventory statuses for every combination
     * of stored equipment status and active loan presence.
     *
     * @return array<string, array{string, bool, string}>
     */
    public static function availabilityProvider(): array
    {
        return [
            'available without active loan' => [
                'available',
                false,
                'available',
            ],
            'available with active loan' => [
                'available',
                true,
                'checked_out',
            ],
            'checked out without active loan' => [
                'checked_out',
                false,
                'checked_out',
            ],
            'checked out with active loan' => [
                'checked_out',
                true,
                'checked_out',
            ],
            'maintenance without active loan' => [
                'maintenance',
                false,
                'maintenance',
            ],
            'maintenance with active loan' => [
                'maintenance',
                true,
                'maintenance',
            ],
            'retired without active loan' => [
                'retired',
                false,
                'retired',
            ],
            'retired with active loan' => [
                'retired',
                true,
                'retired',
            ],
        ];
    }

    /**
     * Verify availability determination without modifying
     * the original equipment or active loan records.
     */
    #[DataProvider('availabilityProvider')]
    public function test_inventory_determines_equipment_availability(
        string $storedStatus,
        bool $hasActiveLoan,
        string $expectedStatus
    ): void {
        $equipment = Equipment::factory()->create([
            'status' => $storedStatus,
        ]);

        if ($hasActiveLoan) {
            $this->createActiveLoan($equipment);
        }

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonCount(1);

        $response->assertJsonPath('0.id', $equipment->id);
        $response->assertJsonPath('0.status', $expectedStatus);

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'status' => $storedStatus,
        ]);

        $this->assertSame(
            $hasActiveLoan ? 1 : 0,
            DB::table('loans')
                ->where('equipment_id', $equipment->id)
                ->whereNotNull('active_equipment_id')
                ->count()
        );

        Http::assertNothingSent();
    }

    /**
     * Historical loans must not prevent equipment availability.
     */
    public function test_returned_loans_do_not_block_availability(): void
    {
        $equipment = Equipment::factory()->create([
            'status' => 'available',
        ]);

        $loan = $this->createReturnedLoan($equipment);

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonPath('0.status', 'available');

        $this->assertDatabaseHas('loans', [
            'id' => $loan->id,
            'active_equipment_id' => null,
        ]);

        Http::assertNothingSent();
    }

    /**
     * Multiple completed loans must not duplicate inventory
     * records or incorrectly prevent availability.
     */
    public function test_multiple_historical_loans_preserve_availability(): void
    {
        $equipment = Equipment::factory()->create([
            'status' => 'available',
        ]);

        for ($index = 0; $index < 5; $index++) {
            $this->createReturnedLoan($equipment);
        }

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonCount(1);

        $response->assertJsonPath('0.status', 'available');

        $this->assertDatabaseCount('loans', 5);

        Http::assertNothingSent();
    }

    /**
     * Active loans must take precedence over completed history
     * when equipment is incorrectly marked available.
     */
    public function test_active_loan_blocks_availability_with_history(): void
    {
        $equipment = Equipment::factory()->create([
            'status' => 'available',
        ]);

        $this->createReturnedLoan($equipment);
        $this->createReturnedLoan($equipment);

        $activeLoan = $this->createActiveLoan($equipment);

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonCount(1);

        $response->assertJsonPath('0.status', 'checked_out');

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'status' => 'available',
        ]);

        $this->assertDatabaseHas('loans', [
            'id' => $activeLoan->id,
            'active_equipment_id' => $equipment->id,
        ]);

        $this->assertDatabaseCount('loans', 3);

        Http::assertNothingSent();
    }

    /**
     * Overdue loans remain active until equipment is returned.
     */
    public function test_overdue_loans_prevent_availability(): void
    {
        $equipment = Equipment::factory()->create([
            'status' => 'available',
        ]);

        Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'borrower_id' => $this->borrower->id,
            'checkout_date' => now()->subDays(14)->startOfSecond(),
            'due_date' => now()->subDays(7)->toDateString(),
            'return_date' => null,
        ]);

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonPath('0.status', 'checked_out');

        Http::assertNothingSent();
    }

    /**
     * Another borrower's active loan must prevent availability
     * without identifying the borrower.
     */
    public function test_other_borrowers_loans_prevent_availability(): void
    {
        $otherBorrower = User::factory()->create([
            'role' => 'borrower',
            'is_active' => true,
        ]);

        $equipment = Equipment::factory()->create([
            'status' => 'available',
        ]);

        Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'borrower_id' => $otherBorrower->id,
            'return_date' => null,
        ]);

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonPath('0.status', 'checked_out');

        $item = $response->json('0');

        $this->assertArrayNotHasKey('borrower_id', $item);
        $this->assertArrayNotHasKey('borrower', $item);
        $this->assertArrayNotHasKey('loans', $item);

        $this->assertStringNotContainsString(
            $otherBorrower->email,
            $response->getContent()
        );

        Http::assertNothingSent();
    }

    /**
     * Active loans must affect only their associated equipment.
     */
    public function test_availability_is_isolated_by_equipment(): void
    {
        $available = Equipment::factory()->create([
            'status' => 'available',
        ]);

        $borrowed = Equipment::factory()->create([
            'status' => 'available',
        ]);

        $maintenance = Equipment::factory()->create([
            'status' => 'maintenance',
        ]);

        $retired = Equipment::factory()->create([
            'status' => 'retired',
        ]);

        $this->createActiveLoan($borrowed);

        $response = $this->getInventory();

        $response->assertOk();

        $response->assertJsonCount(4);

        $inventory = collect($response->json())->keyBy('id');

        $this->assertSame(
            'available',
            $inventory[$available->id]['status']
        );

        $this->assertSame(
            'checked_out',
            $inventory[$borrowed->id]['status']
        );

        $this->assertSame(
            'maintenance',
            $inventory[$maintenance->id]['status']
        );

        $this->assertSame(
            'retired',
            $inventory[$retired->id]['status']
        );

        Http::assertNothingSent();
    }

    /**
     * Verify inventory reads never persist calculated statuses
     * or modify inconsistent database records.
     */
    public function test_calculated_availability_is_read_only(): void
    {
        $equipment = Equipment::factory()->create([
            'status' => 'available',
        ]);

        $loan = $this->createActiveLoan($equipment);

        $equipmentBefore = $equipment->refresh()->getRawOriginal();
        $loanBefore = $loan->refresh()->getRawOriginal();

        for ($index = 0; $index < 3; $index++) {
            $response = $this->getInventory();

            $response->assertOk();

            $response->assertJsonPath('0.status', 'checked_out');
        }

        $this->assertSame(
            $equipmentBefore,
            $equipment->refresh()->getRawOriginal()
        );

        $this->assertSame(
            $loanBefore,
            $loan->refresh()->getRawOriginal()
        );

        Http::assertNothingSent();
    }

    /**
     * Internal Eloquent availability attributes must never become
     * part of the public inventory response.
     */
    public function test_internal_availability_attributes_are_hidden(): void
    {
        $equipment = Equipment::factory()->create([
            'status' => 'available',
        ]);

        $this->createActiveLoan($equipment);

        $response = $this->getInventory();

        $response->assertOk();

        $item = $response->json('0');

        $this->assertCount(9, $item);

        foreach ([
            'has_active_loan',
            'active_equipment_id',
            'loans_exists',
            'loans_count',
            'loans',
            'borrower',
            'borrower_id',
            'loan_id',
            'checkout_date',
            'due_date',
            'return_date',
        ] as $attribute) {
            $this->assertArrayNotHasKey($attribute, $item);
        }

        Http::assertNothingSent();
    }

    /**
     * Provide different inventory sizes for query efficiency tests.
     *
     * @return array<string, array{int}>
     */
    public static function inventorySizeProvider(): array
    {
        return [
            'single equipment record' => [1],
            'ten equipment records' => [10],
            'fifty equipment records' => [50],
            'one hundred equipment records' => [100],
        ];
    }

    /**
     * Verify equipment retrieval and availability determination
     * execute together without Eloquent N+1 queries.
     */
    #[DataProvider('inventorySizeProvider')]
    public function test_inventory_avoids_n_plus_one_queries(
        int $inventorySize
    ): void {
        $equipment = Equipment::factory()
            ->count($inventorySize)
            ->create([
                'status' => 'available',
            ]);

        $expectedCheckedOut = 0;

        foreach ($equipment as $index => $item) {
            if ($index % 2 === 0) {
                $this->createActiveLoan($item);

                $expectedCheckedOut++;
            }
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $response = $this->getInventory();

            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $response->assertOk();

        $response->assertJsonCount($inventorySize);

        $inventory = collect($response->json());

        $this->assertSame(
            $expectedCheckedOut,
            $inventory->where('status', 'checked_out')->count()
        );

        $this->assertSame(
            $inventorySize - $expectedCheckedOut,
            $inventory->where('status', 'available')->count()
        );

        // Exclude unrelated authentication queries from inventory
        // query measurements.
        $inventoryQueries = collect($queries)->filter(
            static function (array $query): bool {
                return preg_match(
                    '/\b(?:from|join)\s+[`"]?(?:equipment|loans)[`"]?\b/i',
                    $query['query']
                ) === 1;
            }
        );

        $this->assertCount(
            1,
            $inventoryQueries,
            'Inventory and active loan retrieval must use one query.'
        );

        $inventoryQuery = $inventoryQueries->first()['query'];

        $this->assertStringContainsString(
            'exists',
            strtolower($inventoryQuery)
        );

        $this->assertStringContainsString(
            'active_equipment_id',
            strtolower($inventoryQuery)
        );

        Http::assertNothingSent();
    }
}
