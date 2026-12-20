# Equipment Rental — Database Migration Strategy

**Sprint 2 · Issue #22** — The [Laravel baseline](../backend/database/migrations/2026_12_19_044708_establish_equipment_rental_baseline.php) passed fresh installation and adoption tests on isolated MySQL 8 databases. Adoption of the persistent development database, a backup restoration rehearsal and DreamHost deployment remain pending.

**Sprint 2 · Issue #23** — Eloquent models, factories and relationships are implemented for users, equipment and loans. Model compatibility, attribute protection, serialization, CRUD operations and database constraint enforcement passed isolated MySQL testing. No additional schema migrations were required.

**Starting Express no longer runs migrations.** Provision the schema explicitly before serving requests. Never run the Express SQL runner against a Laravel-created database.

## 1. Current environments

| Environment       | Compose services             | MySQL database           | Purpose                                 |
| ----------------- | ---------------------------- | ------------------------ | --------------------------------------- |
| Local development | `app`, `laravel`, `db`       | `equipment_checkout`     | Shared application data                 |
| Laravel tests     | `laravel_test`, `db_test`    | `equipment_rental_test`  | Isolated automated checks               |
| Express tests     | `test`, `db_express_test`    | `equipment_express_test` | Isolated historical SQL and Jest checks |
| Express CI        | GitHub Actions MySQL service | `equipment_checkout`     | Temporary database on the CI runner     |

The development database uses the Compose volume `mysql_data`. All three local database services use internal port 3306. Laravel connects through PDO MySQL. A database name alone cannot identify the environment. Check the host and database together.

### Sprint 1 evidence before the handoff

- The development server reported MySQL 8.0.46. All five tables use InnoDB and `utf8mb4_0900_ai_ci`.
- Laravel listed the existing tables through `db:show` after the PHP `intl` extension was enabled.
- The isolated Laravel connection suite passed four tests with eight assertions. These read-only checks establish connectivity and isolation. They do not verify a schema upgrade.
- The development schema contained eight Express migration records and no Laravel `migrations` table. No Laravel schema changes were part of Sprint 1.

## 2. Migration ownership

Laravel records successful baselines and later changes in `migrations`. Preserve the separate Express ledger, `schema_migrations`. Compose starts the application with `npm start`. The isolated Express test service and Express CI still execute `npm run migrate` to reproduce the legacy schema.

The root [migration runner](../migrate.js) creates `schema_migrations` if needed, sorts SQL filenames alphabetically and skips recorded filenames. It records each filename after the SQL succeeds.

| Recorded SQL file                    | Purpose                           |
| ------------------------------------ | --------------------------------- |
| `001_initial.sql`                    | Initial setup                     |
| `002_create_users.sql`               | Accounts                          |
| `003_create_equipment.sql`           | Inventory                         |
| `004_create_loans.sql`               | Loan records and relationships    |
| `005_add_admin_user.sql`             | Historical placeholder (SELECT 1) |
| `009_add_return_condition_notes.sql` | Return notes                      |
| `010_add_equipment_location.sql`     | Equipment location                |
| `011_change_loan_due_date.sql`       | Calendar due dates                |

Files 006–008 are development fixtures under [seed](../seed/). Their absence from the migration ledger is expected. Migration 005 now executes only `SELECT 1`. Provision accounts separately.

Keep applied SQL files and filenames unchanged. The runner does not verify checksums. If execution stops before completion is recorded, inspect the actual schema and data before retrying. Earlier statements may already have taken effect.

## 3. Schema to preserve

The three business tables use signed, auto-incrementing integer primary keys. MySQL supplies creation timestamps and updates `updated_at` on changes. All three Eloquent models explicitly configure their existing tables and primary keys, disable Eloquent timestamp management and cast database-managed timestamps to datetime values. Preserve these conventions during subsequent development.

### Users

