<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthorizationGateTest extends TestCase
{
    /**
     * Verify all shared authorization gates are registered.
     */
    public function test_authorization_gates_are_registered(): void
    {
        $this->assertTrue(Gate::has('access-borrower'));
        $this->assertTrue(Gate::has('access-staff'));
        $this->assertTrue(Gate::has('access-department-lead'));
    }

    /**
     * Verify unauthenticated users cannot access protected functionality.
     */
    public function test_unauthenticated_users_are_denied_all_gates(): void
    {
        $this->assertGuest('web');

        $this->assertFalse(Gate::allows('access-borrower'));
        $this->assertFalse(Gate::allows('access-staff'));
        $this->assertFalse(Gate::allows('access-department-lead'));
    }

    /**
     * Verify the complete permission matrix for active accounts.
     */
    #[DataProvider('activeRoleProvider')]
    public function test_active_account_permissions(
        UserRole $role,
        bool $borrowerAccess,
        bool $staffAccess,
        bool $departmentLeadAccess
    ): void {
        $user = User::factory()->make([
            'role' => $role->value,
            'is_active' => true,
        ]);

        $gate = Gate::forUser($user);

        $this->assertSame(
            $borrowerAccess,
            $gate->allows('access-borrower')
        );

        $this->assertSame(
            $staffAccess,
            $gate->allows('access-staff')
        );

        $this->assertSame(
            $departmentLeadAccess,
            $gate->allows('access-department-lead')
        );
    }

    /**
     * Define expected permissions for each recognized active role.
     *
     * @return array<string, array{UserRole, bool, bool, bool}>
     */
    public static function activeRoleProvider(): array
    {
        return [
            'active borrower' => [
                UserRole::Borrower,
                true,
                false,
                false,
            ],
            'active lab staff' => [
                UserRole::LabStaff,
                false,
                true,
                false,
            ],
            'active department lead' => [
                UserRole::DepartmentLead,
                false,
                true,
                true,
            ],
        ];
    }

    /**
     * Verify inactive accounts are denied regardless of assigned role.
     */
    #[DataProvider('inactiveRoleProvider')]
    public function test_inactive_accounts_are_denied_all_gates(
        UserRole $role
    ): void {
        $user = User::factory()->make([
            'role' => $role->value,
            'is_active' => false,
        ]);

        $gate = Gate::forUser($user);

        $this->assertFalse($gate->allows('access-borrower'));
        $this->assertFalse($gate->allows('access-staff'));
        $this->assertFalse($gate->allows('access-department-lead'));
    }

    /**
     * Provide all recognized roles with inactive account status.
     *
     * @return array<string, array{UserRole}>
     */
    public static function inactiveRoleProvider(): array
    {
        return [
            'inactive borrower' => [UserRole::Borrower],
            'inactive lab staff' => [UserRole::LabStaff],
            'inactive department lead' => [UserRole::DepartmentLead],
        ];
    }

    /**
     * Verify unrecognized roles cannot obtain application permissions.
     */
    #[DataProvider('unrecognizedRoleProvider')]
    public function test_unrecognized_roles_are_denied_all_gates(
        string $role
    ): void {
        $user = User::factory()->make([
            'role' => $role,
            'is_active' => true,
        ]);

        $gate = Gate::forUser($user);

        $this->assertFalse($gate->allows('access-borrower'));
        $this->assertFalse($gate->allows('access-staff'));
        $this->assertFalse($gate->allows('access-department-lead'));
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
