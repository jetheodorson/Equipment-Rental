<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Database\QueryException;
use Symfony\Component\Process\Process;

use Tests\TestCase;

class DatabaseBaselineTest extends TestCase
{

    /**
     * Restrict historical baseline verification to the original
     * migration independently of subsequent Laravel migrations.
     */
    private const BASELINE_MIGRATION =
        'database/migrations/2026_12_19_044708_establish_equipment_rental_baseline.php';

    /**
     * Verify database isolation before each baseline test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedTestDatabase();
    }

    /**
     * Reproduce the historical Express database schema using
     * the original SQL migration files and migration ledger.
     */
    private function createLegacyDatabase(): void
    {
        $this->assertIsolatedTestDatabase();

        $directory = base_path('tests/Fixtures/legacy-migrations');

        $this->assertDirectoryExists($directory);

        $expectedFiles = [
            '001_initial.sql',
            '002_create_users.sql',
            '003_create_equipment.sql',
            '004_create_loans.sql',
            '005_add_admin_user.sql',
            '009_add_return_condition_notes.sql',
            '010_add_equipment_location.sql',
            '011_change_loan_due_date.sql',
        ];

        $files = glob($directory . '/*.sql');

        $this->assertNotFalse($files);

        sort($files, SORT_STRING);

        // Reject missing or unexpected historical migrations.
        $this->assertSame(
            $expectedFiles,
            array_map('basename', $files),
            'Historical Express migration files do not match the baseline.'
        );

        // Reproduce the original Express migration ledger.
        DB::statement(<<<'SQL'
            CREATE TABLE schema_migrations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                filename VARCHAR(255) NOT NULL UNIQUE,
                applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
            SQL);

        $pdo = DB::connection()->getPdo();

        foreach ($files as $file) {
            $filename = basename($file);
            $sql = file_get_contents($file);

            $this->assertNotFalse(
                $sql,
                "Unable to read historical migration: {$filename}"
            );

            $this->assertNotSame(
                '',
                trim($sql),
                "Empty historical migration: {$filename}"
            );

            // Migration 009 contains two independent ALTER TABLE statements.
            // Execute them separately to preserve PDO compatibility.
            $statements = $filename === '009_add_return_condition_notes.sql'
                ? explode(';', $sql, 2)
                : [$sql];

            if ($filename === '009_add_return_condition_notes.sql') {
                $this->assertCount(
                    2,
                    $statements,
                    'Expected two SQL statements in historical migration 009.'
                );
            }

            foreach ($statements as $sqlStatement) {
                $sqlStatement = trim($sqlStatement);

                $this->assertNotSame(
                    '',
                    $sqlStatement,
                    "Empty SQL statement in historical migration: {$filename}"
                );

                $statement = $pdo->query($sqlStatement);

                $this->assertNotFalse(
                    $statement,
                    "Historical migration failed: {$filename}"
                );

                $statement->closeCursor();
            }

            // Record completion only after successful execution.
            DB::table('schema_migrations')->insert([
                'filename' => $filename,
            ]);
        }
    }

