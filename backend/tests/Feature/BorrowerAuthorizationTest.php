<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use App\Queries\BorrowerLoanQuery;
use Carbon\CarbonImmutable;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BorrowerAuthorizationTest extends TestCase
{
    private const ENDPOINT = '/api/testing/loans/my';

    private CarbonImmutable $today;

    /**
     * Prepare an isolated database and register a test-only endpoint.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertIsolatedTestDatabase();

        $this->resetTestDatabase();

        $this->artisan('migrate', [
            '--force' => true,
        ])->assertSuccessful();

        $this->today = CarbonImmutable::parse(
            DB::selectOne('SELECT CURDATE() AS today')->today
        );

        $this->registerTestingRoute();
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
     * Exercise authentication middleware, policy authorization,
     * and borrower query isolation through an HTTP request.
     */
    private function registerTestingRoute(): void
    {
        Route::get(
            self::ENDPOINT,
            function (BorrowerLoanQuery $query) {
                $loans = $query->outstandingForAuthenticatedBorrower();

                if ($loans->isEmpty()) {
                    return response()->json([
                        'message' => 'You currently have no active loans.',
                        'loans' => [],
                    ]);
                }

                return response()->json([
                    'loans' => $loans,
                ]);
            }
        )->middleware(['web', 'auth.active'])
            ->can('viewMyLoans', Loan::class);
    }

    /**
     * Create a persisted application account.
     */
    private function createUser(
        UserRole $role = UserRole::Borrower
    ): User {
        return User::factory()->create([
            'role' => $role->value,
            'is_active' => true,
        ]);
    }

    /**
     * Create a persisted equipment record and associated loan.
     */
    private function createLoan(
        User $borrower,
        string $equipmentName,
        int $dueDateOffset = 7,
        bool $returned = false
    ): Loan {
        $equipment = Equipment::factory()->create([
            'name' => $equipmentName,
            'status' => $returned ? 'available' : 'checked_out',
        ]);

        return Loan::factory()->create([
            'borrower_id' => $borrower->id,
            'equipment_id' => $equipment->id,
            'checkout_date' => $this->today->subDays(30),
            'due_date' => $this->today
                ->addDays($dueDateOffset)
                ->toDateString(),
            'return_date' => $returned
                ? $this->today->subDay()
                : null,
            'return_condition' => $returned ? 'good' : null,
            'return_condition_notes' => $returned
                ? 'Private administrative notes.'
                : null,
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
        $session->flush();

        $this->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId);

        return $sessionId;
    }

    /**
     * Verify unauthenticated HTTP requests receive 401.
     */
    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->getJson(self::ENDPOINT);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $this->assertGuest('web');
    }

    /**
     * Verify identity headers cannot replace authentication.
     */
    public function test_identity_headers_cannot_establish_authentication(): void
    {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Private Laptop');

        $response = $this->getJson(self::ENDPOINT, [
            'X-User-Id' => (string) $borrower->id,
            'X-User-Role' => 'borrower',
        ]);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $response->assertDontSee('Private Laptop');

        $this->assertGuest('web');
    }

    /**
     * Verify authenticated borrowers receive only their own loans.
     */
    public function test_borrower_receives_only_personal_loans(): void
    {
        $borrower = $this->createUser();
        $otherBorrower = $this->createUser();

        $this->createLoan($borrower, 'Personal Laptop');
        $this->createLoan($borrower, 'Personal Camera', -3);
        $this->createLoan($otherBorrower, 'Private Projector');

        $this->prepareAuthenticatedSession($borrower);

        $response = $this->getJson(self::ENDPOINT);

        $response->assertOk();

        $response->assertJsonCount(2, 'loans');

        $response->assertJsonPath(
            'loans.0.item_name',
            'Personal Camera'
        );

        $response->assertJsonPath(
            'loans.0.status',
            'overdue'
        );

        $response->assertJsonPath(
            'loans.1.item_name',
            'Personal Laptop'
        );

        $response->assertJsonPath(
            'loans.1.status',
            'active'
        );

        $response->assertDontSee('Private Projector');

        $this->assertAuthenticatedAs($borrower, 'web');
    }

    /**
     * Verify client-supplied query identifiers cannot override ownership.
     */
    public function test_query_parameters_cannot_override_ownership(): void
    {
        $borrower = $this->createUser();
        $otherBorrower = $this->createUser();

        $this->createLoan($borrower, 'Authorized Equipment');
        $this->createLoan($otherBorrower, 'Unauthorized Equipment');

        $this->prepareAuthenticatedSession($borrower);

        $parameters = http_build_query([
            'borrower_id' => $otherBorrower->id,
            'user_id' => $otherBorrower->id,
            'id' => $otherBorrower->id,
            'role' => 'department_lead',
        ]);

        $response = $this->getJson(
            self::ENDPOINT.'?'.$parameters
        );

        $response->assertOk();

        $response->assertJsonCount(1, 'loans');

        $response->assertJsonPath(
            'loans.0.item_name',
            'Authorized Equipment'
        );

        $response->assertDontSee('Unauthorized Equipment');

        $this->assertAuthenticatedAs($borrower, 'web');
    }

    /**
     * Verify request headers cannot override authenticated ownership.
     */
    public function test_identity_headers_cannot_override_ownership(): void
    {
        $borrower = $this->createUser();
        $otherBorrower = $this->createUser();

        $this->createLoan($borrower, 'Personal Equipment');
        $this->createLoan($otherBorrower, 'Restricted Equipment');

        $this->prepareAuthenticatedSession($borrower);

        $response = $this->getJson(self::ENDPOINT, [
            'X-User-Id' => (string) $otherBorrower->id,
            'X-User-Role' => 'department_lead',
        ]);

        $response->assertOk();

        $response->assertJsonCount(1, 'loans');

        $response->assertJsonPath(
            'loans.0.item_name',
            'Personal Equipment'
        );

        $response->assertDontSee('Restricted Equipment');

        $this->assertAuthenticatedAs($borrower, 'web');
    }

    /**
     * Verify an empty personal loan collection preserves the
     * existing Express response structure.
     */
    public function test_empty_personal_loan_response(): void
    {
        $borrower = $this->createUser();
        $otherBorrower = $this->createUser();

        $this->createLoan($otherBorrower, 'Private Equipment');

        $this->prepareAuthenticatedSession($borrower);

        $response = $this->getJson(self::ENDPOINT);

        $response->assertOk();

        $response->assertExactJson([
            'message' => 'You currently have no active loans.',
            'loans' => [],
        ]);

        $response->assertDontSee('Private Equipment');
    }

    /**
     * Verify historical loans are excluded without removing records.
     */
    public function test_returned_loans_are_excluded(): void
    {
        $borrower = $this->createUser();

        $returnedLoan = $this->createLoan(
            $borrower,
            'Returned Equipment',
            -5,
            true
        );

        $this->createLoan($borrower, 'Outstanding Equipment');

        $this->prepareAuthenticatedSession($borrower);

        $response = $this->getJson(self::ENDPOINT);

        $response->assertOk();

        $response->assertJsonCount(1, 'loans');

        $response->assertJsonPath(
            'loans.0.item_name',
            'Outstanding Equipment'
        );

        $response->assertDontSee('Returned Equipment');
        $response->assertDontSee('Private administrative notes.');

        $this->assertDatabaseHas('loans', [
            'id' => $returnedLoan->id,
            'borrower_id' => $borrower->id,
            'return_condition' => 'good',
        ]);

        $this->assertDatabaseCount('loans', 2);
    }

    /**
     * Verify HTTP responses expose only approved borrower fields.
     */
    public function test_response_excludes_private_and_administrative_fields(): void
    {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Personal Laptop');

        $this->prepareAuthenticatedSession($borrower);

        $response = $this->getJson(self::ENDPOINT);

        $response->assertOk();

        $response->assertJsonCount(1, 'loans');

        $this->assertEqualsCanonicalizing(
            [
                'item_name',
                'checkout_date',
                'due_date',
                'status',
            ],
            array_keys($response->json('loans.0'))
        );

        $this->assertSame(
            ['loans'],
            array_keys($response->json())
        );

        $response->assertDontSee($borrower->email);
        $response->assertDontSee($borrower->password_hash);
    }

    /**
     * Verify staff roles receive HTTP 403 when accessing
     * borrower-exclusive functionality.
     */
    #[DataProvider('staffRoleProvider')]
    public function test_staff_access_returns_403(UserRole $role): void
    {
        $staff = $this->createUser($role);
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Private Borrower Equipment');

        $this->prepareAuthenticatedSession($staff);

        $response = $this->getJson(self::ENDPOINT);

        $response->assertForbidden();

        $response->assertDontSee('Private Borrower Equipment');

        $this->assertAuthenticatedAs($staff, 'web');
    }

    /**
     * Verify account deactivation revokes access to personal loans.
     */
    public function test_deactivated_borrower_receives_401(): void
    {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Restricted Laptop');

        $originalSessionId = $this->prepareAuthenticatedSession(
            $borrower
        );

        DB::table('users')
            ->where('id', $borrower->id)
            ->update(['is_active' => false]);

        $response = $this->getJson(self::ENDPOINT);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $response->assertDontSee('Restricted Laptop');

        $response->assertSessionMissing(
            $this->authenticationSessionKey()
        );

        $response->assertSessionMissing('session_marker');

        $this->assertGuest('web');

        $this->assertEmpty(
            app('session.store')->getHandler()->read($originalSessionId)
        );

        $this->assertDatabaseCount('loans', 1);
    }

    /**
     * Verify deleted accounts cannot retrieve personal loan information.
     */
    public function test_deleted_account_receives_401(): void
    {
        $borrower = $this->createUser();

        $this->prepareAuthenticatedSession($borrower);

        DB::table('users')
            ->where('id', $borrower->id)
            ->delete();

        $response = $this->getJson(self::ENDPOINT);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'error' => 'Authentication required',
        ]);

        $response->assertSessionMissing(
            $this->authenticationSessionKey()
        );

        $this->assertGuest('web');
    }

    /**
     * Verify a borrower promoted to a staff role immediately loses
     * access to borrower-exclusive functionality.
     */
    #[DataProvider('staffRoleProvider')]
    public function test_role_change_immediately_removes_borrower_access(
        UserRole $role
    ): void {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Existing Borrower Equipment');

        $this->prepareAuthenticatedSession($borrower);

        DB::table('users')
            ->where('id', $borrower->id)
            ->update(['role' => $role->value]);

        $response = $this->getJson(self::ENDPOINT);

        $response->assertForbidden();

        $response->assertDontSee('Existing Borrower Equipment');

        $this->assertSame(
            $role->value,
            Auth::guard('web')->user()->role
        );

        $this->assertDatabaseCount('loans', 1);
    }

    /**
     * Verify unauthorized requests preserve all existing loan records.
     */
    public function test_forbidden_requests_preserve_existing_records(): void
    {
        $staff = $this->createUser(UserRole::LabStaff);
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Private Laptop');
        $this->createLoan($borrower, 'Historical Camera', -7, true);

        $originalLoans = DB::table('loans')->orderBy('id')->get();

        $this->prepareAuthenticatedSession($staff);

        $response = $this->getJson(self::ENDPOINT);

        $response->assertForbidden();

        $this->assertEquals(
            $originalLoans,
            DB::table('loans')->orderBy('id')->get()
        );
    }

    /**
     * Provide roles excluded from personal borrower functionality.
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
