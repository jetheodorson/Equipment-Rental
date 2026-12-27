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
use Symfony\Component\Process\Process;

class EquipmentManagementConcurrencyTest extends EquipmentManagementTestCase
{
    /**
     * Execute an independent MySQL transaction while a native
     * equipment management request attempts to acquire a lock.
     *
     * The independent process waits until MySQL observes the
     * competing Laravel query before committing its transaction.
     *
     * @param array<int, array{sql: string, bindings: array<int, mixed>}> $statements
     */
    private function runConcurrentTransaction(
        array $statements,
        callable $request,
        string $expectedQuery = 'equipment_lock'
    ): TestResponse {
        $this->assertIsolatedTestDatabase();

        $this->assertSame(0, DB::transactionLevel());

        // Identify the Laravel connection executing the competing request.
        $connectionId = (int) DB::selectOne(
            'SELECT CONNECTION_ID() AS connection_id',
            [],
            false
        )->connection_id;

        $script = <<<'PHP'
            $pdo = new PDO(
                'mysql:host=db_test;port=3306;dbname=equipment_rental_test',
                'laravel_test',
                getenv('DB_PASSWORD'),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );

            if ($pdo->query('SELECT DATABASE()')->fetchColumn()
                !== 'equipment_rental_test') {
                exit(2);
            }

            $pdo->exec('SET SESSION innodb_lock_wait_timeout = 15');

            $statements = json_decode(
                $argv[1],
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $connectionId = (int) $argv[2];
            $expectedQuery = $argv[3];

            try {
                $pdo->beginTransaction();

                // Execute the competing operation without committing.
                foreach ($statements as $statement) {
                    $query = $pdo->prepare($statement['sql']);

                    $query->execute($statement['bindings']);

                    $query->closeCursor();
                }

                // Signal that the independent transaction holds its locks.
                echo "LOCK_ACQUIRED\n";
                flush();

                $monitor = $pdo->prepare(
                    'SELECT INFO
                     FROM information_schema.PROCESSLIST
                     WHERE ID = ?
                     AND DB = DATABASE()'
                );

                $deadline = microtime(true) + 12;
                $detected = false;

                while (microtime(true) < $deadline) {
                    $monitor->execute([$connectionId]);

                    $query = $monitor->fetchColumn();

                    $monitor->closeCursor();

                    if (is_string($query)) {
                        $normalized = strtolower(
                            str_replace('`', '', $query)
                        );

                        $detected = match ($expectedQuery) {
                            'equipment_lock' =>
                                str_contains($normalized, 'from equipment')
                                && str_contains($normalized, 'for update'),

                            'equipment_insert' =>
                                str_contains($normalized, 'insert into equipment'),

                            'equipment_update' =>
                                str_contains($normalized, 'update equipment set'),

                            default => false,
                        };

                        if ($detected) {
                            break;
                        }
                    }

                    usleep(50000);
                }

                if (! $detected) {
                    $pdo->rollBack();

                    fwrite(
                        STDERR,
                        'The competing Laravel query was not observed.'
                    );

                    exit(3);
                }

                // Release locks only after observing the competing query.
                $pdo->commit();

                echo "COMPETING_QUERY_DETECTED\n";
                echo "TRANSACTION_COMMITTED\n";

                exit(0);
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $exception;
            }
            PHP;

        $process = new Process([
            PHP_BINARY,
            '-r',
            $script,
            json_encode($statements, JSON_THROW_ON_ERROR),
            (string) $connectionId,
            $expectedQuery,
        ]);

        $process->setTimeout(30);

        try {
            $process->start();

            $ready = $process->waitUntil(
                static function (string $type, string $output): bool {
                    return $type === Process::OUT
                        && str_contains($output, 'LOCK_ACQUIRED');
                }
            );

            $this->assertTrue(
                $ready,
                'The independent transaction did not acquire its locks. '
                    .$process->getErrorOutput()
                    .$process->getOutput()
            );

            // Execute the actual Laravel management endpoint.
            $response = $request();

            $process->wait();

            $this->assertTrue(
                $process->isSuccessful(),
                $process->getErrorOutput().$process->getOutput()
            );

            $this->assertStringContainsString(
                'COMPETING_QUERY_DETECTED',
                $process->getOutput()
            );

            $this->assertStringContainsString(
                'TRANSACTION_COMMITTED',
                $process->getOutput()
            );

            $this->assertSame(0, DB::transactionLevel());

            return $response;
        } finally {
            if ($process->isRunning()) {
                $process->stop();
            }

            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
    }

    /**
     * Build an independent checkout transaction using the existing
     * equipment locking and active loan creation sequence.
     *
     * @return array<int, array{sql: string, bindings: array<int, mixed>}>
     */
    private function checkoutStatements(
        Equipment $equipment,
        User $borrower
    ): array {
        return [
            [
                'sql' => 'SELECT id FROM equipment WHERE id = ? FOR UPDATE',
                'bindings' => [$equipment->id],
            ],
            [
                'sql' => 'SELECT id FROM users WHERE id = ? FOR UPDATE',
                'bindings' => [$borrower->id],
            ],
            [
                'sql' => 'INSERT INTO loans
                          (borrower_id, equipment_id, checkout_date, due_date)
                          VALUES (?, ?, NOW(), DATE_ADD(CURDATE(), INTERVAL 7 DAY))',
                'bindings' => [
                    $borrower->id,
                    $equipment->id,
                ],
            ],
            [
                'sql' => 'UPDATE equipment SET status = ? WHERE id = ?',
                'bindings' => [
                    'checked_out',
                    $equipment->id,
                ],
            ],
        ];
    }

    /**
     * Verify equipment modifications wait for concurrent checkout
     * and preserve the newly committed checked-out status.
     */
    public function test_concurrent_checkout_preserves_updated_status(): void
    {
        $this->authenticateUser();

        $borrower = User::factory()->create([
            'role' => UserRole::Borrower->value,
            'is_active' => true,
        ]);

        $equipment = Equipment::factory()->create([
            'name' => 'Digital Camera',
            'asset_tag' => 'CAM-001',
            'location' => 'Room 101',
            'status' => 'available',
        ]);

        // Simulate a staff member opening the form before checkout.
        $payload = $this->equipmentPayload([
            'location' => 'Room 305',
            'status' => 'available',
            'preserve_status' => true,
        ]);

        $response = $this->runConcurrentTransaction(
            $this->checkoutStatements($equipment, $borrower),
            fn (): TestResponse => $this->updateEquipment(
                $equipment->id,
                $payload
            )
        );

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Equipment updated successfully',
        ]);

        $equipment->refresh();

        // The unrelated modification must succeed without reversing
        // the checkout that committed while the request was waiting.
        $this->assertSame('Room 305', $equipment->location);
        $this->assertSame('checked_out', $equipment->status);

        $this->assertDatabaseHas('loans', [
            'borrower_id' => $borrower->id,
            'equipment_id' => $equipment->id,
            'active_equipment_id' => $equipment->id,
            'return_date' => null,
        ]);

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 1);

