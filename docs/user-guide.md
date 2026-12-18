# Equipment Rental — User Guide

## 1. Introduction

Equipment Rental is a web-based application designed to simplify equipment inventory management, borrowing, returns, and equipment accountability.

The application provides a centralized interface for managing equipment availability, tracking outstanding loans, monitoring overdue equipment, and maintaining historical records.

### 1.1 Purpose

This guide provides instructions for completing common application tasks, understanding account permissions, and resolving common issues.

### 1.2 Intended Audience

Equipment Rental supports three user roles.

| Role            | Primary Responsibilities                                      |
| --------------- | ------------------------------------------------------------- |
| Borrower        | View equipment availability and monitor personal loans        |
| Lab Staff       | Manage equipment, borrower accounts, checkouts, and returns   |
| Department Lead | Oversee equipment operations, user accounts, and staff access |

### 1.3 Application Access

An active user account is required to access protected application functionality.

Contact an authorized staff member or application administrator if you require an account or assistance accessing the application.

### 1.4 Documentation Scope

This guide describes the application functionality available during the current development phase.

Equipment Rental is undergoing continued development. Interface elements, navigation, and screenshots may change as improvements are introduced.

Some screenshots may display the original Equipment Checkout branding.

For local installation and development instructions, see the [Project README](../README.md).

## 2. User Roles and Permissions

| Functionality              | Borrower | Lab Staff | Department Lead |
| -------------------------- | -------- | --------- | --------------- |
| View equipment             | Yes      | Yes       | Yes             |
| View personal loans        | Yes      | No        | No              |
| Add equipment              | No       | Yes       | Yes             |
| Edit equipment             | No       | Yes       | Yes             |
| Delete eligible equipment  | No       | Yes       | Yes             |
| Check out equipment        | No       | Yes       | Yes             |
| Check in equipment         | No       | Yes       | Yes             |
| View overdue loans         | No       | Yes       | Yes             |
| View equipment history     | No       | Yes       | Yes             |
| Manage borrower accounts   | No       | Yes       | Yes             |
| Manage staff accounts      | No       | No        | Yes             |
| Assign staff roles         | No       | No        | Yes             |
| View borrower loan history | No       | Yes       | Yes             |

### 2.1 Account Management Restrictions

- Lab Staff can view registered users and manage borrower accounts.
- Lab Staff cannot create, modify, or delete staff accounts.
- Department Leads can manage borrower and staff accounts.
- Only Department Leads can assign staff roles.
- Users cannot delete their own accounts.

### 2.2 Account Status

Accounts may be activated or deactivated by authorized personnel.

Deactivated accounts cannot access protected application functionality. Existing authenticated sessions are revoked when the application detects an inactive account during a protected request.

### 2.3 Authorization

Application permissions are determined by the authenticated user's assigned role.

Access restrictions are enforced by the application server. Attempting to access restricted functionality may result in an access-denied message.

## 3. Getting Started

### 3.1 Logging In

![Application Login](screenshots/25-login.png)

1. Open the Equipment Rental application.
2. Select Login.
3. Enter your registered email address.
4. Enter your password.
5. Submit the login form.

After successful authentication, the application displays navigation options appropriate to your assigned role.

If you cannot log in, verify your credentials or contact an authorized staff member.

### 3.2 Logging Out

1. Open the user dropdown menu in the application header.
2. Select Logout.
3. Verify that your authenticated session has ended.

Always log out when finished, especially when using a shared computer.

## 4. Borrower Guide

Borrowers can view equipment inventory and monitor their own active loans.

### 4.1 Viewing Equipment

![Equipment Inventory](screenshots/05-equipment-list.png)

Open the equipment inventory to review:

- Equipment name.
- Asset tag.
- Description.
- Location.
- Availability status.
- Equipment condition.

Contact a staff member to borrow or return equipment.

### 4.2 Viewing My Loans

![Borrower My Loans](screenshots/24-my-loans.png)

1. Open My Loans.
2. Review your currently borrowed equipment.
3. Check the checkout date, due date, and loan status.
4. Return equipment by its assigned due date.

Active loans represent equipment that has not yet been returned. Overdue loans indicate equipment that has passed its required return date.

If you have no outstanding loans, the application displays an empty-state message.

Borrowers cannot access another borrower's loan records or perform administrative operations.

## 5. Lab Staff and Department Lead Guide

Lab Staff and Department Lead are responsible for managing equipment, users, checkouts, returns, and loan records.

### 5.1 Dashboard

The administrative Dashboard provides an overview of equipment
inventory and loan activity, including equipment availability,
outstanding loans, and overdue equipment.

Use the application navigation to access Equipment, Loans,
and Users according to your assigned permissions.

### 5.2 Equipment Management

#### Viewing Equipment

1. Open Equipment from the navigation menu.
2. Use the search field to locate equipment.
3. Apply a status filter to narrow the results.
4. Select an equipment record to view its details.
5. Review equipment information and available loan history.

