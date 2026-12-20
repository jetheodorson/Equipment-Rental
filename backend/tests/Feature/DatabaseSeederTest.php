<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\EquipmentSeeder;
use Database\Seeders\LoanSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\MySqlConnection;
use Mockery;
use Illuminate\Database\Events\QueryExecuted;

class DatabaseSeederTest extends TestCase
{
    /**
     * Prepare a clean, isolated MySQL database before each test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedTestDatabase();

        $this->resetTestDatabase();

        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();
    }

    /**
     * Remove known application tables in dependency order.
     */
    private function resetTestDatabase(): void
    {
        // Reconfirm isolation immediately before destructive operations.
        $this->assertIsolatedTestDatabase();

        $tables = [
            'loans',
            'equipment',
            'users',
            'schema_migrations',
            'app_setup',
            'migrations',
        ];

        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }

    /**
     * Capture all application records directly from MySQL,
     * including identifiers, timestamps, and protected attributes.
     */
    private function captureApplicationData(): array
    {
        $snapshot = [];

        foreach (['users', 'equipment', 'loans'] as $table) {
            $snapshot[$table] = DB::table($table)
                ->orderBy('id')
                ->get()
                ->map(fn ($record) => (array) $record)
                ->all();
        }

        return $snapshot;
    }

    /**
     * Verify migrations prepare an empty application database.
     */
    public function test_database_is_empty_before_seeding(): void
    {
        $this->assertIsolatedTestDatabase();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('equipment', 0);
        $this->assertDatabaseCount('loans', 0);
    }

    /**
     * Verify the central seeder creates all demonstration records.
     */
    public function test_database_seeder_creates_expected_records(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('equipment', 10);
        $this->assertDatabaseCount('loans', 6);
    }

    /**
     * Verify all original development accounts and assigned roles.
     */
    public function test_seeded_users_have_expected_attributes_and_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $expectedUsers = [
            ['Admin', 'admin@example.com', 'department_lead'],
            ['Staff', 'staff@example.com', 'lab_staff'],
            ['Borrower1', 'borrower1@example.com', 'borrower'],
            ['Borrower2', 'borrower2@example.com', 'borrower'],
            ['Borrower3', 'borrower3@example.com', 'borrower'],
        ];

        foreach ($expectedUsers as [$name, $email, $role]) {
            $this->assertDatabaseHas('users', [
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'is_active' => true,
            ]);
        }

        $this->assertDatabaseCount('users', 5);