    /**
     * Populate the historical Express schema with representative
     * application records for data preservation testing.
     */
    private function createLegacyApplicationData(): void
    {
        $this->assertIsolatedTestDatabase();

        // Preserve representative user roles and account states.
        DB::table('users')->insert([
            [
                'id' => 101,
                'name' => 'Test Borrower',
                'email' => 'borrower@example.test',
                'password_hash' => password_hash('test-password', PASSWORD_BCRYPT),
                'role' => 'borrower',
                'is_active' => true,
            ],
            [
                'id' => 102,
                'name' => 'Test Lab Staff',
                'email' => 'staff@example.test',
                'password_hash' => password_hash('test-password', PASSWORD_BCRYPT),
                'role' => 'lab_staff',
                'is_active' => true,
            ],
            [
                'id' => 103,
                'name' => 'Test Department Lead',
                'email' => 'lead@example.test',
                'password_hash' => password_hash('test-password', PASSWORD_BCRYPT),
                'role' => 'department_lead',
                'is_active' => true,
            ],
            [
                'id' => 104,
                'name' => 'Inactive Borrower',
                'email' => 'inactive@example.test',
                'password_hash' => password_hash('test-password', PASSWORD_BCRYPT),
                'role' => 'borrower',
                'is_active' => false,
            ],
        ]);

        // Preserve equipment inventory and availability states.
        DB::table('equipment')->insert([
            [
                'id' => 201,
                'name' => 'Cordless Drill',
                'asset_tag' => 'TEST-DRILL-001',
                'description' => 'Historical active loan equipment.',
                'location' => 'Storage Room A',
                'status' => 'checked_out',
                'equipment_condition' => 'good',
            ],
            [
                'id' => 202,
                'name' => 'Digital Multimeter',
                'asset_tag' => 'TEST-METER-001',
                'description' => 'Historical returned equipment.',
                'location' => 'Storage Room B',
                'status' => 'available',
                'equipment_condition' => 'excellent',
            ],
            [
                'id' => 203,
                'name' => 'Circular Saw',
                'asset_tag' => 'TEST-SAW-001',
                'description' => null,
                'location' => null,
                'status' => 'maintenance',
                'equipment_condition' => 'damaged',
            ],
        ]);

        // Preserve active and completed loan transactions.
        DB::table('loans')->insert([
            [
                'id' => 301,
                'borrower_id' => 101,
                'equipment_id' => 201,
                'checkout_date' => '2026-01-10 09:30:00',
                'due_date' => '2026-01-17',
                'return_date' => null,
                'return_condition' => null,
                'return_condition_notes' => null,
            ],
            [
                'id' => 302,
                'borrower_id' => 101,
                'equipment_id' => 202,
                'checkout_date' => '2025-12-01 10:00:00',
                'due_date' => '2025-12-08',
                'return_date' => '2025-12-05 14:45:00',
                'return_condition' => 'working',
                'return_condition_notes' => 'Returned in working condition.',
            ],
        ]);
    }

    /**
     * Capture historical application data for exact
     * before-and-after migration comparisons.
     */
    private function captureLegacyDatabaseSnapshot(): array
    {
        $tables = [
            'app_setup',
            'schema_migrations',
            'users',
            'equipment',
            'loans',
        ];

        $snapshot = [];

        foreach ($tables as $table) {
            $snapshot[$table] = DB::table($table)
                ->orderBy('id')
                ->get()
                ->map(static fn (object $record): array => (array) $record)
                ->all();
        }

        return $snapshot;
    }

    /**
     * Verify that an incompatible historical database is rejected
     * without registering the baseline or modifying existing records.
     */
    private function assertBaselineAdoptionRejected(
        string $expectedMessage
    ): void {
        $migration = '2026_12_19_044708_establish_equipment_rental_baseline';

        $before = $this->captureLegacyDatabaseSnapshot();

        try {
            $this->artisan('migrate', ['--path' => [self::BASELINE_MIGRATION]])->assertExitCode(0);

            $this->fail(
                'Laravel unexpectedly accepted an incompatible database.'
            );
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString(
                $expectedMessage,
                $exception->getMessage()
            );
        }

        $this->assertDatabaseMissing('migrations', [
            'migration' => $migration,
        ]);

        $this->assertSame(
            $before,
            $this->captureLegacyDatabaseSnapshot(),
            'Failed adoption modified historical application data.'
        );
    }

    /**
     * Confirm that baseline testing is restricted to
     * the dedicated MySQL testing environment.
     */
    public function test_baseline_database_is_isolated(): void
    {
        $this->assertSame(
            'equipment_rental_test',
            config('database.connections.mysql.database')
        );
    }

    /**
     * Verify that Laravel can establish the complete baseline
     * on an empty, isolated MySQL database.
     */
    public function test_fresh_installation_creates_baseline_schema(): void
    {
        $this->resetIsolatedTestDatabase();

        $tables = [
            'app_setup',
            'schema_migrations',
            'users',
            'equipment',
            'loans',
        ];

        $migration = '2026_12_19_044708_establish_equipment_rental_baseline';

        // Require an empty testing database before installation.
        $this->assertSame(
            0,
            DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
                ->count(),
            'Fresh installation testing requires an empty database.'
        );

        // Execute the Laravel baseline migration.
        $this->artisan('migrate', ['--path' => [self::BASELINE_MIGRATION]])
            ->assertExitCode(0);

        // Verify all application tables exist and contain no data.
        foreach ($tables as $table) {
            $this->assertTrue(
                Schema::hasTable($table),
                "Missing baseline table: {$table}"
            );

            $this->assertDatabaseCount($table, 0);
        }

        // Verify Laravel recorded the baseline successfully.
        $this->assertTrue(Schema::hasTable('migrations'));

        $this->assertDatabaseHas('migrations', [
            'migration' => $migration,
        ]);

        $this->assertDatabaseCount('migrations', 1);

        // Verify repeated execution does not duplicate migrations.
        $this->artisan('migrate', ['--path' => [self::BASELINE_MIGRATION]])
            ->assertExitCode(0);

        $this->assertDatabaseCount('migrations', 1);

        $this->assertDatabaseCount('schema_migrations', 0);
    }