Authorized users can add, edit, and delete eligible equipment
records from the consolidated Equipment interface.

#### Adding Equipment

1. Open the equipment creation form.
2. Enter the equipment information.
3. Select the appropriate status and condition.
4. Submit the form.
5. Verify that the equipment was added successfully.

| Field               | Requirement                              |
| ------------------- | ---------------------------------------- |
| Equipment Name      | Required, maximum 150 characters         |
| Asset Tag           | Required, unique, maximum 100 characters |
| Description         | Optional                                 |
| Location            | Optional, maximum 150 characters         |
| Status              | Defaults to Available                    |
| Equipment Condition | Defaults to Good                         |

New equipment defaults to Available status and Good condition.

#### Editing Equipment

1. Locate the equipment item in the inventory.
2. Select its edit action.
3. Update the necessary information.
4. Save the changes.
5. Verify the updated equipment record.

Use checkout and check-in operations to manage equipment loans rather than manually changing equipment status to represent a loan.

#### Deleting Equipment

1. Locate the equipment item.
2. Select Delete.
3. Review the confirmation prompt.
4. Confirm or cancel the deletion.

Equipment cannot be deleted when the database prevents removal because of related records.

To remove equipment from active service while preserving its historical records, change its status to Retired.

Always verify that an equipment item is no longer on loan before retiring it.

### 5.3 Equipment Statuses

| Status      | Description                                   |
| ----------- | --------------------------------------------- |
| Available   | Equipment is available for checkout.          |
| Checked Out | Equipment is currently borrowed.              |
| Maintenance | Equipment requires maintenance or inspection. |
| Retired     | Equipment is no longer in active service.     |

### 5.4 Equipment Conditions

| Condition | Description                                        |
| --------- | -------------------------------------------------- |
| Excellent | Equipment is in excellent physical condition.      |
| Good      | Equipment is in normal working condition.          |
| Fair      | Equipment shows noticeable wear.                   |
| Poor      | Equipment shows significant wear or deterioration. |
| Damaged   | Equipment has documented damage.                   |

## 6. Loan Management

### 6.1 Checking Out Equipment

![Equipment Checkout](screenshots/14-default-return-date.png)

1. Open Loans from the navigation menu.
2. Select New Checkout.
3. Search for and select available equipment.
4. Search for and select the borrower.
5. Review or adjust the automatically populated return date.
6. Submit the checkout.
7. Verify that the loan appears in the active loan list.

Before completing the checkout:

- Verify the equipment is available.
- Verify the correct borrower has been selected.
- Verify the borrower is eligible to receive equipment.
- Verify the return date is valid.

An equipment item cannot have multiple active loans simultaneously.

### 6.2 Checking In Equipment

![Equipment Check-In](screenshots/26-check-in.png)

1. Open the active equipment loans.
2. Locate the equipment being returned.
3. Select Check In.
4. Verify the equipment, asset tag, and borrower.
5. Select the return condition.
6. Enter optional condition notes.
7. Confirm the check-in.
8. Verify the successful return confirmation.

Available return conditions:

| Condition     | Description                                     |
| ------------- | ----------------------------------------------- |
| Working       | Equipment was returned in working condition.    |
| Damaged       | Equipment was returned with damage.             |
| Missing Parts | Equipment was returned with missing components. |

Condition notes can be used to document damage, missing parts, or other issues discovered during inspection.

After a successful check-in, the completed loan is removed from the active-loan list.

### 6.3 Viewing Active Loans

Open the active-loan functionality to review equipment that has been checked out but has not yet been returned.

Use this information to identify outstanding equipment, responsible borrowers, and upcoming return dates.

### 6.4 Viewing Overdue Loans

Open the overdue-loan functionality to review equipment that has not been returned by its due date.

The overdue information includes the equipment, borrower, due date, and number of days overdue.

Use this information to prioritize follow-up with borrowers and recover outstanding equipment.

An overdue loan remains outstanding until its return is processed.

### 6.5 Viewing Loans

The Loans page provides three views:

- Active: Outstanding equipment loans.
- Overdue: Outstanding loans past their required return date.
- All: Current and historical loan records.

Use the available loan actions to process equipment returns
and review loan information.

## 7. User Management

![User Management](screenshots/10-users-list.png)

Lab Staff can manage borrower accounts. Staff account management
and staff role assignments require Department Lead permissions.

### 7.1 Creating a User

1. Open the user creation form.
2. Enter the user's name.
3. Enter a unique email address.
4. Enter a password.
5. Select the appropriate role.
6. Submit the form.
7. Verify that the account was created successfully.

| Field    | Requirement                             |
| -------- | --------------------------------------- |
| Name     | Required                                |
| Email    | Required and unique                     |
| Password | Required                                |
| Role     | Borrower, Lab Staff, or Department Lead |

