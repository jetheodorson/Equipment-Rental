<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\Loan;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class EquipmentManagementIntegrityTest extends EquipmentManagementTestCase
{
    /**
     * Capture complete equipment and loan records to verify
     * database preservation following rejected operations.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function databaseSnapshot(): array
    {
        $snapshot = [];

        foreach (['equipment', 'loans'] as $table) {
            $snapshot[$table] = DB::table($table)
                ->orderBy('id')
                ->get()
                ->map(static fn (object $row): array => (array) $row)
                ->all();
        }

        return $snapshot;
    }

    /**
     * Verify equipment and loan records remain unchanged.
     *
     * @param array<string, array<int, array<string, mixed>>> $snapshot
     */
    private function assertDatabasePreserved(array $snapshot): void
    {
        $this->assertSame(
            $snapshot,
            $this->databaseSnapshot()
        );

        Http::assertNothingSent();
    }

    /**
     * Create an active equipment loan using the existing
     * Eloquent factory and database-generated active identifier.
     */
    private function createActiveLoan(Equipment $equipment): Loan
    {
        return Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'return_date' => null,
        ])->refresh();
    }

    /**
     * Create a completed historical equipment loan.
     */
    private function createReturnedLoan(Equipment $equipment): Loan
    {
        return Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'checkout_date' => now()->subDays(10),
            'due_date' => now()->subDays(3)->toDateString(),
            'return_date' => now()->subDays(4),
            'return_condition' => 'good',
            'return_condition_notes' => 'Historical return record',
        ])->refresh();
    }

    /**
     * Verify duplicate asset tags cannot create additional
     * equipment records.
     */
    #[DataProvider('staffProvider')]
    public function test_creation_rejects_duplicate_asset_tags(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        Equipment::factory()->create([
            'asset_tag' => 'CAM-001',
        ]);

        $snapshot = $this->databaseSnapshot();

        $response = $this->createEquipment(
            $this->equipmentPayload()
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Asset tag already exists',
        ]);

        $this->assertDatabasePreserved($snapshot);
    }

    /**
     * Verify duplicate asset tags prevent all submitted equipment
     * modifications from being persisted.
     */
    #[DataProvider('staffProvider')]
    public function test_update_rejects_duplicate_asset_tags(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        Equipment::factory()->create([
            'asset_tag' => 'CAM-001',
        ]);

        $equipment = Equipment::factory()->create([
            'name' => 'Original Equipment',
            'asset_tag' => 'CAM-002',
            'location' => 'Room 101',
            'status' => 'available',
        ]);

        $snapshot = $this->databaseSnapshot();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'name' => 'Unauthorized Partial Modification',
                'asset_tag' => 'CAM-001',
                'location' => 'Room 999',
                'status' => 'retired',
                'equipment_condition' => 'damaged',
            ])
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Asset tag already exists',
        ]);

        $this->assertDatabasePreserved($snapshot);
    }

    /**
     * Verify equipment with an active loan cannot be deleted.
     */
    #[DataProvider('staffProvider')]
    public function test_deletion_rejects_active_equipment_loans(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'status' => 'checked_out',
        ]);

        $loan = $this->createActiveLoan($equipment);

        $this->assertSame(
            $equipment->id,
            $loan->active_equipment_id
        );

        $snapshot = $this->databaseSnapshot();

        $response = $this->deleteEquipment($equipment->id);

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Equipment has related records and cannot be deleted',
        ]);

        $this->assertDatabasePreserved($snapshot);
    }

    /**
     * Verify completed loan history permanently protects
     * associated equipment from deletion.
     */
    #[DataProvider('staffProvider')]
    public function test_deletion_rejects_returned_equipment_loans(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'status' => 'available',
        ]);

        $loan = $this->createReturnedLoan($equipment);

        $this->assertNull($loan->active_equipment_id);
        $this->assertNotNull($loan->return_date);

        $snapshot = $this->databaseSnapshot();

        $response = $this->deleteEquipment($equipment->id);

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Equipment has related records and cannot be deleted',
        ]);

        $this->assertDatabasePreserved($snapshot);
    }

    /**
     * Verify equipment with multiple historical loans and
     * an active loan cannot be deleted.
     */
    #[DataProvider('staffProvider')]
    public function test_deletion_preserves_complete_loan_history(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'status' => 'checked_out',
        ]);

        $this->createReturnedLoan($equipment);
        $this->createReturnedLoan($equipment);
        $this->createReturnedLoan($equipment);
        $this->createActiveLoan($equipment);

        $this->assertDatabaseCount('loans', 4);

        $snapshot = $this->databaseSnapshot();

        $response = $this->deleteEquipment($equipment->id);

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Equipment has related records and cannot be deleted',
        ]);

        $this->assertDatabasePreserved($snapshot);
    }

    /**
     * Provide explicit equipment status changes that conflict
     * with an existing active loan.
     *
     * @return array<string, array{UserRole, string}>
     */
    public static function conflictingStatusProvider(): array
    {
        $cases = [];

        foreach ([UserRole::LabStaff, UserRole::DepartmentLead] as $role) {
            foreach (['available', 'maintenance', 'retired'] as $status) {
                $cases["{$role->value} / {$status}"] = [
                    $role,
                    $status,
                ];
            }
        }

        return $cases;
    }

    /**
     * Verify active equipment loans prevent conflicting status
     * changes and partial equipment modifications.
     */
    #[DataProvider('conflictingStatusProvider')]
    public function test_active_loans_prevent_conflicting_status_changes(
        UserRole $role,
        string $status
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'name' => 'Checked Out Camera',
            'asset_tag' => 'ACTIVE-001',
            'location' => 'Room 101',
            'status' => 'checked_out',
            'equipment_condition' => 'good',
        ]);

        $this->createActiveLoan($equipment);

        $snapshot = $this->databaseSnapshot();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'name' => 'Attempted Modification',
                'asset_tag' => 'CHANGED-001',
                'location' => 'Room 999',
                'status' => $status,
                'equipment_condition' => 'damaged',
            ])
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Equipment status cannot be changed while an active loan exists.',
        ]);

        $this->assertDatabasePreserved($snapshot);
    }

    /**
     * Verify unrelated equipment modifications remain permissible
     * during an active loan when stored status is preserved.
     */
    #[DataProvider('staffProvider')]
    public function test_active_loans_allow_unrelated_equipment_updates(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'name' => 'Original Camera',
            'asset_tag' => 'ACTIVE-001',
            'location' => 'Room 101',
            'status' => 'checked_out',
        ]);

        $loan = $this->createActiveLoan($equipment);

        $originalLoan = $loan->getRawOriginal();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'name' => 'Updated Camera',
                'asset_tag' => 'ACTIVE-002',
                'location' => 'Room 305',
                'status' => 'checked_out',
                'preserve_status' => true,
            ])
        );

        $response->assertOk();

        $equipment->refresh();

        $this->assertSame('Updated Camera', $equipment->name);
        $this->assertSame('ACTIVE-002', $equipment->asset_tag);
        $this->assertSame('Room 305', $equipment->location);
        $this->assertSame('checked_out', $equipment->status);

        $this->assertSame(
            $originalLoan,
            $loan->refresh()->getRawOriginal()
        );

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 1);

        Http::assertNothingSent();
    }

    /**
     * Verify returned loan history does not prevent legitimate
     * equipment modifications or intentional status changes.
     */
    #[DataProvider('staffProvider')]
    public function test_returned_loans_allow_equipment_modifications(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'status' => 'available',
        ]);

        $loan = $this->createReturnedLoan($equipment);

        $originalLoan = $loan->getRawOriginal();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'status' => 'maintenance',
                'equipment_condition' => 'damaged',
            ])
        );

        $response->assertOk();

        $equipment->refresh();

        $this->assertSame('maintenance', $equipment->status);
        $this->assertSame('damaged', $equipment->equipment_condition);

        $this->assertSame(
            $originalLoan,
            $loan->refresh()->getRawOriginal()
        );

        $this->assertDatabaseCount('loans', 1);

        Http::assertNothingSent();
    }

    /**
     * Provide equipment persistence operations and their
     * corresponding Eloquent lifecycle events.
     *
     * @return array<string, array{string, string, string, string}>
     */
    public static function persistenceFailureProvider(): array
    {
        return [
            'Equipment creation' => [
                'POST',
                'creating',
                'created',
                'Failed to add equipment',
            ],
            'Equipment modification' => [
                'PUT',
                'updating',
                'updated',
                'Failed to update equipment',
            ],
            'Equipment deletion' => [
                'DELETE',
                'deleting',
                'deleted',
                'Failed to delete equipment',
            ],
        ];
    }

    /**
     * Execute the requested equipment persistence operation.
     */
    private function persistenceRequest(
        string $method,
        Equipment $equipment
    ): \Illuminate\Testing\TestResponse {
        return match ($method) {
            'POST' => $this->createEquipment(
                $this->equipmentPayload()
            ),
            'PUT' => $this->updateEquipment(
                $equipment->id,
                $this->equipmentPayload()
            ),
            'DELETE' => $this->deleteEquipment($equipment->id),
        };
    }

    /**
     * Verify canceled Eloquent persistence operations produce
     * sanitized errors without changing database records.
     */
    #[DataProvider('persistenceFailureProvider')]
    public function test_canceled_persistence_operations_are_rejected(
        string $method,
        string $beforeEvent,
        string $afterEvent,
        string $errorMessage
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'name' => 'Original Equipment',
            'asset_tag' => 'ORIGINAL-001',
        ]);

        $snapshot = $this->databaseSnapshot();

        $eventTriggered = false;

        Event::listen(
            "eloquent.{$beforeEvent}: ".Equipment::class,
            static function (Equipment $model) use (
                &$eventTriggered
            ): bool {
                $eventTriggered = true;

                return false;
            }
        );

        $response = $this->persistenceRequest($method, $equipment);

        $this->assertTrue(
            $eventTriggered,
            'The persistence cancellation event was not triggered.'
        );

        $response->assertStatus(500);

        $response->assertExactJson([
            'error' => $errorMessage,
        ]);

        $this->assertDatabasePreserved($snapshot);

        $this->assertSame(0, DB::transactionLevel());
    }

    /**
     * Verify an exception following a successful SQL operation
     * rolls back the entire equipment management transaction.
     */
    #[DataProvider('persistenceFailureProvider')]
    public function test_post_persistence_failures_trigger_transaction_rollback(
        string $method,
        string $beforeEvent,
        string $afterEvent,
        string $errorMessage
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'name' => 'Original Equipment',
            'asset_tag' => 'ORIGINAL-001',
            'location' => 'Room 101',
        ]);

        // Preserve unrelated equipment and historical loan records.
        $unrelated = Equipment::factory()->create([
            'asset_tag' => 'UNRELATED-001',
        ]);

        $this->createReturnedLoan($unrelated);

        $snapshot = $this->databaseSnapshot();

        $eventTriggered = false;
        $transactionActive = false;
        $mutationObserved = false;

        Event::listen(
            "eloquent.{$afterEvent}: ".Equipment::class,
            static function (Equipment $model) use (
                $method,
                &$eventTriggered,
                &$transactionActive,
                &$mutationObserved
            ): void {
                $eventTriggered = true;

                $transactionActive = DB::transactionLevel() > 0;

                // Confirm the SQL operation occurred before injecting
                // the simulated failure into the open transaction.
                $mutationObserved = match ($method) {
                    'POST', 'PUT' => DB::table('equipment')
                        ->where('id', $model->id)
                        ->where('asset_tag', 'CAM-001')
                        ->where('name', 'Digital Camera')
                        ->exists(),

                    'DELETE' => ! DB::table('equipment')
                        ->where('id', $model->id)
                        ->exists(),
                };

                throw new RuntimeException(
                    'Simulated internal equipment persistence failure.'
                );
            }
        );

        $response = $this->persistenceRequest($method, $equipment);

        $this->assertTrue(
            $eventTriggered,
            'The post-persistence event was not triggered.'
        );

        $this->assertTrue(
            $transactionActive,
            'The persistence operation was not inside a transaction.'
        );

        $this->assertTrue(
            $mutationObserved,
            'The expected SQL modification did not occur before failure.'
        );

        $response->assertStatus(500);

        $response->assertExactJson([
            'error' => $errorMessage,
        ]);

        $this->assertStringNotContainsString(
            'Simulated internal equipment persistence failure.',
            $response->getContent()
        );

        // Verify the transaction restored every original record.
        $this->assertDatabasePreserved($snapshot);

        $this->assertSame(0, DB::transactionLevel());
    }

    /**
     * Provide equipment SQL write operations and their expected
     * sanitized database failure responses.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function databaseFailureProvider(): array
    {
        return [
            'Equipment INSERT failure' => [
                'POST',
                '/^\s*insert\s+into\s+[`"]?equipment[`"]?\s/i',
                'Failed to add equipment',
            ],
            'Equipment UPDATE failure' => [
                'PUT',
                '/^\s*update\s+[`"]?equipment[`"]?\s/i',
                'Failed to update equipment',
            ],
            'Equipment DELETE failure' => [
                'DELETE',
                '/^\s*delete\s+from\s+[`"]?equipment[`"]?\s/i',
                'Failed to delete equipment',
            ],
        ];
    }

    /**
     * Verify unexpected equipment database failures produce
     * sanitized responses without exposing internal diagnostics
     * or committing partial database modifications.
     */
    #[DataProvider('databaseFailureProvider')]
    public function test_database_write_failures_are_sanitized(
        string $method,
        string $pattern,
        string $errorMessage
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'name' => 'Original Equipment',
            'asset_tag' => 'ORIGINAL-001',
        ]);

        $unrelated = Equipment::factory()->create([
            'asset_tag' => 'UNRELATED-001',
        ]);

        $this->createReturnedLoan($unrelated);

        $snapshot = $this->databaseSnapshot();

        $failureTriggered = false;

        DB::connection()->beforeExecuting(
            static function (string $query) use (
                $pattern,
                &$failureTriggered
            ): void {
                if (preg_match($pattern, $query) === 1) {
                    $failureTriggered = true;

                    throw new QueryException(
                        'mysql',
                        $query,
                        [],
                        new PDOException(
                            'Sensitive equipment management database diagnostics'
                        )
                    );
                }
            }
        );

        $response = $this->persistenceRequest(
            $method,
            $equipment
        );

        $this->assertTrue(
            $failureTriggered,
            'The expected equipment database failure did not occur.'
        );

        $response->assertStatus(500);

        $response->assertExactJson([
            'error' => $errorMessage,
        ]);

        foreach ([
            'Sensitive equipment management database diagnostics',
            'SQLSTATE',
            'insert into',
            'update `equipment`',
            'delete from',
            'equipment_rental_test',
            'laravel_test_password',
            'QueryException',
            'PDOException',
        ] as $diagnostic) {
            $this->assertStringNotContainsString(
                $diagnostic,
                $response->getContent()
            );
        }

        $this->assertDatabasePreserved($snapshot);

        $this->assertSame(0, DB::transactionLevel());
    }

    /**
     * Verify the MySQL foreign key restriction remains effective
     * if a related loan exists after the application-level
     * relationship check but before equipment deletion.
     */
    public function test_foreign_key_violation_returns_deletion_conflict(): void
    {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'asset_tag' => 'FK-001',
            'status' => 'available',
        ]);

        $snapshot = $this->databaseSnapshot();

        $loanInserted = false;

        Event::listen(
            'eloquent.deleting: '.Equipment::class,
            function (Equipment $model) use (&$loanInserted): void {
                // Insert a related record inside the open transaction
                // after the service has already checked loan history.
                $this->createReturnedLoan($model);

                $loanInserted = DB::table('loans')
                    ->where('equipment_id', $model->id)
                    ->exists();
            }
        );

        $response = $this->deleteEquipment($equipment->id);

        $this->assertTrue(
            $loanInserted,
            'The related loan was not inserted before deletion.'
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Equipment has related records and cannot be deleted',
        ]);

        // The foreign key violation must roll back the entire
        // transaction, including the injected loan record.
        $this->assertDatabasePreserved($snapshot);

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 0);

        $this->assertSame(0, DB::transactionLevel());

        Http::assertNothingSent();
    }

    /**
     * Provide equivalent asset tags that must remain unique
     * after normalization and database collation comparison.
     *
     * @return array<string, array{string}>
     */
    public static function equivalentAssetTagProvider(): array
    {
        return [
            'Leading whitespace' => ['  CAM-001'],
            'Trailing whitespace' => ['CAM-001  '],
            'Surrounding whitespace' => ['  CAM-001  '],
            'Unicode whitespace' => ["\u{00A0}CAM-001\u{FEFF}"],
            'Lowercase asset tag' => ['cam-001'],
            'Mixed case asset tag' => ['CaM-001'],
        ];
    }

    /**
     * Verify equivalent asset tags cannot bypass equipment
     * creation uniqueness requirements.
     */
    #[DataProvider('equivalentAssetTagProvider')]
    public function test_creation_rejects_equivalent_asset_tags(
        string $assetTag
    ): void {
        $this->authenticateUser();

        Equipment::factory()->create([
            'asset_tag' => 'CAM-001',
        ]);

        $snapshot = $this->databaseSnapshot();

        $response = $this->createEquipment(
            $this->equipmentPayload([
                'asset_tag' => $assetTag,
            ])
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Asset tag already exists',
        ]);

        $this->assertDatabasePreserved($snapshot);
    }

    /**
     * Verify equivalent asset tags cannot bypass equipment
     * modification uniqueness requirements.
     */
    #[DataProvider('equivalentAssetTagProvider')]
    public function test_update_rejects_equivalent_asset_tags(
        string $assetTag
    ): void {
        $this->authenticateUser();

        Equipment::factory()->create([
            'asset_tag' => 'CAM-001',
        ]);

        $equipment = Equipment::factory()->create([
            'asset_tag' => 'CAM-002',
        ]);

        $snapshot = $this->databaseSnapshot();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'asset_tag' => $assetTag,
            ])
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Asset tag already exists',
        ]);

        $this->assertDatabasePreserved($snapshot);
    }

    /**
     * Provide stored equipment statuses and their expected
     * inventory presentation while an active loan exists.
     *
     * @return array<string, array{string, string}>
     */
    public static function activeLoanStatusProvider(): array
    {
        return [
            'Available with active loan' => [
                'available', 'checked_out',
            ],
            'Checked out with active loan' => [
                'checked_out', 'checked_out',
            ],
            'Maintenance with active loan' => [
                'maintenance', 'maintenance',
            ],
            'Retired with active loan' => [
                'retired', 'retired',
            ],
        ];
    }

    /**
     * Verify unrelated staff edits preserve the stored equipment
     * status even when inventory displays a different status.
     */
    #[DataProvider('activeLoanStatusProvider')]
    public function test_unrelated_updates_preserve_stored_and_displayed_status(
        string $storedStatus,
        string $displayedStatus
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'name' => 'Original Camera',
            'asset_tag' => 'STATUS-001',
            'location' => 'Room 101',
            'status' => $storedStatus,
        ]);

        $loan = $this->createActiveLoan($equipment);

        $originalLoan = $loan->getRawOriginal();

        // Confirm the existing Story 1 inventory behavior.
        $inventory = $this->getInventory();

        $inventory->assertOk();
        $inventory->assertJsonCount(1);
        $inventory->assertJsonPath('0.id', $equipment->id);
        $inventory->assertJsonPath('0.status', $displayedStatus);

        // Simulate React submitting an unrelated location change.
        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'name' => 'Original Camera',
                'asset_tag' => 'STATUS-001',
                'location' => 'Room 305',
                'status' => $displayedStatus,
                'preserve_status' => true,
            ])
        );

        $response->assertOk();

        $equipment->refresh();

        $this->assertSame($storedStatus, $equipment->status);
        $this->assertSame('Room 305', $equipment->location);

        // Confirm inventory availability remains accurate.
        $inventory = $this->getInventory();

        $inventory->assertOk();
        $inventory->assertJsonCount(1);
        $inventory->assertJsonPath('0.status', $displayedStatus);
        $inventory->assertJsonPath('0.location', 'Room 305');

        $this->assertSame(
            $originalLoan,
            $loan->refresh()->getRawOriginal()
        );

        $this->assertDatabaseCount('loans', 1);

        Http::assertNothingSent();
    }

    /**
     * Verify overdue loans continue to prevent conflicting
     * equipment status changes until an actual return occurs.
     */
    #[DataProvider('staffProvider')]
    public function test_overdue_loans_prevent_conflicting_status_changes(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'status' => 'checked_out',
        ]);

        $loan = Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'checkout_date' => now()->subDays(14),
            'due_date' => now()->subDays(7)->toDateString(),
            'return_date' => null,
        ])->refresh();

        $this->assertTrue($loan->due_date->isPast());

        $this->assertSame(
            $equipment->id,
            $loan->active_equipment_id
        );

        $snapshot = $this->databaseSnapshot();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'status' => 'available',
            ])
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Equipment status cannot be changed while an active loan exists.',
        ]);

        $this->assertDatabasePreserved($snapshot);

        $this->getInventory()
            ->assertOk()
            ->assertJsonPath('0.status', 'checked_out');
    }

    /**
     * Verify overdue equipment cannot be deleted before return.
     */
    #[DataProvider('staffProvider')]
    public function test_overdue_loans_prevent_equipment_deletion(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $equipment = Equipment::factory()->create([
            'status' => 'checked_out',
        ]);

        Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'checkout_date' => now()->subDays(14),
            'due_date' => now()->subDays(7)->toDateString(),
            'return_date' => null,
        ]);

        $snapshot = $this->databaseSnapshot();

        $response = $this->deleteEquipment($equipment->id);

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Equipment has related records and cannot be deleted',
        ]);

        $this->assertDatabasePreserved($snapshot);
    }

    /**
     * Verify management operations on one equipment item preserve
     * unrelated active loans, completed loans, and equipment records.
     */
    #[DataProvider('staffProvider')]
    public function test_management_preserves_unrelated_equipment_and_loans(
        UserRole $role
    ): void {
        $this->authenticateUser($role);

        $activeEquipment = Equipment::factory()->create([
            'asset_tag' => 'ACTIVE-001',
            'status' => 'checked_out',
        ]);

        $historicalEquipment = Equipment::factory()->create([
            'asset_tag' => 'HISTORY-001',
            'status' => 'available',
        ]);

        $this->createActiveLoan($activeEquipment);
        $this->createReturnedLoan($historicalEquipment);
        $this->createReturnedLoan($historicalEquipment);

        $snapshot = $this->databaseSnapshot();

        // Complete an independent equipment management lifecycle.
        $creation = $this->createEquipment(
            $this->equipmentPayload()
        );

        $creation->assertCreated();

        $equipmentId = $creation->json('equipmentId');

        $this->updateEquipment(
            $equipmentId,
            $this->equipmentPayload([
                'status' => 'maintenance',
                'equipment_condition' => 'damaged',
            ])
        )->assertOk();

        $this->deleteEquipment($equipmentId)->assertOk();

        // All equipment and loans that existed before the lifecycle
        // must retain their original database values.
        $this->assertDatabasePreserved($snapshot);

        $this->assertDatabaseCount('equipment', 2);
        $this->assertDatabaseCount('loans', 3);
    }
}
