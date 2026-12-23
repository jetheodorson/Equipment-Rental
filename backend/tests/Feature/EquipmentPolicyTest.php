<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Equipment;
use App\Models\User;
use App\Policies\EquipmentPolicy;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EquipmentPolicyTest extends TestCase
{
    /**
     * Create an in-memory account without modifying the database.
     */
    private function makeUser(
        string $role,
        bool $active = true
    ): User {
        return User::factory()->make([
            'id' => 1,
            'role' => $role,
            'is_active' => $active,
        ]);
    }

    /**
     * Create an in-memory equipment record.
     */
    private function makeEquipment(
        string $status = 'available'
    ): Equipment {
        return Equipment::factory()->make([
            'id' => 1,
            'status' => $status,
        ]);
    }

    /**
     * Verify Laravel automatically discovers the Equipment policy.
     */
    public function test_equipment_policy_is_automatically_discovered(): void
    {
        $this->assertInstanceOf(
            EquipmentPolicy::class,
            Gate::getPolicyFor(Equipment::class)
        );
    }

    /**
     * Verify equipment permissions for each recognized active role.
     */
    #[DataProvider('activeRoleProvider')]
    public function test_active_account_equipment_permissions(
        UserRole $role,
        bool $canBrowse,
        bool $canManage
    ): void {
        $user = $this->makeUser($role->value);
        $equipment = $this->makeEquipment();

        $gate = Gate::forUser($user);

        $this->assertSame(
            $canBrowse,
            $gate->allows('viewAny', Equipment::class)
        );

        $this->assertSame(
            $canManage,
            $gate->allows('create', Equipment::class)
        );

        $this->assertSame(
            $canManage,
            $gate->allows('update', $equipment)
        );

        $this->assertSame(
            $canManage,
            $gate->allows('delete', $equipment)
        );

        $this->assertSame(
            $canManage,
            $gate->allows('viewHistory', $equipment)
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
                true,
                true,
            ],
            'active department lead' => [
                UserRole::DepartmentLead,
                true,
                true,
            ],
        ];
    }

    /**
     * Verify inactive accounts cannot access equipment functionality.
     */
    #[DataProvider('recognizedRoleProvider')]
    public function test_inactive_accounts_are_denied_equipment_access(
        UserRole $role
    ): void {
        $user = $this->makeUser($role->value, false);
        $equipment = $this->makeEquipment();

        $gate = Gate::forUser($user);

        $this->assertFalse(
            $gate->allows('viewAny', Equipment::class)
        );

        $this->assertFalse(
            $gate->allows('create', Equipment::class)
        );

        $this->assertFalse($gate->allows('update', $equipment));
        $this->assertFalse($gate->allows('delete', $equipment));
        $this->assertFalse($gate->allows('viewHistory', $equipment));
    }

    /**
     * Verify unrecognized roles cannot access equipment functionality.
     */
    #[DataProvider('unrecognizedRoleProvider')]
    public function test_unrecognized_roles_are_denied_equipment_access(
        string $role
    ): void {
        $user = $this->makeUser($role);
        $equipment = $this->makeEquipment();

        $gate = Gate::forUser($user);

        $this->assertFalse(
            $gate->allows('viewAny', Equipment::class)
        );

        $this->assertFalse(
            $gate->allows('create', Equipment::class)
        );

        $this->assertFalse($gate->allows('update', $equipment));
        $this->assertFalse($gate->allows('delete', $equipment));
        $this->assertFalse($gate->allows('viewHistory', $equipment));
    }

    /**
     * Verify unauthenticated users cannot access equipment functionality.
     */
    public function test_unauthenticated_users_are_denied_equipment_access(): void
    {
        $equipment = $this->makeEquipment();

        $this->assertGuest('web');

        $this->assertFalse(
            Gate::allows('viewAny', Equipment::class)
        );

        $this->assertFalse(
            Gate::allows('create', Equipment::class)
        );

        $this->assertFalse(Gate::allows('update', $equipment));
        $this->assertFalse(Gate::allows('delete', $equipment));
        $this->assertFalse(Gate::allows('viewHistory', $equipment));
    }

    /**
     * Verify equipment status does not change role-based permissions.
     *
     * Equipment eligibility and database relationship restrictions
     * remain independent operational requirements.
     */
    #[DataProvider('equipmentStatusProvider')]
    public function test_equipment_status_preserves_role_permissions(
        UserRole $role,
        string $status,
        bool $canManage
    ): void {
        $user = $this->makeUser($role->value);
        $equipment = $this->makeEquipment($status);

        $gate = Gate::forUser($user);

        $this->assertSame($status, $equipment->status);

        $this->assertSame(
            $canManage,
            $gate->allows('update', $equipment)
        );

        $this->assertSame(
            $canManage,
            $gate->allows('delete', $equipment)
        );

        $this->assertSame(
            $canManage,
            $gate->allows('viewHistory', $equipment)
        );
    }

    /**
     * Verify borrowers cannot retrieve equipment loan history,
     * including equipment currently checked out to a borrower.
     */
    public function test_borrower_cannot_access_checked_out_equipment_history(): void
    {
        $borrower = $this->makeUser(UserRole::Borrower->value);

        $equipment = $this->makeEquipment('checked_out');

        $this->assertFalse(
            Gate::forUser($borrower)->allows('viewHistory', $equipment)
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

    /**
     * Generate every recognized role and equipment status combination.
     *
     * @return array<string, array{UserRole, string, bool}>
     */
    public static function equipmentStatusProvider(): array
    {
        $statuses = [
            'available',
            'checked_out',
            'maintenance',
            'retired',
        ];

        $cases = [];

        foreach (UserRole::cases() as $role) {
            foreach ($statuses as $status) {
                $description = sprintf(
                    '%s accessing %s equipment',
                    $role->value,
                    $status
                );

                $cases[$description] = [
                    $role,
                    $status,
                    in_array($role, [
                        UserRole::LabStaff,
                        UserRole::DepartmentLead,
                    ], true),
                ];
            }
        }

        return $cases;
    }
}
