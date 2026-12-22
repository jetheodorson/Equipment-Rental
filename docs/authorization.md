# Equipment Rental — Authorization

## 1. Overview

This document describes the role-based authorization requirements, resource
access restrictions, account management permissions, and borrower privacy
requirements for the Equipment Rental application.

The existing Express implementation establishes the authorization baseline
that must be preserved during migration to Laravel.

Authorization determines which resources and operations an authenticated
user may access.

Authentication, session management, credential compatibility, and related
security requirements are documented in [Authentication](authentication.md).

### 1.1 Migration Scope

The Laravel authorization migration must preserve:

- Existing database role values.
- Existing user accounts and identifiers.
- Existing role-based permissions.
- Borrower ownership restrictions.
- Account activation requirements.
- Historical equipment and loan relationships.
- Administrative account management restrictions.
- Server-side authorization enforcement.
- Authentication and authorization response behavior.

Express remains responsible for existing application resource authorization
until the corresponding Laravel functionality has been implemented and
verified.

The authorization requirements documented below describe the existing
Express implementation and establish the compatibility requirements for
Laravel.

## 2. Application Roles

The application supports three account roles.

| Role            | Database Value    | Primary Responsibilities                                   |
| --------------- | ----------------- | ---------------------------------------------------------- |
| Borrower        | `borrower`        | Equipment browsing and personal active loan information    |
| Lab Staff       | `lab_staff`       | Equipment, borrower accounts, checkouts, and returns       |
| Department Lead | `department_lead` | Equipment operations, account administration, staff access |

Role values are stored in the existing `users.role` database column.

These values must remain compatible with existing user accounts, database
constraints, authentication responses, and frontend application behavior.

### 2.1 Role-Based Permission Model

Permissions are assigned explicitly according to the requested operation.

Department Leads and Lab Staff share several operational permissions.
Department Leads have additional account administration permissions.

Borrower-specific functionality remains restricted to borrowers.

Administrative privileges do not automatically grant access to
borrower-exclusive operations.

Unrecognized roles must be denied access to protected resources.

## 3. Existing Express Authorization Architecture

The existing Express application enforces authorization through shared
authentication middleware, route-level role restrictions, controller-level
authorization checks, and database query restrictions.

### 3.1 Implementation Inventory

| File                                  | Responsibility                                  |
| ------------------------------------- | ----------------------------------------------- |
| `app.js`                              | Session configuration and protected routers     |
| `middleware/auth.js`                  | Authentication, account verification, and roles |
| `routes/equipment.js`                 | Equipment endpoint authorization                |
| `routes/loans.js`                     | Loan endpoint authorization                     |
| `routes/users.js`                     | User administration endpoint authorization      |
| `controllers/equipmentControllers.js` | Equipment operations and validation             |
| `controllers/loanControllers.js`      | Loan ownership, eligibility, and operations     |
| `controllers/userControllers.js`      | Account management and administrative controls  |

### 3.2 Authentication Middleware

The `authenticate` middleware protects the following resource groups.

| Resource Group | Authentication Required |
| -------------- | ----------------------- |
| `/equipment`   | Yes                     |
| `/loans`       | Yes                     |
| `/users`       | Yes                     |

For each protected request, the middleware:

1. Verifies that an authenticated session exists.
2. Validates the session user identifier.
3. Retrieves the current user role and activation status from MySQL.
4. Revokes sessions associated with deleted or inactive accounts.
5. Rejects unrecognized application roles.
6. Establishes the authenticated request identity.
7. Allows subsequent authorization checks to execute.

The authenticated identity is established using the server-managed session
and current database account information.

Client-supplied identity headers do not establish an authenticated identity.

### 3.3 Role Authorization Middleware

The `requireRole` middleware restricts protected operations to explicitly
permitted roles.

The middleware verifies that an authenticated request identity exists and
that the current role is included in the permitted roles for the requested
operation.

Additional controller-level restrictions apply when permission depends on
the target account, requested role, resource ownership, or operation.

### 3.4 Account Status and Role Changes

Protected requests retrieve the current account role and activation status
from the database.

The following behavior must be preserved:

- Role changes take effect on subsequent protected requests.
- Previously granted permissions are removed when a role changes.
- Deactivated accounts lose access to protected resources.
- Deleted accounts lose access to protected resources.
- Revoked sessions remain invalid after account reactivation.
- Account verification failures prevent protected operations from executing.

A user must authenticate again after an existing session has been revoked.

## 4. Resource Permission Matrix

The following tables document all 18 existing protected Express resource
endpoints.

All listed endpoints require authentication and an active account with a
recognized application role.

The tables describe operation-level permissions. Additional account,
ownership, validation, and database restrictions apply where documented.