Assign administrative roles only to authorized personnel.

### 7.2 Editing a User

1. Locate the user in the user management interface.
2. Select Edit.
3. Update the necessary account information.
4. Save the changes.
5. Verify the updated account information.

Editable account information includes:

- Name.
- Email address.
- Assigned role.
- Active account status.

### 7.3 Deactivating a User

1. Locate the user account.
2. Select Edit.
3. Change the account's active status to inactive.
4. Save the changes.

Deactivation allows staff to mark an account as inactive without permanently removing its historical records.

### 7.4 Deleting a User

1. Locate the user account.
2. Select Delete.
3. Review the confirmation prompt.
4. Confirm or cancel the deletion.

Users referenced by existing loan records may be protected from deletion to preserve historical data.

Consider deactivating accounts instead of deleting them when historical records must be maintained.

Users cannot delete their own accounts.

### 7.5 Viewing Users

1. Open Users from the navigation menu.
2. Search or filter the registered users.
3. Select a user to view individual account details.
4. Review account information and borrower loan history.

Authorized users can create, edit, activate, deactivate,
and delete eligible user accounts.

## 8. Equipment and Borrower History

### 8.1 Equipment History

1. Locate the equipment item.
2. Open its checkout and return history.
3. Review previous and outstanding loans.

Equipment history includes:

- Borrower information.
- Checkout date.
- Due date.
- Return date.
- Return condition.
- Loan status.

This information helps staff track equipment usage and previous borrowing activity.

### 8.2 Borrower History

1. Locate the borrower.
2. Open the borrower's loan history.
3. Review previous and outstanding equipment loans.

Borrower history includes equipment information, asset tags, checkout dates, due dates, return dates, and return conditions.

### 8.3 Active Borrower Loans

1. Locate the borrower.
2. Open the borrower's active loans.
3. Review outstanding equipment and required return dates.

If the borrower has no active loans, the application displays an appropriate message.

Equipment history is accessible through individual equipment
detail pages.

Borrower loan history is accessible through individual user
detail pages.

Historical records preserve checkout dates, required return
dates, return information, and loan status.

## 9. Application Messages

The application provides feedback during user operations.

| Message Type  | Meaning                                                                      |
| ------------- | ---------------------------------------------------------------------------- |
| Success       | The requested operation completed successfully.                              |
| Error         | The requested operation failed.                                              |
| Warning       | Additional attention may be required.                                        |
| Loading       | The application is retrieving or processing information.                     |
| Empty State   | No matching records are available.                                           |
| Access Denied | Your account does not have permission to access the requested functionality. |

Review error messages before attempting an operation again.

## 10. Mobile and Accessibility

The application is designed to support desktop and mobile browser usage.

Users can navigate using a mouse, touchscreen, or keyboard.

Wide tables may require horizontal scrolling on smaller screens.

Status labels provide readable descriptions in addition to color indicators.

## 11. Troubleshooting

| Problem                      | Recommended Action                                               |
| ---------------------------- | ---------------------------------------------------------------- |
| Unable to log in             | Verify your credentials or contact staff.                        |
| Access denied                | Verify that your account has the appropriate role.               |
| Equipment unavailable        | Verify its status and outstanding loans.                         |
| Duplicate asset tag          | Enter a unique asset tag.                                        |
| Duplicate email address      | Verify whether the user already has an account.                  |
| Invalid return date          | Select a valid date that is not earlier than the checkout date.  |
| Unable to delete a record    | Check whether existing loans reference the record.               |
| Information fails to load    | Verify your internet connection and refresh the page.            |
| Unexpected application error | Contact an authorized staff member or application administrator. |

## 12. Security and Responsible Usage

- Keep account credentials confidential.
- Use strong, unique passwords.
- Never share administrative accounts with unauthorized users.
- Assign roles appropriate to each user's responsibilities.
- Verify equipment and borrower information before processing loans.
- Document damaged equipment and missing components accurately.
- Review confirmation prompts before deleting records.
- Log out when using shared computers.

## 13. Additional Documentation

### 13.1 Application Documentation

| Document                                    | Description                                        |
| ------------------------------------------- | -------------------------------------------------- |
| [Project README](../README.md)              | Application overview and installation instructions |
| [Application Architecture](architecture.md) | Technical architecture and application design      |
| [UI Design System](ui-design-system.md)     | Interface components and visual conventions        |
| [Application Screenshots](screenshots/)     | Application interface examples                     |

### 13.2 Support

For assistance with account access, equipment availability, loan discrepancies, or application errors, contact an authorized staff member or application administrator.

When reporting an issue, include the following information when applicable.

- A description of the problem.
- The action being performed.
- The affected equipment asset tag.
- The displayed error message.
- Steps to reproduce the issue.
- A screenshot with sensitive information removed.

Never include passwords, authentication credentials, or other confidential information in a support request.

---

**Equipment Rental**

User Guide
