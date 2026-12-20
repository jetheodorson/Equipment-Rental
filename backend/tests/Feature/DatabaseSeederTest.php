<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;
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
}