    /**
     * Verify that the original Express SQL migrations independently
     * produce the expected historical database schema.
     */
    public function test_legacy_express_schema_can_be_created(): void
    {
        $this->resetIsolatedTestDatabase();
        $this->createLegacyDatabase();

        $tables = [
            'app_setup',
            'schema_migrations',
            'users',
            'equipment',
            'loans',
        ];

        // Verify all historical application tables exist.
        foreach ($tables as $table) {
            $this->assertTrue(
                Schema::hasTable($table),
                "Missing historical table: {$table}"
            );
        }

        // Verify all eight historical migrations were recorded.
        $this->assertDatabaseCount('schema_migrations', 8);

        // Verify Laravel has not adopted the database.
        $this->assertFalse(Schema::hasTable('migrations'));

        // Verify historical migrations do not provision application data.
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('equipment', 0);
        $this->assertDatabaseCount('loans', 0);

        // Verify migration 009 added return condition notes.
        $this->assertTrue(
            Schema::hasColumn('loans', 'return_condition_notes')
        );

        // Verify migration 010 added equipment locations.
        $this->assertTrue(
            Schema::hasColumn('equipment', 'location')
        );

        // Verify migration 011 converted due dates to calendar dates.
        $this->assertSame(
            'date',
            Schema::getColumnType('loans', 'due_date')
        );
    }

    /**
     * Verify representative historical application data
     * before testing Laravel database adoption.
     */
    public function test_legacy_application_data_can_be_created(): void
    {
        $this->resetIsolatedTestDatabase();
        $this->createLegacyDatabase();
        $this->createLegacyApplicationData();

        $snapshot = $this->captureLegacyDatabaseSnapshot();

        // Verify historical record counts.
        $this->assertCount(0, $snapshot['app_setup']);
        $this->assertCount(8, $snapshot['schema_migrations']);
        $this->assertCount(4, $snapshot['users']);
        $this->assertCount(3, $snapshot['equipment']);
        $this->assertCount(2, $snapshot['loans']);

        // Verify the active loan retains its generated equipment ID.
        $this->assertDatabaseHas('loans', [
            'id' => 301,
            'borrower_id' => 101,
            'equipment_id' => 201,
            'active_equipment_id' => 201,
            'return_date' => null,
        ]);

        // Verify returned equipment no longer has an active loan ID.
        $this->assertDatabaseHas('loans', [
            'id' => 302,
            'equipment_id' => 202,
            'active_equipment_id' => null,
            'return_condition' => 'working',
        ]);

        // Verify inactive accounts retain their account state.
        $this->assertDatabaseHas('users', [
            'id' => 104,
            'is_active' => false,
        ]);

        // Verify repeated snapshots produce identical results.
        $this->assertSame(
            $snapshot,
            $this->captureLegacyDatabaseSnapshot()
        );

        // Confirm Laravel has not adopted the database.
        $this->assertFalse(Schema::hasTable('migrations'));
    }

    /**
     * Verify Laravel can adopt an existing Express database
     * without modifying historical application records.
     */
    public function test_existing_database_is_adopted_without_data_loss(): void
    {
        $this->resetIsolatedTestDatabase();
        $this->createLegacyDatabase();
        $this->createLegacyApplicationData();

        $migration = '2026_12_19_044708_establish_equipment_rental_baseline';

        // Confirm Laravel has not previously adopted the database.
        $this->assertFalse(Schema::hasTable('migrations'));

        // Capture every historical record before adoption.
        $before = $this->captureLegacyDatabaseSnapshot();

        // Execute the Laravel baseline adoption.
        $this->artisan('migrate', ['--path' => [self::BASELINE_MIGRATION]])
            ->assertExitCode(0);

        // Verify Laravel registered the baseline successfully.
        $this->assertTrue(Schema::hasTable('migrations'));

        $this->assertDatabaseHas('migrations', [
            'migration' => $migration,
        ]);

        $this->assertDatabaseCount('migrations', 1);

        // Verify every historical record remains unchanged.
        $after = $this->captureLegacyDatabaseSnapshot();

        $this->assertSame(
            $before,
            $after,
            'Laravel adoption modified historical application data.'
        );

        // Verify repeated execution does not modify existing data.
        $this->artisan('migrate', ['--path' => [self::BASELINE_MIGRATION]])
            ->assertExitCode(0);

        $this->assertDatabaseCount('migrations', 1);

        $this->assertSame(
            $before,
            $this->captureLegacyDatabaseSnapshot(),
            'Repeated migration modified historical application data.'
        );
    }

