<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaffAuthorizationTest extends TestCase
{
    private Equipment $equipment;

    private Loan $loan;

    private User $borrower;

    /**
     * Prepare isolated application records and test-only routes.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedTestDatabase();

        $this->resetTestDatabase();

        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();

        $this->borrower = $this->createUser(UserRole::Borrower);

        $this->equipment = Equipment::factory()->create([
            'status' => 'checked_out',
        ]);

        $this->loan = Loan::factory()->create([
            'borrower_id' => $this->borrower->id,
            'equipment_id' => $this->equipment->id,
        ]);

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
     * Create a persisted application account.
     */
    private function createUser(UserRole $role): User
    {
        return User::factory()->create([
            'role' => $role->value,
            'is_active' => true,
        ]);
    }

    /**
     * Register protected resource routes exclusively for HTTP tests.
     *
     * Successful responses verify authorization without executing
     * production equipment or loan business operations.
     */
    private function registerTestingRoutes(): void
    {
        Route::prefix('api/testing')
            ->middleware(['web', 'auth.active'])
            ->group(function () {
                $authorized = static function () {
                    return response()->json([
                        'authorized' => true,
                    ]);
                };

                $equipmentAuthorized = static function (
                    Equipment $equipment
                ) {
                    return response()->json([
                        'authorized' => true,
                        'equipment_id' => $equipment->id,
                    ]);
                };

                $loanAuthorized = static function (Loan $loan) {
                    return response()->json([
                        'authorized' => true,
                        'loan_id' => $loan->id,
                    ]);
                };

                // Equipment browsing.
                Route::get('/equipment', $authorized)
                    ->can('viewAny', Equipment::class);

                // Equipment administration.
                Route::post('/equipment', $authorized)
                    ->can('create', Equipment::class);

                Route::put('/equipment/{equipment}', $equipmentAuthorized)
                    ->can('update', 'equipment');

                Route::delete('/equipment/{equipment}', $equipmentAuthorized)
                    ->can('delete', 'equipment');

                Route::get(
                    '/equipment/{equipment}/history',
                    $equipmentAuthorized
                )->can('viewHistory', 'equipment');

                // Loan management.
                Route::get('/loans', $authorized)
                    ->can('viewAny', Loan::class);

                Route::get('/loans/checkout-options', $authorized)
                    ->can('viewCheckoutOptions', Loan::class);

                Route::get('/loans/active', $authorized)
                    ->can('viewActiveLoans', Loan::class);

                Route::get('/loans/overdue', $authorized)
                    ->can('viewOverdueLoans', Loan::class);

                Route::get('/loans/borrower/{borrower_id}', $authorized)
                    ->can('viewBorrowerLoans', Loan::class);

                Route::get(
                    '/loans/borrower/history/{borrower_id}',
                    $authorized
                )->can('viewBorrowerHistory', Loan::class);

                Route::post('/loans/checkout', $authorized)
                    ->can('checkout', Loan::class);

                Route::patch('/loans/{loan}/return', $loanAuthorized)
                    ->can('returnEquipment', 'loan');
            });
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
     * Resolve persisted resource identifiers in test endpoint paths.
     */
    private function endpoint(string $path): string
    {
        return '/api/testing'.strtr($path, [
            '{equipment}' => (string) $this->equipment->id,
            '{loan}' => (string) $this->loan->id,
            '{borrower_id}' => (string) $this->borrower->id,
        ]);
    }

    /**
     * Verify all protected equipment and loan permissions through HTTP.
     */
    #[DataProvider('authorizationMatrixProvider')]
    public function test_resource_authorization_matrix(
        ?UserRole $role,
        string $method,
        string $path,
        int $expectedStatus
    ): void {
        $user = null;

        if ($role !== null) {
            $user = $role === UserRole::Borrower
                ? $this->borrower
                : $this->createUser($role);

            $this->prepareAuthenticatedSession($user);
        }

        $response = $this->json(
            $method,
            $this->endpoint($path)
        );

        $response->assertStatus($expectedStatus);

        if ($expectedStatus === 200) {
            $response->assertJsonPath('authorized', true);
        }

        if ($expectedStatus === 401) {
            $response->assertExactJson([
                'error' => 'Authentication required',
            ]);

            $this->assertGuest('web');
        }

        if ($expectedStatus === 403) {
            $response->assertJsonMissing([
                'authorized' => true,
            ]);
        }

        if ($user !== null) {
            $this->assertAuthenticatedAs($user, 'web');
        }
    }

    /**
     * Generate all 52 role and resource authorization combinations.
     *
     * @return array<string, array{UserRole|null, string, string, int}>
     */
    public static function authorizationMatrixProvider(): array
    {
        $operations = [
            'browse equipment' => [
                'GET', '/equipment', true,
            ],
            'create equipment' => [
                'POST', '/equipment', false,
            ],
            'update equipment' => [
                'PUT', '/equipment/{equipment}', false,
            ],
            'delete equipment' => [
                'DELETE', '/equipment/{equipment}', false,
            ],
            'equipment history' => [
                'GET', '/equipment/{equipment}/history', false,
            ],
            'all loans' => [
                'GET', '/loans', false,
            ],
            'checkout options' => [
                'GET', '/loans/checkout-options', false,
            ],
            'active loans' => [
                'GET', '/loans/active', false,
            ],
            'overdue loans' => [
                'GET', '/loans/overdue', false,
            ],
            'borrower active loans' => [
                'GET', '/loans/borrower/{borrower_id}', false,
            ],
            'borrower loan history' => [
                'GET', '/loans/borrower/history/{borrower_id}', false,
            ],
            'checkout equipment' => [
                'POST', '/loans/checkout', false,
            ],
            'return equipment' => [
                'PATCH', '/loans/{loan}/return', false,
            ],
        ];

        $cases = [];

        foreach ($operations as $operation => $details) {
            [$method, $path, $borrowerAllowed] = $details;

            $cases["guest: {$operation}"] = [
                null,
                $method,
                $path,
                401,
            ];

            $cases["borrower: {$operation}"] = [
                UserRole::Borrower,
                $method,
                $path,
                $borrowerAllowed ? 200 : 403,
            ];

            $cases["lab staff: {$operation}"] = [
                UserRole::LabStaff,
                $method,
                $path,
                200,
            ];

            $cases["department lead: {$operation}"] = [
                UserRole::DepartmentLead,
                $method,
                $path,
                200,
            ];
        }

        return $cases;
    }

    /**
     * Verify inactive staff accounts lose resource access.
     */
    #[DataProvider('staffRoleProvider')]
    public function test_inactive_staff_accounts_receive_401(
        UserRole $role
    ): void {
        $staff = $this->createUser($role);

        $originalSessionId = $this->prepareAuthenticatedSession($staff);

        DB::table('users')
            ->where('id', $staff->id)
            ->update(['is_active' => false]);

        $response = $this->getJson(
            $this->endpoint('/loans')
        );

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $response->assertSessionMissing(
            $this->authenticationSessionKey()
        );

        $response->assertSessionMissing('session_marker');

        $this->assertGuest('web');

        $this->assertEmpty(
            app('session.store')->getHandler()->read($originalSessionId)
        );
    }

    /**
     * Verify deleted staff accounts cannot access protected resources.
     */
    #[DataProvider('staffRoleProvider')]
    public function test_deleted_staff_accounts_receive_401(
        UserRole $role
    ): void {
        $staff = $this->createUser($role);

        $this->prepareAuthenticatedSession($staff);

        DB::table('users')
            ->where('id', $staff->id)
            ->delete();

        $response = $this->getJson(
            $this->endpoint('/loans/active')
        );

        $response->assertUnauthorized();

        $response->assertSessionMissing(
            $this->authenticationSessionKey()
        );

        $this->assertGuest('web');
    }

    /**
     * Verify role changes immediately remove staff permissions.
     */
    #[DataProvider('staffRoleProvider')]
    public function test_demoted_staff_immediately_lose_staff_access(
        UserRole $role
    ): void {
        $staff = $this->createUser($role);

        $this->prepareAuthenticatedSession($staff);

        DB::table('users')
            ->where('id', $staff->id)
            ->update(['role' => UserRole::Borrower->value]);

        $response = $this->postJson(
            $this->endpoint('/loans/checkout')
        );

        $response->assertForbidden();

        $this->assertSame(
            UserRole::Borrower->value,
            Auth::guard('web')->user()->role
        );

        $this->assertDatabaseCount('loans', 1);
    }

    /**
     * Verify a borrower cannot supply administrative identity headers
     * or request parameters to obtain equipment management access.
     */
    public function test_identity_overrides_cannot_grant_staff_permissions(): void
    {
        $lead = $this->createUser(UserRole::DepartmentLead);

        $this->prepareAuthenticatedSession($this->borrower);

        $response = $this->postJson(
            $this->endpoint('/equipment'),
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

        $this->assertAuthenticatedAs($this->borrower, 'web');

        $this->assertDatabaseCount('equipment', 1);
    }

    /**
     * Verify ownership of an active loan does not grant a borrower
     * permission to process an equipment return.
     */
    public function test_borrower_cannot_process_personal_equipment_return(): void
    {
        $this->prepareAuthenticatedSession($this->borrower);

        $response = $this->patchJson(
            $this->endpoint('/loans/{loan}/return'),
            [
                'condition' => 'good',
            ]
        );

        $response->assertForbidden();

        $this->assertDatabaseHas('loans', [
            'id' => $this->loan->id,
            'borrower_id' => $this->borrower->id,
            'return_date' => null,
        ]);

        $this->assertDatabaseHas('equipment', [
            'id' => $this->equipment->id,
            'status' => 'checked_out',
        ]);
    }

    /**
     * Verify a borrower cannot access another borrower's loan history.
     */
    public function test_borrower_cannot_access_another_borrowers_history(): void
    {
        $otherBorrower = $this->createUser(UserRole::Borrower);

        $this->prepareAuthenticatedSession($otherBorrower);

        $response = $this->getJson(
            $this->endpoint('/loans/borrower/history/{borrower_id}')
        );

        $response->assertForbidden();

        $response->assertDontSee($this->borrower->email);
        $response->assertDontSee($this->equipment->name);

        $this->assertAuthenticatedAs($otherBorrower, 'web');
    }

    /**
     * Verify authentication precedes equipment model resolution.
     */
    public function test_guest_cannot_discover_missing_equipment(): void
    {
        $response = $this->deleteJson(
            '/api/testing/equipment/999999999'
        );

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);
    }

    /**
     * Verify authentication precedes loan model resolution.
     */
    public function test_guest_cannot_discover_missing_loans(): void
    {
        $response = $this->patchJson(
            '/api/testing/loans/999999999/return'
        );

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);
    }

    /**
     * Verify authorized staff receive 404 for missing equipment.
     */
    public function test_authorized_staff_receive_404_for_missing_equipment(): void
    {
        $staff = $this->createUser(UserRole::LabStaff);

        $this->prepareAuthenticatedSession($staff);

        $response = $this->putJson(
            '/api/testing/equipment/999999999'
        );

        $response->assertNotFound();
    }

    /**
     * Verify authorized staff receive 404 for missing loans.
     */
    public function test_authorized_staff_receive_404_for_missing_loans(): void
    {
        $staff = $this->createUser(UserRole::DepartmentLead);

        $this->prepareAuthenticatedSession($staff);

        $response = $this->patchJson(
            '/api/testing/loans/999999999/return'
        );

        $response->assertNotFound();
    }

    /**
     * Provide both administrative application roles.
     *
     * @return array<string, array{UserRole}>
     */
    public static function staffRoleProvider(): array
    {
        return [
            'lab staff' => [UserRole::LabStaff],
            'department lead' => [UserRole::DepartmentLead],
        ];
    }
}