### 4.1 Equipment Permissions

| Method | Endpoint                 | Borrower | Lab Staff | Department Lead |
| ------ | ------------------------ | -------- | --------- | --------------- |
| GET    | `/equipment`             | Yes      | Yes       | Yes             |
| GET    | `/equipment/:id/history` | No       | Yes       | Yes             |
| POST   | `/equipment`             | No       | Yes       | Yes             |
| PUT    | `/equipment/:id`         | No       | Yes       | Yes             |
| DELETE | `/equipment/:id`         | No       | Yes       | Yes             |

All authenticated users with recognized roles can browse equipment,
including equipment availability, condition, and assigned locations.

Equipment creation, modification, deletion, and loan history retrieval
require Lab Staff or Department Lead permissions.

Equipment deletion remains subject to existing database relationship
constraints.

### 4.2 Loan Permissions

| Method | Endpoint                               | Borrower | Lab Staff | Department Lead |
| ------ | -------------------------------------- | -------- | --------- | --------------- |
| GET    | `/loans/my`                            | Yes      | No        | No              |
| GET    | `/loans`                               | No       | Yes       | Yes             |
| GET    | `/loans/checkout-options`              | No       | Yes       | Yes             |
| GET    | `/loans/active`                        | No       | Yes       | Yes             |
| GET    | `/loans/overdue`                       | No       | Yes       | Yes             |
| GET    | `/loans/borrower/:borrower_id`         | No       | Yes       | Yes             |
| GET    | `/loans/borrower/history/:borrower_id` | No       | Yes       | Yes             |
| POST   | `/loans/checkout`                      | No       | Yes       | Yes             |
| PATCH  | `/loans/:id/return`                    | No       | Yes       | Yes             |

Borrowers can retrieve their own outstanding loans through the dedicated
personal loan endpoint.

Lab Staff and Department Leads can retrieve application loan records,
borrower loan information, checkout options, and overdue loan information.

Equipment checkout and return operations require Lab Staff or Department
Lead permissions.

### 4.3 User Administration Permissions

| Method | Endpoint     | Borrower | Lab Staff      | Department Lead |
| ------ | ------------ | -------- | -------------- | --------------- |
| GET    | `/users`     | No       | Yes            | Yes             |
| POST   | `/users`     | No       | Borrowers only | Yes             |
| PUT    | `/users/:id` | No       | Borrowers only | Yes             |
| DELETE | `/users/:id` | No       | Borrowers only | Yes             |

User administration operations are subject to additional account management
restrictions.

## 5. Account Management Authorization

### 5.1 Administrative Permission Matrix

| Operation                               | Borrower | Lab Staff | Department Lead |
| --------------------------------------- | -------- | --------- | --------------- |
| View registered users                   | No       | Yes       | Yes             |
| Create borrower accounts                | No       | Yes       | Yes             |
| Create Lab Staff accounts               | No       | No        | Yes             |
| Create Department Lead accounts         | No       | No        | Yes             |
| Update borrower accounts                | No       | Yes       | Yes             |
| Update Lab Staff accounts               | No       | No        | Yes             |
| Update Department Lead accounts         | No       | No        | Yes             |
| Activate or deactivate borrowers        | No       | Yes       | Yes             |
| Activate or deactivate Lab Staff        | No       | No        | Yes             |
| Activate or deactivate Department Leads | No       | No        | Yes             |
| Assign or change account roles          | No       | No        | Yes             |
| Delete borrower accounts                | No       | Yes       | Yes             |
| Delete other Lab Staff accounts         | No       | No        | Yes             |
| Delete other Department Lead accounts   | No       | No        | Yes             |
| Delete own account                      | No       | No        | No              |

Account deletion remains subject to existing database relationship
constraints.

### 5.2 Department Lead Restrictions

Department Leads can manage accounts belonging to all three recognized
application roles.

Authorized operations include:

- Creating borrower and staff accounts.
- Updating existing account information.
- Assigning recognized application roles.
- Changing account activation status.
- Deleting eligible accounts belonging to other users.

Department Leads cannot delete their own accounts.

The existing Express implementation does not explicitly prohibit
Department Leads from changing their own role or activation status.

The existing implementation also does not enforce a minimum number of
active Department Lead accounts.

### 5.3 Lab Staff Restrictions

Lab Staff can view registered users and manage borrower accounts.

Lab Staff can:

- Create borrower accounts.
- Update existing borrower information.
- Activate or deactivate borrower accounts.
- Delete eligible borrower accounts.

Lab Staff cannot:

- Create Lab Staff or Department Lead accounts.
- Modify existing Lab Staff or Department Lead accounts.
- Delete Lab Staff or Department Lead accounts.
- Promote borrowers to privileged roles.
- Change their own account role.
- Modify a privileged account by submitting a borrower role.
- Delete their own account.