    /**
     * Verify Laravel rejects an incomplete historical schema
     * without modifying remaining application records.
     */
    public function test_incomplete_database_is_rejected_without_data_loss(): void
    {
        $this->resetIsolatedTestDatabase();
        $this->createLegacyDatabase();
        $this->createLegacyApplicationData();

        $migration = '2026_12_19_044708_establish_equipment_rental_baseline';

        // Capture historical records before introducing schema damage.
        $before = $this->captureLegacyDatabaseSnapshot();

        // Simulate an incomplete historical installation.
        Schema::drop('app_setup');

        $this->assertFalse(Schema::hasTable('app_setup'));

        unset($before['app_setup']);

        try {
            $this->artisan('migrate', ['--path' => [self::BASELINE_MIGRATION]])->assertExitCode(0);

            $this->fail(
                'Laravel unexpectedly accepted an incomplete database.'
            );
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString(
                'Incomplete Equipment Rental database schema detected.',
                $exception->getMessage()
            );
        }

        // Verify Laravel did not recreate the missing table.
        $this->assertFalse(Schema::hasTable('app_setup'));

        // Verify the failed baseline was not registered.
        $this->assertDatabaseMissing('migrations', [
            'migration' => $migration,
        ]);

        // Verify all remaining historical records are unchanged.
        foreach ($before as $table => $records) {
            $actual = DB::table($table)
                ->orderBy('id')
                ->get()
                ->map(static fn (object $record): array => (array) $record)
                ->all();

            $this->assertSame(
                $records,
                $actual,
                "Failed adoption modified records in {$table}."
            );
        }
    }

    /**
     * Reject databases missing historical migration records.
     */
    public function test_missing_historical_migration_is_rejected(): void
    {
        $this->resetIsolatedTestDatabase();
        $this->createLegacyDatabase();
        $this->createLegacyApplicationData();

        DB::table('schema_migrations')
            ->where('filename', '011_change_loan_due_date.sql')
            ->delete();

        $this->assertDatabaseCount('schema_migrations', 7);

        $this->assertBaselineAdoptionRejected(
            'Missing historical migrations: 011_change_loan_due_date.sql'
        );
    }

    /**
     * Reject databases containing unknown historical migrations.
     */
    public function test_unexpected_historical_migration_is_rejected(): void
    {
        $this->resetIsolatedTestDatabase();
        $this->createLegacyDatabase();
        $this->createLegacyApplicationData();

        DB::table('schema_migrations')->insert([
            'filename' => '999_unexpected_migration.sql',
        ]);

        $this->assertDatabaseCount('schema_migrations', 9);

        $this->assertBaselineAdoptionRejected(
            'Unexpected historical migrations: 999_unexpected_migration.sql'
        );
    }

    /**
     * Reject databases containing duplicate historical migrations.
     */
    public function test_duplicate_historical_migration_is_rejected(): void
    {
        $this->resetIsolatedTestDatabase();
        $this->createLegacyDatabase();
        $this->createLegacyApplicationData();

        // Simulate a damaged migration ledger.
        DB::statement(
            'ALTER TABLE schema_migrations DROP INDEX filename'
        );

        DB::table('schema_migrations')->insert([
            'filename' => '001_initial.sql',
        ]);

        $this->assertDatabaseCount('schema_migrations', 9);

        $this->assertBaselineAdoptionRejected(
            'Duplicate historical migration records detected.'
        );
    }

