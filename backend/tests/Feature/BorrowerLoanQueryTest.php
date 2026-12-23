<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\Loan;
use App\Models\User;
use App\Queries\BorrowerLoanQuery;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BorrowerLoanQueryTest extends TestCase
{
    private BorrowerLoanQuery $query;

    private CarbonImmutable $today;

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

        $this->query = app(BorrowerLoanQuery::class);

        // Use the database calendar date for consistent overdue testing.
        $this->today = CarbonImmutable::parse(
            DB::selectOne('SELECT CURDATE() AS today')->today
        );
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
    private function createUser(
        UserRole $role = UserRole::Borrower,
        bool $active = true
    ): User {
        return User::factory()->create([
            'role' => $role->value,
            'is_active' => $active,
        ]);
    }

    /**
     * Create equipment and an associated persisted loan.
     *
     * Negative due date offsets represent overdue loans.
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
                ? 'Private administrative return notes.'
                : null,
        ]);
    }

    /**
     * Verify borrowers retrieve only their own outstanding loans.
     */
    public function test_borrower_retrieves_only_own_outstanding_loans(): void
    {
        $firstBorrower = $this->createUser();
        $secondBorrower = $this->createUser();

        $this->createLoan($firstBorrower, 'Personal Laptop');
        $this->createLoan($firstBorrower, 'Personal Camera', -3);
        $this->createLoan($secondBorrower, 'Private Projector');
        $this->createLoan($secondBorrower, 'Private Tablet', -5);

        $this->actingAs($firstBorrower, 'web');

        $loans = $this->query->outstandingForAuthenticatedBorrower();

        $this->assertCount(2, $loans);

        $this->assertSame(
            ['Personal Camera', 'Personal Laptop'],
            $loans->pluck('item_name')->all()
        );

        $this->assertNotContains(
            'Private Projector',
            $loans->pluck('item_name')->all()
        );

        $this->assertNotContains(
            'Private Tablet',
            $loans->pluck('item_name')->all()
        );

        $this->assertDatabaseCount('loans', 4);
    }

    /**
     * Verify ownership remains isolated when authentication changes
     * between two borrowers with existing loan records.
     */
    public function test_borrower_loan_access_is_mutually_isolated(): void
    {
        $firstBorrower = $this->createUser();
        $secondBorrower = $this->createUser();

        $this->createLoan($firstBorrower, 'First Borrower Laptop');
        $this->createLoan($secondBorrower, 'Second Borrower Camera');

        $this->actingAs($firstBorrower, 'web');

        $firstLoans = $this->query->outstandingForAuthenticatedBorrower();

        $this->actingAs($secondBorrower, 'web');

        $secondLoans = $this->query->outstandingForAuthenticatedBorrower();

        $this->assertCount(1, $firstLoans);
        $this->assertCount(1, $secondLoans);

        $this->assertSame(
            'First Borrower Laptop',
            $firstLoans->first()->item_name
        );

        $this->assertSame(
            'Second Borrower Camera',
            $secondLoans->first()->item_name
        );

        $this->assertDatabaseCount('loans', 2);
    }

    /**
     * Verify borrowers without loans cannot retrieve another
     * borrower's outstanding equipment.
     */
    public function test_borrower_without_loans_receives_empty_collection(): void
    {
        $borrower = $this->createUser();
        $otherBorrower = $this->createUser();

        $this->createLoan($otherBorrower, 'Private Equipment');

        $this->actingAs($borrower, 'web');

        $loans = $this->query->outstandingForAuthenticatedBorrower();

        $this->assertCount(0, $loans);
        $this->assertTrue($loans->isEmpty());

        $this->assertDatabaseCount('loans', 1);
    }

    /**
     * Verify returned loans are excluded without deleting history.
     */
    public function test_returned_loans_are_excluded_and_preserved(): void
    {
        $borrower = $this->createUser();

        $returnedLoan = $this->createLoan(
            $borrower,
            'Returned Equipment',
            -5,
            true
        );

        $this->createLoan($borrower, 'Outstanding Equipment');

        $this->actingAs($borrower, 'web');

        $loans = $this->query->outstandingForAuthenticatedBorrower();

        $this->assertCount(1, $loans);

        $this->assertSame(
            'Outstanding Equipment',
            $loans->first()->item_name
        );

        $this->assertDatabaseHas('loans', [
            'id' => $returnedLoan->id,
            'borrower_id' => $borrower->id,
            'return_condition' => 'good',
            'return_condition_notes' => 'Private administrative return notes.',
        ]);

        $this->assertDatabaseCount('loans', 2);
    }

    /**
     * Verify a borrower with only historical loans receives no
     * outstanding loan information.
     */
    public function test_only_returned_loans_produce_empty_collection(): void
    {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Returned Laptop', -7, true);
        $this->createLoan($borrower, 'Returned Camera', -3, true);

        $this->actingAs($borrower, 'web');

        $loans = $this->query->outstandingForAuthenticatedBorrower();

        $this->assertTrue($loans->isEmpty());

        $this->assertDatabaseCount('loans', 2);
    }

    /**
     * Verify overdue, current-day, and future loan classifications.
     */
    public function test_loan_status_uses_database_calendar_date(): void
    {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Overdue Equipment', -1);
        $this->createLoan($borrower, 'Due Today Equipment', 0);
        $this->createLoan($borrower, 'Future Equipment', 5);

        $this->actingAs($borrower, 'web');

        $loans = $this->query->outstandingForAuthenticatedBorrower();

        $this->assertCount(3, $loans);

        $statuses = $loans->pluck('status', 'item_name');

        $this->assertSame('overdue', $statuses['Overdue Equipment']);
        $this->assertSame('active', $statuses['Due Today Equipment']);
        $this->assertSame('active', $statuses['Future Equipment']);
    }

    /**
     * Verify outstanding loans are ordered by ascending due date.
     */
    public function test_loans_are_ordered_by_ascending_due_date(): void
    {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Third Equipment', 10);
        $this->createLoan($borrower, 'First Equipment', -5);
        $this->createLoan($borrower, 'Second Equipment', 2);

        $this->actingAs($borrower, 'web');

        $loans = $this->query->outstandingForAuthenticatedBorrower();

        $this->assertSame(
            [
                'First Equipment',
                'Second Equipment',
                'Third Equipment',
            ],
            $loans->pluck('item_name')->all()
        );

        $this->assertSame(
            [
                $this->today->subDays(5)->toDateString(),
                $this->today->addDays(2)->toDateString(),
                $this->today->addDays(10)->toDateString(),
            ],
            $loans->pluck('due_date')->all()
        );
    }

    /**
     * Verify borrower-facing results contain only approved fields.
     */
    public function test_only_approved_response_fields_are_returned(): void
    {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Personal Laptop');

        $this->actingAs($borrower, 'web');

        $loans = $this->query->outstandingForAuthenticatedBorrower();

        $this->assertCount(1, $loans);

        $record = (array) $loans->first();

        $this->assertEqualsCanonicalizing(
            [
                'item_name',
                'checkout_date',
                'due_date',
                'status',
            ],
            array_keys($record)
        );

        $this->assertSame('Personal Laptop', $record['item_name']);
        $this->assertSame('active', $record['status']);

        $this->assertSame(
            $this->today->addDays(7)->toDateString(),
            $record['due_date']
        );
    }

    /**
     * Verify sensitive account and administrative fields are excluded.
     */
    public function test_private_and_administrative_fields_are_excluded(): void
    {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Personal Camera');

        $this->actingAs($borrower, 'web');

        $loans = $this->query->outstandingForAuthenticatedBorrower();

        $this->assertCount(1, $loans);

        $record = (array) $loans->first();

        $restrictedFields = [
            'id',
            'borrower_id',
            'equipment_id',
            'active_equipment_id',
            'borrower_name',
            'borrower_email',
            'email',
            'password',
            'password_hash',
            'role',
            'is_active',
            'asset_tag',
            'location',
            'return_date',
            'return_condition',
            'return_condition_notes',
            'created_at',
            'updated_at',
        ];

        foreach ($restrictedFields as $field) {
            $this->assertArrayNotHasKey($field, $record);
        }
    }

    /**
     * Verify administrative roles cannot retrieve personal borrower loans.
     */
    #[DataProvider('staffRoleProvider')]
    public function test_staff_cannot_use_personal_borrower_query(
        UserRole $role
    ): void {
        $staff = $this->createUser($role);
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Private Borrower Equipment');

        $this->actingAs($staff, 'web');

        $this->expectException(AuthorizationException::class);

        $this->query->outstandingForAuthenticatedBorrower();
    }

    /**
     * Verify inactive borrower accounts cannot retrieve private loans.
     */
    public function test_inactive_borrower_is_denied(): void
    {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Private Equipment');

        $borrower->is_active = false;
        $borrower->save();

        $this->actingAs($borrower->refresh(), 'web');

        $this->expectException(AuthorizationException::class);

        $this->query->outstandingForAuthenticatedBorrower();
    }

    /**
     * Verify unauthenticated callers cannot retrieve borrower loans.
     */
    public function test_unauthenticated_access_is_denied(): void
    {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Private Equipment');

        $this->assertGuest('web');

        $this->expectException(AuthorizationException::class);

        $this->query->outstandingForAuthenticatedBorrower();
    }

    /**
     * Verify an unpersisted user cannot establish database ownership
     * by supplying an existing borrower's identifier.
     */
    public function test_unpersisted_account_cannot_claim_borrower_loans(): void
    {
        $borrower = $this->createUser();

        $this->createLoan($borrower, 'Private Equipment');

        $unpersistedUser = User::factory()->make([
            'id' => $borrower->id,
            'role' => 'borrower',
            'is_active' => true,
        ]);

        $this->assertFalse($unpersistedUser->exists);

        $this->actingAs($unpersistedUser, 'web');

        $this->expectException(AuthorizationException::class);

        $this->query->outstandingForAuthenticatedBorrower();
    }

    /**
     * Verify reading personal loans preserves existing database records.
     */
    public function test_borrower_query_does_not_modify_existing_records(): void
    {
        $borrower = $this->createUser();
        $otherBorrower = $this->createUser();

        $this->createLoan($borrower, 'Personal Equipment');
        $this->createLoan($otherBorrower, 'Other Equipment');
        $this->createLoan($borrower, 'Historical Equipment', -5, true);

        $originalUsers = DB::table('users')->orderBy('id')->get();
        $originalEquipment = DB::table('equipment')->orderBy('id')->get();
        $originalLoans = DB::table('loans')->orderBy('id')->get();

        $this->actingAs($borrower, 'web');

        $loans = $this->query->outstandingForAuthenticatedBorrower();

        $this->assertCount(1, $loans);

        $this->assertEquals(
            $originalUsers,
            DB::table('users')->orderBy('id')->get()
        );

        $this->assertEquals(
            $originalEquipment,
            DB::table('equipment')->orderBy('id')->get()
        );

        $this->assertEquals(
            $originalLoans,
            DB::table('loans')->orderBy('id')->get()
        );
    }

    /**
     * Provide administrative roles excluded from personal loan access.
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
