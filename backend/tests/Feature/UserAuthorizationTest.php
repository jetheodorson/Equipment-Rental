<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserAuthorizationTest extends TestCase
{
    private const ENDPOINT = '/api/testing/users';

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
     * Register authorization-only HTTP routes without implementing
     * production user administration operations.
     */
    private function registerTestingRoutes(): void
    {
        Route::middleware(['web', 'auth.active'])->group(function () {
            Route::get(
                self::ENDPOINT,
                function () {
                    return response()->json([
                        'authorized' => true,
                    ]);
                }
            )->can('viewAny', User::class);

            Route::post(
                self::ENDPOINT,
                function (Request $request) {
                    $requestedRole = $request->input('role');

                    Gate::authorize('create', [
                        User::class,
                        is_string($requestedRole) ? $requestedRole : null,
                    ]);

                    return response()->json([
                        'authorized' => true,
                    ]);
                }
            );

            Route::put(
                self::ENDPOINT.'/{user}',
                function (Request $request, User $user) {
                    $requestedRole = $request->input('role');

                    Gate::authorize('update', [
                        $user,
                        is_string($requestedRole) ? $requestedRole : null,
                    ]);

                    return response()->json([
                        'authorized' => true,
                        'target_id' => $user->id,
                    ]);
                }
            );

            Route::delete(
                self::ENDPOINT.'/{user}',
                function (User $user) {
                    return response()->json([
                        'authorized' => true,
                        'target_id' => $user->id,
                    ]);
                }
            )->can('delete', 'user');
        });
    }

    /**
     * Create a persisted application account.
     */
    private function createUser(
        UserRole $role,
        bool $active = true
    ): User {
        return User::factory()->create([
            'role' => $role->value,
            'is_active' => $active,
        ]);
    }

    /**
     * Retrieve the authentication key used by the web guard.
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
        $session->flush();

        $this->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId);

        return $sessionId;
    }

    /**
     * Verify unauthenticated requests cannot administer accounts.
     */
    #[DataProvider('administrativeOperationProvider')]
    public function test_unauthenticated_operations_return_401(
        string $method
    ): void {
        $target = $this->createUser(UserRole::Borrower);

        $endpoint = in_array($method, ['PUT', 'DELETE'], true)
            ? self::ENDPOINT.'/'.$target->id
            : self::ENDPOINT;

        $response = $this->json($method, $endpoint, [
            'role' => 'borrower',
        ]);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $this->assertGuest('web');

        $this->assertDatabaseCount('users', 1);
    }

    /**
     * Verify account listing permissions.
     */
    #[DataProvider('listingPermissionProvider')]
    public function test_user_listing_permissions(
        UserRole $role,
        int $expectedStatus
    ): void {
        $user = $this->createUser($role);

        $this->prepareAuthenticatedSession($user);

        $response = $this->getJson(self::ENDPOINT);

        $response->assertStatus($expectedStatus);

        if ($expectedStatus === 200) {
            $response->assertJsonPath('authorized', true);
        }

        $this->assertAuthenticatedAs($user, 'web');
    }

    /**
     * Verify account creation permissions for all role combinations.
     */
    #[DataProvider('creationPermissionProvider')]
    public function test_account_creation_permissions(
        UserRole $role,
        UserRole $requestedRole,
        int $expectedStatus
    ): void {
        $user = $this->createUser($role);

        $this->prepareAuthenticatedSession($user);

        $response = $this->postJson(self::ENDPOINT, [
            'role' => $requestedRole->value,
        ]);

        $response->assertStatus($expectedStatus);

        if ($expectedStatus === 200) {
            $response->assertJsonPath('authorized', true);
        }

        if ($expectedStatus === 403) {
            $response->assertJsonMissing([
                'authorized' => true,
            ]);
        }

        $this->assertAuthenticatedAs($user, 'web');

        $this->assertDatabaseCount('users', 1);
    }

    /**
     * Verify existing and requested role restrictions through HTTP.
     */
    #[DataProvider('updatePermissionProvider')]
    public function test_account_update_permissions(
        UserRole $role,
        UserRole $targetRole,
        UserRole $requestedRole,
        int $expectedStatus
    ): void {
        $user = $this->createUser($role);
        $target = $this->createUser($targetRole);

        $this->prepareAuthenticatedSession($user);

        $response = $this->putJson(
            self::ENDPOINT.'/'.$target->id,
            [
                'role' => $requestedRole->value,
                'is_active' => false,
            ]
        );

        $response->assertStatus($expectedStatus);

        if ($expectedStatus === 200) {
            $response->assertJsonPath('authorized', true);
            $response->assertJsonPath('target_id', $target->id);
        }

        if ($expectedStatus === 403) {
            $response->assertJsonMissing([
                'authorized' => true,
            ]);
        }

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'role' => $targetRole->value,
            'is_active' => true,
        ]);

        $this->assertAuthenticatedAs($user, 'web');
    }

    /**
     * Verify deletion permissions for all target account roles.
     */
    #[DataProvider('deletionPermissionProvider')]
    public function test_account_deletion_permissions(
        UserRole $role,
        UserRole $targetRole,
        int $expectedStatus
    ): void {
        $user = $this->createUser($role);
        $target = $this->createUser($targetRole);

        $this->prepareAuthenticatedSession($user);

        $response = $this->deleteJson(
            self::ENDPOINT.'/'.$target->id
        );

        $response->assertStatus($expectedStatus);

        if ($expectedStatus === 200) {
            $response->assertJsonPath('authorized', true);
            $response->assertJsonPath('target_id', $target->id);
        }

        if ($expectedStatus === 403) {
            $response->assertJsonMissing([
                'authorized' => true,
            ]);
        }

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'role' => $targetRole->value,
        ]);

        $this->assertAuthenticatedAs($user, 'web');
    }

    /**
     * Verify self-deletion is forbidden for every application role.
     */
    #[DataProvider('recognizedRoleProvider')]
    public function test_self_deletion_returns_403(UserRole $role): void
    {
        $user = $this->createUser($role);

        $this->prepareAuthenticatedSession($user);

        $response = $this->deleteJson(
            self::ENDPOINT.'/'.$user->id
        );

        $response->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role' => $role->value,
        ]);

        $this->assertAuthenticatedAs($user, 'web');
    }

    /**
     * Verify leading zero identifiers cannot bypass self-deletion
     * protection through route model binding.
     */
    public function test_equivalent_numeric_identifier_prevents_self_deletion(): void
    {
        $lead = $this->createUser(UserRole::DepartmentLead);

        $this->prepareAuthenticatedSession($lead);

        $response = $this->deleteJson(
            self::ENDPOINT.'/0'.$lead->id
        );

        $response->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $lead->id,
            'role' => 'department_lead',
        ]);

        $this->assertAuthenticatedAs($lead, 'web');
    }

    /**
     * Verify Lab Staff cannot change their own account role.
     */
    #[DataProvider('recognizedRoleProvider')]
    public function test_lab_staff_cannot_modify_own_role(
        UserRole $requestedRole
    ): void {
        $staff = $this->createUser(UserRole::LabStaff);

        $this->prepareAuthenticatedSession($staff);

        $response = $this->putJson(
            self::ENDPOINT.'/'.$staff->id,
            [
                'role' => $requestedRole->value,
            ]
        );

        $response->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $staff->id,
            'role' => 'lab_staff',
        ]);
    }

    /**
     * Preserve existing Department Lead self-update permissions.
     */
    #[DataProvider('recognizedRoleProvider')]
    public function test_department_lead_self_update_permissions(
        UserRole $requestedRole
    ): void {
        $lead = $this->createUser(UserRole::DepartmentLead);

        $this->prepareAuthenticatedSession($lead);

        $response = $this->putJson(
            self::ENDPOINT.'/'.$lead->id,
            [
                'role' => $requestedRole->value,
            ]
        );

        $response->assertOk();
        $response->assertJsonPath('authorized', true);
        $response->assertJsonPath('target_id', $lead->id);
    }

    /**
     * Verify inactive borrowers remain manageable by authorized staff.
     */
    #[DataProvider('staffRoleProvider')]
    public function test_staff_can_authorize_borrower_reactivation(
        UserRole $role
    ): void {
        $staff = $this->createUser($role);
        $borrower = $this->createUser(UserRole::Borrower, false);

        $this->prepareAuthenticatedSession($staff);

        $response = $this->putJson(
            self::ENDPOINT.'/'.$borrower->id,
            [
                'role' => 'borrower',
                'is_active' => true,
            ]
        );

        $response->assertOk();
        $response->assertJsonPath('authorized', true);
        $response->assertJsonPath('target_id', $borrower->id);
    }

    /**
     * Verify inactive administrators lose account management access.
     */
    #[DataProvider('staffRoleProvider')]
    public function test_deactivated_staff_receive_401(
        UserRole $role
    ): void {
        $staff = $this->createUser($role);

        $originalSessionId = $this->prepareAuthenticatedSession(
            $staff
        );

        DB::table('users')
            ->where('id', $staff->id)
            ->update(['is_active' => false]);

        $response = $this->getJson(self::ENDPOINT);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $response->assertSessionMissing(
            $this->authenticationSessionKey()
        );

        $this->assertGuest('web');

        $this->assertEmpty(
            app('session.store')->getHandler()->read($originalSessionId)
        );
    }

    /**
     * Verify deleted administrators lose account management access.
     */
    #[DataProvider('staffRoleProvider')]
    public function test_deleted_staff_receive_401(UserRole $role): void
    {
        $staff = $this->createUser($role);

        $this->prepareAuthenticatedSession($staff);

        DB::table('users')
            ->where('id', $staff->id)
            ->delete();

        $response = $this->getJson(self::ENDPOINT);

        $response->assertUnauthorized();

        $response->assertSessionMissing(
            $this->authenticationSessionKey()
        );

        $this->assertGuest('web');
    }

    /**
     * Verify a Department Lead demoted to Lab Staff immediately
     * loses privileged account administration permissions.
     */
    public function test_department_lead_demotion_removes_privileges(): void
    {
        $lead = $this->createUser(UserRole::DepartmentLead);
        $target = $this->createUser(UserRole::LabStaff);

        $this->prepareAuthenticatedSession($lead);

        DB::table('users')
            ->where('id', $lead->id)
            ->update(['role' => 'lab_staff']);

        $response = $this->deleteJson(
            self::ENDPOINT.'/'.$target->id
        );

        $response->assertForbidden();

        $this->assertSame(
            'lab_staff',
            Auth::guard('web')->user()->role
        );

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'role' => 'lab_staff',
        ]);
    }

    /**
     * Verify a borrower cannot obtain administrative privileges
     * through client-supplied identity information.
     */
    public function test_identity_overrides_cannot_grant_administration(): void
    {
        $borrower = $this->createUser(UserRole::Borrower);
        $lead = $this->createUser(UserRole::DepartmentLead);

        $this->prepareAuthenticatedSession($borrower);

        $response = $this->postJson(
            self::ENDPOINT,
            [
                'role' => 'department_lead',
                'user_id' => $lead->id,
            ],
            [
                'X-User-Id' => (string) $lead->id,
                'X-User-Role' => 'department_lead',
            ]
        );

        $response->assertForbidden();

        $this->assertAuthenticatedAs($borrower, 'web');

        $this->assertDatabaseCount('users', 2);
    }

    /**
     * Verify invalid requested roles cannot obtain authorization.
     *
     * Production request validation remains a separate responsibility.
     */
    #[DataProvider('invalidRoleProvider')]
    public function test_invalid_roles_cannot_authorize_creation(
        mixed $requestedRole
    ): void {
        $lead = $this->createUser(UserRole::DepartmentLead);

        $this->prepareAuthenticatedSession($lead);

        $response = $this->postJson(self::ENDPOINT, [
            'role' => $requestedRole,
        ]);

        $response->assertForbidden();

        $this->assertDatabaseCount('users', 1);
    }

    /**
     * Verify an omitted role cannot authorize account updates.
     */
    public function test_missing_role_cannot_authorize_update(): void
    {
        $lead = $this->createUser(UserRole::DepartmentLead);
        $target = $this->createUser(UserRole::Borrower);

        $this->prepareAuthenticatedSession($lead);

        $response = $this->putJson(
            self::ENDPOINT.'/'.$target->id,
            [
                'is_active' => false,
            ]
        );

        $response->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'role' => 'borrower',
            'is_active' => true,
        ]);
    }

    /**
     * Verify authentication occurs before account model resolution.
     */
    public function test_guest_cannot_discover_missing_accounts(): void
    {
        $response = $this->deleteJson(
            self::ENDPOINT.'/999999999'
        );

        $response->assertUnauthorized();
    }

    /**
     * Verify authorized staff receive 404 for missing accounts.
     */
    #[DataProvider('staffRoleProvider')]
    public function test_authorized_staff_receive_404_for_missing_accounts(
        UserRole $role
    ): void {
        $staff = $this->createUser($role);

        $this->prepareAuthenticatedSession($staff);

        $response = $this->deleteJson(
            self::ENDPOINT.'/999999999'
        );

        $response->assertNotFound();
    }

    /**
     * Verify denied account management requests preserve stored records.
     */
    public function test_forbidden_updates_preserve_existing_accounts(): void
    {
        $staff = $this->createUser(UserRole::LabStaff);
        $lead = $this->createUser(UserRole::DepartmentLead);

        $originalUsers = DB::table('users')->orderBy('id')->get();

        $this->prepareAuthenticatedSession($staff);

        $response = $this->putJson(
            self::ENDPOINT.'/'.$lead->id,
            [
                'name' => 'Unauthorized Change',
                'role' => 'borrower',
                'is_active' => false,
            ]
        );

        $response->assertForbidden();

        $this->assertEquals(
            $originalUsers,
            DB::table('users')->orderBy('id')->get()
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function administrativeOperationProvider(): array
    {
        return [
            'list users' => ['GET'],
            'create user' => ['POST'],
            'update user' => ['PUT'],
            'delete user' => ['DELETE'],
        ];
    }

    /**
     * @return array<string, array{UserRole, int}>
     */
    public static function listingPermissionProvider(): array
    {
        return [
            'borrower' => [UserRole::Borrower, 403],
            'lab staff' => [UserRole::LabStaff, 200],
            'department lead' => [UserRole::DepartmentLead, 200],
        ];
    }

    /**
     * Generate all nine account creation permission combinations.
     *
     * @return array<string, array{UserRole, UserRole, int}>
     */
    public static function creationPermissionProvider(): array
    {
        $cases = [];

        foreach (UserRole::cases() as $role) {
            foreach (UserRole::cases() as $requestedRole) {
                $allowed = match ($role) {
                    UserRole::DepartmentLead => true,
                    UserRole::LabStaff =>
                        $requestedRole === UserRole::Borrower,
                    UserRole::Borrower => false,
                };

                $description = sprintf(
                    '%s creates %s',
                    $role->value,
                    $requestedRole->value
                );

                $cases[$description] = [
                    $role,
                    $requestedRole,
                    $allowed ? 200 : 403,
                ];
            }
        }

        return $cases;
    }

    /**
     * Generate all 27 account update permission combinations.
     *
     * @return array<string, array{UserRole, UserRole, UserRole, int}>
     */
    public static function updatePermissionProvider(): array
    {
        $cases = [];

        foreach (UserRole::cases() as $role) {
            foreach (UserRole::cases() as $targetRole) {
                foreach (UserRole::cases() as $requestedRole) {
                    $allowed = match ($role) {
                        UserRole::DepartmentLead => true,
                        UserRole::LabStaff =>
                            $targetRole === UserRole::Borrower
                            && $requestedRole === UserRole::Borrower,
                        UserRole::Borrower => false,
                    };

                    $description = sprintf(
                        '%s updates %s to %s',
                        $role->value,
                        $targetRole->value,
                        $requestedRole->value
                    );

                    $cases[$description] = [
                        $role,
                        $targetRole,
                        $requestedRole,
                        $allowed ? 200 : 403,
                    ];
                }
            }
        }

        return $cases;
    }

    /**
     * Generate all nine account deletion permission combinations.
     *
     * @return array<string, array{UserRole, UserRole, int}>
     */
    public static function deletionPermissionProvider(): array
    {
        $cases = [];

        foreach (UserRole::cases() as $role) {
            foreach (UserRole::cases() as $targetRole) {
                $allowed = match ($role) {
                    UserRole::DepartmentLead => true,
                    UserRole::LabStaff =>
                        $targetRole === UserRole::Borrower,
                    UserRole::Borrower => false,
                };

                $description = sprintf(
                    '%s deletes %s',
                    $role->value,
                    $targetRole->value
                );

                $cases[$description] = [
                    $role,
                    $targetRole,
                    $allowed ? 200 : 403,
                ];
            }
        }

        return $cases;
    }

    /**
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
     * @return array<string, array{UserRole}>
     */
    public static function staffRoleProvider(): array
    {
        return [
            'lab staff' => [UserRole::LabStaff],
            'department lead' => [UserRole::DepartmentLead],
        ];
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidRoleProvider(): array
    {
        return [
            'null role' => [null],
            'empty role' => [''],
            'legacy administrator' => ['admin'],
            'legacy staff' => ['staff'],
            'unknown role' => ['unknown'],
            'super administrator' => ['super_admin'],
            'uppercase role' => ['DEPARTMENT_LEAD'],
            'numeric role' => [1],
            'boolean role' => [true],
            'array role' => [['department_lead']],
        ];
    }
}