    /**
     * Define incompatible historical database structures
     * and their expected validation errors.
     */
    public static function incompatibleSchemaProvider(): array
    {
        return [
            'missing column' => [
                'ALTER TABLE equipment DROP COLUMN location',
                'Missing columns in equipment: location',
            ],

            'unexpected column' => [
                'ALTER TABLE users ADD COLUMN legacy_code VARCHAR(50) NULL',
                'Unexpected columns in users: legacy_code',
            ],

            'incorrect column length' => [
                'ALTER TABLE users MODIFY COLUMN name VARCHAR(200) NOT NULL',
                'Column type mismatch for users.name',
            ],

            'incorrect nullability' => [
                'ALTER TABLE users MODIFY COLUMN name VARCHAR(100) NULL',
                'Nullability mismatch for users.name',
            ],

            'incorrect default value' => [
                'ALTER TABLE users ALTER COLUMN is_active SET DEFAULT 0',
                'Default value mismatch for users.is_active',
            ],

            'missing secondary index' => [
                'ALTER TABLE equipment DROP INDEX idx_equipment_status',
                'Missing indexes in equipment: idx_equipment_status',
            ],

            'unexpected secondary index' => [
                'ALTER TABLE users ADD INDEX idx_unexpected_name (name)',
                'Unexpected indexes in users: idx_unexpected_name',
            ],

            'missing unique index' => [
                'ALTER TABLE users DROP INDEX email',
                'Missing indexes in users: email',
            ],

            'missing foreign key' => [
                'ALTER TABLE loans DROP FOREIGN KEY fk_loans_borrower',
                'Missing foreign keys in loans: fk_loans_borrower',
            ],

            'missing CHECK constraint' => [
                'ALTER TABLE loans DROP CHECK chk_loans_due_date',
                'Missing CHECK constraints in loans: chk_loans_due_date',
            ],

            'disabled CHECK constraint' => [
                'ALTER TABLE loans ALTER CHECK chk_loans_return_date NOT ENFORCED',
                'CHECK enforcement mismatch for loans.chk_loans_return_date',
            ],

            'incorrect table collation' => [
                'ALTER TABLE equipment DEFAULT COLLATE utf8mb4_unicode_ci',
                'Collation mismatch for equipment',
            ],
        ];
    }

    /**
     * Verify incompatible historical schemas are rejected
     * without modifying remaining application records.
     */
    #[DataProvider('incompatibleSchemaProvider')]
    public function test_incompatible_schema_is_rejected(
        string $statement,
        string $expectedMessage
    ): void {
        $this->resetIsolatedTestDatabase();
        $this->createLegacyDatabase();
        $this->createLegacyApplicationData();

        // Introduce one controlled schema discrepancy.
        DB::statement($statement);

        // Verify safe rejection and historical data preservation.
        $this->assertBaselineAdoptionRejected($expectedMessage);
    }

    /**
     * Define database operations that must be rejected
     * by both fresh and adopted application schemas.
     */
    public static function constraintViolationProvider(): iterable
    {
        $scenarios = [
            'duplicate email' => [
                "UPDATE users SET email = 'borrower@example.test' WHERE id = 102",
                1062,
                'email',
            ],

            'duplicate asset tag' => [
                "UPDATE equipment SET asset_tag = 'TEST-DRILL-001' WHERE id = 202",
                1062,
                'asset_tag',
            ],

            'duplicate active equipment loan' => [
                "INSERT INTO loans
                    (borrower_id, equipment_id, checkout_date, due_date)
                VALUES
                    (101, 201, '2026-01-11 10:00:00', '2026-01-18')",
                1062,
                'uq_loans_active_equipment',
            ],

            'delete referenced borrower' => [
                'DELETE FROM users WHERE id = 101',
                1451,
                'fk_loans_borrower',
            ],

            'delete referenced equipment' => [
                'DELETE FROM equipment WHERE id = 201',
                1451,
                'fk_loans_equipment',
            ],

            'due date before checkout' => [
                "UPDATE loans SET due_date = '2026-01-09' WHERE id = 301",
                3819,
                'chk_loans_due_date',
            ],

            'return date before checkout' => [
                "UPDATE loans SET return_date = '2026-01-09 10:00:00'
                WHERE id = 301",
                3819,
                'chk_loans_return_date',
            ],
        ];

        foreach (['fresh', 'adopted'] as $installation) {
            foreach ($scenarios as $name => $scenario) {
                yield "{$installation}: {$name}" => [
                    $installation,
                    ...$scenario,
                ];
            }
        }
    }

