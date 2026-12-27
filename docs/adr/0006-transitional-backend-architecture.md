# ADR 0006 — Transitional Dual-Backend Architecture

## Status

Accepted

## Date

December 2026

## Author

James Theodorson

## Context

Equipment Rental contains an existing Express backend responsible for authentication, authorization, equipment inventory, user management, and rental transactions.

Replacing the entire backend simultaneously would introduce significant regression risk and make individual functionality difficult to verify.

The application requires an incremental migration strategy that supports continued development and testing.

## Decision

Maintain Express and Laravel as independent backend applications within the same repository throughout the migration.

The existing Express backend will remain in the repository root.

The Laravel application will be maintained within the `backend/` directory.

Both applications will communicate with the existing MySQL development database through Docker networking.

React will communicate with both backends through a shared API client.

### Backend Service Configuration

| Service | Port | Responsibility                     |
| ------- | ---- | ---------------------------------- |
| Express | 3000 | Existing application functionality |
| Laravel | 8000 | Replacement backend development    |

### Frontend Communication

| Function       | Responsibility                 |
| -------------- | ------------------------------ |
| `api()`        | Existing Express communication |
| `laravelApi()` | Laravel communication          |
| `request()`    | Shared HTTP request handling   |

Laravel API requests will use the `/api` route prefix.

## Alternatives Considered

### Complete Backend Replacement

Replace Express with Laravel in a single development phase.

This approach would reduce temporary architectural complexity but introduce substantial implementation and regression risks.

### Separate Application Repository

Develop Laravel independently within a separate repository.

This approach would provide additional separation but complicate coordinated frontend changes, issue tracking, and application integration.

### Incremental Migration Within One Repository

Maintain both backend applications temporarily and migrate individual features through dedicated development stories.

This approach supports continuous verification and preserves existing application functionality during development.

## Consequences

The transitional architecture introduces additional application configuration, Docker services, dependencies, and testing requirements.

Database schema changes must remain compatible with both backends during migration.

Authentication and session behavior require careful coordination.

The application can retain existing functionality while replacement features are implemented and verified independently.

## Implementation Considerations

- Maintain separate backend environment files.
- Prevent API routing conflicts.
- Preserve existing database relationships.
- Verify equivalent backend functionality.
- Maintain automated testing for both backends.
- Avoid unnecessary duplication of permanent business logic.
- Remove obsolete Express dependencies following successful migration.

## Retirement Criteria

The transitional architecture will be retired when:

- Required Laravel functionality is complete.
- React communicates with Laravel for all required application operations.
- Authentication and authorization have been verified.
- Database management has transitioned successfully.
- Automated regression tests pass.
- Production deployment requirements have been satisfied.

## Related Decisions

- [ADR 0005 — Laravel Backend Migration](0005-laravel-backend-migration.md)
- [ADR 0007 — Docker Development Environment](0007-docker-development-environment.md)

---

## Follow-up — December 22, 2026

The frontend still defaults to Express. Selecting Laravel provides session authentication and the landing page. Laravel's HTTP authorization tests register temporary endpoints within PHPUnit. They do not expose a second application API or share an Express session. Verify each [migrated workflow](../authorization.md#14-resource-migration-checklist) before switching providers.

See [ADR 0012 — Laravel Role-Based Authorization](0012-laravel-role-based-authorization.md).

## Follow-up — December 27, 2026

Laravel mode now exposes protected rental routes through signed forwarding. The independent Express session remains available for direct Express mode. A failed Laravel request must never trigger automatic provider switching.

See [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](0013-react-laravel-authentication-integration.md).
