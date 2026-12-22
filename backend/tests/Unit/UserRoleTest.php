<?php

namespace Tests\Unit;

use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UserRoleTest extends TestCase
{
    /**
     * Verify that only the three existing application roles are defined.
     */
    public function test_only_recognized_application_roles_are_defined(): void
    {
        $this->assertCount(3, UserRole::cases());

        $this->assertEqualsCanonicalizing(
            [
                'borrower',
                'lab_staff',
                'department_lead',
            ],
            array_column(UserRole::cases(), 'value')
        );
    }

    /**
     * Verify compatibility with existing MySQL role values.
     */
    public function test_existing_database_role_values_are_preserved(): void
    {
        $this->assertSame('borrower', UserRole::Borrower->value);
        $this->assertSame('lab_staff', UserRole::LabStaff->value);
        $this->assertSame('department_lead', UserRole::DepartmentLead->value);
    }

    /**
     * Verify that recognized role values resolve to the correct enum cases.
     */
    public function test_recognized_roles_resolve_to_expected_enum_cases(): void
    {
        $this->assertSame(
            UserRole::Borrower,
            UserRole::tryFrom('borrower')
        );

        $this->assertSame(
            UserRole::LabStaff,
            UserRole::tryFrom('lab_staff')
        );

        $this->assertSame(
            UserRole::DepartmentLead,
            UserRole::tryFrom('department_lead')
        );
    }

    /**
     * Verify that unrecognized role values cannot resolve to valid roles.
     */
    #[DataProvider('unrecognizedRoleProvider')]
    public function test_unrecognized_roles_are_rejected(string $role): void
    {
        $this->assertNull(UserRole::tryFrom($role));
    }

    /**
     * Provide invalid, legacy, and incorrectly formatted role values.
     *
     * @return array<string, array{string}>
     */
    public static function unrecognizedRoleProvider(): array
    {
        return [
            'empty role' => [''],
            'whitespace only' => [' '],
            'legacy admin role' => ['admin'],
            'legacy staff role' => ['staff'],
            'unrecognized administrator' => ['administrator'],
            'unrecognized super administrator' => ['super_admin'],
            'uppercase borrower' => ['BORROWER'],
            'uppercase lab staff' => ['LAB_STAFF'],
            'uppercase department lead' => ['DEPARTMENT_LEAD'],
            'borrower with leading whitespace' => [' borrower'],
            'borrower with trailing whitespace' => ['borrower '],
            'incorrect lab staff separator' => ['lab-staff'],
            'incorrect department lead separator' => ['department-lead'],
            'numeric role' => ['1'],
            'unknown role' => ['unknown'],
        ];
    }
}