    /**
     * Verify that MySQL enforces application constraints
     * without modifying records when an operation fails.
     */
    #[DataProvider('constraintViolationProvider')]
    public function test_database_constraints_are_enforced(
        string $installation,
        string $statement,
        int $expectedError,
        string $expectedConstraint
    ): void {
        $this->resetIsolatedTestDatabase();

        if ($installation === 'adopted') {
            $this->createLegacyDatabase();
            $this->createLegacyApplicationData();
        }

        $this->artisan('migrate', ['--path' => [self::BASELINE_MIGRATION]])
            ->assertExitCode(0);

        if ($installation === 'fresh') {
            $this->createLegacyApplicationData();
        }

        $before = $this->captureLegacyDatabaseSnapshot();

        try {
            DB::statement($statement);

            $this->fail(
                "MySQL failed to enforce {$expectedConstraint}."
            );
        } catch (QueryException $exception) {
            $this->assertSame(
                $expectedError,
                (int) $exception->errorInfo[1],
                'Unexpected MySQL error code.'
            );

            $this->assertStringContainsString(
                $expectedConstraint,
                $exception->errorInfo[2],
                'Unexpected database constraint violation.'
            );
        }

        $this->assertSame(
            $before,
            $this->captureLegacyDatabaseSnapshot(),
            'Rejected database operation modified application records.'
        );
    }

    /**
     * Provide both supported database installation paths.
     */
    public static function installationProvider(): array
    {
        return [
            'fresh installation' => ['fresh'],
            'adopted installation' => ['adopted'],
        ];
    }

    /**
     * Verify returned equipment can be checked out again
     * without losing the original loan history.
     */
    #[DataProvider('installationProvider')]
    public function test_returned_equipment_can_be_checked_out_again(
        string $installation
    ): void {
        $this->resetIsolatedTestDatabase();

        if ($installation === 'adopted') {
            $this->createLegacyDatabase();
            $this->createLegacyApplicationData();
        }

        $this->artisan('migrate', ['--path' => [self::BASELINE_MIGRATION]])
            ->assertExitCode(0);

        if ($installation === 'fresh') {
            $this->createLegacyApplicationData();
        }

        // Confirm the original loan is active.
        $this->assertDatabaseHas('loans', [
            'id' => 301,
            'equipment_id' => 201,
            'active_equipment_id' => 201,
            'return_date' => null,
        ]);

        // Return the equipment.
        DB::table('loans')
            ->where('id', 301)
            ->update([
                'return_date' => '2026-01-12 14:00:00',
                'return_condition' => 'working',
                'return_condition_notes' => 'Returned successfully.',
            ]);

        // Verify MySQL released the active equipment restriction.
        $this->assertDatabaseHas('loans', [
            'id' => 301,
            'active_equipment_id' => null,
            'return_date' => '2026-01-12 14:00:00',
        ]);

        // Check out the same equipment again.
        $newLoanId = DB::table('loans')->insertGetId([
            'borrower_id' => 101,
            'equipment_id' => 201,
            'checkout_date' => '2026-01-13 09:00:00',
            'due_date' => '2026-01-20',
        ]);

        // Verify the new loan is active.
        $this->assertDatabaseHas('loans', [
            'id' => $newLoanId,
            'equipment_id' => 201,
            'active_equipment_id' => 201,
            'return_date' => null,
        ]);

        // Verify the original loan history remains intact.
        $this->assertDatabaseHas('loans', [
            'id' => 301,
            'borrower_id' => 101,
            'equipment_id' => 201,
            'checkout_date' => '2026-01-10 09:30:00',
            'due_date' => '2026-01-17',
            'return_date' => '2026-01-12 14:00:00',
            'return_condition' => 'working',
            'return_condition_notes' => 'Returned successfully.',
            'active_equipment_id' => null,
        ]);

        $this->assertDatabaseCount('loans', 3);
    }

