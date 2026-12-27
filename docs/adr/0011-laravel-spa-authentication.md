# ADR 0011 — Laravel SPA Authentication

## Status

Accepted

## Date

December 2026

## Author

James Theodorson

## Context

Equipment Rental is undergoing an incremental backend migration from Node.js and Express to PHP and Laravel.

The existing React frontend and MySQL application database are retained throughout the migration.

The original Express application uses session-based authentication, bcrypt password hashing, and SQLite-backed server-side session storage.

Existing application accounts, credentials, role assignments, equipment records, and historical loan relationships must remain compatible with the replacement backend.

The existing MySQL application schema includes:

- Integer user identifiers.
- Unique email addresses.
- Existing bcrypt password hashes.
- Application-specific role assignments.
- Account activation status.
- Historical borrower and loan relationships.

The Laravel authentication implementation must support the existing application schema without requiring replacement user accounts, mandatory password resets, bulk password conversion, or unnecessary database migrations.

The React frontend must support Laravel authentication while the existing Express application remains operational during the transitional architecture established in ADR 0006.

The authentication architecture must also support future resource authorization, protected application endpoints, and the intended production deployment strategy.

## Decision

Adopt Laravel Sanctum and Laravel's session-based web authentication guard for first-party React SPA authentication.

Use the existing Eloquent User model and MySQL application schema for authentication credential retrieval.

Maintain independent Express and Laravel authentication sessions during the transitional backend migration.

Provide configurable frontend authentication providers to allow incremental implementation and verification without interrupting existing application workflows.

Express remains the default authentication provider until the remaining Laravel authorization and application resource migration requirements are satisfied.

### Authentication Architecture

The selected authentication architecture consists of:

- Laravel Sanctum.
- Laravel web authentication guard.
- Eloquent User authentication provider.
- Server-side session storage.
- Browser-managed authentication cookies.
- CSRF protection.
- Explicit credentialed CORS configuration.
- Credential and IP-based login rate limiting.
- Centralized React authentication operations.
- Configurable frontend authentication providers.
- Independent Express and Laravel authentication sessions.

### Authentication Endpoints

| Method | Endpoint               | Responsibility                      |
| ------ | ---------------------- | ----------------------------------- |
| GET    | `/sanctum/csrf-cookie` | CSRF protection initialization      |
| POST   | `/api/login`           | Active account authentication       |
| GET    | `/api/session`         | Current authentication state        |
| POST   | `/api/logout`          | Authentication session invalidation |

Laravel authentication endpoints are registered through `backend/routes/web.php` under the `/api` prefix.

This configuration provides the web middleware required for session management and CSRF protection while preserving the application's JSON API interface.

Laravel Sanctum stateful API middleware is enabled to support first-party SPA communication and subsequent protected resource migration.

### Existing Credential Compatibility

Laravel authentication uses the existing MySQL `users` table and its `password_hash` column.

The Eloquent User model maps Laravel authentication password retrieval to the existing password attribute.

Historical Node.js bcrypt hashes using the `$2b$` prefix are normalized in memory to the PHP-compatible `$2y$` representation during authentication.

Prefix normalization does not modify the stored password hash.

Existing compatible credentials remain usable without mandatory password resets or bulk password conversion.

Laravel's normal password rehashing behavior may apply when a stored password hash requires rehashing.

The development bcrypt work factor is configured as 12.

Remember-token support remains disabled because the existing application schema does not contain a remember-token column.

### Session Management

Laravel authentication uses independent server-side file sessions during local development.

| Configuration                     | Development Value          |
| --------------------------------- | -------------------------- |
| Session driver                    | `file`                     |
| Session lifetime                  | 120 minutes                |
| Session cookie                    | `equipment_rental_session` |
| HTTP-only session cookie          | Enabled                    |
| SameSite policy                   | `lax`                      |
| Cookie path                       | `/`                        |
| Cookie domain                     | Host-specific              |
| Secure cookie                     | Disabled for local HTTP    |
| Stored session payload encryption | Disabled                   |
| Cache store                       | `file`                     |

