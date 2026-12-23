<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Middleware\EnsureActiveAuthenticatedUser;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ActiveAuthenticatedUserTest extends TestCase
{
    private const PROTECTED_ENDPOINT = '/api/testing/protected';

    private const RESOURCE_ENDPOINT = '/api/testing/users';

    private const STATELESS_ENDPOINT = '/api/testing/stateless';

    /**
     * Prepare an isolated database and register test-only routes.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedTestDatabase();

        $this->resetTestDatabase();

        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();

        $this->registerTestingRoutes();
    }

    /**
     * Remove known application tables in dependency order.
     */
    private function resetTestDatabase(): void
    {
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
     * Register protected endpoints exclusively for automated testing.
     */
    private function registerTestingRoutes(): void
    {
        Route::middleware(['web', 'auth.active'])->group(function () {
            Route::get(
                self::PROTECTED_ENDPOINT,
                function (Request $request) {
                    $user = $request->user('web');

                    return response()->json([
                        'id' => $user->id,
                        'role' => $user->role,
                    ]);
                }
            );

            Route::get(
                self::RESOURCE_ENDPOINT.'/{user}',
                function (User $user) {
                    return response()->json([
                        'id' => $user->id,
                    ]);
                }
            );
        });

        // Verify that requests without session support fail safely.
        Route::get(
            self::STATELESS_ENDPOINT,
            function () {
                return response()->json(['allowed' => true]);
            }
        )->middleware('auth.active');
    }

    /**
     * Create an account with the requested application role.
     */
    private function createTestUser(
        UserRole $role = UserRole::Borrower,
        bool $active = true
    ): User {
        return User::factory()->create([
            'role' => $role->value,
            'is_active' => $active,
        ]);
    }

    /**
     * Retrieve the session authentication key used by the web guard.
     */
    private function authenticationSessionKey(): string
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');

        return $guard->getName();
    }

    /**
     * Persist an authenticated session and attach its cookie.
     */
    private function prepareAuthenticatedSession(User $user): string
    {
        $this->withSession([
            $this->authenticationSessionKey() => $user->id,
            'session_marker' => 'authenticated-account',
        ]);

        $session = app('session.store');

        $sessionId = $session->getId();

        $session->save();

        // Require the HTTP request to reload the persisted session.
        $session->flush();

        $this->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId);

        return $sessionId;
    }

    /**
     * Verify the protected resource middleware alias is registered.
     */
    public function test_active_authentication_middleware_is_registered(): void
    {
        $middleware = app('router')->getMiddleware();

        $this->assertArrayHasKey('auth.active', $middleware);

        $this->assertSame(
            EnsureActiveAuthenticatedUser::class,
            $middleware['auth.active']
        );
    }

    /**
     * Verify unauthenticated requests receive an HTTP 401 response.
     */
    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->getJson(self::PROTECTED_ENDPOINT);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify authentication failures return JSON without requiring
     * the client to explicitly request a JSON response.
     */
    public function test_unauthenticated_request_does_not_redirect(): void
    {
        $response = $this->get(self::PROTECTED_ENDPOINT);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify identity headers cannot establish authentication.
     */
    public function test_client_identity_headers_cannot_authenticate(): void
    {
        $user = $this->createTestUser(UserRole::DepartmentLead);

        $response = $this->getJson(self::PROTECTED_ENDPOINT, [
            'X-User-Id' => (string) $user->id,
            'X-User-Role' => UserRole::DepartmentLead->value,
        ]);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify requests without session middleware are rejected.
     */
    public function test_request_without_session_support_is_rejected(): void
    {
        $response = $this->getJson(self::STATELESS_ENDPOINT);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);
    }

    /**
     * Verify each recognized active role passes authentication.
     */
    #[DataProvider('recognizedRoleProvider')]
    public function test_active_recognized_account_is_accepted(
        UserRole $role
    ): void {
        $user = $this->createTestUser($role);

        $this->prepareAuthenticatedSession($user);

        $response = $this->getJson(self::PROTECTED_ENDPOINT);

        $response->assertOk();

        $response->assertExactJson([
            'id' => $user->id,
            'role' => $role->value,
        ]);

        $this->assertAuthenticatedAs($user, 'web');
    }

    /**
     * Provide all supported application roles.
     *
     * @return array<string, array{UserRole}>
     */
    public static function recognizedRoleProvider(): array
    {
        return [
            'borrower' => [UserRole::Borrower],
            'lab staff' => [UserRole::LabStaff],
            'department lead' => [UserRole::DepartmentLead],
        ];
    }

    /**
     * Verify an unrecognized authenticated role receives HTTP 403.
     *
     * Use an in-memory account to preserve database role constraints.
     */
    public function test_unrecognized_authenticated_role_is_rejected(): void
    {
        $user = User::factory()->make([
            'id' => 999,
            'role' => 'unknown_role',
            'is_active' => true,
        ]);

        $this->actingAs($user, 'web');

        $response = $this->getJson(self::PROTECTED_ENDPOINT);

        $response->assertForbidden();

        $response->assertExactJson([
            'error' => 'Unrecognized role',
        ]);
    }

    /**
     * Verify account deactivation revokes an authenticated session.
     */
    public function test_inactive_account_session_is_revoked(): void
    {
        $user = $this->createTestUser();

        $originalSessionId = $this->prepareAuthenticatedSession($user);

        DB::table('users')
            ->where('id', $user->id)
            ->update(['is_active' => false]);

        $response = $this->getJson(self::PROTECTED_ENDPOINT);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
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
     * Verify account deletion revokes an authenticated session.
     */
    public function test_deleted_account_session_is_revoked(): void
    {
        $user = $this->createTestUser();

        $originalSessionId = $this->prepareAuthenticatedSession($user);

        DB::table('users')
            ->where('id', $user->id)
            ->delete();

        $response = $this->getJson(self::PROTECTED_ENDPOINT);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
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
     * Verify account reactivation cannot restore a revoked session.
     */
    public function test_reactivation_does_not_restore_revoked_session(): void
    {
        $user = $this->createTestUser();

        $originalSessionId = $this->prepareAuthenticatedSession($user);

        DB::table('users')
            ->where('id', $user->id)
            ->update(['is_active' => false]);

        $this->getJson(self::PROTECTED_ENDPOINT)
            ->assertUnauthorized();

        DB::table('users')
            ->where('id', $user->id)
            ->update(['is_active' => true]);

        Auth::forgetGuards();

        app('session.store')->flush();

        // Attempt to reuse the original revoked session cookie.
        $this->withCredentials()
            ->withCookie(config('session.cookie'), $originalSessionId);

        $response = $this->getJson(self::PROTECTED_ENDPOINT);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $this->assertGuest('web');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'is_active' => true,
        ]);
    }

    /**
     * Verify role changes apply to an existing authenticated session.
     */
    public function test_current_database_role_is_used(): void
    {
        $user = $this->createTestUser(UserRole::DepartmentLead);

        $this->prepareAuthenticatedSession($user);

        DB::table('users')
            ->where('id', $user->id)
            ->update([
                'role' => UserRole::Borrower->value,
            ]);

        $response = $this->getJson(self::PROTECTED_ENDPOINT);

        $response->assertOk();

        $response->assertExactJson([
            'id' => $user->id,
            'role' => UserRole::Borrower->value,
        ]);

        $this->assertSame(
            UserRole::Borrower->value,
            Auth::guard('web')->user()->role
        );
    }

    /**
     * Verify client-supplied identity information cannot override
     * the authenticated account's current role or identifier.
     */
    public function test_authenticated_identity_cannot_be_overridden(): void
    {
        $borrower = $this->createTestUser(UserRole::Borrower);

        $lead = $this->createTestUser(UserRole::DepartmentLead);

        $this->prepareAuthenticatedSession($borrower);

        $response = $this->getJson(
            self::PROTECTED_ENDPOINT.'?role=department_lead',
            [
                'X-User-Id' => (string) $lead->id,
                'X-User-Role' => UserRole::DepartmentLead->value,
            ]
        );

        $response->assertOk();

        $response->assertExactJson([
            'id' => $borrower->id,
            'role' => UserRole::Borrower->value,
        ]);
    }

    /**
     * Verify authentication occurs before route model binding.
     */
    public function test_authentication_precedes_resource_model_binding(): void
    {
        $response = $this->getJson(
            self::RESOURCE_ENDPOINT.'/999999999'
        );

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify authenticated requests reach resource model binding.
     */
    public function test_authenticated_request_reaches_model_binding(): void
    {
        $lead = $this->createTestUser(UserRole::DepartmentLead);

        $this->prepareAuthenticatedSession($lead);

        $response = $this->getJson(
            self::RESOURCE_ENDPOINT.'/999999999'
        );

        $response->assertNotFound();
    }
}
