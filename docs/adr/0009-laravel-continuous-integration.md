# ADR 0009 — PHPUnit and Laravel Continuous Integration

## Status

Accepted

## Date

December 2026

## Author

James Theodorson

## Context

The existing Equipment Rental application uses GitHub Actions to verify Express functionality, execute JavaScript regression tests, perform static analysis, and generate React production builds.

Introducing Laravel requires automated verification of PHP dependencies, database connectivity, framework initialization, and API behavior.

Existing JavaScript testing must remain operational throughout the backend migration.

## Decision

Use PHPUnit as the primary Laravel automated testing framework.

Extend the existing GitHub Actions workflow with an independent Laravel testing job.

Reuse the Docker-based Laravel testing environment for local and continuous integration execution.

Maintain the existing JavaScript testing job and its associated status check.

### Continuous Integration Jobs

| Job            | Responsibility                                                    |
| -------------- | ----------------------------------------------------------------- |
| `test`         | Express, React, JavaScript regression tests, and production build |
| `laravel_test` | Laravel application and isolated database testing                 |

Both jobs may execute independently and concurrently.

## Alternatives Considered

### Combined Testing Job

Execute JavaScript and Laravel verification sequentially within a single GitHub Actions job.

This approach simplifies workflow organization but increases coupling between independent backend environments.

### Native PHP GitHub Actions Environment

Install PHP extensions, Composer dependencies, and database services directly on the GitHub Actions runner.

This approach may reduce container build time but requires maintaining separate runtime configurations for local development and CI.

### Independent Docker-Based Laravel Testing

Reuse the existing Laravel Dockerfile and testing services within a dedicated CI job.

This approach improves consistency between local development and automated verification.

## Consequences

Continuous integration requires additional Docker image building and execution time.

Testing failures can be identified independently for the Express and Laravel environments.

Existing JavaScript functionality remains protected throughout incremental backend migration.

PHP dependencies and required extensions are verified through the Laravel Docker build process and automated tests.

## Implementation Considerations

- Preserve the existing JavaScript CI job.
- Maintain independent testing environments.
- Use committed dependency lock files.
- Verify database availability before executing tests.
- Remove temporary testing resources following execution.
- Prevent production credentials from entering automated testing.
- Maintain appropriate workflow execution timeouts.
- Review required branch protection checks when workflow jobs change.

Mandatory source-code formatting enforcement remains excluded from continuous integration.

ESLint remains enabled for JavaScript code analysis.

## Initial Testing Baseline

The initial Laravel automated testing implementation includes:

- Four database connection and isolation tests.
- Four application health and API response tests.

Additional automated tests will accompany future Laravel development.

## Related Decisions

- [ADR 0003 — Original Testing Framework](0003-testing-framework.md)
- [ADR 0007 — Docker Development Environment](0007-docker-development-environment.md)
- [ADR 0008 — Isolated MySQL Testing](0008-isolated-mysql-testing.md)

---

## Follow-up — December 22, 2026

The existing Laravel job can discover the authorization tests through the configured Unit and Feature suites. Local verification passed 589 PHPUnit tests, including 396 for Issue #26. Verify the branch's `laravel_test` and `test` checks separately before merging. See the [local results](../authorization.md#13-authorization-verification).

See [ADR 0012 — Laravel Role-Based Authorization](0012-laravel-role-based-authorization.md).

## Follow-up — December 27, 2026

The Node.js job now runs `test:auth-errors` and `test:react` before lint and both provider builds. These steps do not run the separate bridge integration profile. Record branch CI status from GitHub Actions.

See [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](0013-react-laravel-authentication-integration.md).
