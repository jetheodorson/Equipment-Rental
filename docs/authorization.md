# Equipment Rental — Authorization

**Sprint 3 · Story 8 · [Issue #41](https://github.com/jetheodorson/Equipment-Rental/issues/41)**

Laravel handles [inventory](authentication.md#equipment-inventory-api), [equipment management](authentication.md#equipment-management-api), [account management](authentication.md#user-management-api), [checkout](authentication.md#equipment-checkout-api), [returns](authentication.md#equipment-return-api) and [personal loans](authentication.md#borrower-loans-api) directly. The five [staff loan reads](authentication.md#staff-loan-api) also run in Laravel. [Equipment history](authentication.md#equipment-loan-history-api) is native and requires both loan and item authorization.

- [Express endpoints and corresponding Laravel policy abilities](#4-resource-permission-matrix)
- [Laravel request handling and policy rules](#12-laravel-authorization)
- [Verification and test coverage](#13-authorization-verification)
- [Remaining integration work](#14-resource-migration-checklist)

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

Express defines the existing permission rules and response examples in sections 2–10. The Laravel policy column in section 4 maps each operation to the corresponding implementation. Sections 11–14 cover the transition and the checks still needed for live routes.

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
| `middleware/authBridgeVerifier.js` | Verify signed Laravel requests before accepting a forwarded identity |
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

For direct Express session requests, the middleware performs these checks.

1. Verifies that an authenticated session exists.
2. Validates the session user identifier.
3. Retrieves the current user role and activation status from MySQL.
4. Revokes sessions associated with deleted or inactive accounts.
5. Rejects unrecognized application roles.
6. Establishes the authenticated request identity.
7. Allows subsequent authorization checks to execute.

The Express verifier remains available for compatibility tests. Laravel routes no longer send signed requests. See [the bridge access checks](#11-transitional-architecture).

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

| Method | Endpoint                 | Borrower | Lab Staff | Department Lead | Laravel policy ability |
| ------ | ------------------------ | -------- | --------- | --------------- | --- |
| GET    | `/equipment`             | Yes      | Yes       | Yes             | `EquipmentPolicy::viewAny` |
| GET    | `/equipment/:id/history` | No       | Yes       | Yes             | `LoanPolicy::viewAny` and `EquipmentPolicy::viewHistory` |
| POST   | `/equipment`             | No       | Yes       | Yes             | `EquipmentPolicy::create` |
| PUT    | `/equipment/:id`         | No       | Yes       | Yes             | `EquipmentPolicy::update` |
| DELETE | `/equipment/:id`         | No       | Yes       | Yes             | `EquipmentPolicy::delete` |

All authenticated users with recognized roles can browse equipment,
including equipment availability, condition, and assigned locations.

Equipment creation, modification, deletion, and loan history retrieval
require Lab Staff or Department Lead permissions.

Equipment deletion remains subject to existing database relationship
constraints.

### 4.2 Loan Permissions

All nine loan operations run in Laravel when the SPA uses Sanctum. For the five administrative GETs, `auth.active` verifies the current account, `auth:sanctum` authenticates the session and `access-staff` requires `UserRole::LabStaff` or `UserRole::DepartmentLead`. Each route also checks the class-level ability below before looking up a target. Borrower IDs select records only after authorization. Deactivation revokes access while preserving staff access to that account’s history.

| Method | Endpoint                               | Borrower | Lab Staff | Department Lead | Laravel policy ability |
| ------ | -------------------------------------- | -------- | --------- | --------------- | --- |
| GET    | `/loans/my`                            | Yes      | No        | No              | `LoanPolicy::viewMyLoans` |
| GET    | `/loans`                               | No       | Yes       | Yes             | `LoanPolicy::viewAny` |
| GET    | `/loans/checkout-options`              | No       | Yes       | Yes             | `LoanPolicy::viewCheckoutOptions` |
| GET    | `/loans/active`                        | No       | Yes       | Yes             | `LoanPolicy::viewActiveLoans` |
| GET    | `/loans/overdue`                       | No       | Yes       | Yes             | `LoanPolicy::viewOverdueLoans` |
| GET    | `/loans/borrower/:borrower_id`         | No       | Yes       | Yes             | `LoanPolicy::viewBorrowerLoans` |
| GET    | `/loans/borrower/history/:borrower_id` | No       | Yes       | Yes             | `LoanPolicy::viewBorrowerHistory` |
| POST   | `/loans/checkout`                      | No       | Yes       | Yes             | `LoanPolicy::checkout` |
| PATCH  | `/loans/:id/return`                    | No       | Yes       | Yes             | `LoanPolicy::returnEquipment` |

Borrowers can retrieve their own outstanding loans through the dedicated
personal loan endpoint.

Lab Staff and Department Leads can retrieve application loan records,
borrower loan information, checkout options, and overdue loan information.

Equipment checkout and return operations require Lab Staff or Department
Lead permissions.

### 4.3 User Administration Permissions

| Method | Endpoint     | Borrower | Lab Staff      | Department Lead | Laravel policy ability |
| ------ | ------------ | -------- | -------------- | --------------- | --- |
| GET    | `/users`     | No       | Yes            | Yes             | `UserPolicy::viewAny` |
| POST   | `/users`     | No       | Borrowers only | Yes             | `UserPolicy::create` |
| PUT    | `/users/:id` | No       | Borrowers only | Yes             | `UserPolicy::update` |
| DELETE | `/users/:id` | No       | Borrowers only | Yes             | `UserPolicy::delete` |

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

Laravel serves `GET /api/loans/my` through `BorrowerLoanController`. The active web session, Sanctum and `access-borrower` gate run before retrieval. The gate checks `UserRole::Borrower`. The [query](#124-personal-loan-data) enforces the policy and ownership. A supplied query string or body is rejected. Identity headers cannot select a borrower. Both staff roles receive 403 and use their own administrative routes.

The direct Express provider retains its borrower-only `GET /loans/my` endpoint.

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

Both native routes require `auth.active`, `auth:sanctum` and `access-staff`. The Form Request uses `LoanPolicy::viewCheckoutOptions` for GET and `LoanPolicy::checkout` for POST. Borrowers cannot list eligible accounts or submit a checkout, even for themselves.

The service locks the equipment and both accounts before writing. It checks the current actor again with `LoanPolicy`. A disabled or deleted actor loses the session (401). A demoted actor receives 403. A missing borrower returns 404 and a borrower who became inactive or changed role returns 409. An existing overdue loan blocks that item until return. Existing loans on other items do not disqualify a borrower.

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

The [native PATCH](authentication.md#equipment-return-api) requires an active Sanctum session and the staff gate before validation. The service locks the acting account and checks `LoanPolicy::returnEquipment` again on the locked loan. The policy delegates to `access-staff`, which uses `UserRole`. A borrower cannot process a return even for their own loan. Account revocation during a lock wait prevents the write.

The original borrower must still exist. Deactivation or a later role change does not prevent staff from recovering the item. The transaction preserves that borrower and the equipment link. New checkouts still require an eligible borrower.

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

The Laravel tests also exercise session revocation, ownership and HTTP access with an isolated MySQL database. See [Authorization verification](#13-authorization-verification).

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

In Laravel mode, prefix each Express path in section 4 with `/api`. Laravel resolves the active account from the session. The browser cannot select a different actor by submitting a user ID. Direct Express mode uses its own session and authorization checks.

| Protected route group | Laravel entry check | Express responsibility |
| --- | --- | --- |
| `GET /api/equipment` | `auth.active`, `auth:sanctum`, then `EquipmentPolicy::viewAny` | None in Laravel mode |
| `GET /api/loans/my` | `auth.active`, `auth:sanctum`, `access-borrower` and `LoanPolicy::viewMyLoans` | None in Laravel mode |
| POST, PUT and DELETE under `/api/equipment` | `auth.active`, `auth:sanctum`, `access-staff` and the corresponding equipment policy | None in Laravel mode |
| GET, POST, PUT and DELETE under `/api/users` | `auth.active`, `auth:sanctum`, `access-staff` and `UserPolicy` | None in Laravel mode |
| Checkout options, checkout and return | `auth.active`, `auth:sanctum`, `access-staff` and `LoanPolicy` | None in Laravel mode |
| Five administrative loan reads | `auth.active`, `auth:sanctum`, `access-staff` and the corresponding `LoanPolicy` ability | None in Laravel mode |
| Equipment history | `auth.active`, `auth:sanctum`, `access-staff`, `LoanPolicy::viewAny` and `EquipmentPolicy::viewHistory` | None in Laravel mode |

For [equipment history](adr/0021-native-equipment-loan-history.md), the staff gate and loan collection policy run before the item lookup. A borrower receives 403 even for equipment they currently hold or an ID that does not exist. After lookup, the equipment policy authorizes that item. The server scopes the loan query through the item relationship and returns only the borrower ID and name as personal details.

The controller checks `create` against the equipment class and `update` or `delete` against the item. A staff account can still receive 409 after authorization. While a loan is active, Laravel blocks a change to a different stored status unless the requested status is `checked_out`. Unrelated edits remain possible. Any associated loan, including a returned loan, blocks deletion. See [ADR 0015](adr/0015-native-equipment-management.md).

Lab Staff and Department Leads can list all roles. Lab Staff can create borrowers and manage existing borrowers only while the requested role remains borrower. An inactive borrower is an eligible target. A lead can assign any recognized role, including on their own profile. All roles are denied self-deletion. The service locks the current actor and target before checking write permissions. A concurrent promotion therefore prevents a waiting staff edit or deletion. See [ADR 0016](adr/0016-native-user-management.md).

For direct HTTP checks, request JSON. Expect 401 for a missing session on a protected read and 403 for a signed-in user with a disallowed role. A write without a valid CSRF token can return 419 before authorization. Use valid CSRF credentials when testing role restrictions.

Each protected Laravel resource must independently enforce its applicable
authentication, account status, role, and ownership requirements.

Existing Express functionality must remain operational during migration.

## 12. Laravel Authorization

### 12.1 Request processing

The following sequence describes the protected routes registered by the HTTP tests. The session endpoint has its own contract and remains accessible to guests.

1. The `web` middleware group starts the session. The application uses the same web guard as login and session restoration.
2. `EnsureActiveAuthenticatedUser` runs under the alias `auth.active`. It first checks that the request has session support. `SessionAuthenticationService` resolves the current account through the web guard. If a session references a deleted user, or the account is inactive, the service logs out the guard, invalidates the session and regenerates the CSRF token.
3. The middleware returns HTTP 401 for a missing or revoked identity and HTTP 403 for an unrecognized role. `UserRole::tryFrom()` recognizes only the three exact database values in section 2.
4. The priority configured in `backend/bootstrap/app.php` places this check before `SubstituteBindings`. A guest requesting a missing bound model receives 401. A signed-in user can reach model binding, which can return 404 before a policy runs.
5. The route or handler authorizes the operation through the relevant policy. A valid identity with insufficient permission receives 403 when the policy denies the request. An allowed operation can proceed to validation, data access and business rules.

For state-changing requests, CSRF protection can reject a request before these checks. The HTTP permission matrix tests use the normal PHPUnit CSRF exemption. Verify CSRF separately when integrating real write routes.

### 12.2 Role gates

`AppServiceProvider::configureAuthorizationGates()` registers three gates. Each gate checks `is_active` and compares the stored role against the string values in `App\Enums\UserRole`. The model continues to expose `role` as a string.

| Gate | Borrower | Lab Staff | Department Lead |
| --- | --- | --- | --- |
| `access-borrower` | Allow | Deny | Deny |
| `access-staff` | Deny | Allow | Allow |
| `access-department-lead` | Deny | Deny | Allow |

Guest, inactive and unrecognized accounts receive no gate permissions. The staff gate groups two roles for shared operations. A Department Lead cannot use the borrower-only collection or override the self-deletion rule.

### 12.3 Policy decisions

Laravel discovers the three policies under `backend/app/Policies/`. The [permission matrix](#4-resource-permission-matrix) lists their abilities.

- **UserPolicy** allows both staff roles to list users. Creation requires the requested role. Updates require a target account and the requested role. Lab Staff may only update an existing borrower who remains a borrower. This includes reactivating an inactive borrower. Every account is protected from self-deletion, including when a different model instance resolves to the same account.
- **EquipmentPolicy** permits inventory browsing by all three active roles. Only staff roles can create, update or delete equipment or read its loan history. A successful policy check leaves the database free to reject a deletion that conflicts with loan history.
- **LoanPolicy** reserves `viewMyLoans` for borrowers. Its separate `viewOwnLoan` check requires a matching borrower ID and an explicitly loaded, null `return_date`. A missing ownership or return field denies access. Staff permissions cover the eight management operations in section 4.2, including checkout and return. The checkout workflow must still check borrower eligibility and equipment availability.

### 12.4 Personal loan data

`BorrowerLoanQuery::outstandingForAuthenticatedBorrower()` takes no arguments. It reads the signed-in user from the web guard, requires a persisted user with an identifier and authorizes `viewMyLoans`. It has no parameter for selecting another borrower.

The query starts from the authenticated user's `loans()` relationship. MySQL restricts the result by `borrower_id` and excludes rows with a return date. It joins equipment to obtain the item name and returns only the four fields in [section 6.3](#63-personal-loan-response-fields). The query orders results by ascending due date. An item due today stays active until the database calendar date advances past its due date.

The query enforces ownership in SQL for the whole collection. The individual `viewOwnLoan` policy is available for checks on a single model. The query returns an empty collection when appropriate. The HTTP handler supplies the empty-state message shown in [section 6.4](#64-empty-personal-loan-results).

### 12.5 Response contracts

| Request or condition | Verified Laravel behavior |
| --- | --- |
| Guest or revoked session on `GET /api/session` | HTTP 200 with `loggedIn: false` and `user: null` |
| No usable identity on an `auth.active` route | HTTP 401 with `{"error":"Authentication required"}` |
| Active account with an unknown role | HTTP 403 with `{"error":"Unrecognized role"}` |
| Recognized role denied by a policy | HTTP 403 on the tested JSON requests |
| Authorized request for a missing bound model | HTTP 404 |
| Authorized staff or account operation in a test route | HTTP 200 confirms permission to proceed |

The [Express examples](#8-authentication-and-authorization-responses) describe the legacy error bodies. The policy tests establish Laravel denial status codes. Production handlers still need response contract checks, including validation errors, conflicts and the handling of malformed IDs. A denied role assignment in a test handler does not set the future validation status for malformed input.

## 13. Authorization Verification

### 13.1 Test inventory

Issue #39 runs `BorrowerAuthorizationTest` on the production route, including expiration and changes to account status or role. Its 16 cases, six `BorrowerLoanTest` cases and 15 `BorrowerLoanQueryTest` cases give 37 focused checks. See [Story 6 verification](../README.md#sprint-3-borrower-verification).

**Historical Sprint 2 authorization baseline**

| PHPUnit class | Tests | Primary checks |
| --- | ---: | --- |
| `UserRoleTest` | 18 | Exact role strings and invalid values |
| `ActiveAuthenticatedUserTest` | 16 | Session checks, revocation, identity overrides and binding priority |
| `AuthorizationGateTest` | 21 | Active, inactive, unknown and guest permissions |
| `UserPolicyTest` | 82 | Role assignment, target restrictions and self-deletion |
| `EquipmentPolicyTest` | 34 | Inventory access and history across equipment statuses |
| `LoanPolicyTest` | 45 | Personal ownership and staff operations |
| `BorrowerLoanQueryTest` | 15 | Isolated MySQL results, privacy, dates and preservation |
| `BorrowerAuthorizationTest` | 15 | Session identity, personal results and denial responses |
| `StaffAuthorizationTest` | 65 | Equipment and loan operations, role changes and binding |
| `UserAuthorizationTest` | 85 | Administrative permissions, self-deletion and privilege changes |
| **Story 5 total** | **396** | Included in the full Laravel suite |

The December 22, 2026 local run passed 589 Laravel tests with 10,338 assertions, 114 Express tests and 79 Node.js tests. The 782 distinct tests include the 396 Story 5 cases. ESLint and both frontend provider builds passed.

### 13.2 Reproduce the checks

From the repository root, use the disposable test services. Rebuild after source edits because the test image copies the PHP files at build time. The MySQL tests reset known tables in `equipment_rental_test` on `db_test`.

```bash
docker compose --profile test run --build --rm laravel_test php vendor/bin/phpunit
docker compose --profile test run --build --rm laravel_test php artisan route:list -vv
```

Check the 18 resource method and path pairs against section 4. Expect four operations each on `EquipmentController` and `UserController`, two on `EquipmentCheckoutController`, one each on `EquipmentReturnController` and `BorrowerLoanController` and six on `StaffLoanController`. No route should use `AuthBridgeController`. Exclude implicit HEAD registrations. The temporary `/api/testing` routes remain confined to tests.

To focus on the personal loan query and its HTTP behavior, run the following command.

```bash
docker compose --profile test run --build --rm laravel_test php vendor/bin/phpunit --filter 'BorrowerLoanQueryTest|BorrowerAuthorizationTest|BorrowerLoanTest'
```

### 13.3 Issue #26 review

| Acceptance criteria | Evidence and scope |
| --- | --- |
| 1–3 · Existing permissions | Sections 2–5 document the original roles and all 18 operations. The enum and policy tests check compatibility. |
| 4 · Laravel authorization mechanisms | Section 12 identifies the middleware, gates, policies and borrower query. |
| 5 · Protected endpoints | All 18 protected operations use Laravel policies in Laravel mode. |
| 6–8 · Three application roles | The gate, policy and HTTP matrices exercise allowed and denied operations for each role. |
| 9 · Borrower privacy | The query and HTTP tests verify separate borrowers, outstanding items, field selection and rejected identity overrides. |
| 10–11 · Server-side restrictions | Direct HTTP tests exercise staff and administrative decisions independently of React. Production writes still require the checks in section 14. |
| 12–13 · HTTP status codes | Section 12.5 distinguishes protected requests from the session lookup. Repeat the denial checks on migrated endpoints. |
| 14–15 · Automated verification | Section 13.1 lists the new cases and the complete local regression results. |
| 16 · Documentation | This guide records the baseline and Laravel implementation. [ADR 0012](adr/0012-laravel-role-based-authorization.md) explains the design. |

## 14. Resource Migration Checklist

For inventory, verify that a deleted or deactivated account receives 401 and loses its stale session data. The middleware priority places `auth.active` before Sanctum so an early authentication rejection cannot skip session cleanup. An unsupported role or denied policy returns 403. A borrower attempting to override POST to GET still reaches staff-only creation authorization and receives 403.

`EquipmentInventorySecurityTest` checks these cases and verifies the nine-field response for all three roles. The 66 cases in `EquipmentManagementSecurityTest` cover session revocation, borrower and policy denial, CSRF, malformed requests, protected fields and bridge independence. Staff must use the separate history route to retrieve loan history. No role receives borrower information in inventory.

[EquipmentLoanHistoryTest](../backend/tests/Feature/EquipmentLoanHistoryTest.php) verifies that a borrower cannot use the item ID or query parameters to see another person’s history. It checks that a loan policy denial stops the item lookup and an equipment policy denial stops the loan query. Both staff roles receive the same nine-field projection, with borrower identity limited to ID and name.

For each Sprint 3 workflow, verify the following against the actual Laravel route.

- [ ] Start the session, enforce `auth.active` before model binding and apply the policy in section 4. Confirm the middleware order in `route:list -vv`.
- [ ] Exercise allowed and denied requests directly as a guest and as each role. Include account deactivation, deletion and role changes between requests.
- [ ] Verify input validation, CSRF behavior, error bodies and missing-resource responses. Check whether response differences disclose a protected record's existence.
- [ ] Keep the borrower query scoped to the signed-in user. Confirm the response field list, empty state and cross-borrower isolation.
- [ ] Preserve the target-role restriction during account writes. Recheck eligibility inside the transaction or constrain the write so a concurrent promotion cannot make a privileged account editable by Lab Staff.
- [ ] Check successful writes and ensure rejected operations leave stored data unchanged. Retain foreign key protections and checkout and return transaction rules.
- [ ] Verify the React workflow with Laravel before retiring the matching Express operation.

## 15. Related Documentation

- [Project README](../README.md)
- [Application Architecture](architecture.md)
- [Authentication](authentication.md)
- [Database Migration](database-migration.md)
- [Deployment](deployment.md)
- [User Guide](user-guide.md)
- [ADR 0006 — Transitional Backend Architecture](adr/0006-transitional-backend-architecture.md)
- [ADR 0011 — Laravel SPA Authentication](adr/0011-laravel-spa-authentication.md)
- [ADR 0012 — Laravel Role-Based Authorization](adr/0012-laravel-role-based-authorization.md)
- [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](adr/0013-react-laravel-authentication-integration.md)
- [ADR 0019 — Native borrower loans and overdue tracking](adr/0019-native-borrower-loans.md)
- [ADR 0020 — Native staff loan management and history](adr/0020-native-staff-loans.md)
- [ADR 0021 — Native equipment loan history](adr/0021-native-equipment-loan-history.md)
