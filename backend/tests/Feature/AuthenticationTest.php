<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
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

        /** @var SessionGuard $guard */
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

    /**
     * Provide invalid login request combinations.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function invalidLoginDataProvider(): array
    {
        $email = 'authentication@example.com';
        $password = self::PASSWORD;

        return [
            'missing both credentials' => [
                [],
            ],
            'missing email' => [
                ['password' => $password],
            ],
            'missing password' => [
                ['email' => $email],
            ],
            'empty email' => [
                ['email' => '', 'password' => $password],
            ],
            'empty password' => [
                ['email' => $email, 'password' => ''],
            ],
            'null email' => [
                ['email' => null, 'password' => $password],
            ],
            'null password' => [
                ['email' => $email, 'password' => null],
            ],
            'numeric email' => [
                ['email' => 12345, 'password' => $password],
            ],
            'numeric password' => [
                ['email' => $email, 'password' => 12345],
            ],
            'boolean email' => [
                ['email' => true, 'password' => $password],
            ],
            'boolean password' => [
                ['email' => $email, 'password' => true],
            ],
            'array email' => [
                ['email' => [$email], 'password' => $password],
            ],
            'array password' => [
                ['email' => $email, 'password' => [$password]],
            ],
            'malformed email' => [
                ['email' => 'invalid-email', 'password' => $password],
            ],
            'email exceeding maximum length' => [
                [
                    'email' => str_repeat('a', 256).'@example.com',
                    'password' => $password,
                ],
            ],
            'whitespace email' => [
                ['email' => '   ', 'password' => $password],
            ],
            'whitespace password' => [
                ['email' => $email, 'password' => '   '],
            ],
        ];
    }

    /**
     * Verify invalid request data cannot establish authentication.
     *
     * @param array<string, mixed> $credentials
     */
    #[DataProvider('invalidLoginDataProvider')]
    public function test_invalid_login_request_is_rejected(
        array $credentials
    ): void {
        $this->createTestUser();

        $response = $this->postJson('/api/login', $credentials);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'A valid email address and password are required',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify credentials supplied exclusively through query parameters
     * cannot authenticate an existing account.
     */
    public function test_query_parameter_credentials_are_rejected(): void
    {
        $user = $this->createTestUser();

        $query = http_build_query([
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response = $this->postJson('/api/login?'.$query, []);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'A valid email address and password are required',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify query parameters cannot supply a missing body password.
     */
    public function test_query_password_cannot_complete_login_request(): void
    {
        $user = $this->createTestUser();

        $query = http_build_query([
            'password' => self::PASSWORD,
        ]);

        $response = $this->postJson('/api/login?'.$query, [
            'email' => $user->email,
        ]);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'A valid email address and password are required',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify query parameters cannot supply a missing body email.
     */
    public function test_query_email_cannot_complete_login_request(): void
    {
        $user = $this->createTestUser();

        $query = http_build_query([
            'email' => $user->email,
        ]);

        $response = $this->postJson('/api/login?'.$query, [
            'password' => self::PASSWORD,
        ]);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'A valid email address and password are required',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Prepare a persisted test session and attach its cookie
     * to the next credentialed HTTP request.
     */
    private function prepareTestSession(array $attributes = []): string
    {
        $this->withSession($attributes);

        $session = app('session.store');

        $sessionId = $session->getId();

        $session->save();

        // Clear in-memory attributes so the request must reload the session.
        $session->flush();

        $this->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId);

        return $sessionId;
    }

    /**
     * Retrieve the authentication session key used by the web guard.
     */
    private function authenticationSessionKey(): string
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        return $guard->getName();
    }

    /**
     * Verify successful authentication regenerates the session identifier
     * while preserving existing non-authentication session data.
     */
    public function test_successful_login_regenerates_session_identifier(): void
    {
        $user = $this->createTestUser();

        $originalSessionId = $this->prepareTestSession([
            'session_marker' => 'before-login',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertOk();

        $this->assertAuthenticatedAs($user, 'web');

        $response->assertSessionHas(
            'session_marker',
            'before-login'
        );

        $this->assertNotSame(
            $originalSessionId,
            app('session.store')->getId()
        );

        $this->assertEmpty(
            app('session.store')->getHandler()->read($originalSessionId)
        );
    }

    /**
     * Verify authenticated users receive the existing React session contract.
     */
    public function test_authenticated_session_returns_current_user(): void
    {
        $user = $this->createTestUser();

        $this->prepareTestSession([
            $this->authenticationSessionKey() => $user->id,
        ]);

        $response = $this->getJson('/api/session');

        $response->assertOk();

        $response->assertExactJson([
            'loggedIn' => true,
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
     * Verify guests receive a consistent unauthenticated response.
     */
    public function test_guest_session_returns_unauthenticated_state(): void
    {
        $response = $this->getJson('/api/session');

        $response->assertOk();

        $response->assertExactJson([
            'loggedIn' => false,
            'user' => null,
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify session responses exclude sensitive user attributes.
     */
    public function test_session_response_excludes_sensitive_attributes(): void
    {
        $user = $this->createTestUser();

        $this->prepareTestSession([
            $this->authenticationSessionKey() => $user->id,
        ]);

        $response = $this->getJson('/api/session');

        $response->assertOk();

        $response->assertJsonPath('loggedIn', true);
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
     * Verify authenticated session responses cannot be stored by caches.
     */
    public function test_session_response_prevents_caching(): void
    {
        $user = $this->createTestUser();

        $this->prepareTestSession([
            $this->authenticationSessionKey() => $user->id,
        ]);

        $response = $this->getJson('/api/session');

        $response->assertOk();
        $response->assertJsonPath('loggedIn', true);

        $this->assertStringContainsString(
            'no-store',
            $response->headers->get('Cache-Control', '')
        );
    }

    /**
     * Verify authenticated users can terminate their session.
     */
    public function test_authenticated_user_can_log_out(): void
    {
        $user = $this->createTestUser();

        $this->prepareTestSession([
            $this->authenticationSessionKey() => $user->id,
        ]);

        $response = $this->postJson('/api/logout');

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Logged out successfully',
        ]);

        $response->assertSessionMissing(
            $this->authenticationSessionKey()
        );

        $this->assertGuest('web');
    }

    /**
     * Verify logout destroys the original session and removes its data.
     */
    public function test_logout_invalidates_existing_session(): void
    {
        $user = $this->createTestUser();

        $originalSessionId = $this->prepareTestSession([
            $this->authenticationSessionKey() => $user->id,
            'session_marker' => 'authenticated-session',
        ]);

        $response = $this->postJson('/api/logout');

        $response->assertOk();

        $response->assertSessionMissing('session_marker');

        $response->assertSessionMissing(
            $this->authenticationSessionKey()
        );

        $this->assertNotSame(
            $originalSessionId,
            app('session.store')->getId()
        );

        $this->assertEmpty(
            app('session.store')->getHandler()->read($originalSessionId)
        );

        $this->assertGuest('web');
    }

    /**
     * Verify logout generates a replacement CSRF token.
     */
    public function test_logout_regenerates_csrf_token(): void
    {
        $user = $this->createTestUser();

        $originalToken = bin2hex(random_bytes(20));

        $this->prepareTestSession([
            $this->authenticationSessionKey() => $user->id,
            '_token' => $originalToken,
        ]);

        $response = $this->postJson('/api/logout');

        $response->assertOk();

        $newToken = app('session.store')->token();

        $this->assertNotEmpty($newToken);
        $this->assertNotSame($originalToken, $newToken);

        $this->assertGuest('web');
    }

    /**
     * Preserve successful logout behavior for unauthenticated users.
     */
    public function test_guest_logout_returns_successful_response(): void
    {
        $response = $this->postJson('/api/logout');

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'Logged out successfully',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify an existing session is revoked when its account is deactivated.
     */
    public function test_inactive_account_session_is_revoked(): void
    {
        $user = $this->createTestUser();

        $originalSessionId = $this->prepareTestSession([
            $this->authenticationSessionKey() => $user->id,
            'session_marker' => 'active-account',
        ]);

        DB::table('users')
            ->where('id', $user->id)
            ->update(['is_active' => false]);

        $response = $this->getJson('/api/session');

        $response->assertOk();

        $response->assertExactJson([
            'loggedIn' => false,
            'user' => null,
        ]);

        $response->assertSessionMissing(
            $this->authenticationSessionKey()
        );

        $response->assertSessionMissing('session_marker');

        $this->assertGuest('web');

        $this->assertNotSame(
            $originalSessionId,
            app('session.store')->getId()
        );

        $this->assertEmpty(
            app('session.store')->getHandler()->read($originalSessionId)
        );

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'is_active' => false,
        ]);
    }

    /**
     * Verify an existing session is revoked when its account is deleted.
     */
    public function test_deleted_account_session_is_revoked(): void
    {
        $user = $this->createTestUser();

        $originalSessionId = $this->prepareTestSession([
            $this->authenticationSessionKey() => $user->id,
            'session_marker' => 'existing-account',
        ]);

        DB::table('users')
            ->where('id', $user->id)
            ->delete();

        $response = $this->getJson('/api/session');

        $response->assertOk();

        $response->assertExactJson([
            'loggedIn' => false,
            'user' => null,
        ]);

        $response->assertSessionMissing(
            $this->authenticationSessionKey()
        );

        $response->assertSessionMissing('session_marker');

        $this->assertGuest('web');

        $this->assertNotSame(
            $originalSessionId,
            app('session.store')->getId()
        );

        $this->assertEmpty(
            app('session.store')->getHandler()->read($originalSessionId)
        );

        $this->assertDatabaseMissing('users', [
            'id' => $user->id,
        ]);
    }

    /**
     * Verify expired sessions cannot restore authenticated access.
     */
    public function test_expired_session_returns_unauthenticated_state(): void
    {
        $user = $this->createTestUser();

        $originalSessionId = $this->prepareTestSession([
            $this->authenticationSessionKey() => $user->id,
            'session_marker' => 'before-expiration',
        ]);

        $handler = app('session.store')->getHandler();

        // Confirm that the session exists before simulating expiration.
        $this->assertNotEmpty(
            $handler->read($originalSessionId)
        );

        $lifetime = (int) config('session.lifetime');

        $this->assertGreaterThan(0, $lifetime);

        try {
            $this->travel($lifetime + 1)->minutes();

            // Confirm that the session handler considers the data expired.
            $this->assertEmpty(
                $handler->read($originalSessionId)
            );

            $response = $this->getJson('/api/session');

            $response->assertOk();

            $response->assertExactJson([
                'loggedIn' => false,
                'user' => null,
            ]);

            $response->assertSessionMissing(
                $this->authenticationSessionKey()
            );

            $response->assertSessionMissing('session_marker');

            $this->assertGuest('web');
        } finally {
            $this->travelBack();
        }
    }

    /**
     * Verify an unknown session identifier cannot authenticate a user.
     */
    public function test_unknown_session_identifier_is_rejected(): void
    {
        $this->createTestUser();

        $unknownSessionId = bin2hex(random_bytes(20));

        $this->assertEmpty(
            app('session.store')->getHandler()->read($unknownSessionId)
        );

        $response = $this->withCredentials()
            ->withCookie(config('session.cookie'), $unknownSessionId)
            ->getJson('/api/session');

        $response->assertOk();

        $response->assertExactJson([
            'loggedIn' => false,
            'user' => null,
        ]);

        $response->assertSessionMissing(
            $this->authenticationSessionKey()
        );

        $this->assertGuest('web');
    }

    /**
     * Verify a malformed session identifier is handled safely.
     */
    public function test_malformed_session_identifier_is_rejected(): void
    {
        $this->createTestUser();

        $invalidSessionId = 'invalid-session-identifier';

        $response = $this->withCredentials()
            ->withCookie(config('session.cookie'), $invalidSessionId)
            ->getJson('/api/session');

        $response->assertOk();

        $response->assertExactJson([
            'loggedIn' => false,
            'user' => null,
        ]);

        $this->assertNotSame(
            $invalidSessionId,
            app('session.store')->getId()
        );

        $this->assertGuest('web');
    }

    /**
     * Verify session retrieval reflects current database roles.
     */
    public function test_session_reflects_immediate_role_changes(): void
    {
        $user = $this->createTestUser();

        $this->assertSame('borrower', $user->role);

        $this->prepareTestSession([
            $this->authenticationSessionKey() => $user->id,
        ]);

        DB::table('users')
            ->where('id', $user->id)
            ->update(['role' => 'lab_staff']);

        $response = $this->getJson('/api/session');

        $response->assertOk();

        $response->assertExactJson([
            'loggedIn' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'lab_staff',
            ],
        ]);

        $this->assertAuthenticatedAs($user, 'web');

        $this->assertSame(
            'lab_staff',
            Auth::guard('web')->user()->role
        );
    }

    /**
     * Verify the sixth login attempt for the same email and IP is blocked.
     */
    public function test_login_rate_limit_blocks_excessive_credential_attempts(): void
    {
        $user = $this->createTestUser();

        $credentials = [
            'email' => $user->email,
            'password' => 'IncorrectPassword!',
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', $credentials)
                ->assertUnauthorized();
        }

        $response = $this->postJson('/api/login', $credentials);

        $response->assertStatus(429);

        $response->assertExactJson([
            'error' => 'Too many login attempts. Please try again later.',
        ]);

        $response->assertHeader('Retry-After');

        $retryAfter = (int) $response->headers->get('Retry-After');

        $this->assertGreaterThan(0, $retryAfter);
        $this->assertLessThanOrEqual(60, $retryAfter);

        $this->assertGuest('web');
    }

    /**
     * Verify valid credentials cannot bypass an active rate limit.
     */
    public function test_valid_credentials_cannot_bypass_active_rate_limit(): void
    {
        $user = $this->createTestUser();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'IncorrectPassword!',
            ])->assertUnauthorized();
        }

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertStatus(429);

        $response->assertExactJson([
            'error' => 'Too many login attempts. Please try again later.',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify email capitalization cannot bypass credential rate limits.
     */
    public function test_login_rate_limit_normalizes_email_capitalization(): void
    {
        $user = $this->createTestUser();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'IncorrectPassword!',
            ])->assertUnauthorized();
        }

        $response = $this->postJson('/api/login', [
            'email' => strtoupper($user->email),
            'password' => 'IncorrectPassword!',
        ]);

        $response->assertStatus(429);

        $this->assertGuest('web');
    }

    /**
     * Verify different email addresses have independent credential limits.
     */
    public function test_different_email_addresses_have_independent_limits(): void
    {
        $user = $this->createTestUser();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'another@example.com',
                'password' => 'IncorrectPassword!',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/login', [
            'email' => 'another@example.com',
            'password' => 'IncorrectPassword!',
        ])->assertStatus(429);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertOk();

        $this->assertAuthenticatedAs($user, 'web');
    }

    /**
     * Verify different IP addresses have independent credential limits.
     */
    public function test_different_ip_addresses_have_independent_limits(): void
    {
        $user = $this->createTestUser();

        $this->withServerVariables([
            'REMOTE_ADDR' => '192.0.2.10',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'IncorrectPassword!',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'IncorrectPassword!',
        ])->assertStatus(429);

        $this->withServerVariables([
            'REMOTE_ADDR' => '192.0.2.20',
        ]);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ]);

        $response->assertOk();

        $this->assertAuthenticatedAs($user, 'web');
    }

    /**
     * Verify the IP-wide limit applies across different email addresses.
     */
    public function test_ip_rate_limit_blocks_excessive_login_requests(): void
    {
        $this->withServerVariables([
            'REMOTE_ADDR' => '192.0.2.30',
        ]);

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->postJson('/api/login', [
                'email' => "attempt{$attempt}@example.com",
                'password' => 'IncorrectPassword!',
            ])->assertUnauthorized();
        }

        $response = $this->postJson('/api/login', [
            'email' => 'additional@example.com',
            'password' => 'IncorrectPassword!',
        ]);

        $response->assertStatus(429);

        $response->assertExactJson([
            'error' => 'Too many login attempts. Please try again later.',
        ]);

        $response->assertHeader('Retry-After');

        $this->assertGuest('web');
    }

    /**
     * Verify authentication becomes available after the rate limit expires.
     */
    public function test_login_rate_limit_expires_after_configured_window(): void
    {
        $user = $this->createTestUser();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'IncorrectPassword!',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ])->assertStatus(429);

        $this->assertGuest('web');

        try {
            $this->travel(61)->seconds();

            $response = $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => self::PASSWORD,
            ]);

            $response->assertOk();

            $this->assertAuthenticatedAs($user, 'web');
        } finally {
            $this->travelBack();
        }
    }
}
