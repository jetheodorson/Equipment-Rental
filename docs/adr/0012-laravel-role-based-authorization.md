# ADR 0012 — Laravel Role-Based Authorization

## Status

Proposed for review. The implementation and local tests are on the Story 5 branch. Application resource routing is scheduled for Sprint 3.

## Date

December 22, 2026

## Context

[Issue #26](https://github.com/jetheodorson/Equipment-Rental/issues/26) moves the existing Express permission rules into Laravel. The application has three roles and 18 protected resource operations. The roles overlap without forming a simple hierarchy. Lab Staff and Department Leads can view the user list, but only Department Leads can assign staff roles. Both staff roles must use administrative loan views. Only a borrower may use My Loans.

[ADR 0011](0011-laravel-spa-authentication.md) established an independent Laravel session. A role returned at login can become stale after an administrator changes an account. The server needs the current account when deciding whether to allow a request. For personal loans, it must also limit the rows and fields a borrower can read.

## Decision

### Resolve the current account before binding resources

Use the existing session-backed web guard. Share session lookup and invalidation between the authentication controller and `EnsureActiveAuthenticatedUser`. Register that middleware as `auth.active` and prioritize it ahead of route model binding.

A protected request without an authenticated account receives HTTP 401. When an account is inactive or a session points to a deleted account, revoke that session. A later reactivation requires a new login after revocation. Preserve the guest response for `GET /api/session` so React can restore signed-out state without a failed request.

### Assign permissions explicitly

Retain the existing MySQL strings through the string-backed `UserRole` enum. Reject unknown roles on protected requests. Use three gates to share active-role checks across the User, Equipment and Loan policies.

| Decision | Enforcement |
| --- | --- |
| Who can use personal loan access? | `access-borrower` allows active borrowers. |
| Who can work with inventory and loan records? | `access-staff` allows active Lab Staff and Department Leads. All three active roles may browse inventory. |
| Who can assign privileged roles? | `access-department-lead` allows active Department Leads. |
| Which accounts may Lab Staff change? | `UserPolicy` requires a borrower target and a borrower result on update. Creation and deletion are also limited to borrowers. |
| Who can delete their own account? | The policy denies every role before granting administrative permissions. |

Deny insufficient permissions with HTTP 403. Keep request validation, transaction eligibility and foreign key checks separate from permission decisions. The [operation matrix](../authorization.md#4-resource-permission-matrix) lists the individual abilities.

### Restrict personal loans at the query

Use `BorrowerLoanQuery::outstandingForAuthenticatedBorrower()` without a caller-supplied ID. Resolve a persisted account from the web guard and authorize the personal collection through `LoanPolicy`. Query the user's `loans()` relationship, exclude returned loans and select only item name, checkout date, due date and status. Use the MySQL calendar date for overdue classification.

For individual models, `viewOwnLoan` verifies the owner and requires an explicitly loaded null return date. A model loaded without ownership or return information cannot establish access.

## Alternatives Considered

| Alternative | Reason for declining |
| --- | --- |
| Rely on the React menu and login response | Direct API requests bypass menu controls. A login response also becomes stale after role changes. |
| Give Department Leads a global policy override | This would bypass self-deletion protection and borrower-only rules. |
| Check roles only at the route level | A route role cannot determine whether the target is privileged or whether a requested update would promote a borrower. |
| Retrieve all loans and filter the collection afterward | Unrelated rows and private fields would enter the application before filtering. The relationship and projection restrict the database result directly. |
| Migrate all resource controllers in Story 5 | The existing roadmap separates authorization from business transactions. Testing the permission layer first keeps Express available during migration. |

## Consequences

The decision preserves the schema, role values, session separation and historical records. Existing users need no account conversion. The middleware and policies provide reusable checks, while resource handlers must explicitly apply them.

The HTTP tests use temporary routes. Their successful authorization responses establish which requests may proceed. They do not demonstrate production writes, rollback, concurrency behavior or deployment readiness. Express remains the default provider.

## Implementation Considerations

1. Apply the session middleware and `auth.active` to each migrated protected route. Confirm priority before model binding and test authorization before exposing resource data.
2. Select the policy ability with the current target and validated requested role where applicable. Protect against a concurrent change to the target account between authorization and the write.
3. Preserve the existing validation and error contracts, including numeric identifier checks, missing records and conflicts. Verify CSRF separately for state-changing operations.
4. Keep history accessible to authorized staff. Test that failed writes leave loan, equipment and account records unchanged.
5. Verify real HTTP routes and frontend workflows for all three roles before retiring the corresponding Express operation.

## Verification

The local run passed 589 Laravel tests with 10,338 assertions, 114 Express tests and 79 Node.js tests. The 396 new authorization cases are part of the 589 Laravel tests. ESLint and the Express and Laravel provider builds passed. The [verification guide](../authorization.md#13-authorization-verification) lists test classes and commands.

The Story 5 route inventory contained nine entries and no test routes. Review the actual application route inventory again during Sprint 3, then follow the [staging checks](../deployment.md#resource-authorization-verification-in-staging) before release.

## Related Decisions

- [ADR 0002 — Database](0002-database.md)
- [ADR 0005 — PHP and Laravel Backend Migration](0005-laravel-backend-migration.md)
- [ADR 0006 — Transitional Dual-Backend Architecture](0006-transitional-backend-architecture.md)
- [ADR 0007 — Docker Development Environment](0007-docker-development-environment.md)
- [ADR 0008 — Isolated MySQL Testing](0008-isolated-mysql-testing.md)
- [ADR 0009 — PHPUnit and Laravel Continuous Integration](0009-laravel-continuous-integration.md)
- [ADR 0010 — DreamHost Production Hosting Strategy](0010-dreamhost-production-hosting.md)
- [ADR 0011 — Laravel SPA Authentication](0011-laravel-spa-authentication.md)

## Follow-up — December 27, 2026

The 18 resource routes now use active-session checks and role gates where applicable. Express continues to enforce target-account and ownership rules. Native replacements must exercise their policies on actual reads and writes.

See [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](0013-react-laravel-authentication-integration.md).
