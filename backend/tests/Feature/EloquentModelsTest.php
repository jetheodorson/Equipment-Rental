<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EloquentModelsTest extends TestCase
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
     * Verify the isolated database contains the required model tables.
     */
    public function test_eloquent_database_is_prepared(): void
    {
        $this->assertIsolatedTestDatabase();

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('equipment'));
        $this->assertTrue(Schema::hasTable('loans'));
    }

    /**
     * Verify model mappings match the existing database schema.
     */
    public function test_models_use_expected_database_configuration(): void
    {
        $models = [
            [new User(), 'users'],
            [new Equipment(), 'equipment'],
            [new Loan(), 'loans'],
        ];

        foreach ($models as [$model, $table]) {
            $this->assertSame($table, $model->getTable());
            $this->assertSame('id', $model->getKeyName());
            $this->assertSame('int', $model->getKeyType());
            $this->assertTrue($model->getIncrementing());
            $this->assertFalse($model->usesTimestamps());
        }
    }
}
