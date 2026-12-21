<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    /**
     * Demonstration credentials generated using Node.js bcrypt.
     * These credentials belong exclusively to automated testing.
     */
    private const PASSWORD = 'CompatibilityTest123!';

    private const NODE_HASH =
        '$2b$12$4i4JcXkgShbykDF0Uydax.7JzuGNjnV/aNzO0D2s1jOwqjvXhVy46';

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
     * Create a native Laravel authentication test account.
     */
    private function createTestUser(bool $active = true): User
    {
        return User::factory()->create([
            'name' => 'Authentication Test',
            'email' => 'authentication@example.com',
            'password_hash' => Hash::make(self::PASSWORD),
            'role' => 'borrower',
            'is_active' => $active,
        ]);
    }

    /**
     * Insert a genuine legacy bcrypt hash without applying
     * Eloquent's password hashing cast.
     */
    private function createLegacyUser(): User
    {
        $this->assertIsolatedTestDatabase();

        $id = DB::table('users')->insertGetId([
            'name' => 'Legacy Authentication Test',
            'email' => 'legacy@example.com',
            'password_hash' => self::NODE_HASH,
            'role' => 'borrower',
            'is_active' => 1,
        ]);

        return User::findOrFail($id);
    }

    /**
     * Verify successful authentication and the approved JSON contract.
     */
    public function test_active_user_can_log_in(): void
    {
        $user = $this->createTestUser();

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Login successful',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ],
        ]);

        $this->assertAuthenticatedAs($user, 'web');
    }

    /**
     * Verify authentication stores the user's ID in the session.
     */
    public function test_successful_login_establishes_authenticated_session(): void
    {
        $user = $this->createTestUser();

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertOk();

        /** @var \Illuminate\Auth\SessionGuard $guard */
        $guard = Auth::guard('web');

        $response->assertSessionHas(
            $guard->getName(),
            $user->id
        );

        $this->assertAuthenticatedAs($user, 'web');
    }

    /**
     * Verify incorrect passwords cannot establish a session.
     */
    public function test_incorrect_password_is_rejected(): void
    {
        $user = $this->createTestUser();

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'IncorrectPassword!',
        ]);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Invalid email or password',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify nonexistent accounts receive the same generic error.
     */
    public function test_nonexistent_account_is_rejected(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => 'missing@example.com',
            'password' => self::PASSWORD,
        ]);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Invalid email or password',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify inactive accounts cannot authenticate.
     */
    public function test_inactive_account_is_rejected(): void
    {
        $user = $this->createTestUser(false);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Invalid email or password',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify login responses exclude passwords and sensitive attributes.
     */
    public function test_login_response_excludes_sensitive_attributes(): void
    {
        $user = $this->createTestUser();

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertOk();

        $response->assertJsonMissingPath('user.password');
        $response->assertJsonMissingPath('user.password_hash');
        $response->assertJsonMissingPath('user.is_active');
        $response->assertJsonMissingPath('user.created_at');
        $response->assertJsonMissingPath('user.updated_at');

        $this->assertStringNotContainsString(
            self::PASSWORD,
            $response->getContent()
        );

        $this->assertStringNotContainsString(
            $user->password_hash,
            $response->getContent()
        );
    }

    /**
     * Verify legacy Node.js accounts can authenticate without
     * modifying their stored password hashes or existing records.
     */
    public function test_legacy_login_preserves_existing_database_record(): void
    {
        // Match the original Node.js bcrypt cost for this test.
        config(['hashing.bcrypt.rounds' => 12]);

        Hash::forgetDrivers();

        $user = $this->createLegacyUser();

        $originalRecord = DB::table('users')
            ->where('id', $user->id)
            ->first();

        $this->assertSame(
            self::NODE_HASH,
            $originalRecord->password_hash
        );

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Login successful',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ],
        ]);

        $this->assertAuthenticatedAs($user, 'web');

        $preservedRecord = DB::table('users')
            ->where('id', $user->id)
            ->first();

        $this->assertSame(
            self::NODE_HASH,
            $preservedRecord->password_hash
        );

        $this->assertEquals(
            $originalRecord,
            $preservedRecord
        );

        $this->assertDatabaseCount('users', 1);
    }
}