The dedicated Laravel session cookie distinguishes Laravel authentication from existing Express authentication sessions.

Laravel session management includes:

- Session identifier regeneration following successful authentication.
- Session invalidation during logout.
- CSRF token regeneration during logout.
- Session expiration enforcement.
- Invalid session rejection.
- Account status verification during session retrieval.
- Session revocation for inactive or deleted accounts during session retrieval.
- Prevention of cached authentication state responses.

Current account information and role assignments are retrieved from the application database during session retrieval.

Express and Laravel do not share session storage or authentication cookies.

Production session storage and cookie configuration require environment-specific verification.

### CSRF Protection

Laravel authentication retains framework CSRF protection for state-changing requests.

The React frontend initializes CSRF protection through `/sanctum/csrf-cookie`.

The frontend reads and URL-decodes the JavaScript-accessible `XSRF-TOKEN` cookie and submits its value through the `X-XSRF-TOKEN` request header.

The authentication session cookie remains HTTP-only.

Authentication requests include browser-managed credentials.

State-changing Laravel requests are prevented when CSRF initialization fails or the required CSRF token is unavailable.

Authentication CSRF failures are standardized as HTTP 419 JSON error responses.

### Cross-Origin Resource Sharing

Laravel permits credentialed cross-origin requests from explicitly configured frontend origins.

The local development configuration includes:

- `http://localhost:5173`
- `http://127.0.0.1:5173`

Laravel Sanctum stateful domains and trusted CORS origins are configured independently through environment variables.

The Vite development proxy forwards `/api` and `/sanctum` requests to Laravel.

Production deployment requires explicit trusted production domains, HTTPS configuration, and application routing independent of the Vite development proxy.

### Authentication Rate Limiting

Laravel registers a named login rate limiter through `AppServiceProvider`.

Two independent limits are applied to login requests.

| Rate Limit               | Maximum Requests | Window     |
| ------------------------ | ---------------: | ---------- |
| IP address               |               30 | One minute |
| Email and IP combination |                5 | One minute |

Credential-based rate limiter keys use normalized email addresses and IP addresses.

Credential-based keys are hashed using SHA-256 to avoid storing plaintext email addresses in those keys.

Requests exceeding the applicable limits receive HTTP 429 responses.

Rate limiter storage uses the configured Laravel cache store.

Production cache storage and client IP identification must be verified before release.

### Authentication Response Contracts

Authentication responses expose only approved user attributes.

- `id`
- `name`
- `email`
- `role`

Stored password hashes and unapproved account attributes are excluded from authentication responses.

Invalid credentials, nonexistent accounts, and inactive accounts receive the same generic authentication error.

The authentication implementation preserves the application's existing JSON error response structure.

| HTTP Status | Responsibility                             |
| ----------- | ------------------------------------------ |
| 400         | Invalid login request                      |
| 401         | Invalid credentials or unavailable account |
| 419         | CSRF token mismatch                        |
| 429         | Login rate limit exceeded                  |

### Frontend Authentication Integration

React authentication operations are centralized through dedicated frontend modules.

| Module                        | Responsibility                                            |
| ----------------------------- | --------------------------------------------------------- |
| `src/authProvider.mjs`        | Authentication provider selection and validation          |
| `src/authService.mjs`         | Login, logout, session retrieval, and response validation |
| `src/sanctum.mjs`             | CSRF initialization and token handling                    |
| `src/api.js`                  | Credentialed API communication and backend isolation      |
| `src/context/UserContext.jsx` | Shared authentication state                               |

The frontend supports the following authentication configurations:

| Provider | Configuration                |
| -------- | ---------------------------- |
| Express  | `VITE_AUTH_PROVIDER=express` |
| Laravel  | `VITE_AUTH_PROVIDER=laravel` |

