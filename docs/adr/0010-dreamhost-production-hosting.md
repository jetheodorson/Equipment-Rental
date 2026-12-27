# ADR 0010 — DreamHost Production Hosting Strategy

## Status

Proposed

## Date

December 2026

## Author

James Theodorson

## Context

The original Equipment Checkout application was deployed through an OVHcloud virtual private server using Node.js, Express, MySQL, and a compiled React frontend.

Independent development of Equipment Rental introduces different hosting requirements and infrastructure ownership considerations.

Existing DreamHost hosting resources provide an opportunity to evaluate PHP-compatible production deployment without maintaining an independent virtual private server.

The Laravel migration is intended to reduce reliance on a continuously running Node.js backend.

## Proposed Decision

Evaluate and adopt DreamHost as the production hosting environment for Equipment Rental, subject to successful compatibility, security, performance, and deployment verification.

The intended production architecture consists of:

- PHP application runtime.
- Laravel backend.
- MySQL database.
- Compiled React frontend assets.
- HTTPS communication.
- Environment-specific production configuration.

Node.js will remain available for frontend development and production asset compilation.

The production application should not require a continuously running Node.js application server following completion of the Laravel migration.

## Alternatives Considered

### Dedicated Virtual Private Server

Advantages:

- Greater infrastructure control.
- Flexible application runtime configuration.
- Support for custom background services.

Disadvantages:

- Additional server administration.
- Additional maintenance responsibilities.
- Independent infrastructure costs.

### Existing DreamHost Shared Hosting

Potential advantages:

- Reuse of existing hosting resources.
- Reduced server administration responsibilities.
- Alignment with PHP-based application development.
- Centralized domain and hosting management.

Potential disadvantages:

- Hosting resource limitations.
- Restricted server configuration.
- Background process limitations.
- Application dependency compatibility requirements.

### Managed Application Hosting

Potential advantages:

- Application-focused deployment infrastructure.
- Integrated deployment and monitoring capabilities.
- Reduced infrastructure administration.

Potential disadvantages:

- Additional hosting costs.
- Platform-specific configuration requirements.
- Additional infrastructure dependencies.

## Consequences

Production architecture must be compatible with the selected hosting environment.

Frontend assets must be compiled before production delivery.

Laravel application files and private environment configuration must remain protected from public web access.

Database connectivity and application resource requirements must be verified against the selected hosting plan.

## Acceptance Criteria

The hosting decision may be accepted after verifying:

- Compatible PHP version availability.
- Required PHP extensions.
- Composer dependency installation or deployment.
- Command-line PHP compatibility.
- MySQL database compatibility.
- Laravel public directory configuration.
- React production asset delivery.
- React Router navigation support.
- API routing and request handling.
- HTTPS configuration.
- Session storage compatibility.
- Writable application storage directories.
- Scheduled task requirements.
- Background processing requirements.
- Database backup and recovery procedures.
- Production deployment and rollback procedures.
- Acceptable application performance.

## Implementation Considerations

- Do not expose Laravel environment files publicly.
- Disable production debugging.
- Use independent production credentials.
- Maintain a secure production application key.
- Exclude development demonstration accounts.
- Verify application and database health after deployment.
- Preserve the stable application baseline throughout deployment preparation.

## Decision Review

The final production hosting decision will be reviewed during Sprint 4.

An alternative hosting environment may be selected if the existing DreamHost environment cannot satisfy the application's requirements.

## Related Decisions

- [ADR 0004 — Original Deployment Platform](0004-deployment-platform.md)
- [ADR 0005 — Laravel Backend Migration](0005-laravel-backend-migration.md)
- [ADR 0006 — Transitional Backend Architecture](0006-transitional-backend-architecture.md)

This proposed decision establishes a potential replacement for the historical deployment strategy documented in ADR 0004.

---

## Follow-up — December 22, 2026

DreamHost remains the proposed host. Before deployment, verify that each migrated route uses the intended session middleware and policy. Check permitted writes, denials, borrower privacy and revocation on staging as described in the [deployment guide](../deployment.md#resource-authorization-verification-in-staging).

See [ADR 0012 — Laravel Role-Based Authorization](0012-laravel-role-based-authorization.md).

## Follow-up — December 27, 2026

The development bridge requires an internal Express service. Before a Laravel-only release, exercise every protected route with the bridge disabled and Express unavailable. Keep both bridge credentials out of the deployment.

See [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](0013-react-laravel-authentication-integration.md).