- Preserve `name` (100 characters), unique `email` (255 characters) and `password_hash` (255 characters).
- Retain the roles `borrower`, `lab_staff` and `department_lead`. New records default to `borrower`.
- Map `is_active` to a boolean. New accounts default to active. Enforce account status during login and on subsequent authenticated requests.
- Preserve borrower-only access to personal loans, staff restrictions on account changes, Department Lead control over staff roles and the prohibition on self-deletion.

### Equipment

- Map inventory records to `equipment`. Preserve the unique `asset_tag`, optional description and location, and the status index.
- Preserve `available`, `checked_out`, `maintenance` and `retired`. The default is `available`.
- Keep the field name `equipment_condition` and values `excellent`, `good`, `fair`, `poor` and `damaged`. The default is `good`.

### Loans

| Rule                                    | Existing enforcement                                                                                                                                                   |
| --------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Preserve borrower and equipment history | `borrower_id` references `users.id` and `equipment_id` references `equipment.id`. Both foreign keys restrict deletion.                                                 |
| One outstanding loan per item           | MySQL generates `active_equipment_id` from `equipment_id` while `return_date` is null. The unique index `uq_loans_active_equipment` rejects a second outstanding loan. |
| Preserve calendar dates                 | `due_date` is a DATE. The due date must be on or after the calendar date of checkout.                                                                                  |
| Preserve event times                    | `checkout_date` and nullable `return_date` are DATETIME fields. A return cannot precede checkout.                                                                      |

Treat the stored generated column as read-only. Preserve indexes on borrower, equipment and due date. Map the borrower relationship explicitly through `borrower_id`.

Retain nullable `return_condition_notes` and all existing return condition values, including `working` and `missing_parts` alongside the five equipment conditions. Existing records may contain values outside the current check-in form.

### Supporting tables

Preserve `app_setup` until its dependencies have been reviewed. Retain `schema_migrations` as the historical SQL ledger with its unique filename and application timestamp.

## 4. Laravel scaffold and authentication

The application baseline replaces the conflicting default Laravel migrations. The original scaffold would create an incompatible users table and drop it during rollback. Keep the following decisions in mind when introducing framework services.

| Laravel scaffold                     | Sprint 2 decision                                                                                                                                   |
| ------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `users`                              | Use the application baseline. Preserve signed IDs, name length, roles, account status and timestamps.                                               |
| `password_reset_tokens`, `sessions`  | Decide separately whether reset functionality or database sessions require these tables. Align session user IDs with the existing key type if used. |
| `cache`, `cache_locks`               | Evaluate against the selected cache and lock stores.                                                                                                |
| `jobs`, `job_batches`, `failed_jobs` | Evaluate queue, batching and failed-job storage needs separately.                                                                                   |

### Implemented Eloquent compatibility

The [User model](../backend/app/Models/User.php) now maps Laravel authentication password retrieval to `password_hash`, applies the hashed attribute cast and excludes the stored hash from array and JSON serialization.

Remember-token support is disabled because the existing schema does not contain a `remember_token` column.

The [Equipment model](../backend/app/Models/Equipment.php) explicitly maps inventory records to the existing `equipment` table.

The [Loan model](../backend/app/Models/Loan.php) defines borrower and equipment relationships through `borrower_id` and `equipment_id`. Both parent models provide corresponding loan relationships.

All three models use explicit mass-assignment allowlists. Privileged account attributes, equipment status, loan associations and lifecycle timestamps are excluded from bulk assignment.

Loan due dates use date-only casting and serialization. Checkout and return dates use datetime casting. The generated `active_equipment_id` column remains controlled by MySQL.

The model factories use the existing application schema without introducing unsupported scaffold attributes.