Express is selected when no authentication provider is configured.

Invalid authentication provider values are rejected.

The frontend authentication service validates authentication responses before updating shared application state.

Authentication provider selection is incorporated into compiled frontend assets through Vite environment configuration.

### Transitional Backend Isolation

Express and Laravel maintain independent authentication sessions.

Authentication through one backend does not establish an authenticated session with the other backend.

Laravel authentication mode restricts frontend access to unmigrated Express application resources.

Provider isolation is implemented through:

- Centralized authentication provider selection.
- Shared API client restrictions.
- Provider-specific application routing.
- Authentication-aware navigation.
- Provider-specific authenticated landing page behavior.

These restrictions prevent unintended frontend access to legacy application resources through an unrelated Express session.

Server-side authentication and authorization remain responsible for enforcing access to protected resources.

### Authentication and Authorization Separation

Authentication establishes the identity of an application user.

Authorization determines which application resources and operations the authenticated user may access.

The existing application roles remain:

- `borrower`
- `lab_staff`
- `department_lead`

Laravel authentication retrieves the user's current role.

Resource-specific Laravel authorization policies and protected application endpoints remain separate migration requirements.

The authentication architecture must support subsequent server-side permission enforcement and resource ownership verification.

## Alternatives Considered

### Laravel Sanctum with Session-Based SPA Authentication

Advantages:

- Integration with Laravel's existing authentication framework.
- Server-side authentication session management.
- Browser-managed authentication cookies.
- Framework-supported CSRF protection.
- Compatibility with the existing React frontend.
- Compatibility with the existing MySQL user schema.
- Support for incremental protected resource migration.
- No requirement for frontend-managed bearer token storage.
- No additional application schema migrations for the selected development configuration.

Disadvantages:

- Requires consistent session and cookie configuration.
- Requires CSRF initialization for state-changing requests.
- Requires appropriate trusted frontend domain configuration.
- Requires compatible production session and cache storage.
- Requires additional frontend integration during the transitional architecture.

This alternative was selected.

### Bearer Token Authentication

Potential advantages:

- Support for independently deployed API consumers.
- Flexibility for future mobile or third-party clients.
- Reduced dependency on browser cookie behavior.

Potential disadvantages:

- Requires additional token issuance and lifecycle management.
- Requires an appropriate client-side token storage strategy.
- Introduces additional token expiration and revocation requirements.
- May introduce additional database schema requirements.
- Increases migration complexity for the existing session-based React application.

Bearer token authentication was not selected for the current first-party SPA.

Future external API or mobile authentication requirements may justify a separate architectural decision.

### Custom Laravel Authentication Framework

Potential advantages:

- Direct control over authentication implementation.
- Flexible integration with historical application behavior.
- Custom session and credential processing.

Potential disadvantages:

- Additional development and maintenance responsibilities.
- Increased responsibility for security-sensitive implementation details.
- Duplication of existing Laravel authentication capabilities.
- Increased automated testing and long-term maintenance requirements.

A custom authentication framework was not selected.

Application-specific authentication controllers, validation, and credential compatibility remain integrated with Laravel's existing authentication services.

### Shared Express and Laravel Sessions

Potential advantages:

- Potential continuity of authenticated sessions during backend migration.
- Reduced need for users to authenticate separately during transitional development.

Potential disadvantages:

- Coupling between independent application frameworks.
- Compatibility requirements for session serialization and storage.
- Additional cookie and session identifier coordination.
- Increased session invalidation and revocation complexity.
- Continued dependency on legacy authentication infrastructure.
- Additional complexity when retiring the Express backend.

Shared authentication sessions were not selected.

### Immediate Express Authentication Replacement

Potential advantages:

- A single active authentication backend.
- Reduced transitional frontend configuration.
- Earlier retirement of legacy authentication dependencies.

Potential disadvantages:

