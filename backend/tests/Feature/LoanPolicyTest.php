<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Loan;
use App\Models\User;
use App\Policies\LoanPolicy;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoanPolicyTest extends TestCase
{
    /**
     * Create an in-memory account without modifying the database.
     */
    private function makeUser(
        string $role,
        int $id = 1,
        bool $active = true
    ): User {
        return User::factory()->make([
            'id' => $id,
            'role' => $role,
            'is_active' => $active,
        ]);
    }

    /**
     * Create an in-memory loan without creating related database records.
     */
    private function makeLoan(
        int $borrowerId = 1,
        bool $returned = false,
        bool $overdue = false
    ): Loan {
        return Loan::factory()->make([
            'id' => 1,
            'borrower_id' => $borrowerId,
            'equipment_id' => 1,
            'checkout_date' => now()->subDays(14),
            'due_date' => $overdue
                ? now()->subDays(3)->toDateString()
                : now()->addDays(7)->toDateString(),
            'return_date' => $returned ? now() : null,
        ]);
    }

    /**
     * Verify Laravel automatically discovers the Loan policy.
     */
    public function test_loan_policy_is_automatically_discovered(): void
    {
        $this->assertInstanceOf(
            LoanPolicy::class,
            Gate::getPolicyFor(Loan::class)
        );
    }

    /**
     * Verify the complete loan permission matrix for active accounts.
     */
    #[DataProvider('activeRoleProvider')]
    public function test_active_account_loan_permissions(
        UserRole $role,
        bool $borrowerAccess,
        bool $staffAccess
    ): void {
        $user = $this->makeUser($role->value);
        $loan = $this->makeLoan();

        $gate = Gate::forUser($user);

        $this->assertSame(
            $borrowerAccess,
            $gate->allows('viewMyLoans', Loan::class)
        );

        $this->assertSame(
            $borrowerAccess,
            $gate->allows('viewOwnLoan', $loan)
        );

        $this->assertSame(
            $staffAccess,
            $gate->allows('viewAny', Loan::class)
        );

        $this->assertSame(
            $staffAccess,
            $gate->allows('viewCheckoutOptions', Loan::class)
        );

        $this->assertSame(
            $staffAccess,
            $gate->allows('viewActiveLoans', Loan::class)
        );

        $this->assertSame(
            $staffAccess,
            $gate->allows('viewOverdueLoans', Loan::class)
        );

        $this->assertSame(
            $staffAccess,
            $gate->allows('viewBorrowerLoans', Loan::class)
        );

        $this->assertSame(
            $staffAccess,
            $gate->allows('viewBorrowerHistory', Loan::class)
        );

        $this->assertSame(
            $staffAccess,
            $gate->allows('checkout', Loan::class)
        );

        $this->assertSame(
            $staffAccess,
            $gate->allows('returnEquipment', $loan)
        );
    }

    /**
     * Provide expected permissions for recognized active accounts.
     *
     * @return array<string, array{UserRole, bool, bool}>
     */
    public static function activeRoleProvider(): array
    {
        return [
            'active borrower' => [
                UserRole::Borrower,
                true,
                false,
            ],
            'active lab staff' => [
                UserRole::LabStaff,
                false,
                true,
            ],
            'active department lead' => [
                UserRole::DepartmentLead,
                false,
                true,
            ],
        ];
    }

    /**
     * Verify borrower ownership restrictions across loan states.
     */
    #[DataProvider('borrowerOwnershipProvider')]
    public function test_borrower_ownership_restrictions(
        int $borrowerId,
        bool $returned,
        bool $overdue,
        bool $expected
    ): void {
        $borrower = $this->makeUser(
            UserRole::Borrower->value,
            1
        );

        $loan = $this->makeLoan(
            $borrowerId,
            $returned,
            $overdue
        );

        $this->assertSame(
            $expected,
            Gate::forUser($borrower)->allows('viewOwnLoan', $loan)
        );
    }

    /**
     * Provide ownership combinations for outstanding and returned loans.
     *
     * @return array<string, array{int, bool, bool, bool}>
     */
    public static function borrowerOwnershipProvider(): array
    {
        return [
            'own active loan' => [
                1, false, false, true,
            ],
            'own overdue loan' => [
                1, false, true, true,
            ],
            'own returned loan' => [
                1, true, false, false,
            ],
            'own returned previously overdue loan' => [
                1, true, true, false,
            ],
            'another borrower active loan' => [
                2, false, false, false,
            ],
            'another borrower overdue loan' => [
                2, false, true, false,
            ],
            'another borrower returned loan' => [
                2, true, false, false,
            ],
            'another borrower returned previously overdue loan' => [
                2, true, true, false,
            ],
        ];
    }

    /**
     * Verify borrowers cannot access administrative loan operations.
     */
    #[DataProvider('staffOperationProvider')]
    public function test_borrower_cannot_access_staff_operations(
        string $ability
    ): void {
        $borrower = $this->makeUser(UserRole::Borrower->value);

        $this->assertFalse(
            Gate::forUser($borrower)->allows($ability, Loan::class)
        );
    }

    /**
     * Provide staff-exclusive collection and checkout operations.
     *
     * @return array<string, array{string}>
     */
    public static function staffOperationProvider(): array
    {
        return [
            'all loans' => ['viewAny'],
            'checkout options' => ['viewCheckoutOptions'],
            'active loans' => ['viewActiveLoans'],
            'overdue loans' => ['viewOverdueLoans'],
            'specific borrower loans' => ['viewBorrowerLoans'],
            'borrower history' => ['viewBorrowerHistory'],
            'equipment checkout' => ['checkout'],
        ];
    }

    /**
     * Verify borrowers cannot process returns for their own equipment.
     */
    public function test_borrower_cannot_return_own_loan(): void
    {
        $borrower = $this->makeUser(UserRole::Borrower->value);
        $loan = $this->makeLoan();

        $this->assertFalse(
            Gate::forUser($borrower)->allows('returnEquipment', $loan)
        );
    }

    /**
     * Verify borrowers cannot process another borrower's return.
     */
    public function test_borrower_cannot_return_another_borrowers_loan(): void
    {
        $borrower = $this->makeUser(UserRole::Borrower->value);
        $loan = $this->makeLoan(2);

        $this->assertFalse(
            Gate::forUser($borrower)->allows('returnEquipment', $loan)
        );
    }

    /**
     * Verify staff roles cannot access borrower-exclusive functionality,
     * even when a loan contains their account identifier.
     */
    #[DataProvider('staffRoleProvider')]
    public function test_staff_cannot_access_borrower_exclusive_operations(
        UserRole $role
    ): void {
        $user = $this->makeUser($role->value);
        $loan = $this->makeLoan();

        $gate = Gate::forUser($user);

        $this->assertFalse(
            $gate->allows('viewMyLoans', Loan::class)
        );

        $this->assertFalse(
            $gate->allows('viewOwnLoan', $loan)
        );
    }

    /**
     * Verify inactive accounts are denied all loan permissions.
     */
    #[DataProvider('recognizedRoleProvider')]
    public function test_inactive_accounts_are_denied_loan_access(
        UserRole $role
    ): void {
        $user = $this->makeUser($role->value, 1, false);

        $this->assertAllLoanPermissionsDenied($user);
    }

    /**
     * Verify invalid application roles are denied all loan permissions.
     */
    #[DataProvider('unrecognizedRoleProvider')]
    public function test_unrecognized_roles_are_denied_loan_access(
        string $role
    ): void {
        $user = $this->makeUser($role);

        $this->assertAllLoanPermissionsDenied($user);
    }

    /**
     * Verify unauthenticated users cannot access loan functionality.
     */
    public function test_unauthenticated_users_are_denied_loan_access(): void
    {
        $this->assertGuest('web');

        $this->assertAllLoanPermissionsDenied(null);
    }

    /**
     * Verify every loan policy ability rejects unauthorized identities.
     */
    private function assertAllLoanPermissionsDenied(?User $user): void
    {
        $loan = $this->makeLoan();

        $gate = Gate::forUser($user);

        $this->assertFalse(
            $gate->allows('viewMyLoans', Loan::class)
        );

        $this->assertFalse(
            $gate->allows('viewOwnLoan', $loan)
        );

        $this->assertFalse(
            $gate->allows('viewAny', Loan::class)
        );

        $this->assertFalse(
            $gate->allows('viewCheckoutOptions', Loan::class)
        );

        $this->assertFalse(
            $gate->allows('viewActiveLoans', Loan::class)
        );

        $this->assertFalse(
            $gate->allows('viewOverdueLoans', Loan::class)
        );

        $this->assertFalse(
            $gate->allows('viewBorrowerLoans', Loan::class)
        );

        $this->assertFalse(
            $gate->allows('viewBorrowerHistory', Loan::class)
        );

        $this->assertFalse(
            $gate->allows('checkout', Loan::class)
        );

        $this->assertFalse(
            $gate->allows('returnEquipment', $loan)
        );
    }

    /**
     * Verify an account without an established identifier cannot
     * establish ownership of a loan.
     */
    public function test_missing_account_identifier_denies_ownership(): void
    {
        $borrower = User::factory()->make([
            'role' => UserRole::Borrower->value,
            'is_active' => true,
        ]);

        $loan = $this->makeLoan();

        $this->assertNull($borrower->getKey());

        $this->assertFalse(
            Gate::forUser($borrower)->allows('viewOwnLoan', $loan)
        );
    }

    /**
     * Verify missing borrower information cannot establish ownership.
     */
    public function test_missing_borrower_identifier_denies_ownership(): void
    {
        $borrower = $this->makeUser(UserRole::Borrower->value);
        $loan = $this->makeLoan();

        unset($loan->borrower_id);

        $this->assertArrayNotHasKey(
            'borrower_id',
            $loan->getAttributes()
        );

        $this->assertFalse(
            Gate::forUser($borrower)->allows('viewOwnLoan', $loan)
        );
    }

    /**
     * Verify missing return information cannot establish that
     * a loan is outstanding.
     */
    public function test_missing_return_date_attribute_denies_ownership(): void
    {
        $borrower = $this->makeUser(UserRole::Borrower->value);
        $loan = $this->makeLoan();

        unset($loan->return_date);

        $this->assertArrayNotHasKey(
            'return_date',
            $loan->getAttributes()
        );

        $this->assertFalse(
            Gate::forUser($borrower)->allows('viewOwnLoan', $loan)
        );
    }

    /**
     * Verify null borrower identifiers cannot establish ownership.
     */
    public function test_null_borrower_identifier_denies_ownership(): void
    {
        $borrower = $this->makeUser(UserRole::Borrower->value);
        $loan = $this->makeLoan();

        $loan->borrower_id = null;

        $this->assertFalse(
            Gate::forUser($borrower)->allows('viewOwnLoan', $loan)
        );
    }

    /**
     * Verify two borrowers can access only their respective loans.
     */
    public function test_borrower_ownership_is_mutually_isolated(): void
    {
        $firstBorrower = $this->makeUser('borrower', 1);
        $secondBorrower = $this->makeUser('borrower', 2);

        $firstLoan = $this->makeLoan(1);
        $secondLoan = $this->makeLoan(2);

        $firstGate = Gate::forUser($firstBorrower);
        $secondGate = Gate::forUser($secondBorrower);

        $this->assertTrue(
            $firstGate->allows('viewOwnLoan', $firstLoan)
        );

        $this->assertFalse(
            $firstGate->allows('viewOwnLoan', $secondLoan)
        );

        $this->assertTrue(
            $secondGate->allows('viewOwnLoan', $secondLoan)
        );

        $this->assertFalse(
            $secondGate->allows('viewOwnLoan', $firstLoan)
        );
    }

    /**
     * Provide all recognized application roles.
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
     * Provide recognized administrative roles.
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

    /**
     * Provide invalid, legacy, and incorrectly formatted roles.
     *
     * @return array<string, array{string}>
     */
    public static function unrecognizedRoleProvider(): array
    {
        return [
            'empty role' => [''],
            'whitespace only' => [' '],
            'legacy administrator' => ['admin'],
            'legacy staff' => ['staff'],
            'unknown role' => ['unknown'],
            'super administrator' => ['super_admin'],
            'uppercase borrower' => ['BORROWER'],
            'uppercase lab staff' => ['LAB_STAFF'],
            'uppercase department lead' => ['DEPARTMENT_LEAD'],
            'leading whitespace' => [' department_lead'],
            'trailing whitespace' => ['department_lead '],
            'incorrect separator' => ['department-lead'],
            'numeric role' => ['1'],
        ];
    }
}
