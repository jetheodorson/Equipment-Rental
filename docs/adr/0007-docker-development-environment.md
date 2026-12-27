# ADR 0007 — Docker Development Environment

## Status

Accepted

## Date

December 2026

## Author

James Theodorson

## Context

The Equipment Rental application requires multiple development runtimes, database services, application dependencies, and automated testing environments.

Maintaining these dependencies exclusively through local operating system installations can introduce inconsistent configurations and dependency conflicts.

The original application already uses Docker for Express and MySQL development.

## Decision

Retain Docker and Docker Compose as the primary local backend development infrastructure and extend the existing configuration to support Laravel.

Maintain individual Dockerfiles for Express and Laravel.

Use Docker Compose to manage application networking, container dependencies, persistent storage, and testing services.

### Docker Services

| Service        | Responsibility                    |
| -------------- | --------------------------------- |
| `app`          | Express application               |
| `laravel`      | Laravel application               |
| `db`           | Persistent development database   |
| `db_test`      | Isolated Laravel testing database |
| `laravel_test` | Laravel automated tests           |
| `test`         | Existing Express automated tests  |

### Storage Configuration

| Storage          | Responsibility                           |
| ---------------- | ---------------------------------------- |
| `mysql_data`     | Persistent development database          |
| `laravel_vendor` | Container-specific Composer dependencies |
| `tmpfs`          | Temporary Laravel testing database       |

## Alternatives Considered

### Native Development Environment

Install all application runtimes and database services directly on the development workstation.

This approach reduces container management requirements but increases operating system dependencies and configuration differences.

### Independent Virtual Machines

Maintain separate virtual machines for application development.

This approach provides substantial environment separation but increases resource consumption and maintenance requirements.

### Docker and Docker Compose

Use containerized application services with reproducible configuration maintained through version control.

This approach supports independent application environments and consistent automated testing.

## Consequences

Docker Desktop and Docker Compose are required for the standard containerized development workflow.

Application images require periodic rebuilding when dependencies or container configurations change.

Persistent volumes must be managed carefully to prevent unintended data loss.

Laravel source-code bind mounts allow most application changes to be tested without rebuilding the development image.

## Implementation Considerations

- Maintain separate Docker build contexts.
- Exclude private environment files from Docker image builds.
- Preserve persistent development database storage.
- Maintain database health checks.
- Separate testing and development database responsibilities.
- Verify PHP platform requirements inside the Laravel container.
- Review container port accessibility during application hardening.

## Related Decisions

- [ADR 0002 — Database](0002-database.md)
- [ADR 0005 — Laravel Backend Migration](0005-laravel-backend-migration.md)
- [ADR 0006 — Transitional Backend Architecture](0006-transitional-backend-architecture.md)
- [ADR 0008 — Isolated MySQL Testing](0008-isolated-mysql-testing.md)

---

## Follow-up — December 22, 2026

The development service mounts `./backend` directly. The test runner copies source at image build time. After editing middleware, policies or tests, use `docker compose --profile test run --build --rm laravel_test php vendor/bin/phpunit` so the runner includes the changes. A stale image can omit newly added tests.

See [ADR 0012 — Laravel Role-Based Authorization](0012-laravel-role-based-authorization.md).

## Follow-up — December 27, 2026

The Laravel server uses `--no-reload` to preserve the Compose database host and bridge settings in HTTP requests. Recreate affected services after environment changes. If dependencies are stale, synchronize the named vendor volume from the lock file.

See [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](0013-react-laravel-authentication-integration.md).