Updates performed by Lab Staff must verify both the existing target
account role and the requested account role.

Both roles must remain `borrower`.

The existing Express implementation additionally restricts Lab Staff
update and delete database operations to records whose current role is
`borrower`.

Equivalent protection must be preserved during migration.

### 5.4 Borrower Restrictions

Borrowers cannot access user administration functionality.

Restricted operations include:

- Listing registered users.
- Creating accounts.
- Updating accounts.
- Changing account roles.
- Changing account activation status.
- Deleting accounts.

### 5.5 Account Identity Protection

Self-deletion restrictions must compare validated account identifiers
against the authenticated user's identifier.

Equivalent numeric representations must not bypass self-deletion
protection.

For example, an authenticated user with identifier `1` cannot delete
their own account by submitting `01`.

Invalid identifiers must be rejected before deletion is attempted.

### 5.6 Account Data Visibility

Existing user listings expose the following account information to
authorized personnel.

| Field        | Description                |
| ------------ | -------------------------- |
| `id`         | Account identifier         |
| `name`       | Registered name            |
| `email`      | Registered email address   |
| `role`       | Assigned application role  |
| `is_active`  | Account activation status  |
| `created_at` | Account creation timestamp |

Passwords and password hashes must remain excluded from user listings
and authentication responses.

## 6. Borrower Ownership and Privacy

### 6.1 Personal Loan Access

The existing `GET /loans/my` endpoint is restricted to authenticated
borrowers.

Borrower identity is obtained from the authenticated request.

```javascript
const borrowerId = req.user.id;
```

The existing database query restricts results using the authenticated
borrower's identifier.

```sql
WHERE l.borrower_id = ?
  AND l.return_date IS NULL
```

This restriction ensures that borrowers can retrieve only their own
outstanding loans.

Both active and overdue loans are included.

Returned loans are excluded.

### 6.2 Ownership Requirements

Personal loan retrieval must:

- Obtain borrower identity from the authenticated server-side identity.
- Restrict database queries to the authenticated borrower.
- Exclude records belonging to other borrowers.
- Exclude returned loans.
- Prevent client-supplied identifiers from overriding ownership.
- Prevent access through administrative loan endpoints.
- Reject Lab Staff and Department Lead access to borrower-exclusive
  functionality.

Ownership restrictions must be enforced independently of frontend
navigation and request construction.

### 6.3 Personal Loan Response Fields

Borrower-facing loan records expose only the following fields.

| Field           | Description                   |
| --------------- | ----------------------------- |
| `item_name`     | Equipment name                |
| `checkout_date` | Equipment checkout date       |
| `due_date`      | Scheduled return date         |
| `status`        | Active or overdue loan status |

Personal loan responses must exclude unrelated account information,
other borrowers' information, internal identifiers, and administrative
loan details.

### 6.4 Empty Personal Loan Results

An authenticated borrower without outstanding loans receives a successful
response containing an empty loan collection.

```json
{
  "message": "You currently have no active loans.",
  "loans": []
}
```

An empty result does not represent an authorization failure.

## 7. Equipment and Loan Operation Restrictions

### 7.1 Equipment Management

Lab Staff and Department Leads can create, update, and delete eligible
equipment records.

Equipment operations remain subject to existing validation requirements,
unique asset tag constraints, and historical database relationships.

Borrowers cannot modify equipment records or retrieve equipment loan
history.

### 7.2 Equipment Checkout

Equipment checkout requires an authenticated Lab Staff or Department
Lead account.

The existing checkout workflow additionally requires:

- An existing equipment record.
- Available equipment.
- An existing borrower account.
- An active borrower account.
- A target account with the `borrower` role.
- A valid due date.
- A due date that does not precede the checkout calendar date.

The existing implementation verifies equipment availability and borrower
eligibility within a database transaction using row-level locking.

Authorization and checkout eligibility are separate requirements.
Successful authorization does not guarantee that a checkout operation
is eligible to proceed.

### 7.3 Equipment Returns

Equipment return processing requires an authenticated Lab Staff or
Department Lead account.

The existing return workflow additionally requires:

- An existing active loan.
- A valid return condition.
- Valid condition notes when supplied.

Return processing updates the equipment record and associated loan
within a database transaction.

### 7.4 Historical Records

Access to equipment loan history and borrower loan history is restricted
to Lab Staff and Department Leads.

Authorization changes must preserve existing historical relationships
between users, equipment, and loans.

Account deactivation must preserve existing loan records.

Existing database foreign key restrictions must remain effective.

## 8. Authentication and Authorization Responses

The existing Express implementation distinguishes authentication failures,
authorization failures, invalid requests, missing resources, and operational
conflicts.