        $this->assertSame(1, User::where('role', 'department_lead')->count());
        $this->assertSame(1, User::where('role', 'lab_staff')->count());
        $this->assertSame(3, User::where('role', 'borrower')->count());
    }

    /**
     * Verify development passwords are securely hashed and
     * compatible with the existing authentication configuration.
     */
    public function test_seeded_user_passwords_are_securely_hashed(): void
    {
        $this->seed(DatabaseSeeder::class);

        $users = User::all();

        $this->assertCount(5, $users);

        foreach ($users as $user) {
            $this->assertNotSame('password', $user->password_hash);

            $this->assertTrue(
                Hash::check('password', $user->password_hash)
            );

            $this->assertFalse(
                Hash::check('IncorrectPassword123!', $user->password_hash)
            );

            $this->assertSame(
                'password_hash',
                $user->getAuthPasswordName()
            );

            $this->assertSame(
                $user->password_hash,
                $user->getAuthPassword()
            );
        }
    }

    /**
     * Verify seeded passwords remain hidden during serialization.
     */
    public function test_seeded_users_hide_sensitive_password_attributes(): void
    {
        $this->seed(DatabaseSeeder::class);

        $users = User::all();

        $this->assertCount(5, $users);

        foreach ($users as $user) {
            $this->assertArrayNotHasKey(
                'password_hash',
                $user->toArray()
            );

            $this->assertStringNotContainsString(
                'password_hash',
                $user->toJson()
            );

            $this->assertStringNotContainsString(
                $user->password_hash,
                $user->toJson()
            );
        }
    }

    /**
     * Verify all original equipment records and asset tags.
     */
    public function test_seeded_equipment_has_expected_inventory_records(): void
    {
        $this->seed(DatabaseSeeder::class);

        $expectedEquipment = [
            'EQ-001' => 'Dell Latitude 5420',
            'EQ-002' => 'Canon EOS Rebel T7',
            'EQ-003' => 'Epson PowerLite Projector',
            'EQ-004' => 'Logitech C920 Webcam',
            'EQ-005' => 'HP EliteDisplay Monitor',
            'EQ-006' => 'Blue Yeti Microphone',
            'EQ-007' => 'Lenovo ThinkPad T14',
            'EQ-008' => 'Sony WH-1000XM4 Headphones',
            'EQ-009' => 'Wacom Intuos Drawing Tablet',
            'EQ-010' => 'Samsung Galaxy Tab S7',
        ];

        $this->assertDatabaseCount('equipment', 10);

        foreach ($expectedEquipment as $assetTag => $name) {
            $equipment = Equipment::where('asset_tag', $assetTag)
                ->firstOrFail();

            $this->assertSame($name, $equipment->name);
            $this->assertSame($assetTag, $equipment->asset_tag);
            $this->assertNotEmpty($equipment->description);
        }
    }

    /**
     * Verify equipment locations and original physical conditions.
     */
    public function test_seeded_equipment_has_expected_locations_and_conditions(): void
    {
        $this->seed(DatabaseSeeder::class);

        $expectedAttributes = [
            'EQ-001' => ['Computer Lab A', 'excellent'],
            'EQ-002' => ['Media Lab', 'good'],
            'EQ-003' => ['Equipment Storage A', 'good'],
            'EQ-004' => ['Computer Lab B', 'excellent'],
            'EQ-005' => ['Computer Lab A', 'fair'],
            'EQ-006' => ['Media Lab', 'good'],
            'EQ-007' => ['Maintenance Room', 'poor'],
            'EQ-008' => ['Media Lab', 'excellent'],
            'EQ-009' => ['Design Lab', 'good'],
            'EQ-010' => ['Retired Equipment Storage', 'damaged'],
        ];

        foreach ($expectedAttributes as $assetTag => [$location, $condition]) {
            $this->assertDatabaseHas('equipment', [
                'asset_tag' => $assetTag,
                'location' => $location,
                'equipment_condition' => $condition,
            ]);
        }
    }

    /**
     * Verify equipment availability after demonstration loans
     * have been created.
     */
    public function test_seeded_equipment_has_expected_availability_statuses(): void
    {
        $this->seed(DatabaseSeeder::class);

        $expectedStatuses = [
            'EQ-001' => 'checked_out',
            'EQ-002' => 'checked_out',
            'EQ-003' => 'checked_out',
            'EQ-004' => 'checked_out',
            'EQ-005' => 'available',
            'EQ-006' => 'available',
            'EQ-007' => 'maintenance',
            'EQ-008' => 'available',
            'EQ-009' => 'available',
            'EQ-010' => 'retired',
        ];

        foreach ($expectedStatuses as $assetTag => $status) {
            $this->assertDatabaseHas('equipment', [
                'asset_tag' => $assetTag,
                'status' => $status,
            ]);
        }

        $this->assertSame(4, Equipment::where('status', 'checked_out')->count());
        $this->assertSame(4, Equipment::where('status', 'available')->count());
        $this->assertSame(1, Equipment::where('status', 'maintenance')->count());
        $this->assertSame(1, Equipment::where('status', 'retired')->count());
    }

    /**
     * Verify both original overdue demonstration loans.
     */
    public function test_seeded_overdue_loans_have_expected_attributes(): void
    {
        $this->freezeTime();

        $this->seed(DatabaseSeeder::class);

        $expectedLoans = [
            ['EQ-001', 30, 20],
            ['EQ-002', 15, 7],
        ];

        $overdueLoans = Loan::query()
            ->whereNull('return_date')
            ->where('due_date', '<', now()->toDateString())
            ->get();

        $this->assertCount(2, $overdueLoans);

        foreach ($expectedLoans as [$assetTag, $checkoutDays, $dueDays]) {
            $equipment = Equipment::where('asset_tag', $assetTag)
                ->firstOrFail();

            $loan = Loan::where('equipment_id', $equipment->id)
                ->firstOrFail();

            $this->assertSame(
                'borrower1@example.com',
                $loan->borrower->email
            );

            $this->assertSame(
                now()->subDays($checkoutDays)->toDateTimeString(),
                $loan->checkout_date->toDateTimeString()
            );

            $this->assertSame(
                now()->subDays($dueDays)->toDateString(),
                $loan->due_date->toDateString()
            );

            $this->assertNull($loan->return_date);
            $this->assertNull($loan->return_condition);
            $this->assertNull($loan->return_condition_notes);
            $this->assertSame('checked_out', $equipment->status);
            $this->assertSame($equipment->id, $loan->active_equipment_id);
        }
    }

    /**
     * Verify active demonstration loans that are not overdue.
     */
    public function test_seeded_active_loans_have_expected_attributes(): void
    {
        $this->freezeTime();

        $this->seed(DatabaseSeeder::class);

        $expectedLoans = [
            ['EQ-003', 'borrower2@example.com', 2, 5],
            ['EQ-004', 'borrower3@example.com', 4, 3],
        ];

        $activeLoans = Loan::query()
            ->whereNull('return_date')
            ->where('due_date', '>=', now()->toDateString())
            ->get();

        $this->assertCount(2, $activeLoans);

        foreach ($expectedLoans as [$assetTag, $email, $checkoutDays, $dueDays]) {
            $equipment = Equipment::where('asset_tag', $assetTag)
                ->firstOrFail();

            $loan = Loan::where('equipment_id', $equipment->id)
                ->firstOrFail();

            $this->assertSame($email, $loan->borrower->email);

            $this->assertSame(
                now()->subDays($checkoutDays)->toDateTimeString(),
                $loan->checkout_date->toDateTimeString()
            );

            $this->assertSame(
                now()->addDays($dueDays)->toDateString(),
                $loan->due_date->toDateString()
            );

            $this->assertNull($loan->return_date);
            $this->assertNull($loan->return_condition);
            $this->assertNull($loan->return_condition_notes);
            $this->assertSame('checked_out', $equipment->status);
            $this->assertSame($equipment->id, $loan->active_equipment_id);
        }
    }

    /**
     * Verify returned demonstration loans and historical return details.
     */
    public function test_seeded_returned_loans_have_expected_attributes(): void
    {
        $this->freezeTime();

        $this->seed(DatabaseSeeder::class);

        $expectedLoans = [
            [
                'EQ-005',
                'borrower2@example.com',
                21,
                14,
                16,
                'working',
                'Returned in working condition.',
            ],
            [
                'EQ-006',
                'borrower3@example.com',
                14,
                7,
                8,
                'good',
                'All accessories included.',
            ],
        ];

        $this->assertSame(
            2,
            Loan::whereNotNull('return_date')->count()
        );

        foreach ($expectedLoans as [
            $assetTag,
            $email,
            $checkoutDays,
            $dueDays,
            $returnDays,
            $condition,
            $notes,
        ]) {
            $equipment = Equipment::where('asset_tag', $assetTag)
                ->firstOrFail();

            $loan = Loan::where('equipment_id', $equipment->id)
                ->firstOrFail();

            $this->assertSame($email, $loan->borrower->email);

            $this->assertSame(
                now()->subDays($checkoutDays)->toDateTimeString(),
                $loan->checkout_date->toDateTimeString()
            );

            $this->assertSame(
                now()->subDays($dueDays)->toDateString(),
                $loan->due_date->toDateString()
            );

            $this->assertNotNull($loan->return_date);

            $this->assertSame(
                now()->subDays($returnDays)->toDateTimeString(),
                $loan->return_date->toDateTimeString()
            );

            $this->assertSame($condition, $loan->return_condition);
            $this->assertSame($notes, $loan->return_condition_notes);
            $this->assertNull($loan->active_equipment_id);
            $this->assertSame('available', $equipment->status);
        }
    }

    /**
     * Verify seeded relationships, foreign keys, and date integrity.
     */
    public function test_seeded_loans_preserve_relationships_and_date_integrity(): void
    {
        $this->seed(DatabaseSeeder::class);

        $loans = Loan::with(['borrower', 'equipment'])->get();

        $this->assertCount(6, $loans);

        foreach ($loans as $loan) {
            $this->assertNotNull($loan->borrower);
            $this->assertNotNull($loan->equipment);

            $this->assertSame($loan->borrower_id, $loan->borrower->id);
            $this->assertSame($loan->equipment_id, $loan->equipment->id);

            $this->assertSame('borrower', $loan->borrower->role);
            $this->assertTrue($loan->borrower->is_active);

            $this->assertTrue(
                $loan->borrower->loans->contains($loan)
            );

            $this->assertTrue(
                $loan->equipment->loans->contains($loan)
            );

            $this->assertInstanceOf(Carbon::class, $loan->checkout_date);
            $this->assertInstanceOf(Carbon::class, $loan->due_date);

            $this->assertTrue(
                $loan->due_date->greaterThanOrEqualTo(
                    $loan->checkout_date->copy()->startOfDay()
                )
            );

            if ($loan->return_date !== null) {
                $this->assertInstanceOf(Carbon::class, $loan->return_date);

                $this->assertTrue(
                    $loan->return_date->greaterThanOrEqualTo(
                        $loan->checkout_date
                    )
                );
            }
        }

        $borrowers = User::where('role', 'borrower')->get();

        $this->assertCount(3, $borrowers);

        foreach ($borrowers as $borrower) {
            $this->assertCount(2, $borrower->loans);
        }
    }

    /**
     * Verify repeated seeding does not duplicate or modify
     * existing demonstration records.
     */
    public function test_repeated_seeding_preserves_all_demonstration_records(): void
    {
        $this->seed(DatabaseSeeder::class);

        $originalData = $this->captureApplicationData();

        // Simulate subsequent executions on different calendar dates.
        $this->travel(10)->days();

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('equipment', 10);
        $this->assertDatabaseCount('loans', 6);

        $this->assertSame(
            $originalData,
            $this->captureApplicationData()
        );
    }

    /**
     * Verify an existing user prevents demonstration data
     * from being introduced into the application.
     */
    public function test_existing_users_prevent_database_seeding(): void
    {
        $user = User::factory()->create([
            'name' => 'Existing Department Lead',
            'email' => 'existing-lead@example.com',
            'role' => 'department_lead',
            'is_active' => false,
        ]);

        $originalData = $this->captureApplicationData();

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('equipment', 0);
        $this->assertDatabaseCount('loans', 0);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'existing-lead@example.com',
            'role' => 'department_lead',
            'is_active' => false,
        ]);

        $this->assertSame(
            $originalData,
            $this->captureApplicationData()
        );
    }

    /**
     * Verify existing equipment prevents demonstration seeding
     * even when the users and loans tables are empty.
     */
    public function test_existing_equipment_prevents_database_seeding(): void
    {
        $equipment = Equipment::factory()->create([
            'name' => 'Existing Inventory Item',
            'asset_tag' => 'EXISTING-001',
            'location' => 'Existing Storage Room',
            'status' => 'maintenance',
            'equipment_condition' => 'poor',
        ]);

        $originalData = $this->captureApplicationData();

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 0);

        $this->assertDatabaseHas('equipment', [
            'id' => $equipment->id,
            'asset_tag' => 'EXISTING-001',
            'status' => 'maintenance',
            'equipment_condition' => 'poor',
        ]);

        $this->assertSame(
            $originalData,
            $this->captureApplicationData()
        );
    }

    /**
     * Verify existing application records, identifiers, relationships,
     * and historical loan information remain unchanged.
     */
    public function test_seeding_preserves_existing_application_data_and_relationships(): void
    {
        $borrower = User::factory()->create([
            'email' => 'existing-borrower@example.com',
        ]);

        $equipment = Equipment::factory()->create([
            'asset_tag' => 'EXISTING-002',
            'status' => 'checked_out',
        ]);

        $returnedLoan = Loan::factory()->create([
            'borrower_id' => $borrower->id,
            'equipment_id' => $equipment->id,
            'checkout_date' => now()->subDays(30),
            'due_date' => now()->subDays(23)->toDateString(),
            'return_date' => now()->subDays(25),
            'return_condition' => 'working',
            'return_condition_notes' => 'Existing historical return notes.',
        ]);

        $activeLoan = Loan::factory()->create([
            'borrower_id' => $borrower->id,
            'equipment_id' => $equipment->id,
            'checkout_date' => now()->subDays(2),
            'due_date' => now()->addDays(5)->toDateString(),
        ]);

        $originalData = $this->captureApplicationData();

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 2);

        $this->assertSame(
            $originalData,
            $this->captureApplicationData()
        );

        $returnedLoan->refresh();
        $activeLoan->refresh();

        $this->assertSame($borrower->id, $returnedLoan->borrower_id);
        $this->assertSame($borrower->id, $activeLoan->borrower_id);

        $this->assertSame($equipment->id, $returnedLoan->equipment_id);
        $this->assertSame($equipment->id, $activeLoan->equipment_id);

        $this->assertNull($returnedLoan->active_equipment_id);

        $this->assertSame(
            $equipment->id,
            $activeLoan->active_equipment_id
        );

        $this->assertSame(
            'Existing historical return notes.',
            $returnedLoan->return_condition_notes
        );

        $this->assertCount(2, $borrower->loans);
        $this->assertCount(2, $equipment->loans);
    }

    /**
     * Verify every development seeder rejects production execution.
     */
    public function test_all_development_seeders_reject_production(): void
    {
        $seeders = [
            DatabaseSeeder::class,
            UserSeeder::class,
            EquipmentSeeder::class,
            LoanSeeder::class,
        ];

        $originalEnvironment = app()->environment();
        $originalData = $this->captureApplicationData();

        try {
            $this->app['env'] = 'production';

            foreach ($seeders as $seeder) {
                try {
                    $this->app->make($seeder)->run();

                    $this->fail(
                        "{$seeder} unexpectedly allowed production seeding."
                    );
                } catch (RuntimeException $exception) {
                    $this->assertSame(
                        'Development seeding requires a local or testing environment.',
                        $exception->getMessage()
                    );
                }
            }
        } finally {
            $this->app['env'] = $originalEnvironment;
        }

        $this->assertIsolatedTestDatabase();

        $this->assertSame(
            $originalData,
            $this->captureApplicationData()
        );
    }

    /**
     * Verify unapproved application environments cannot execute
     * development database seeding.
     */
    public function test_database_seeder_rejects_unapproved_environments(): void
    {
        $environments = [
            'staging',
            'development',
            'demo',
            'preview',
            'unknown',
            '',
        ];

        $originalEnvironment = app()->environment();
        $originalData = $this->captureApplicationData();

        try {
            foreach ($environments as $environment) {
                $this->app['env'] = $environment;

                try {
                    $this->app->make(DatabaseSeeder::class)->run();

                    $this->fail(
                        "Unexpected seeding permission for environment: {$environment}"
                    );
                } catch (RuntimeException $exception) {
                    $this->assertSame(
                        'Development seeding requires a local or testing environment.',
                        $exception->getMessage()
                    );
                }
            }
        } finally {
            $this->app['env'] = $originalEnvironment;
        }

        $this->assertIsolatedTestDatabase();

        $this->assertSame(
            $originalData,
            $this->captureApplicationData()
        );
    }

    /**
     * Verify unexpected default database connections are rejected
     * before attempting to establish a database connection.
     */
    public function test_database_seeder_rejects_unapproved_default_connections(): void
    {
        $connections = [
            'sqlite',
            'pgsql',
            'sqlsrv',
            'unknown',
        ];

        $originalConnection = config('database.default');
        $originalData = $this->captureApplicationData();

        try {
            foreach ($connections as $connection) {
                config(['database.default' => $connection]);

                try {
                    $this->app->make(DatabaseSeeder::class)->run();

                    $this->fail(
                        "Unexpected seeding permission for connection: {$connection}"
                    );
                } catch (RuntimeException $exception) {
                    $this->assertSame(
                        'Development seeding requires the MySQL connection.',
                        $exception->getMessage()
                    );
                }
            }
        } finally {
            config(['database.default' => $originalConnection]);
        }

        $this->assertIsolatedTestDatabase();

        $this->assertSame(
            $originalData,
            $this->captureApplicationData()
        );
    }

    /**
     * Verify individual MySQL connection safeguards reject
     * unexpected database configuration values.
     */
    public function test_database_seeder_rejects_unsafe_mysql_configuration(): void
    {
        $expectedConfiguration = [
            'driver' => 'mysql',
            'host' => 'db_test',
            'port' => '3306',
            'database' => 'equipment_rental_test',
            'username' => 'laravel_test',
        ];

        $unsafeConfigurations = [
            'driver' => 'pgsql',
            'host' => 'unexpected_host',
            'port' => '3307',
            'database' => 'unexpected_database',
            'username' => 'unexpected_user',
        ];

        $originalManager = DB::getFacadeRoot();
        $originalData = $this->captureApplicationData();

        try {
            foreach ($unsafeConfigurations as $field => $value) {
                $configuration = $expectedConfiguration;
                $configuration[$field] = $value;

                $connection = Mockery::mock(MySqlConnection::class);

                $connection->shouldReceive('getDriverName')
                    ->andReturn($configuration['driver']);

                $connection->shouldReceive('getConfig')
                    ->with('host')
                    ->andReturn($configuration['host']);

                $connection->shouldReceive('getConfig')
                    ->with('port')
                    ->andReturn($configuration['port']);

                $connection->shouldReceive('getDatabaseName')
                    ->andReturn($configuration['database']);

                $connection->shouldReceive('getConfig')
                    ->with('username')
                    ->andReturn($configuration['username']);

                // Unsafe configurations must be rejected before querying.
                $connection->shouldNotReceive('selectOne');

                $manager = Mockery::mock(DatabaseManager::class);

                $manager->shouldReceive('connection')
                    ->once()
                    ->andReturn($connection);

                $manager->shouldNotReceive('transaction');

                DB::swap($manager);

                try {
                    $this->app->make(DatabaseSeeder::class)->run();

                    $this->fail(
                        "Unsafe MySQL {$field} configuration was accepted."
                    );
                } catch (RuntimeException $exception) {
                    $this->assertSame(
                        'Unsafe development seeding database configuration detected.',
                        $exception->getMessage()
                    );
                }
            }
        } finally {
            DB::swap($originalManager);
        }

        $this->assertIsolatedTestDatabase();

        $this->assertSame(
            $originalData,
            $this->captureApplicationData()
        );
    }

    /**
     * Verify the actual database selected by the write connection
     * must match the approved database configuration.
     */
    public function test_database_seeder_rejects_unexpected_write_database(): void
    {
        $originalManager = DB::getFacadeRoot();
        $originalData = $this->captureApplicationData();

        $connection = Mockery::mock(MySqlConnection::class);

        $connection->shouldReceive('getDriverName')
            ->andReturn('mysql');

        $connection->shouldReceive('getConfig')
            ->with('host')
            ->andReturn('db_test');

        $connection->shouldReceive('getConfig')
            ->with('port')
            ->andReturn('3306');

        $connection->shouldReceive('getDatabaseName')
            ->andReturn('equipment_rental_test');

        $connection->shouldReceive('getConfig')
            ->with('username')
            ->andReturn('laravel_test');

        // Simulate a write connection selecting an unexpected database.
        $connection->shouldReceive('selectOne')
            ->once()
            ->with('SELECT DATABASE() AS database_name', [], false)
            ->andReturn((object) [
                'database_name' => 'unexpected_database',
            ]);

        $manager = Mockery::mock(DatabaseManager::class);

        $manager->shouldReceive('connection')
            ->once()
            ->andReturn($connection);

        $manager->shouldNotReceive('transaction');

        try {
            DB::swap($manager);

            try {
                $this->app->make(DatabaseSeeder::class)->run();

                $this->fail(
                    'Seeding was allowed against an unexpected write database.'
                );
            } catch (RuntimeException $exception) {
                $this->assertSame(
                    'Connected database does not match the approved seeding database.',
                    $exception->getMessage()
                );
            }
        } finally {
            DB::swap($originalManager);
        }

        $this->assertIsolatedTestDatabase();

        $this->assertSame(
            $originalData,
            $this->captureApplicationData()
        );
    }

    /**
     * Verify a failure during loan seeding rolls back the entire
     * database seeding transaction, including users and equipment.
     */
    public function test_seeding_failure_rolls_back_all_application_records(): void
    {
        $this->assertIsolatedTestDatabase();

        $originalData = $this->captureApplicationData();

        $failureTriggered = false;

        // Simulate a failure immediately after the first loan insert.
        DB::listen(function (QueryExecuted $query) use (&$failureTriggered): void {
            if (
                !$failureTriggered
                && str_starts_with(
                    strtolower(trim($query->sql)),
                    'insert into `loans`'
                )
            ) {
                $failureTriggered = true;

                // Confirm that partial seeding occurred before failure.
                $this->assertDatabaseCount('users', 5);
                $this->assertDatabaseCount('equipment', 10);
                $this->assertDatabaseCount('loans', 1);

                throw new RuntimeException(
                    'Simulated loan seeding failure.'
                );
            }
        });

        try {
            $this->seed(DatabaseSeeder::class);

            $this->fail(
                'Database seeding unexpectedly completed without failure.'
            );
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Simulated loan seeding failure.',
                $exception->getMessage()
            );
        }

        $this->assertTrue($failureTriggered);

        // Verify the entire transaction was rolled back.
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('equipment', 0);
        $this->assertDatabaseCount('loans', 0);

        $this->assertSame(
            $originalData,
            $this->captureApplicationData()
        );

        $this->assertSame(0, DB::transactionLevel());

        // Verify seeding can recover after the transaction failure.
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('equipment', 10);
        $this->assertDatabaseCount('loans', 6);
    }

    /**
     * Verify individual seeders reject standalone execution.
     */
    public function test_individual_seeders_reject_standalone_execution(): void
    {
        $seeders = [
            UserSeeder::class,
            EquipmentSeeder::class,
            LoanSeeder::class,
        ];

        $originalData = $this->captureApplicationData();

        foreach ($seeders as $seeder) {
            try {
                $this->app->make($seeder)->run();

                $this->fail(
                    "{$seeder} unexpectedly allowed standalone execution."
                );
            } catch (RuntimeException $exception) {
                $this->assertSame(
                    'Development seeders must be executed through DatabaseSeeder.',
                    $exception->getMessage()
                );
            }

            $this->assertSame(
                $originalData,
                $this->captureApplicationData()
            );
        }
    }

    /**
     * Verify explicit authorization alone cannot bypass
     * the active transaction requirement.
     */
    public function test_individual_seeders_require_an_active_transaction(): void
    {
        $seeders = [
            UserSeeder::class,
            EquipmentSeeder::class,
            LoanSeeder::class,
        ];

        $originalData = $this->captureApplicationData();

        $this->assertSame(0, DB::transactionLevel());

        foreach ($seeders as $seeder) {
            try {
                $this->app->make($seeder)->run(true);

                $this->fail(
                    "{$seeder} unexpectedly executed without a transaction."
                );
            } catch (RuntimeException $exception) {
                $this->assertSame(
                    'Development seeders must be executed through DatabaseSeeder.',
                    $exception->getMessage()
                );
            }

            $this->assertSame(
                $originalData,
                $this->captureApplicationData()
            );

            $this->assertSame(0, DB::transactionLevel());
        }
    }

    /**
     * Verify an active transaction alone cannot bypass
     * the coordinated seeding authorization requirement.
     */
    public function test_individual_seeders_require_explicit_authorization(): void
    {
        $seeders = [
            UserSeeder::class,
            EquipmentSeeder::class,
            LoanSeeder::class,
        ];

        $originalData = $this->captureApplicationData();

        DB::transaction(function () use ($seeders, $originalData): void {
            $this->assertGreaterThan(0, DB::transactionLevel());

            foreach ($seeders as $seeder) {
                try {
                    $this->app->make($seeder)->run(false);

                    $this->fail(
                        "{$seeder} unexpectedly executed without authorization."
                    );
                } catch (RuntimeException $exception) {
                    $this->assertSame(
                        'Development seeders must be executed through DatabaseSeeder.',
                        $exception->getMessage()
                    );
                }

                $this->assertSame(
                    $originalData,
                    $this->captureApplicationData()
                );
            }
        });

        $this->assertSame(0, DB::transactionLevel());

        $this->assertSame(
            $originalData,
            $this->captureApplicationData()
        );
    }
}