        $this->getInventory()
            ->assertOk()
            ->assertJsonPath('0.status', 'checked_out')
            ->assertJsonPath('0.location', 'Room 305');

        Http::assertNothingSent();
    }

    /**
     * Provide equipment statuses that conflict with a checkout
     * committed during an equipment modification request.
     *
     * @return array<string, array{string}>
     */
    public static function checkoutConflictProvider(): array
    {
        return [
            'Available' => ['available'],
            'Maintenance' => ['maintenance'],
            'Retired' => ['retired'],
        ];
    }

    /**
     * Verify concurrent checkout prevents conflicting equipment
     * status changes after the checkout transaction commits.
     */
    #[DataProvider('checkoutConflictProvider')]
    public function test_concurrent_checkout_rejects_conflicting_updates(
        string $status
    ): void {
        $this->authenticateUser();

        $borrower = User::factory()->create([
            'role' => UserRole::Borrower->value,
            'is_active' => true,
        ]);

        $equipment = Equipment::factory()->create([
            'name' => 'Original Camera',
            'asset_tag' => 'ORIGINAL-001',
            'description' => 'Original description',
            'location' => 'Room 101',
            'status' => 'available',
            'equipment_condition' => 'good',
        ]);

        $payload = $this->equipmentPayload([
            'name' => 'Conflicting Modification',
            'asset_tag' => 'CHANGED-001',
            'description' => 'Modified description',
            'location' => 'Room 999',
            'status' => $status,
            'equipment_condition' => 'damaged',
            'preserve_status' => false,
        ]);

        $response = $this->runConcurrentTransaction(
            $this->checkoutStatements($equipment, $borrower),
            fn (): TestResponse => $this->updateEquipment(
                $equipment->id,
                $payload
            )
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Equipment status cannot be changed while an active loan exists.',
        ]);

        $equipment->refresh();

        // The checkout must persist without any partial changes
        // from the rejected equipment management request.
        $this->assertSame('Original Camera', $equipment->name);
        $this->assertSame('ORIGINAL-001', $equipment->asset_tag);
        $this->assertSame('Original description', $equipment->description);
        $this->assertSame('Room 101', $equipment->location);
        $this->assertSame('checked_out', $equipment->status);
        $this->assertSame('good', $equipment->equipment_condition);

        $this->assertDatabaseHas('loans', [
            'borrower_id' => $borrower->id,
            'equipment_id' => $equipment->id,
            'active_equipment_id' => $equipment->id,
            'return_date' => null,
        ]);

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 1);

        $this->getInventory()
            ->assertOk()
            ->assertJsonPath('0.status', 'checked_out')
            ->assertJsonPath('0.location', 'Room 101');

        Http::assertNothingSent();
    }

    /**
     * Verify concurrent checkout prevents equipment deletion
     * after the active loan transaction commits.
     */
    public function test_concurrent_checkout_prevents_equipment_deletion(): void
    {
        $this->authenticateUser(UserRole::DepartmentLead);

        $borrower = User::factory()->create([
            'role' => UserRole::Borrower->value,
            'is_active' => true,
        ]);

        $equipment = Equipment::factory()->create([
            'name' => 'Checkout Camera',
            'asset_tag' => 'CHECKOUT-001',
            'location' => 'Room 101',
            'status' => 'available',
        ]);

        $response = $this->runConcurrentTransaction(
            $this->checkoutStatements($equipment, $borrower),
            fn (): TestResponse => $this->deleteEquipment(
                $equipment->id
            )
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Equipment has related records and cannot be deleted',
        ]);

        // The equipment and newly committed checkout must survive.
        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'name' => 'Checkout Camera',
            'asset_tag' => 'CHECKOUT-001',
            'location' => 'Room 101',
            'status' => 'checked_out',
        ]);

        $this->assertDatabaseHas('loans', [
            'borrower_id' => $borrower->id,
            'equipment_id' => $equipment->id,
            'active_equipment_id' => $equipment->id,
            'return_date' => null,
        ]);

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 1);

        $this->getInventory()
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $equipment->id)
            ->assertJsonPath('0.status', 'checked_out');

        Http::assertNothingSent();
    }

    /**
     * Build an independent equipment return transaction using
     * the existing Express loan locking and return sequence.
     *
     * @return array<int, array{sql: string, bindings: array<int, mixed>}>
     */
    private function returnStatements(
        Equipment $equipment,
        Loan $loan,
        string $returnCondition,
        string $equipmentStatus,
        ?string $equipmentCondition
    ): array {
        return [
            [
                'sql' => 'SELECT id FROM loans
                          WHERE id = ? AND return_date IS NULL
                          FOR UPDATE',
                'bindings' => [$loan->id],
            ],
            [
                'sql' => 'UPDATE equipment
                          SET status = ?,
                              equipment_condition = COALESCE(
                                  ?, equipment_condition
                              )
                          WHERE id = ?',
                'bindings' => [
                    $equipmentStatus,
                    $equipmentCondition,
                    $equipment->id,
                ],
            ],
            [
                'sql' => 'UPDATE loans
                          SET return_date = NOW(),
                              return_condition = ?,
                              return_condition_notes = ?
                          WHERE id = ? AND return_date IS NULL',
                'bindings' => [
                    $returnCondition,
                    'Concurrent equipment return',
                    $loan->id,
                ],
            ],
        ];
    }

    /**
     * Provide existing equipment return conditions and their
     * expected equipment status and condition outcomes.
     *
     * @return array<string, array{string, string, string|null, string}>
     */
    public static function concurrentReturnProvider(): array
    {
        return [
            'Excellent return' => [
                'excellent', 'available', 'excellent', 'excellent',
            ],
            'Good return' => [
                'good', 'available', 'good', 'good',
            ],
            'Fair return' => [
                'fair', 'available', 'fair', 'fair',
            ],
            'Poor return' => [
                'poor', 'maintenance', 'poor', 'poor',
            ],
            'Damaged return' => [
                'damaged', 'maintenance', 'damaged', 'damaged',
            ],
            'Working return' => [
                'working', 'available', null, 'good',
            ],
            'Missing parts return' => [
                'missing_parts', 'maintenance', null, 'good',
            ],
        ];
    }

    /**
     * Verify unrelated staff modifications cannot reverse equipment
     * status or condition changes committed by a concurrent return.
     */
    #[DataProvider('concurrentReturnProvider')]
    public function test_concurrent_return_preserves_status_and_condition(
        string $returnCondition,
        string $expectedStatus,
        ?string $returnEquipmentCondition,
        string $expectedCondition
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'name' => 'Digital Camera',
            'asset_tag' => 'CAM-001',
            'description' => 'Digital photography equipment',
            'location' => 'Room 101',
            'status' => 'checked_out',
            'equipment_condition' => 'good',
        ]);

        $loan = Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'checkout_date' => now()->subDays(2),
            'due_date' => now()->addDays(5)->toDateString(),
            'return_date' => null,
        ]);

        // Simulate a staff member opening the edit form before
        // another staff member completes the equipment return.
        $payload = $this->equipmentPayload([
            'location' => 'Room 305',
            'status' => 'checked_out',
            'equipment_condition' => 'good',
            'preserve_status' => true,
            'preserve_condition' => true,
        ]);

        $response = $this->runConcurrentTransaction(
            $this->returnStatements(
                $equipment,
                $loan,
                $returnCondition,
                $expectedStatus,
                $returnEquipmentCondition
            ),
            fn (): TestResponse => $this->updateEquipment(
                $equipment->id,
                $payload
            )
        );

        $response->assertOk();

        $equipment->refresh();
        $loan->refresh();

        // Confirm the concurrent return completed successfully.
        $this->assertNotNull($loan->return_date);
        $this->assertNull($loan->active_equipment_id);

        $this->assertSame(
            $returnCondition,
            $loan->return_condition
        );

        $this->assertSame(
            'Concurrent equipment return',
            $loan->return_condition_notes
        );

        // The unrelated location modification must succeed.
        $this->assertSame('Room 305', $equipment->location);

        // Preserve the equipment state established by the return.
        $this->assertSame(
            $expectedStatus,
            $equipment->status,
            'The concurrent return status was overwritten.'
        );

        $this->assertSame(
            $expectedCondition,
            $equipment->equipment_condition,
            'The concurrent return condition was overwritten.'
        );

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 1);

        $this->getInventory()
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.status', $expectedStatus)
            ->assertJsonPath(
                '0.equipment_condition',
                $expectedCondition
            )
            ->assertJsonPath('0.location', 'Room 305');

        Http::assertNothingSent();
    }

    /**
     * Build an independent equipment creation transaction
     * that reserves a unique asset tag before committing.
     *
     * @return array<int, array{sql: string, bindings: array<int, mixed>}>
     */
    private function equipmentInsertStatements(string $assetTag): array
    {
        return [
            [
                'sql' => 'INSERT INTO equipment
                          (name, asset_tag, description, location,
                           status, equipment_condition)
                          VALUES (?, ?, ?, ?, ?, ?)',
                'bindings' => [
                    'Concurrent Camera',
                    $assetTag,
                    'Created by independent transaction',
                    'Room 101',
                    'available',
                    'excellent',
                ],
            ],
        ];
    }

    /**
     * Verify concurrent equipment creation cannot bypass
     * the unique asset tag database constraint.
     */
    public function test_concurrent_creation_rejects_duplicate_asset_tag(): void
    {
        $this->authenticateUser();

        $payload = $this->equipmentPayload([
            'name' => 'Competing Camera',
            'asset_tag' => 'CONCURRENT-001',
            'location' => 'Room 999',
        ]);

        $response = $this->runConcurrentTransaction(
            $this->equipmentInsertStatements('CONCURRENT-001'),
            fn (): TestResponse => $this->createEquipment($payload),
            'equipment_insert'
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Asset tag already exists',
        ]);

        // Only the independently committed record may exist.
        $this->assertDatabaseCount('equipment', 1);

        $this->assertDatabaseHas('equipment', [
            'name' => 'Concurrent Camera',
            'asset_tag' => 'CONCURRENT-001',
            'description' => 'Created by independent transaction',
            'location' => 'Room 101',
            'status' => 'available',
            'equipment_condition' => 'excellent',
        ]);

        $this->assertDatabaseMissing('equipment', [
            'name' => 'Competing Camera',
        ]);

        $this->assertDatabaseCount('loans', 0);

        $this->getInventory()
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.asset_tag', 'CONCURRENT-001')
            ->assertJsonPath('0.location', 'Room 101');

        Http::assertNothingSent();
    }

    /**
     * Verify a concurrent equipment creation prevents an existing
     * record from being assigned the same asset tag.
     */
    public function test_concurrent_creation_rejects_duplicate_update(): void
    {
        $this->authenticateUser(UserRole::DepartmentLead);

        $equipment = Equipment::factory()->create([
            'name' => 'Original Equipment',
            'asset_tag' => 'ORIGINAL-001',
            'location' => 'Room 204',
            'status' => 'available',
            'equipment_condition' => 'good',
        ]);

        $equipment->refresh();

        $originalAttributes = $equipment->getRawOriginal();

        $payload = $this->equipmentPayload([
            'name' => 'Conflicting Modification',
            'asset_tag' => 'CONCURRENT-002',
            'location' => 'Room 999',
            'status' => 'retired',
            'equipment_condition' => 'damaged',
        ]);

        $response = $this->runConcurrentTransaction(
            $this->equipmentInsertStatements('CONCURRENT-002'),
            fn (): TestResponse => $this->updateEquipment(
                $equipment->id,
                $payload
            ),
            'equipment_update'
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Asset tag already exists',
        ]);

        // Verify the failed modification retained every original
        // equipment attribute, including database timestamps.
        $this->assertSame(
            $originalAttributes,
            $equipment->refresh()->getRawOriginal()
        );

        $this->assertDatabaseHas('equipment', [
            'name' => 'Concurrent Camera',
            'asset_tag' => 'CONCURRENT-002',
            'location' => 'Room 101',
        ]);

        $this->assertDatabaseCount('equipment', 2);
        $this->assertDatabaseCount('loans', 0);

        $this->getInventory()
            ->assertOk()
            ->assertJsonCount(2);

        Http::assertNothingSent();
    }

    /**
     * Verify equipment deletion remains prohibited when a
     * concurrent return converts an active loan into history.
     */
    public function test_concurrent_return_prevents_equipment_deletion(): void
    {
        $this->authenticateUser(UserRole::DepartmentLead);

        $equipment = Equipment::factory()->create([
            'name' => 'Returned Camera',
            'asset_tag' => 'RETURN-001',
            'status' => 'checked_out',
            'equipment_condition' => 'good',
        ]);

        $loan = Loan::factory()->create([
            'equipment_id' => $equipment->id,
            'checkout_date' => now()->subDays(3),
            'due_date' => now()->addDays(4)->toDateString(),
            'return_date' => null,
        ])->refresh();

        $originalBorrowerId = $loan->borrower_id;
        $originalCheckoutDate = $loan->getRawOriginal('checkout_date');
        $originalDueDate = $loan->getRawOriginal('due_date');

        $response = $this->runConcurrentTransaction(
            $this->returnStatements(
                $equipment,
                $loan,
                'damaged',
                'maintenance',
                'damaged'
            ),
            fn (): TestResponse => $this->deleteEquipment(
                $equipment->id
            )
        );

        $response->assertConflict();

        $response->assertExactJson([
            'error' => 'Equipment has related records and cannot be deleted',
        ]);

        $equipment->refresh();
        $loan->refresh();

        // Preserve the equipment state established by the return.
        $this->assertSame('maintenance', $equipment->status);
        $this->assertSame('damaged', $equipment->equipment_condition);

        // Preserve the original checkout and completed return.
        $this->assertSame($originalBorrowerId, $loan->borrower_id);

        $this->assertSame(
            $originalCheckoutDate,
            $loan->getRawOriginal('checkout_date')
        );

        $this->assertSame(
            $originalDueDate,
            $loan->getRawOriginal('due_date')
        );

        $this->assertSame($equipment->id, $loan->equipment_id);
        $this->assertNotNull($loan->return_date);
        $this->assertNull($loan->active_equipment_id);
        $this->assertSame('damaged', $loan->return_condition);

        $this->assertSame(
            'Concurrent equipment return',
            $loan->return_condition_notes
        );

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 1);

        $this->getInventory()
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.status', 'maintenance')
            ->assertJsonPath('0.equipment_condition', 'damaged');

        Http::assertNothingSent();
    }
}
