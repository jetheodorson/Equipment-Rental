<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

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
}
