# ADR 0008 — Isolated MySQL Testing Environment

## Status

Accepted

## Date

December 2026

## Author

James Theodorson

## Context

Automated database testing introduces the possibility of modifying or deleting application records.

During Laravel testing configuration, PHPUnit inherited development database environment variables from the existing Laravel Docker container.

Database isolation tests identified that the application was connecting to the persistent development database instead of the intended testing database.

The initial verification queries were read-only, and no application records were modified.

A dedicated testing environment was required before expanding database-dependent automated testing.

## Decision

Establish an independent MySQL 8 testing service and a dedicated Laravel automated testing container.

The testing database will use temporary memory-backed storage and independent database credentials.

The Laravel testing service will explicitly define its testing environment and database configuration.

### Database Configuration

| Configuration | Development          | Testing                 |
| ------------- | -------------------- | ----------------------- |
| Service       | `db`                 | `db_test`               |
| Database      | `equipment_checkout` | `equipment_rental_test` |
| Internal Port | 3306                 | 3306                    |
| Host Port     | 3306                 | None                    |
| Storage       | Persistent volume    | Temporary memory        |

Automated tests will verify the testing environment and selected database.

## Alternatives Considered

### Shared Development Database

Execute automated tests against the existing development database.

This approach simplifies configuration but introduces unacceptable risk to persistent application data.

### SQLite In-Memory Testing

Use Laravel's default SQLite testing configuration.

This approach provides fast testing but may produce behavioral differences involving MySQL-specific constraints, generated columns, data types, and SQL functionality.

### Dedicated MySQL Testing Database

Use an independent MySQL container configured specifically for automated testing.

This approach provides database engine consistency while separating testing records from development records.

## Consequences

Automated database testing requires an additional MySQL service.

Testing database contents are temporary and must be recreated when required.

Additional container resources are consumed during automated testing.

The testing environment supports future database migration and application feature testing without requiring persistent development data.

## Implementation Considerations

- Maintain separate testing credentials.
- Avoid publishing the testing database port to the host.
- Verify the selected database through authenticated queries.
- Prevent testing containers from inheriting development configuration.
- Establish shared safeguards before introducing destructive database tests.
- Maintain database health checks.
- Rebuild testing images when application source files change.

The existing local Express testing service requires separate database isolation before database-modifying tests are executed locally.

## Verification

Automated tests currently verify:

- Laravel testing environment identification.
- MySQL driver configuration.
- Testing database hostname.
- Testing database name.
- Testing database username.
- Actual database selection.
- Successful read-only query execution.

## Related Decisions

- [ADR 0002 — Database](0002-database.md)
- [ADR 0007 — Docker Development Environment](0007-docker-development-environment.md)
- [ADR 0009 — Laravel Continuous Integration](0009-laravel-continuous-integration.md)

---

## Follow-up — December 22, 2026

Both test runners now use disposable MySQL services. Laravel uses `db_test` and Express uses `db_express_test`. Story 5 checks the actual Laravel write connection before resetting tables and verifies personal loan isolation with two borrowers. See the [database verification procedure](../database-migration.md#6-verification-and-recovery).

See [ADR 0012 — Laravel Role-Based Authorization](0012-laravel-role-based-authorization.md).

## Follow-up — December 27, 2026

The `bridge-test` profile adds `db_bridge_test` on an isolated network. Both integration runners share `equipment_bridge_test` so Laravel migrations and Express verification operate on the same temporary data. Keep the test secret independent of development.

See [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](0013-react-laravel-authentication-integration.md).
