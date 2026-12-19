# Equipment Rental — Database Migration Strategy

**Sprint 1 status:** Laravel can read the existing MySQL database. The Express migration runner still owns the schema. The Laravel adoption procedure below is proposed for Sprint 2.

## 1. Current environments

| Environment       | Compose services             | MySQL database          | Purpose                             |
| ----------------- | ---------------------------- | ----------------------- | ----------------------------------- |
| Local development | `app`, `laravel`, `db`       | `equipment_checkout`    | Shared application data             |
| Laravel tests     | `laravel_test`, `db_test`    | `equipment_rental_test` | Isolated automated checks           |
| Express CI        | GitHub Actions MySQL service | `equipment_checkout`    | Temporary database on the CI runner |

The development database uses the Compose volume `mysql_data`. Both local database services use internal port 3306. Laravel connects through PDO MySQL. A database name alone cannot identify the environment. Check the host and database together.

### Sprint 1 evidence

- The development server reported MySQL 8.0.46. All five tables use InnoDB and `utf8mb4_0900_ai_ci`.
- Laravel listed the existing tables through `db:show` after the PHP `intl` extension was enabled.
- The isolated Laravel connection suite passed four tests with eight assertions. These read-only checks establish connectivity and isolation. They do not verify a schema upgrade.
- The development schema contained eight Express migration records and no Laravel `migrations` table. No Laravel schema changes were part of Sprint 1.

## 2. Migration ownership

The Express service runs `npm run migrate` before starting the server. The root [migration runner](../migrate.js) creates `schema_migrations` if needed, sorts SQL filenames alphabetically and skips recorded filenames. It records each filename after the SQL succeeds.

| Recorded SQL file                    | Purpose                        |
| ------------------------------------ | ------------------------------ |
| `001_initial.sql`                    | Initial setup                  |
| `002_create_users.sql`               | Accounts                       |
| `003_create_equipment.sql`           | Inventory                      |
| `004_create_loans.sql`               | Loan records and relationships |
| `005_add_admin_user.sql`             | Historical account setup       |
| `009_add_return_condition_notes.sql` | Return notes                   |
| `010_add_equipment_location.sql`     | Equipment location             |
| `011_change_loan_due_date.sql`       | Calendar due dates             |

Files 006–008 are development fixtures under [seed](../seed/). Their absence from the migration ledger is expected. Review the actual contents of 005 before provisioning accounts on a fresh installation.

Keep applied SQL files and filenames unchanged. The runner does not verify checksums. If execution stops before completion is recorded, inspect the actual schema and data before retrying. Earlier statements may already have taken effect.

## 3. Schema to preserve

The three business tables use signed, auto-incrementing integer primary keys. MySQL supplies creation timestamps and updates `updated_at` on changes. Preserve key types on both sides of each relationship and test timestamp behavior if Eloquent also writes these fields.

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

## 4. Laravel conflicts to resolve before migration

**Do not run the shipped Laravel migrations on the shared development database.** The default users migration unconditionally creates an existing table. Its reversal includes a drop of that table. Skipping creation alone would leave an unsafe reversal.

| Laravel scaffold                     | Sprint 2 decision                                                                                                                                   |
| ------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `users`                              | Replace the conflicting creation path. Preserve signed IDs, name length, roles, account status and timestamps.                                      |
| `password_reset_tokens`, `sessions`  | Decide separately whether reset functionality or database sessions require these tables. Align session user IDs with the existing key type if used. |
| `cache`, `cache_locks`               | Evaluate against the selected cache and lock stores.                                                                                                |
| `jobs`, `job_batches`, `failed_jobs` | Evaluate queue, batching and failed-job storage needs separately.                                                                                   |

The supplied [User model](../backend/app/Models/User.php) fills and hashes `password`. Its hidden list omits `password_hash`. Returning a full model could expose the stored hash.

Before exposing Laravel user endpoints:

1. Map authentication and password writes to `password_hash`. Verify an existing bcrypt test account and a password change without double hashing.
2. Hide `password_hash` and return only approved account fields. Test that credentials never appear in JSON.
3. Authorize role and activation changes explicitly. Keep privileged fields out of unrestricted mass assignment.
4. Review factories and fixtures for references to `password`, `email_verified_at` and `remember_token`. The latter two columns are absent. Decide whether the associated features are needed.
5. Plan the session transition. Verify logout, expiry and revocation for inactive accounts. Do not assume Express sessions transfer to Laravel.

## 5. Proposed Sprint 2 adoption procedure

Use one schema owner for each change. Keep Express responsible for the eight historical migrations while preparing the Laravel baseline. Use Laravel's separate migration ledger for future Laravel changes.

### Existing installation

1. Pause schema changes and capture a backup of schema and data. Restore it into a separate, access-controlled rehearsal database. Use sanitized fixtures in CI.
2. Compare the restored database with the expected schema, including all eight ledger entries, signed key types, defaults, generated expressions, indexes, checks and foreign keys. Stop on unexplained differences.
3. Prepare an adoption step that validates the existing schema without recreating tables or replaying account setup. Record baseline acceptance only after validation succeeds. Its reversal must never drop inherited tables.
4. Apply subsequent Laravel migrations to the rehearsal copy. Verify the data and both backends before scheduling the same procedure for development.

### Fresh installation

1. Build the equivalent schema in a separate empty MySQL 8 database using a reviewed baseline without account data.
2. Compare its schema with the adopted copy and apply the same subsequent Laravel migrations to both.
3. Provision test accounts separately. Verify that a second migration run has no pending work or duplicate records.

### Ownership handoff

Before starting Express against a Laravel-created schema, remove or disable its automatic SQL migration step for that installation. Otherwise an empty SQL ledger could trigger a replay. Coordinate this change with Compose, fresh-install instructions and the Express CI job.

Keep the existing Express setup reproducible until the replacement passes both installation paths. Record the accepted baseline revision and the first Laravel-owned change in the pull request.

## 6. Verification and recovery

With Docker running, use the dedicated Laravel test service from the repository root for the existing read-only check.

```bash
docker compose run --rm laravel_test php artisan test --filter=DatabaseConnectionTest
```

The development `laravel` service previously resolved to `db` and `equipment_checkout`. Before any test that writes or resets data, require a preflight check of the testing environment, intended host and actual selected database. Abort on mismatch.

### Sprint 2 acceptance checks

- [ ] Restore a backup successfully and compare row counts, IDs, role values, historical loans and open loans with the source snapshot.
- [ ] Confirm both installation paths produce equivalent business schemas and repeatable migrations.
- [ ] Verify duplicate emails and asset tags fail, referenced records cannot be deleted and invalid dates are rejected.
- [ ] Attempt concurrent checkouts of one item. Verify one succeeds, the other fails cleanly and a new checkout succeeds after return.
- [ ] Verify login, deactivation, role restrictions and credential exclusion from responses.
- [ ] Confirm due dates survive a browser round trip without shifting days. Check dashboard loan flags and equipment field names against the React helpers.
- [ ] Run Express and Laravel regression checks with isolated data. Record the results and recovery procedure.

If a rehearsal fails, stop writes and compare the schema with both migration ledgers. Preserve diagnostics without credentials. Rebuild the disposable rehearsal copy from the verified backup before repeating the test. Resolve any divergence before touching shared data.

Never run a fresh migration, reset, development seed or volume deletion against a database containing data to preserve. Keep backups and secrets outside Git. Before a production restore, account for writes made since the backup.

## 7. Later sprints

Sprint 3 migrates equipment, borrower and loan workflows while preserving the verified database rules. Sprint 4 rehearses deployment and recovery on staging with the intended DreamHost database privileges. Production deployment remains pending.

- [Application architecture](architecture.md)
- [Isolated MySQL testing](adr/0008-isolated-mysql-testing.md)
- [UI data formatting and dashboard helpers](ui-design-system.md)
- [Production deployment guide](deployment.md)
