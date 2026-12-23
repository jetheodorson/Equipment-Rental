<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserPolicyTest extends TestCase
{
    /**
     * Create an in-memory account without modifying the database.
     */
    private function makeUser(
        string $role,
        int $id,
        bool $active = true
    ): User {
        return User::factory()->make([
            'id' => $id,
            'role' => $role,
            'is_active' => $active,
        ]);
    }

    /**
     * Verify Laravel automatically discovers the User policy.
     */
    public function test_user_policy_is_automatically_discovered(): void
    {
        $this->assertInstanceOf(
            UserPolicy::class,
            Gate::getPolicyFor(User::class)
        );
    }

    /**
     * Verify registered user listing permissions.
     */
    #[DataProvider('viewAnyProvider')]
    public function test_user_listing_permissions(
        string $role,
        bool $expected
    ): void {
        $user = $this->makeUser($role, 1);

        $this->assertSame(
            $expected,
            Gate::forUser($user)->allows('viewAny', User::class)
        );
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function viewAnyProvider(): array
    {
        return [
            'borrower denied' => ['borrower', false],
            'lab staff allowed' => ['lab_staff', true],
            'department lead allowed' => ['department_lead', true],
        ];
    }

    /**
     * Verify account creation permissions for every role combination.
     */
    #[DataProvider('createProvider')]
    public function test_account_creation_permissions(
        string $role,
        string $requestedRole,
        bool $expected
    ): void {
        $user = $this->makeUser($role, 1);

        $this->assertSame(
            $expected,
            Gate::forUser($user)->allows(
                'create',
                [User::class, $requestedRole]
            )
        );
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function createProvider(): array
    {
        return [
            'borrower creates borrower' => [
                'borrower', 'borrower', false,
            ],
            'borrower creates lab staff' => [
                'borrower', 'lab_staff', false,
            ],
            'borrower creates department lead' => [
                'borrower', 'department_lead', false,
            ],
            'lab staff creates borrower' => [
                'lab_staff', 'borrower', true,
            ],
            'lab staff creates lab staff' => [
                'lab_staff', 'lab_staff', false,
            ],
            'lab staff creates department lead' => [
                'lab_staff', 'department_lead', false,
            ],
            'department lead creates borrower' => [
                'department_lead', 'borrower', true,
            ],
            'department lead creates lab staff' => [
                'department_lead', 'lab_staff', true,
            ],
            'department lead creates department lead' => [
                'department_lead', 'department_lead', true,
            ],
        ];
    }

    /**
     * Verify account updates against existing and requested roles.
     */
    #[DataProvider('updateProvider')]
    public function test_account_update_permissions(
        string $role,
        string $targetRole,
        string $requestedRole,
        bool $expected
    ): void {
        $user = $this->makeUser($role, 1);
        $target = $this->makeUser($targetRole, 2);

        $this->assertSame(
            $expected,
            Gate::forUser($user)->allows(
                'update',
                [$target, $requestedRole]
            )
        );
    }

    /**
     * Generate all 27 account update permission combinations.
     *
     * @return array<string, array{string, string, string, bool}>
     */
    public static function updateProvider(): array
    {
        $roles = [
            'borrower',
            'lab_staff',
            'department_lead',
        ];

        $cases = [];

        foreach ($roles as $role) {
            foreach ($roles as $targetRole) {
                foreach ($roles as $requestedRole) {
                    $expected = match ($role) {
                        'department_lead' => true,
                        'lab_staff' => $targetRole === 'borrower'
                            && $requestedRole === 'borrower',
                        default => false,
                    };

                    $description = sprintf(
                        '%s updates %s to %s',
                        $role,
                        $targetRole,
                        $requestedRole
                    );

                    $cases[$description] = [
                        $role,
                        $targetRole,
                        $requestedRole,
                        $expected,
                    ];
                }
            }
        }

        return $cases;
    }

    /**
     * Verify deletion permissions for other user accounts.
     */
    #[DataProvider('deleteProvider')]
    public function test_account_deletion_permissions(
        string $role,
        string $targetRole,
        bool $expected
    ): void {
        $user = $this->makeUser($role, 1);
        $target = $this->makeUser($targetRole, 2);

        $this->assertSame(
            $expected,
            Gate::forUser($user)->allows('delete', $target)
        );
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function deleteProvider(): array
    {
        return [
            'borrower deletes borrower' => [
                'borrower', 'borrower', false,
            ],
            'borrower deletes lab staff' => [
                'borrower', 'lab_staff', false,
            ],
            'borrower deletes department lead' => [
                'borrower', 'department_lead', false,
            ],
            'lab staff deletes borrower' => [
                'lab_staff', 'borrower', true,
            ],
            'lab staff deletes lab staff' => [
                'lab_staff', 'lab_staff', false,
            ],
            'lab staff deletes department lead' => [
                'lab_staff', 'department_lead', false,
            ],
            'department lead deletes borrower' => [
                'department_lead', 'borrower', true,
            ],
            'department lead deletes lab staff' => [
                'department_lead', 'lab_staff', true,
            ],
            'department lead deletes department lead' => [
                'department_lead', 'department_lead', true,
            ],
        ];
    }

    /**
     * Verify self-deletion is prohibited for every recognized role.
     */
    #[DataProvider('recognizedRoleProvider')]
    public function test_users_cannot_delete_their_own_accounts(
        UserRole $role
    ): void {
        $user = $this->makeUser($role->value, 1);

        $this->assertFalse(
            Gate::forUser($user)->allows('delete', $user)
        );
    }

    /**
     * Verify separate model instances representing the same account
     * cannot bypass self-deletion protection.
     */
    public function test_matching_account_identifiers_prevent_self_deletion(): void
    {
        $user = $this->makeUser('department_lead', 1);
        $target = $this->makeUser('department_lead', 1);

        $this->assertNotSame($user, $target);

        $this->assertTrue($user->is($target));

        $this->assertFalse(
            Gate::forUser($user)->allows('delete', $target)
        );
    }

    /**
     * Preserve existing Department Lead self-update permissions.
     */
    #[DataProvider('recognizedRoleProvider')]
    public function test_department_lead_can_update_own_role(
        UserRole $requestedRole
    ): void {
        $user = $this->makeUser('department_lead', 1);

        $this->assertTrue(
            Gate::forUser($user)->allows(
                'update',
                [$user, $requestedRole->value]
            )
        );
    }

    /**
     * Verify Lab Staff cannot modify their own account.
     */
    #[DataProvider('recognizedRoleProvider')]
    public function test_lab_staff_cannot_update_own_account(
        UserRole $requestedRole
    ): void {
        $user = $this->makeUser('lab_staff', 1);

        $this->assertFalse(
            Gate::forUser($user)->allows(
                'update',
                [$user, $requestedRole->value]
            )
        );
    }

    /**
     * Verify inactive accounts cannot administer users.
     */
    #[DataProvider('recognizedRoleProvider')]
    public function test_inactive_accounts_are_denied_administration(
        UserRole $role
    ): void {
        $user = $this->makeUser($role->value, 1, false);
        $target = $this->makeUser('borrower', 2);

        $gate = Gate::forUser($user);

        $this->assertFalse($gate->allows('viewAny', User::class));

        $this->assertFalse(
            $gate->allows('create', [User::class, 'borrower'])
        );

        $this->assertFalse(
            $gate->allows('update', [$target, 'borrower'])
        );

        $this->assertFalse($gate->allows('delete', $target));
    }

    /**
     * Verify inactive borrower accounts remain manageable by
     * authorized personnel for account reactivation.
     */
    #[DataProvider('administrativeRoleProvider')]
    public function test_authorized_staff_can_manage_inactive_borrowers(
        UserRole $role
    ): void {
        $user = $this->makeUser($role->value, 1);
        $target = $this->makeUser('borrower', 2, false);

        $this->assertTrue(
            Gate::forUser($user)->allows(
                'update',
                [$target, 'borrower']
            )
        );
    }

    /**
     * Verify invalid requested roles are rejected even when the
     * authenticated account has Department Lead permissions.
     */
    #[DataProvider('invalidRoleProvider')]
    public function test_invalid_requested_roles_are_rejected(
        string $requestedRole
    ): void {
        $user = $this->makeUser('department_lead', 1);
        $target = $this->makeUser('borrower', 2);

        $gate = Gate::forUser($user);

        $this->assertFalse(
            $gate->allows('create', [User::class, $requestedRole])
        );

        $this->assertFalse(
            $gate->allows('update', [$target, $requestedRole])
        );
    }

    /**
     * Verify missing requested roles cannot authorize account changes.
     */
    public function test_missing_requested_roles_are_rejected(): void
    {
        $user = $this->makeUser('department_lead', 1);
        $target = $this->makeUser('borrower', 2);

        $gate = Gate::forUser($user);

        $this->assertFalse($gate->allows('create', User::class));
        $this->assertFalse($gate->allows('update', $target));
    }

    /**
     * Verify unrecognized authenticated roles cannot administer users.
     */
    #[DataProvider('invalidRoleProvider')]
    public function test_unrecognized_accounts_are_denied_administration(
        string $role
    ): void {
        $user = $this->makeUser($role, 1);
        $target = $this->makeUser('borrower', 2);

        $gate = Gate::forUser($user);

        $this->assertFalse($gate->allows('viewAny', User::class));

        $this->assertFalse(
            $gate->allows('create', [User::class, 'borrower'])
        );

        $this->assertFalse(
            $gate->allows('update', [$target, 'borrower'])
        );

        $this->assertFalse($gate->allows('delete', $target));
    }

    /**
     * Verify unauthenticated users cannot administer accounts.
     */
    public function test_unauthenticated_users_are_denied_administration(): void
    {
        $target = $this->makeUser('borrower', 2);

        $this->assertGuest('web');

        $this->assertFalse(Gate::allows('viewAny', User::class));

        $this->assertFalse(
            Gate::allows('create', [User::class, 'borrower'])
        );

        $this->assertFalse(
            Gate::allows('update', [$target, 'borrower'])
        );

        $this->assertFalse(Gate::allows('delete', $target));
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
    public static function administrativeRoleProvider(): array
    {
        return [
            'lab staff' => [UserRole::LabStaff],
            'department lead' => [UserRole::DepartmentLead],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidRoleProvider(): array
    {
        return [
            'empty role' => [''],
            'legacy administrator' => ['admin'],
            'legacy staff' => ['staff'],
            'unknown role' => ['unknown'],
            'super administrator' => ['super_admin'],
            'uppercase privileged role' => ['DEPARTMENT_LEAD'],
            'leading whitespace' => [' department_lead'],
            'trailing whitespace' => ['department_lead '],
        ];
    }
}
