# ADR 0013 — React Authentication and the Laravel-to-Express Bridge

## Status

Proposed for review. The implementation is on `feature/react-laravel-authentication`. Remote CI and merge status are unconfirmed.

## Date

December 27, 2026

## Context

[Issue #27](https://github.com/jetheodorson/Equipment-Rental/issues/27) requires users to keep working while the backend changes. A Laravel login originally reached only the landing page. The existing equipment, loan and user operations relied on Express. Requiring a second login would leave two independent sessions to reconcile during logout, expiration or account revocation.

## Decision

Use a single browser authentication provider selected by `VITE_AUTH_PROVIDER`. Express remains the default. In Laravel mode, React uses credentialed requests to `/api` and initializes CSRF protection through `/sanctum/csrf-cookie` before state changes. The frontend retains the user ID, name, email and role.

1. Laravel owns login, session lookup and logout. React waits for session restoration before rendering protected content. A resource 401 or 419 triggers a session check without falling back to Express.
2. For the [18 approved operations](../authorization.md#4-resource-permission-matrix), Laravel resolves the active account and enforces the applicable route gate. The bridge accepts a fixed internal destination, `http://app:3000`. It cannot serve as a general proxy.
3. Laravel signs the version, method, path, user ID, expiry, nonce and body digest. Express verifies the HMAC-SHA-256 signature and freshness. Both services use the same dedicated 32-byte key encoded as 64 hexadecimal characters. Only the servers receive this key.
4. The unique nonce in MySQL prevents concurrent acceptance of the same signed request. Express checks the current account and enforces its existing resource rules before executing the operation. Browser-provided identity values are insufficient.
5. Both services use the adopted development database. The bridge is disabled by default. The isolated integration profile uses a separate database and secret.

## Alternatives considered

| Alternative | Reason for choosing another approach |
| --- | --- |
| Require an additional Express login | Sessions can expire independently and leave the interface showing the wrong identity. |
| Share the browser session store | Express uses SQLite and Laravel uses file sessions locally. Sharing storage would couple their session formats and invalidation behavior. |
| Release all native handlers together | Delays browser verification and combines all access-control and data changes in one release. |
| Retry failed writes through Express | A second attempt can duplicate an operation or apply it under another session. |

## Consequences

Laravel-mode rental requests depend on both services, clock agreement, the nonce table and matching server credentials. A successful login alone does not verify these dependencies. A signed request authenticates its contents without encrypting them. Keep the internal connection inside the intended development network. Never place bridge credentials in Vite configuration.

The React client can reuse the same paths as handlers migrate. Record-level authorization remains in Express for forwarded operations. Replacing a route requires implementing the corresponding Laravel policy and business rules together.

## Verification

Both provider builds passed locally. The [final local run](../../README.md#sprint-2-local-verification) passed 1,851 distinct tests with 14,089 PHPUnit assertions. The 137 React cases passed under each provider and count once. The [isolated bridge suites](../authentication.md#bridge-integration-tests) passed 28 Express and 92 Laravel cases. The standard CI workflow does not launch that profile.

After the development server retained its Compose environment, Laravel login succeeded. The browser received HTTP 200 from `POST /api/loans/checkout` and `PATCH /api/loans/3/return`. A database query confirmed the return timestamp, condition and available equipment status. See the [adoption record](../database-migration.md#story-6-development-adoption).

## Removal plan

For each operation, replace forwarding with a native Laravel handler. Preserve the URL and response contract. Exercise guest and role denials, allowed requests, ownership, CSRF handling, validation and database effects. Remove the corresponding forwarding entry once the replacement passes.

After the final operation, verify the complete workflow with Express offline. Disable forwarding, retire server credentials and remove the temporary services. Retire nonce storage in a later migration once rollback no longer depends on the bridge. Preserve historical migrations and rental records. Follow the [deployment checklist](../deployment.md#application-readiness) before release.

## Related decisions

- [ADR 0006 — Transitional architecture](0006-transitional-backend-architecture.md)
- [ADR 0007 — Docker development](0007-docker-development-environment.md)
- [ADR 0008 — MySQL test isolation](0008-isolated-mysql-testing.md)
- [ADR 0009 — Continuous integration](0009-laravel-continuous-integration.md)
- [ADR 0010 — DreamHost](0010-dreamhost-production-hosting.md)
- [ADR 0011 — Laravel SPA authentication](0011-laravel-spa-authentication.md)
- [ADR 0012 — Role-based authorization](0012-laravel-role-based-authorization.md)