See [Eloquent Models and Relationships](architecture.md#810-eloquent-models-and-relationships) for model configuration, relationships, attribute casts and mass-assignment allowlists.

### Outstanding authentication requirements

Before exposing Laravel user endpoints:

1. Verify authentication using existing bcrypt credentials and test password changes through the implemented authentication workflow.
2. Return only approved account fields and verify credential exclusion at the API response level.
3. Authorize role and activation changes explicitly. Mass-assignment protection does not replace authorization.
4. Evaluate password reset, email verification and remember-me functionality separately before introducing supporting schema changes.
5. Plan the session transition. Verify logout, expiry and revocation for inactive accounts. Do not assume Express sessions transfer to Laravel.
6. Enforce account activation and role-based permissions throughout authenticated application workflows.

## 5. Installation and adoption

Run `php artisan migrate` from the Laravel application directory only after confirming the target host and selected database. Review all pending migrations first. The command applies every pending migration. The baseline follows these rules when it first runs.

| Application tables found | Baseline behavior                                                       | Express ledger                       |
| ------------------------ | ----------------------------------------------------------------------- | ------------------------------------ |
| None of the five         | Creates and validates all five tables without accounts or seed data     | Empty                                |
| Some of the five         | Stops before creating missing application tables                        | Unchanged                            |
| All five                 | Validates historical filenames and schema before accepting the database | Exactly the eight files in section 2 |

Both paths verify InnoDB, table default collation `utf8mb4_0900_ai_ci`, columns, defaults, generated expressions, indexes, foreign keys and enforced checks. Laravel records the baseline only after success. A failed adoption can leave an empty Laravel ledger. An empty Express ledger on a fresh Laravel installation is intentional. Running the old runner there would replay historical SQL.

### Fresh installation

1. Select a dedicated empty MySQL 8 database. The baseline checks only the five application table names, so verify the database identity independently.
2. Run the migration, then inspect `php artisan migrate:status`. Confirm the five application tables and Laravel ledger exist. At baseline, the application tables should be empty.
3. Run the migration again before provisioning accounts. Confirm there are no pending changes or duplicate records.

### Existing installation

1. Pause schema changes and writes. Back up schema and data, then restore to a separate access-controlled rehearsal database. Keep credentials and backups outside Git.
2. Confirm the rehearsal connection and compare row counts, IDs, roles, historical loans, open loans and the eight ledger records against the source. Review the pending migration list.
3. Run the baseline on the rehearsal copy. Compare all original records before and after adoption. Verify both backends and confirm a second run leaves records unchanged.
4. Resolve discrepancies before scheduling the same procedure for development. Record the accepted baseline revision and the first subsequent Laravel-owned change when introduced.

## 6. Verification and recovery

### Repeat the isolated checks

From the repository root, provide the Compose session secret and backend environment file. Rebuild after source changes. The Laravel suite drops and recreates known tables on `db_test`. The Express suite provisions `db_express_test` from historical SQL. Both use temporary storage.

```bash
docker compose --profile test config --quiet
docker compose build laravel_test test
docker compose run --rm laravel_test
docker compose run --rm test
npm run test:dates
npm run test:loan-display
npm run test:dashboard
npm run lint
npm run build
```

The [baseline tests](../backend/tests/Feature/DatabaseBaselineTest.php) check the testing environment, MySQL host, port, user and selected write database before resetting tables. The Laravel test service reads the eight original SQL files through a read-only mount. Keep the development database out of all reset operations.

The [Eloquent model tests](../backend/tests/Feature/EloquentModelsTest.php) use the same isolated MySQL safeguards before resetting application tables and applying the Laravel baseline.

Run the Eloquent tests independently:

```bash
docker compose run --rm --build laravel_test php artisan test --filter=EloquentModelsTest
```

The suite explicitly prepares the application schema instead of using Laravel's automatic database refresh mechanism. This preserves compatibility with the baseline's intentional rollback protection.

### Check Express against a fresh Laravel schema

Run these commands in order. Continue only if the fresh installation test passes. The second command overrides the normal Express test startup to skip the SQL runner.

```bash
docker compose run --rm laravel_test php artisan test --filter=test_fresh_installation_creates_baseline_schema
docker compose run --rm --no-deps \
  -e DB_HOST=db_test -e DB_NAME=equipment_rental_test \
  -e DB_USER=laravel_test -e DB_PASSWORD=laravel_test_password \
  test npm test -- --runInBand
```

Stop the disposable databases with `docker compose stop db_test db_express_test` after reviewing results. Stopping them discards their test data.

### Issue #22 local verification

| Check                                    | Result                                                |
| ---------------------------------------- | ----------------------------------------------------- |
| Laravel                                  | 51 tests passed with 2,634 assertions                 |
| Express / Jest                           | 114 tests passed on each schema path across 10 suites |
| Date, loan display and dashboard helpers | 5, 2 and 2 tests passed respectively                  |
| ESLint and Vite production build         | Passed                                                |

The suite compared every fixture row across all five tables before and after adoption. It verified repeat execution, rejected incomplete schemas, invalid ledgers and 12 structural differences, and exercised uniqueness, restricted deletion and loan date rules. Competing inserts produced one active loan. Returning equipment permitted a new checkout while retaining the earlier loan.

### Issue #23 local verification

| Check                                    | Result                                |
| ---------------------------------------- | ------------------------------------- |
| Eloquent model tests                     | 30 tests passed with 749 assertions   |
| Complete Laravel suite                   | 81 tests passed with 3,383 assertions |
| Express / Jest                           | 114 tests across 10 suites passed     |
| Date, loan display and dashboard helpers | 9 tests passed                        |
| Total distinct automated tests           | 204 tests passed                      |
| ESLint and Vite production build         | Passed                                |

The Eloquent tests and assertions are included in the complete Laravel totals.

Model-level verification covers CRUD operations, password hashing, authentication field mapping, sensitive attribute serialization, mass-assignment restrictions, attribute casting, database defaults, timestamps, relationships and eager loading.

The suite also verifies unique asset tags, generated active-equipment values, duplicate active loan prevention, restricted deletion of referenced records, invalid foreign key rejection and loan date constraints.

All previously implemented automated tests continued to pass. No schema changes or additional migrations were required.

Issue #23 verifies Eloquent compatibility with the isolated Laravel-created schema. Issue #22 separately established fresh installation and historical schema adoption compatibility. Persistent database adoption and backup restoration remain unverified.

### Rollback and recovery

The baseline deliberately refuses rollback on both installation paths. Tests confirmed that the ledger entry and application data survived. A [test-only migration](../backend/tests/Fixtures/migrations/2026_12_20_000001_add_rollback_test_column.php) added and removed a temporary equipment column on both paths. Future migrations should reverse only their own changes.

If execution stops, inspect both ledgers and the physical schema before retrying. Table creation may have partially completed. Never insert fabricated historical filenames or remove the baseline registration to bypass validation.

If a rehearsal fails, stop writes and compare the schema with both migration ledgers. Preserve diagnostics without credentials. Rebuild the disposable rehearsal copy from the verified backup before repeating the test. Resolve any divergence before touching shared data.

Never run a fresh migration, reset, development seed or volume deletion against a database containing data to preserve. Keep backups and secrets outside Git. Before a production restore, account for writes made since the backup.

### Outstanding verification

A synthetic fixture does not establish backup recoverability. Rehearse restoration before shared adoption.

Eloquent model configuration, password hashing, sensitive attribute serialization, relationships and database constraint enforcement have been verified against isolated MySQL.

Authentication workflows, login, logout, account deactivation, session revocation, permissions and API-level credential exclusion remain subject to subsequent implementation and verification.

Check due dates, dashboard loan flags and equipment field mappings in the browser during the React transition.

## 7. Later sprints

Sprint 3 migrates equipment, borrower and loan workflows while preserving the verified database rules. Sprint 4 rehearses deployment and recovery on staging with the intended DreamHost database privileges. Production deployment remains pending.

- [Application architecture](architecture.md)
- [Isolated MySQL testing](adr/0008-isolated-mysql-testing.md)
- [UI data formatting and dashboard helpers](ui-design-system.md)
- [Production deployment guide](deployment.md)
