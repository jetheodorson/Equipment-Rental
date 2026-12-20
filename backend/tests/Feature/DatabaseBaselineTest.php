<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use Tests\TestCase;

class DatabaseBaselineTest extends TestCase
{
    /**
     * Verify database isolation before each baseline test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedTestDatabase();
    }

    /**
     * Remove known baseline tables from the isolated testing
     * database before preparing a new installation scenario.
     */
    private function resetBaselineDatabase(): void
    {
        // Reconfirm isolation immediately before destructive operations.
        $this->assertIsolatedTestDatabase();

        // Drop dependent tables before their referenced tables.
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
        $this->resetBaselineDatabase();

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
        $this->artisan('migrate')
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
        $this->artisan('migrate')
            ->assertExitCode(0);

        $this->assertDatabaseCount('migrations', 1);

        $this->assertDatabaseCount('schema_migrations', 0);
    }
}