- Existing application resources still depend on Express authorization.
- Laravel resource authorization remains incomplete.
- Existing equipment and loan workflows could become unavailable.
- Increased migration and regression risk.
- Reduced ability to verify authentication independently.

Immediate replacement was not selected.

The existing Express authentication provider remains available until the remaining Laravel application migration is complete.

## Consequences

Laravel becomes the selected authentication architecture for the replacement backend.

The application retains its existing MySQL user schema and compatible authentication credentials.

Authentication and session management can be developed and verified independently of equipment, loan, user administration, and resource authorization migration.

Existing application functionality remains available through Express during transitional development.

The React frontend must temporarily maintain compatibility with two authentication providers.

The application must maintain independent authentication sessions until the Express backend is retired.

Users may need to authenticate again when the active authentication provider changes.

Frontend builds must explicitly select the intended production authentication provider.

Production deployment requires compatible session storage, cache storage, HTTPS configuration, trusted origins, secure cookies, and Laravel routing.

Existing Express authentication and SQLite session dependencies must be removed when their replacement functionality has been implemented and verified.

The selected authentication architecture does not independently establish production readiness or completion of resource authorization.

## Acceptance Criteria

The following implementation requirements have been verified through local development, automated regression testing, and isolated browser verification.

- Authentication using existing compatible bcrypt credentials.
- Authentication for all three application roles.
- Login request-body validation.
- Invalid credential rejection.
- Inactive account rejection.
- Session identifier regeneration.
- Session persistence.
- Session expiration.
- Session invalidation during logout.
- Account revocation during session retrieval.
- Current user and role retrieval.
- Authentication response attribute restrictions.
- Password hash exclusion from authentication responses.
- CSRF initialization and rejection behavior.
- Credentialed CORS configuration.
- Authentication cookie security configuration.
- Credential and IP-based login rate limiting.
- Authentication provider selection.
- Frontend authentication response validation.
- Isolation from unmigrated Express functionality.
- Successful frontend compilation with both authentication providers.
- Preservation of existing application regression coverage.

Production authentication verification and Laravel resource authorization remain separate release requirements.

## Verification

### Automated Verification

The authentication implementation introduced the following automated regression coverage.

| Test Suite                           | Tests |
| ------------------------------------ | ----: |
| Password compatibility               |     7 |
| Laravel authentication functionality |    49 |
| Laravel authentication security      |    31 |
| Frontend authentication provider     |    11 |
| Frontend Sanctum client              |    19 |
| Frontend authentication service      |    40 |
| Total authentication tests           |   157 |

The authentication regression suites extend the existing automated testing infrastructure.

| Regression Category              | Tests |
| -------------------------------- | ----: |
| Laravel / PHPUnit                |   193 |
| Express / Jest                   |   114 |
| Existing frontend utilities      |     9 |
| Frontend authentication provider |    11 |
| Frontend Sanctum client          |    19 |
| Frontend authentication service  |    40 |
| Total distinct automated tests   |   386 |

The 87 Laravel authentication tests are included in the complete Laravel test total.

All 386 automated tests passed during local regression verification.

ESLint and both frontend authentication provider builds also passed during local verification.

GitHub Actions is configured to execute authentication regression testing and both frontend authentication provider builds through the existing continuous integration infrastructure.

### Manual Verification

Authentication was additionally verified through an isolated Docker Compose development environment.

Browser verification included:

- Successful login and logout for all application roles.
- Authentication state persistence.
- Invalid credential rejection.
- Inactive account rejection.
- Account reactivation.
- Session revocation following account deactivation.
- Login rate limiting and subsequent recovery.
- Session expiration.
- Invalid session cookie rejection.
- Standardized CSRF error responses.
- Authentication provider isolation.

The disposable verification environment was removed following testing.

The original persistent development database and application volumes were preserved.

## Implementation Considerations

