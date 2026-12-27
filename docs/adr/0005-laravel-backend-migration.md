# ADR 0005 — PHP and Laravel Backend Migration

## Status

Accepted

## Date

December 2026

## Author

James Theodorson

## Context

Equipment Rental originated from an academic application developed using Node.js, Express, React, and MySQL.

The original technology stack provided a functional foundation for equipment inventory management, user administration, authentication, and equipment loan processing.

Independent development introduces additional requirements for long-term maintainability, application structure, deployment compatibility, and backend development capabilities.

The intended DreamHost hosting environment is a significant consideration in the selection of the replacement backend technology.

## Decision

Transition the existing Node.js and Express backend to PHP 8.4 and Laravel 13.

Retain the existing React frontend and MySQL 8 relational database.

Use Composer for PHP dependency management and Artisan for Laravel development operations.

Perform the migration incrementally through dedicated development sprints.

The migration will preserve existing application functionality while establishing a maintainable Laravel backend.

## Alternatives Considered

### Continue Using Node.js and Express

Advantages:

- Existing implementation is operational.
- Existing automated tests remain applicable.
- Minimal initial migration effort.

Disadvantages:

- Requires a compatible Node.js production runtime.
- Existing application architecture requires continued custom infrastructure.
- May require a different production hosting arrangement.

### PHP Without a Framework

Advantages:

- Broad hosting compatibility.
- Direct control over application implementation.
- Reduced framework dependencies.

Disadvantages:

- Additional custom routing and middleware development.
- Increased responsibility for authentication and application structure.
- Additional development effort for database and testing infrastructure.

### PHP and Laravel

Advantages:

- Structured application architecture.
- Integrated routing and middleware.
- Eloquent ORM.
- Database migration management.
- Request validation.
- Authentication and authorization capabilities.
- Integrated automated testing support.
- Compatibility with the intended PHP hosting strategy.

Disadvantages:

- Requires backend migration work.
- Introduces PHP and Composer dependencies.
- Requires adaptation of existing database structures.
- Requires verification of hosting compatibility.

## Consequences

The application will temporarily maintain two backend implementations.

Existing Express functionality will remain available until corresponding Laravel functionality has been implemented and verified.

Backend automated tests will gradually transition to PHPUnit.

Node.js will remain necessary for frontend development and production asset compilation.

The Express production runtime can be retired following successful migration and deployment verification.

## Implementation Considerations

- Preserve existing database records.
- Maintain React frontend compatibility.
- Avoid unnecessary frontend restructuring.
- Establish automated regression testing.
- Document application architecture changes.
- Verify DreamHost production requirements.
- Retain the stable release baseline throughout development.

## Related Decisions

- [ADR 0001 — Original Web Framework](0001-web-framework.md)
- [ADR 0002 — Database](0002-database.md)
- [ADR 0006 — Transitional Backend Architecture](0006-transitional-backend-architecture.md)
- [ADR 0010 — DreamHost Production Hosting](0010-dreamhost-production-hosting.md)

This decision revises the original backend technology direction established in ADR 0001 while retaining React as the frontend framework.

---

## Follow-up — December 22, 2026

The Laravel backend now implements middleware, role gates, three model policies and an authenticated borrower query. The next migration step connects these components to the application routes. [The endpoint matrix](../authorization.md#4-resource-permission-matrix) maps the operations still served by Express.

See [ADR 0012 — Laravel Role-Based Authorization](0012-laravel-role-based-authorization.md).

## Follow-up — December 27, 2026

React integration now precedes controller replacement. Sprint 3 can replace each forwarded operation separately while keeping its public API path and verifying authorization and database effects.

See [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](0013-react-laravel-authentication-integration.md).