    /**
     * Verify concurrent checkout attempts cannot create
     * multiple active loans for the same equipment.
     */
    #[DataProvider('installationProvider')]
    public function test_concurrent_equipment_checkout_is_rejected(
        string $installation
    ): void {
        $this->resetIsolatedTestDatabase();

        if ($installation === 'adopted') {
            $this->createLegacyDatabase();
        }

        $this->artisan('migrate', ['--path' => [self::BASELINE_MIGRATION]])
            ->assertExitCode(0);

        $this->createLegacyApplicationData();

        // Equipment 202 has historical loans but no active loan.
        $this->assertDatabaseMissing('loans', [
            'active_equipment_id' => 202,
        ]);

        // Establish an independent checkout process.
        $script = <<<'PHP'
            $pdo = new PDO(
                'mysql:host=db_test;port=3306;dbname=equipment_rental_test',
                'laravel_test',
                getenv('DB_PASSWORD'),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            if ($pdo->query('SELECT DATABASE()')->fetchColumn()
                !== 'equipment_rental_test') {
                exit(2);
            }

            $pdo->exec('SET SESSION innodb_lock_wait_timeout = 15');

            try {
                $pdo->exec(
                    "INSERT INTO loans /* concurrent_checkout_test */
                        (borrower_id, equipment_id, checkout_date, due_date)
                    VALUES
                        (101, 202, '2026-02-01 10:00:01', '2026-02-08')"
                );

                echo 'UNEXPECTED_SUCCESS';
                exit(1);
            } catch (PDOException $exception) {
                if (
                    (int) $exception->errorInfo[1] === 1062
                    && str_contains(
                        $exception->getMessage(),
                        'uq_loans_active_equipment'
                    )
                ) {
                    echo 'DUPLICATE_REJECTED';
                    exit(0);
                }

                throw $exception;
            }
            PHP;

        $process = new Process([PHP_BINARY, '-r', $script]);
        $process->setTimeout(25);

        DB::beginTransaction();

        try {
            // Create the first loan without committing it.
            DB::table('loans')->insert([
                'borrower_id' => 101,
                'equipment_id' => 202,
                'checkout_date' => '2026-02-01 10:00:00',
                'due_date' => '2026-02-08',
            ]);

            // Start the competing checkout.
            $process->start();

            $deadline = microtime(true) + 10;
            $concurrentQueryDetected = false;

            // Confirm the competing INSERT has reached MySQL.
            while (microtime(true) < $deadline && $process->isRunning()) {
                $query = DB::selectOne(
                    "SELECT COUNT(*) AS active_queries
                    FROM information_schema.PROCESSLIST
                    WHERE ID <> CONNECTION_ID()
                    AND DB = DATABASE()
                    AND INFO LIKE ?",
                    ['INSERT INTO loans /* concurrent_checkout_test */%']
                );

                if ((int) $query->active_queries > 0) {
                    $concurrentQueryDetected = true;
                    break;
                }

                usleep(50000);
            }

            $this->assertTrue(
                $concurrentQueryDetected,
                'Competing checkout was not observed. '
                    . $process->getErrorOutput()
                    . $process->getOutput()
            );

            // Release the first transaction's database locks.
            DB::commit();

            $process->wait();

            $this->assertTrue(
                $process->isSuccessful(),
                $process->getErrorOutput() . $process->getOutput()
            );

            $this->assertSame(
                'DUPLICATE_REJECTED',
                trim($process->getOutput())
            );

            // Exactly one checkout must have succeeded.
            $this->assertSame(
                1,
                DB::table('loans')
                    ->where('active_equipment_id', 202)
                    ->count()
            );

            $this->assertDatabaseHas('loans', [
                'equipment_id' => 202,
                'checkout_date' => '2026-02-01 10:00:00',
                'return_date' => null,
            ]);

            $this->assertDatabaseCount('loans', 3);
        } finally {
            if ($process->isRunning()) {
                $process->stop();
            }

            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
    }

    /**
     * Verify baseline rollback cannot remove application tables
     * or destroy existing application records.
     */
    #[DataProvider('installationProvider')]
    public function test_baseline_rollback_preserves_application_data(
        string $installation
    ): void {
        $this->resetIsolatedTestDatabase();

        if ($installation === 'adopted') {
            $this->createLegacyDatabase();
            $this->createLegacyApplicationData();
        }

        $this->artisan('migrate', ['--path' => [self::BASELINE_MIGRATION]])
            ->assertExitCode(0);

        if ($installation === 'fresh') {
            $this->createLegacyApplicationData();
        }

        $migration = '2026_12_19_044708_establish_equipment_rental_baseline';

        // Capture application data before attempting rollback.
        $before = $this->captureLegacyDatabaseSnapshot();

        $this->assertDatabaseHas('migrations', [
            'migration' => $migration,
        ]);

        try {
            $this->artisan('migrate:rollback', [
                '--step' => 1,
            ])->assertExitCode(0);

            $this->fail(
                'Baseline rollback unexpectedly completed.'
            );
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString(
                'Automatic baseline rollback is disabled to protect application data.',
                $exception->getMessage()
            );
        }

        // Verify Laravel retained the baseline registration.
        $this->assertDatabaseHas('migrations', [
            'migration' => $migration,
        ]);

        $this->assertDatabaseCount('migrations', 1);

        // Verify all application tables remain intact.
        foreach (array_keys($before) as $table) {
            $this->assertTrue(
                Schema::hasTable($table),
                "Rollback removed application table: {$table}"
            );
        }

        // Verify every application record remains unchanged.
        $this->assertSame(
            $before,
            $this->captureLegacyDatabaseSnapshot(),
            'Baseline rollback modified application data.'
        );
    }

    /**
     * Verify subsequent Laravel migrations can execute and
     * roll back independently without damaging baseline data.
     */
    #[DataProvider('installationProvider')]
    public function test_subsequent_migration_can_be_rolled_back(
        string $installation
    ): void {
        $this->resetIsolatedTestDatabase();

        if ($installation === 'adopted') {
            $this->createLegacyDatabase();
            $this->createLegacyApplicationData();
        }

        $this->artisan('migrate', ['--path' => [self::BASELINE_MIGRATION]])
            ->assertExitCode(0);

        if ($installation === 'fresh') {
            $this->createLegacyApplicationData();
        }

        $baseline = '2026_12_19_044708_establish_equipment_rental_baseline';
        $fixture = '2026_12_20_000001_add_rollback_test_column';
        $path = 'tests/Fixtures/migrations';

        // Capture the original application data.
        $before = $this->captureLegacyDatabaseSnapshot();

        $this->assertDatabaseCount('migrations', 1);

        $this->assertFalse(
            Schema::hasColumn('equipment', 'rollback_test_column')
        );

        // Apply the isolated reversible migration.
        $this->artisan('migrate', [
            '--path' => [$path],
        ])->assertExitCode(0);

        $this->assertTrue(
            Schema::hasColumn('equipment', 'rollback_test_column')
        );

        $this->assertDatabaseHas('migrations', [
            'migration' => $fixture,
        ]);

        $this->assertDatabaseCount('migrations', 2);

        // Roll back only the test migration.
        $this->artisan('migrate:rollback', [
            '--path' => [$path],
            '--step' => 1,
        ])->assertExitCode(0);

        // Verify the temporary column was removed.
        $this->assertFalse(
            Schema::hasColumn('equipment', 'rollback_test_column')
        );

        // Verify the original baseline remains registered.
        $this->assertDatabaseHas('migrations', [
            'migration' => $baseline,
        ]);

        $this->assertDatabaseMissing('migrations', [
            'migration' => $fixture,
        ]);

        $this->assertDatabaseCount('migrations', 1);

        // Verify all original application data remains unchanged.
        $this->assertSame(
            $before,
            $this->captureLegacyDatabaseSnapshot(),
            'Reversible migration modified historical application data.'
        );
    }

    /**
     * Verify the complete Laravel migration sequence adopts an
     * existing Express database and adds replay protection storage
     * without modifying historical application data.
     */
    public function test_complete_migration_sequence_preserves_legacy_data(): void
    {
        $this->resetIsolatedTestDatabase();

        $this->createLegacyDatabase();
        $this->createLegacyApplicationData();

        $before = $this->captureLegacyDatabaseSnapshot();

        $this->assertFalse(
            Schema::hasTable('auth_bridge_nonces')
        );

        // Execute all Laravel migrations against the legacy schema.
        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();

        $this->assertTrue(
            Schema::hasTable('auth_bridge_nonces')
        );

        $this->assertDatabaseCount('auth_bridge_nonces', 0);

        $this->assertDatabaseHas('migrations', [
            'migration' =>
                '2026_12_19_044708_establish_equipment_rental_baseline',
        ]);

        $this->assertDatabaseHas('migrations', [
            'migration' =>
                '2026_12_27_023538_create_auth_bridge_nonces_table',
        ]);

        $this->assertDatabaseCount('schema_migrations', 8);

        // Verify every historical application record remains unchanged.
        $this->assertSame(
            $before,
            $this->captureLegacyDatabaseSnapshot(),
            'Complete Laravel migration modified legacy application data.'
        );

        // Verify repeated migration execution remains safe.
        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();

        $this->assertSame(
            $before,
            $this->captureLegacyDatabaseSnapshot(),
            'Repeated migration modified legacy application data.'
        );

        $this->assertDatabaseCount('auth_bridge_nonces', 0);
        $this->assertDatabaseCount('schema_migrations', 8);
    }
}