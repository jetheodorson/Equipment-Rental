<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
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

    /**
     * Verify user creation, retrieval, updating, and deletion.
     */
    public function test_user_supports_crud_operations(): void
    {
        $user = User::factory()->create([
            'name' => 'Test Borrower',
            'email' => 'borrower@example.com',
        ]);

        $this->assertTrue($user->exists);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Test Borrower',
            'email' => 'borrower@example.com',
            'role' => 'borrower',
            'is_active' => true,
        ]);

        $retrieved = User::findOrFail($user->id);

        $this->assertSame($user->id, $retrieved->id);
        $this->assertSame('Test Borrower', $retrieved->name);
        $this->assertSame('borrower@example.com', $retrieved->email);

        $retrieved->update([
            'name' => 'Updated Borrower',
            'email' => 'updated@example.com',
        ]);

        $retrieved->refresh();

        $this->assertSame('Updated Borrower', $retrieved->name);
        $this->assertSame('updated@example.com', $retrieved->email);

        $retrieved->delete();

        $this->assertDatabaseMissing('users', [
            'id' => $user->id,
        ]);
    }

    /**
     * Verify passwords are hashed and use the existing authentication column.
     */
    public function test_user_password_hashing_and_authentication_mapping(): void
    {
        $user = User::factory()->create();

        $user->password_hash = 'TestPassword123!';
        $user->save();
        $user->refresh();

        $this->assertNotSame('TestPassword123!', $user->password_hash);

        $this->assertTrue(
            Hash::check('TestPassword123!', $user->password_hash)
        );

        $this->assertSame('password_hash', $user->getAuthPasswordName());
        $this->assertSame($user->password_hash, $user->getAuthPassword());
        $this->assertNull($user->getRememberTokenName());
    }

    /**
     * Verify sensitive password hashes are excluded from serialization.
     */
    public function test_user_password_hash_is_hidden_from_serialization(): void
    {
        $user = User::factory()->create()->refresh();

        $array = $user->toArray();
        $json = $user->toJson();

        $this->assertArrayHasKey('name', $array);
        $this->assertArrayHasKey('email', $array);
        $this->assertArrayNotHasKey('password_hash', $array);

        $this->assertStringNotContainsString('password_hash', $json);
        $this->assertStringNotContainsString($user->password_hash, $json);
    }

    /**
     * Verify protected attributes cannot be changed through mass assignment.
     */
    public function test_user_mass_assignment_protection(): void
    {
        $user = User::factory()->create()->refresh();

        $originalId = $user->id;
        $originalPassword = $user->password_hash;
        $originalCreatedAt = $user->created_at->toDateTimeString();

        $user->fill([
            'id' => 999999,
            'name' => 'Updated Name',
            'email' => 'protected@example.com',
            'password_hash' => 'UnauthorizedPassword',
            'role' => 'department_lead',
            'is_active' => false,
            'created_at' => '2000-01-01 00:00:00',
            'updated_at' => '2000-01-01 00:00:00',
        ]);

        $user->save();
        $user->refresh();

        $this->assertSame($originalId, $user->id);
        $this->assertSame('Updated Name', $user->name);
        $this->assertSame('protected@example.com', $user->email);
        $this->assertSame($originalPassword, $user->password_hash);
        $this->assertSame('borrower', $user->role);
        $this->assertTrue($user->is_active);

        $this->assertSame(
            $originalCreatedAt,
            $user->created_at->toDateTimeString()
        );

        $this->assertNotSame(
            '2000-01-01 00:00:00',
            $user->updated_at->toDateTimeString()
        );
    }

    /**
     * Verify boolean and timestamp attribute casting.
     */
    public function test_user_attribute_casting(): void
    {
        $user = User::factory()->create()->refresh();

        $this->assertIsBool($user->is_active);
        $this->assertTrue($user->is_active);

        $this->assertInstanceOf(Carbon::class, $user->created_at);
        $this->assertInstanceOf(Carbon::class, $user->updated_at);

        $user->is_active = false;
        $user->save();
        $user->refresh();

        $this->assertIsBool($user->is_active);
        $this->assertFalse($user->is_active);
    }
}
