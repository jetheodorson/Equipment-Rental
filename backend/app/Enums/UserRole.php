<?php

namespace App\Enums;

/**
 * Defines the recognized Equipment Rental application roles.
 *
 * Backing values must remain compatible with the existing MySQL
 * users.role column and application authentication responses.
 */
enum UserRole: string
{
    case Borrower = 'borrower';

    case LabStaff = 'lab_staff';

    case DepartmentLead = 'department_lead';
}