- Preserve existing user identifiers and historical loan relationships.
- Preserve compatible existing password hashes during database adoption.
- Complete unchanged-record comparisons before authentication testing that may trigger password rehashing.
- Maintain independent authentication sessions during backend transition.
- Prevent authentication secrets from entering frontend environment variables.
- Maintain CSRF protection for state-changing Laravel authentication requests.
- Maintain explicit trusted frontend origins.
- Restrict authentication responses to approved user attributes.
- Enforce authorization independently on protected application resources.
- Review session revocation behavior when migrating protected resource endpoints.
- Maintain isolated automated testing environments.
- Verify production authentication configuration independently of local development.
- Preserve the Laravel application encryption key across deployments.
- Verify production session and cache storage compatibility.
- Review trusted proxy configuration when introducing reverse proxies or CDNs.
- Remove transitional authentication dependencies following successful backend replacement.

## Decision Review

The selected authentication architecture will be reviewed during subsequent migration and deployment activities.

Review requirements include:

### Sprint 2 — Database, Authentication and Authorization

- Implement Laravel resource authorization.
- Verify role-based permission enforcement.
- Verify resource ownership restrictions.
- Complete authentication and database security verification.

### Sprint 3 — Core Application Migration

- Integrate protected Laravel application resources.
- Verify authentication across migrated application workflows.
- Verify account administration and password modification behavior.
- Review account deactivation and session revocation across protected resources.
- Evaluate readiness to retire Express authentication.

### Sprint 4 — Hardening, Verification and Deployment

- Verify production HTTPS configuration.
- Verify trusted domains and CORS configuration.
- Verify production session and cache storage.
- Verify authentication routing.
- Verify authentication security controls.
- Verify production deployment and rollback behavior.
- Remove obsolete Express authentication dependencies after successful replacement.

A separate architectural decision should be considered if future requirements introduce external API consumers, native mobile clients, centralized identity management, or substantially different authentication storage requirements.

## Related Documentation

- [Authentication and API Reference](../authentication.md)
- [Application Architecture](../architecture.md)
- [Database Migration Strategy](../database-migration.md)
- [Production Deployment Guide](../deployment.md)
- [User Guide](../user-guide.md)
- [Project README](../../README.md)

## Related Decisions

- [ADR 0001 — Original Web Framework](0001-web-framework.md)
- [ADR 0002 — Original Database](0002-database.md)
- [ADR 0005 — Laravel Backend Migration](0005-laravel-backend-migration.md)
- [ADR 0006 — Transitional Backend Architecture](0006-transitional-backend-architecture.md)
- [ADR 0007 — Docker Development Environment](0007-docker-development-environment.md)
- [ADR 0008 — Isolated MySQL Testing](0008-isolated-mysql-testing.md)
- [ADR 0009 — Laravel Continuous Integration](0009-laravel-continuous-integration.md)
- [ADR 0010 — DreamHost Production Hosting Strategy](0010-dreamhost-production-hosting.md)

This decision extends the Laravel backend migration established in ADR 0005 and the transitional architecture established in ADR 0006.

The original MySQL database decision established in ADR 0002 remains applicable.

---

## Follow-up — December 22, 2026

The authentication decision and the verification counts above describe Story 4. Story 5 moved web guard lookup and session invalidation into `SessionAuthenticationService`. The session endpoint still reports a signed-out state with HTTP 200. Resource routes using `auth.active` return 401 for a missing or revoked identity. A denied permission returns 403.

Laravel now implements the role gates, model policies and borrower query. The application resource endpoints remain scheduled for Sprint 3. The [authorization guide](../authorization.md) records current test results and the rollout boundary.

See [ADR 0012 — Laravel Role-Based Authorization](0012-laravel-role-based-authorization.md).

## Follow-up — December 27, 2026

The SPA now rechecks resource failures, shares logout handling and preserves the selected provider during errors. In Laravel mode the server forwards approved operations without creating an Express browser login.

See [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](0013-react-laravel-authentication-integration.md).