| HTTP Status | Meaning               | Existing Behavior                                    |
| ----------- | --------------------- | ---------------------------------------------------- |
| `400`       | Bad Request           | Invalid submitted data or identifiers                |
| `401`       | Unauthorized          | Missing, invalid, or revoked authentication          |
| `403`       | Forbidden             | Insufficient permissions or unrecognized role        |
| `404`       | Not Found             | Requested resource does not exist                    |
| `409`       | Conflict              | Resource eligibility or database constraint conflict |
| `500`       | Internal Server Error | Unexpected database or session verification failure  |

### 8.1 Authentication Required

Protected requests without valid authentication receive HTTP `401`.

```json
{
  "error": "Authentication required"
}
```

### 8.2 Insufficient Role

Authenticated users without the required role receive HTTP `403`.

```json
{
  "error": "Forbidden: insufficient role"
}
```

### 8.3 Unrecognized Role

Authenticated accounts containing an unrecognized role receive HTTP `403`.

```json
{
  "error": "Unrecognized role"
}
```

### 8.4 Restricted Account Management

Unauthorized attempts to manage staff accounts receive HTTP `403`.

```json
{
  "error": "Only department leads can manage staff accounts"
}
```

### 8.5 Self-Deletion

Attempts to delete the authenticated user's own account receive HTTP `403`
when the user has access to the deletion operation.

```json
{
  "error": "You cannot delete your own account"
}
```

### 8.6 Account Verification Failure

If the existing Express authentication middleware cannot verify the current
account because of a database failure, protected request processing stops
and returns HTTP `500`.

```json
{
  "error": "Failed to authenticate session"
}
```

Protected operations must not proceed when authentication or authorization
cannot be established.

## 9. Frontend and Backend Authorization Boundaries

Frontend access restrictions improve application navigation and provide
appropriate feedback to users.

Frontend responsibilities include:

- Displaying role-appropriate navigation.
- Restricting access to role-specific pages.
- Displaying authentication and authorization feedback.
- Maintaining the current authenticated user state.

Backend responsibilities include:

- Establishing authenticated identity.
- Verifying current account status.
- Verifying recognized database roles.
- Enforcing operation-specific permissions.
- Enforcing account management restrictions.
- Enforcing borrower ownership.
- Preventing unauthorized data access and modification.
- Rejecting unauthorized requests independently of the frontend.

The backend remains the authoritative access control mechanism.

Direct API requests must be subject to the same authorization requirements
as requests initiated through the React application.

## 10. Existing Automated Authorization Coverage

The existing Express application includes automated authorization and
account management tests.

| Test File               | Authorization Coverage                                |
| ----------------------- | ----------------------------------------------------- |
| `tests/roles.test.js`   | Authentication, role restrictions, session revocation |
| `tests/users.test.js`   | Administrative permissions and account protections    |
| `tests/myLoans.test.js` | Borrower ownership and personal loan restrictions     |

The reviewed tests establish regression expectations for:

- Unauthenticated resource requests.
- Rejection of client-supplied identity headers.
- Unrecognized roles.
- Borrower access restrictions.
- Lab Staff permissions.
- Department Lead permissions.
- Immediate enforcement of role changes.
- Inactive and deleted account session revocation.
- Rejection of previously revoked sessions after account reactivation.
- Account verification failures.
- Administrative privilege restrictions.
- Prevention of unauthorized role changes.
- Self-deletion protection.
- Credential exclusion from user listings.
- Borrower-specific loan query restrictions.
- Exclusion of returned personal loans.

The reviewed Express tests use mocked database operations.

Laravel authorization verification must additionally exercise applicable
authorization behavior against the isolated MySQL testing environment.

## 11. Transitional Architecture

Express and Laravel maintain independent authentication sessions during
the backend migration.

Express remains the default authentication provider.

Laravel authentication is available through the existing authentication
provider configuration.

```env
VITE_AUTH_PROVIDER=laravel
```

Laravel authentication establishes the user's identity and retrieves the
current application role.

Laravel authentication mode restricts access to application functionality
that still depends on Express authentication and authorization.

Each protected Laravel resource must independently enforce its applicable
authentication, account status, role, and ownership requirements.

Existing Express functionality must remain operational during migration.

## 12. Related Documentation

- [Project README](../README.md)
- [Application Architecture](architecture.md)
- [Authentication](authentication.md)
- [Database Migration](database-migration.md)
- [Deployment](deployment.md)
- [User Guide](user-guide.md)
- [ADR 0006 — Transitional Backend Architecture](adr/0006-transitional-backend-architecture.md)
- [ADR 0011 — Laravel SPA Authentication](adr/0011-laravel-spa-authentication.md)
