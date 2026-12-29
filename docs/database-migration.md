# Equipment Rental — Database Migration Strategy

**Sprint 2 · Issue #22** — The [Laravel baseline](../backend/database/migrations/2026_12_19_044708_establish_equipment_rental_baseline.php) passed fresh installation and adoption tests on isolated MySQL 8 databases. Issue #24 subsequently verified backup restoration and baseline adoption using representative historical records. Issue #27 subsequently completed local adoption. DreamHost deployment remains pending.

**Sprint 2 · Issue #23** — Eloquent models, factories and relationships are implemented for users, equipment and loans. Model compatibility, attribute protection, serialization, CRUD operations and database constraint enforcement passed isolated MySQL testing. No additional schema migrations were required.

**Sprint 2 · Issue #24** — Protected Laravel development seeders are implemented for users, equipment and loans. Environment restrictions, database connection safeguards, coordinated execution, transactional rollback, duplicate prevention and existing record preservation passed automated testing. Independent MySQL backup, restoration, baseline adoption and local development seeding rehearsals were completed without modifying the original persistent development database.

**Sprint 2 · Laravel Authentication** — Laravel session-based authentication is implemented using Laravel Sanctum, the web authentication guard and the existing Eloquent User model. Existing bcrypt credential compatibility, active account enforcement, approved authentication response attributes, session management and account revocation during session retrieval have been verified. The authentication implementation uses the existing application schema without requiring additional database migrations.

**Sprint 2 · Issue #26** — Laravel uses the existing account and loan columns for authorization. No schema migration, backfill, role conversion or new grants are required. The [permission matrix](authorization.md#4-resource-permission-matrix) maps the Express operations to Laravel policy methods.

**Sprint 2 · Issue #27** — Laravel adopted the persistent development database and added a separate nonce table. See [the adoption record](#story-6-development-adoption) for counts before and after migration.

**Sprint 3 · Issue #34** — No new migration, backfill or seed changes are required. The [inventory query](authentication.md#equipment-inventory-api) checks related loans with a non-null generated `active_equipment_id`. It leaves historical loans, equipment timestamps and user records intact. Never update stored statuses as part of an inventory read.

**Sprint 3 · Issue #36** — [Native account management](adr/0016-native-user-management.md) uses the existing signed user ID, unique email index and `loans.borrower_id` foreign key. No migration, grant, reseed, hash conversion or backfill is required. Laravel locks the actor and target before writing. The current and requested roles both matter. A duplicate email (1062) or restricted deletion (1451) rolls back the transaction and returns 409. Deactivation retains the borrower and every loan. Compare hash values for equality in isolated tests without copying them into reports.

**Sprint 3 · Issue #35** — Equipment management reuses the adopted tables without a migration, reseed or backfill. The [write service](adr/0015-native-equipment-management.md) wraps each mutation in a transaction with up to three attempts for recognized concurrency failures. Update and delete lock the equipment row before checking loan relationships. The generated active key includes overdue loans until return. Deletion checks every related loan. The unique asset tag index and `ON DELETE RESTRICT` remain authoritative when competing writes reach MySQL.

Laravel assigns status explicitly and excludes IDs, timestamps and loan data from submitted attributes. MySQL manages timestamps. A true `preserve_status` or `preserve_condition` leaves its column untouched. Direct Express updates use independent `COALESCE` expressions with SQL NULL for preserved values. The two flags do not protect other fields from stale edits.

Use the [isolated regression tests](../README.md#sprint-3-equipment-management-verification) for rollback and lock contention. A duplicate tag (MySQL 1062) or a referenced equipment deletion (1451) produces HTTP 409. Check the existing equipment and loan records after a conflict. Never clear history to make a deletion succeed.

**Sprint 3 · Issue #37** — [Native checkout](adr/0017-native-equipment-checkout.md) requires no DDL, backfill or changes to adopted records. MySQL assigns `checkout_date` from `CURRENT_TIMESTAMP`. Laravel compares the date-only input to `CURDATE()` again after waiting for locks. Keep both providers on the same MySQL session time zone. The `chk_loans_due_date` constraint covers a day change at insertion.

The transaction inserts only the two relationship IDs and due date, then sets the locked item's status to `checked_out`. MySQL derives `active_equipment_id` while `return_date` is NULL. The unique index `uq_loans_active_equipment` protects each open loan. The restrictive foreign keys preserve both parents. On failure both writes roll back. A return releases the unique value and retains the historical row.

**Sprint 3 · Issue #38** — [Native returns](adr/0018-native-equipment-returns.md) need no schema, grant, seed or backfill changes. Laravel locks the equipment, actor and borrower before rechecking the exact open loan under lock. The guarded update uses MySQL `NOW()` for the comparison with `checkout_date` and for `return_date`. This preserves the session time zone and the existing `chk_loans_return_date` constraint. A past due date never blocks check-in.

MySQL derives a NULL `active_equipment_id` on closure. The unique index can then accept a new loan for the same item if inventory permits. Both foreign keys, the original checkout and due dates, and all prior loans survive. The equipment update shares the transaction. Any failure rolls back both records. Keep the nonce table for signed reads.

**Sprint 3 · Issue #39** — [Personal loans](adr/0019-native-borrower-loans.md) require no migration, new grants or backfill. The existing borrower foreign key scopes the read. `return_date IS NULL` keeps outstanding items, including overdue ones. The join supplies the equipment name in one query. MySQL compares the DATE column with its own `CURDATE()` and returns the original checkout DATETIME. Keep the same MySQL session time zone for both providers. No status flag is persisted. Tests compare users, equipment and loans before and after retrieval.

**Sprint 3 · Issue #40** — [Staff loan reads](adr/0020-native-staff-loans.md) require no schema or data change. The borrower lookup uses the existing generated `active_equipment_id`. Open loans have an equipment ID there and completed loans have NULL. Summary and overdue queries test `return_date IS NULL`. History retains a separate row for each checkout, including subsequent loans for the same equipment. Keep the nonce table for equipment history.

**Starting Express no longer runs migrations.** Provision the schema explicitly before serving requests. Never run the Express SQL runner against a Laravel-created database.

## 1. Current environments

| Environment       | Compose services             | MySQL database           | Purpose                                 |
| ----------------- | ---------------------------- | ------------------------ | --------------------------------------- |
| Local development | `app`, `laravel`, `db`       | `equipment_checkout`     | Shared application data                 |
| Laravel tests     | `laravel_test`, `db_test`    | `equipment_rental_test`  | Isolated automated checks               |
| Express tests     | `test`, `db_express_test`    | `equipment_express_test` | Isolated historical SQL and Jest checks |
| Bridge integration | `db_bridge_test` and the `bridge-test` services | `equipment_bridge_test` | Temporary database shared only by bridge tests |
| Express CI        | GitHub Actions MySQL service | `equipment_checkout`     | Temporary database on the CI runner     |

The development database uses the Compose volume `mysql_data`. All four local database services use internal port 3306. Laravel connects through PDO MySQL. A database name alone cannot identify the environment. Check the host and database together.

### Isolated recovery and seeding environments

Issue #24 used independent Docker Compose projects for manual database verification.

| Compose project             | Database service | Storage                          | Purpose                                    |
| --------------------------- | ---------------- | -------------------------------- | ------------------------------------------ |
| `equipment-rental`          | `db_test`        | Temporary                        | Historical database backup source          |
| `equipment-rental-recovery` | `db_test`        | Temporary                        | Backup restoration and baseline adoption   |
| `equipment-rental-seeding`  | `db`             | Project-scoped persistent volume | Fresh installation and development seeding |

Each rehearsal environment used an independent MySQL server identity and Docker network.

The local development seeding project used a separate named MySQL volume. The original persistent development database remained stopped during this rehearsal to avoid host port conflicts.

Database names, service names and credentials may be identical across independent Compose projects. Verify the Compose project, selected database, server identity and storage configuration before performing database modification or recovery operations.

Stopping a temporary MySQL testing service discards its database contents. Removing a persistent MySQL volume deletes its stored records.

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

Files 006–008 are historical Express development fixtures under [seed](../seed/). Their absence from the migration ledger is expected. Migration 005 now executes only `SELECT 1`.

Laravel development seeders now provide demonstration accounts, equipment and loan records independently of schema migrations.

The historical Express seed files and runner remain available for reference during the backend transition. Do not execute both seeding implementations against the same database.

Production account provisioning requires a separately authorized procedure and must not use development demonstration seeders.

Keep applied SQL files and filenames unchanged. The runner does not verify checksums. If execution stops before completion is recorded, inspect the actual schema and data before retrying. Earlier statements may already have taken effect.

## 3. Schema to preserve

The three business tables use signed, auto-incrementing integer primary keys. MySQL supplies creation timestamps and updates `updated_at` on changes. All three Eloquent models explicitly configure their existing tables and primary keys, disable Eloquent timestamp management and cast database-managed timestamps to datetime values. Preserve these conventions during subsequent development.

### Users

- Preserve `name` (100 characters), unique `email` (255 characters) and `password_hash` (255 characters).
- Preserve existing bcrypt password hashes and their compatibility with both authentication providers.
- Use the existing `password_hash` column for Laravel authentication credential retrieval.
- Exclude password hashes from serialized models and authentication API responses.
- Preserve existing user identifiers and historical borrower relationships during authentication migration.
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

The [nonce migration](../backend/database/migrations/2026_12_27_023538_create_auth_bridge_nonces_table.php) adds `auth_bridge_nonces` after the five-table baseline. Its InnoDB primary key is `nonce CHAR(32)` with `ascii_bin` collation. The indexed unsigned `expires_at` stores Unix seconds. A competing insert of the same nonce cannot succeed twice. Do not clear live entries while signed requests may still be valid.

## 4. Laravel scaffold and authentication

The application baseline replaces the conflicting default Laravel migrations. The original scaffold would create an incompatible users table and drop it during rollback. Keep the following decisions in mind when introducing framework services.

| Laravel scaffold                     | Sprint 2 decision                                                                                                                                                                                                                                 |
| ------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `users`                              | Use the application baseline. Preserve signed IDs, name length, roles, account status and timestamps.                                                                                                                                             |
| `password_reset_tokens`, `sessions`  | Laravel development authentication uses file-based sessions. Password reset storage and future database session requirements must be evaluated separately. Align session user IDs with the existing key type if database sessions are introduced. |
| `cache`, `cache_locks`               | Laravel development authentication uses file-based cache storage for login rate limiting. Evaluate database cache and lock tables separately if storage requirements change.                                                                      |
| `jobs`, `job_batches`, `failed_jobs` | Evaluate queue, batching and failed-job storage needs separately.                                                                                                                                                                                 |

### Implemented Eloquent compatibility

The [User model](../backend/app/Models/User.php) now maps Laravel authentication password retrieval to `password_hash`, applies the hashed attribute cast and excludes the stored hash from array and JSON serialization.

Remember-token support is disabled because the existing schema does not contain a `remember_token` column.

The [Equipment model](../backend/app/Models/Equipment.php) explicitly maps inventory records to the existing `equipment` table.

The [Loan model](../backend/app/Models/Loan.php) defines borrower and equipment relationships through `borrower_id` and `equipment_id`. Both parent models provide corresponding loan relationships.

All three models use explicit mass-assignment allowlists. Privileged account attributes, equipment status, loan associations and lifecycle timestamps are excluded from bulk assignment.

Loan due dates use date-only casting and serialization. Checkout and return dates use datetime casting. The generated `active_equipment_id` column remains controlled by MySQL.

The model factories use the existing application schema without introducing unsupported scaffold attributes.

See [Eloquent Models and Relationships](architecture.md#810-eloquent-models-and-relationships) for model configuration, relationships, attribute casts and mass-assignment allowlists.

### Implemented Laravel authentication compatibility

Laravel authentication uses the existing MySQL application schema and the [Eloquent User model](../backend/app/Models/User.php).

Authentication is implemented through Laravel Sanctum, the web authentication guard and server-side session storage.

The authentication implementation does not require:

- A replacement `users` table.
- A separate Laravel user identifier.
- A new password column.
- Bulk password conversion.
- Mandatory password resets for compatible existing credentials.
- A `remember_token` column.
- A database-backed session table for the current development configuration.
- Additional application schema migrations.

#### Existing password compatibility

The existing `password_hash` column stores bcrypt credentials.

Historical Node.js bcrypt hashes using the `$2b$` prefix are normalized in memory to the PHP-compatible `$2y$` representation during Laravel authentication.

Prefix normalization does not modify the stored password hash.

Laravel's normal password rehashing behavior may apply when an existing password hash requires rehashing.

The configured development bcrypt work factor is 12.

Existing compatible credentials remain usable without requiring replacement user accounts or bulk changes to historical credential records.

The Eloquent User model applies Laravel's hashed attribute cast when assigning passwords and excludes stored password hashes from model serialization.

#### Authentication field mapping

| Existing database attribute | Laravel authentication responsibility             |
| --------------------------- | ------------------------------------------------- |
| `id`                        | Existing application user identifier              |
| `name`                      | Authenticated user display name                   |
| `email`                     | Login credential and account identification       |
| `password_hash`             | Password verification                             |
| `role`                      | Current application role                          |
| `is_active`                 | Account activation and authentication eligibility |

Authentication responses expose only the following approved user attributes:

- `id`
- `name`
- `email`
- `role`

The stored password hash and other unapproved account attributes are excluded from authentication API responses.

#### Account and relationship preservation

Laravel authentication retains the existing application roles:

- `borrower`
- `lab_staff`
- `department_lead`

Existing account identifiers remain compatible with historical loan relationships through the `loans.borrower_id` foreign key.

The authentication implementation does not require new account identifiers, replacement borrower records or modifications to historical loan relationships.

Inactive accounts are prevented from authenticating.

Current session retrieval reflects account information and role changes retrieved from the database. Sessions associated with inactive or deleted accounts are invalidated when the session endpoint detects the account change.

The shared session service also handles revocation for `auth.active`. Story 5 verified this behavior on protected HTTP test routes. Each migrated resource route still needs the middleware and an operation-specific authorization check.

#### Session storage compatibility

Express and Laravel maintain independent server-side authentication sessions.

| Configuration               | Express                | Laravel                           |
| --------------------------- | ---------------------- | --------------------------------- |
| Development session storage | SQLite                 | File                              |
| Application user storage    | MySQL                  | MySQL                             |
| Authentication credentials  | Existing bcrypt hashes | Existing compatible bcrypt hashes |
| Session sharing             | Independent            | Independent                       |

Laravel uses the dedicated `equipment_rental_session` cookie during local development.

The default Laravel development session lifetime is 120 minutes.

Laravel development sessions and authentication rate limiter storage operate independently of the MySQL application tables.

Existing Express sessions do not automatically transfer to Laravel.

The current Laravel authentication implementation has been verified for login, logout, session retrieval, session expiration, session invalidation and account revocation during session retrieval.

### Authorization and record preservation

| Existing data | How Laravel uses it | What to check during migration |
| --- | --- | --- |
| `users.id`, `users.role`, `users.is_active` | The web guard resolves the user. Gates check the current role and active flag. | Preserve identifiers, activation state and all three exact role strings. |
| `loans.borrower_id` | The current user's `loans()` relationship limits personal loan reads. | Verify two borrowers with distinct loans cannot see each other's records. |
| `loans.return_date`, `loans.due_date` | A null return date selects outstanding loans. Dates before MySQL `CURDATE()` count as overdue. | Include loans due yesterday, today and later. Keep returned rows in history. |
| `loans.equipment_id`, `equipment.name` | The borrower query joins the item name without exposing internal identifiers. | Preserve equipment associations, historical references and foreign keys. |

`BorrowerLoanQuery` returns the item name, checkout date, due date and status. The query omits internal identifiers, return notes and other account details. Isolated tests compare the users, equipment and loans tables before and after reading the collection.

For Lab Staff updates, validate both the current and requested role. When adding production writes, preserve the Express restriction on the row being changed. Use a conditional write or lock and recheck the target within the transaction. A policy decision made before another request promotes the target can become stale. Preserve the self-deletion check and foreign key restrictions.

### Remaining authentication and authorization requirements

Subsequent migration work must:

1. Authorize user role and account activation changes explicitly.
2. Enforce account status and role-based permissions on protected Laravel resources.
3. Preserve borrower ownership restrictions and historical loan relationships.
4. Verify password modification workflows when Laravel account management is implemented.
5. Evaluate password reset, email verification and remember-me functionality separately before introducing supporting schema changes.
6. Verify authentication and authorization against the adopted persistent database before completing the backend transition.
7. Evaluate production session storage, cache storage and deployment-specific authentication requirements.
8. Confirm that any future authentication schema changes preserve existing accounts, credentials and historical relationships.

Mass-assignment protection does not replace server-side authorization.

See the [Authentication and API Reference](authentication.md) for authentication architecture, API contracts, security controls and verification procedures.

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
2. Review pending migrations and apply the Laravel baseline.
3. Verify both migrations and confirm the five application tables, Laravel ledger and nonce table exist.
4. Confirm that the application tables are empty before development data provisioning.
5. Run the migration again and confirm there are no pending changes or duplicate records.
6. For an approved local development environment, execute the Laravel development seeders.
7. Verify demonstration record counts, relationships and equipment availability.
8. Confirm repeated seeding does not modify existing application records.

For a verified local development database with the Laravel container running:

```bash
docker compose exec laravel php artisan migrate:status
docker compose exec laravel php artisan migrate
docker compose exec laravel php artisan migrate:status
docker compose exec laravel php artisan db:seed
```

Review all pending migrations before execution. The migration command applies every pending migration, not only the baseline.

Development seeding is optional and must never be used to provision production accounts or inventory.

### Existing installation

1. Pause schema changes and application writes. Verify the source database identity and create a consistent schema and data backup.
2. Store the backup outside Git and generate a SHA-256 checksum.
3. Provision a separate access-controlled rehearsal database. Verify its server identity and empty state before restoring the backup.
4. Verify the backup checksum and restore the backup into the independent rehearsal database.
5. Compare restored row counts, deterministic table checksums, primary keys, roles, historical loans, open loans and the eight historical migration records against the source.
6. Review pending Laravel migrations and apply the baseline to the rehearsal copy.
7. Compare all original records before and after adoption. Confirm Laravel registered the baseline without modifying the historical migration ledger.
8. Repeat migration execution and verify that application records remain unchanged.
9. Exercise both application backends against the adopted schema before approving persistent database adoption.
10. Resolve discrepancies before scheduling the same procedure for the persistent development database. Record the accepted baseline revision and subsequent Laravel-owned schema changes.

Development demonstration seeders must not be used to repair, supplement or replace existing application records.

Issue #24 rehearsed backup, restoration and adoption using representative historical data.

### Story 6 development adoption

On December 27, 2026, Laravel adopted the existing `equipment_checkout` database on Compose host `db`. A local SQL dump completed before migration. It included five table definitions and INSERT statements for the four populated tables. The empty `app_setup` table had no data rows. The actual dump was inspected, with no separate restore result recorded for that file.

| Table | Before | Immediately after |
| --- | ---: | ---: |
| `users` | 5 | 5 |
| `equipment` | 10 | 10 |
| `loans` | 2 | 2 |
| `app_setup` | 0 | 0 |
| `schema_migrations` | 8 | 8 |
| `migrations` | Absent | 2 |
| `auth_bridge_nonces` | Absent | 0 |

These figures verify row counts at adoption. They do not establish byte-for-byte equality. The two Laravel migrations registered the baseline and created nonce storage. No reseeding was required.

A subsequent checkout and return intentionally added loan 3 for borrower 3 and equipment 6. Both requests returned HTTP 200. MySQL recorded `return_date = 2026-12-27 14:51:04`, `return_condition = working` and equipment status `available`. Preserve this history. Later nonce counts can vary with traffic and expiry.

For another installation, follow the backup and rehearsal procedure above. Verify the actual database target, review pending migrations, then use the following commands from the repository root with Laravel running.

```bash
docker compose exec -T laravel php artisan migrate:status
docker compose exec -T laravel php artisan migrate
docker compose exec -T laravel php artisan migrate:status
```

A missing ledger can be expected before first adoption. Stop on unexpected tables, a different database, incompatible schema or a failed validation. Compare records before browser writes. Never run a reset or seed command to repair adoption.

### Development data provisioning

Laravel development seeders are maintained under [backend/database/seeders](../backend/database/seeders/).

| Seeder              | Responsibility                                                         |
| ------------------- | ---------------------------------------------------------------------- |
| `DevelopmentSeeder` | Shared environment, database and coordinated execution safeguards      |
| `DatabaseSeeder`    | Transaction management, existing record checks and execution ordering  |
| `UserSeeder`        | Demonstration accounts and password hashing                            |
| `EquipmentSeeder`   | Demonstration equipment, locations and physical conditions             |
| `LoanSeeder`        | Active, overdue and returned loans with equipment availability updates |

The shared development seeder permits only the following configurations.

| Environment | Driver | Host    | Port | Database              | Username     |
| ----------- | ------ | ------- | ---- | --------------------- | ------------ |
| Local       | mysql  | db      | 3306 | equipment_checkout    | testuser     |
| Testing     | mysql  | db_test | 3306 | equipment_rental_test | laravel_test |

The seeders validate the application environment, default database connection, configured driver, host, port, database, username and actual selected write database.

The coordinated database seeder checks whether any users, equipment or loans already exist. If existing application records are detected, demonstration data creation is skipped.

For an empty approved database, the seeders execute in the following dependency order:

1. User accounts.
2. Equipment inventory.
3. Equipment loans and corresponding availability updates.

All three operations execute within a single database transaction. A failure rolls back partially created demonstration records.

Individual seeders require explicit coordinated execution authorization and an active transaction. These safeguards prevent accidental standalone execution but do not replace database access controls.

#### Expected demonstration records

| Record category          | Quantity |
| ------------------------ | -------- |
| Department Lead accounts | 1        |
| Lab Staff accounts       | 1        |
| Borrower accounts        | 3        |
| Available equipment      | 4        |
| Checked-out equipment    | 4        |
| Equipment in maintenance | 1        |
| Retired equipment        | 1        |
| Overdue loans            | 2        |
| Active non-overdue loans | 2        |
| Returned loans           | 2        |

The complete dataset contains five users, ten equipment records and six loans.

The demonstration accounts are:

| Email                   | Role              |
| ----------------------- | ----------------- |
| `admin@example.com`     | `department_lead` |
| `staff@example.com`     | `lab_staff`       |
| `borrower1@example.com` | `borrower`        |
| `borrower2@example.com` | `borrower`        |
| `borrower3@example.com` | `borrower`        |

All demonstration accounts use the development-only password `password`. Passwords are hashed through the Eloquent User model.

Demonstration credentials remain compatible with both Express and Laravel authentication.

Laravel authentication has been verified using demonstration accounts representing all three application roles:

- Borrower.
- Lab Staff.
- Department Lead.

The development seeders provide authentication verification accounts without requiring additional Laravel user tables, separate authentication records or changes to the existing account schema.

Laravel handles all 18 rental operations. [Equipment history](adr/0021-native-equipment-loan-history.md) uses the existing equipment and borrower foreign keys. No schema change, data backfill, reseeding or nonce cleanup is required. Preserve the original migration ledger and all historical loan IDs.

The native read joins each loan to the current borrower name. A rename changes the displayed name. Retirement of the item or deactivation of its borrower leaves the existing checkout and return records available to staff. The [feature tests](../backend/tests/Feature/EquipmentLoanHistoryTest.php) compare the contents of all three tables before and after retrieval.

Demonstration accounts and shared development passwords must never be provisioned in production.

Loan dates are generated relative to the seeding date. Active loans maintain equipment checkout status, while returned loans retain historical relationships.

#### Execute development seeders

After verifying the local database connection and applying the Laravel baseline:

```bash
docker compose exec laravel php artisan db:seed
```

Repeating the command must not create duplicate records or intentionally modify existing application data.

Do not use `migrate:fresh`, `migrate:refresh`, database resets or volume deletion to force demonstration data creation.

Development seeding is not a database synchronization, recovery or historical data repair mechanism.

Production databases must never receive demonstration accounts, shared development passwords or demonstration equipment and loan records.

## 6. Verification and recovery

### Repeat the isolated checks

From the repository root, provide the Compose session secret and backend environment file. Rebuild after source changes. The Laravel suite drops and recreates known tables on `db_test`. The Express suite provisions `db_express_test` from historical SQL. Both use temporary storage.

```bash
docker compose --profile test config --quiet
docker compose --profile test run --build --rm laravel_test php vendor/bin/phpunit
docker compose --profile test run --build --rm test
npm run test:dates
npm run test:loan-display
npm run test:dashboard
npm run test:auth-provider
npm run test:sanctum
npm run test:auth-service
npm run test:auth-errors
npm run test:react
npm run lint
VITE_AUTH_PROVIDER=express npm run build
VITE_AUTH_PROVIDER=laravel npm run build
```

Run the [bridge integration suites](authentication.md#bridge-integration-tests) separately against `db_bridge_test`.

The [baseline tests](../backend/tests/Feature/DatabaseBaselineTest.php) check the testing environment, MySQL host, port, user and selected write database before resetting tables. The Laravel test service reads the eight original SQL files through a read-only mount. Keep the development database out of all reset operations.

The [Eloquent model tests](../backend/tests/Feature/EloquentModelsTest.php) use the same isolated MySQL safeguards before resetting application tables and applying the Laravel baseline.

Run the Eloquent tests independently:

```bash
docker compose run --rm --build laravel_test php artisan test --filter=EloquentModelsTest
```

The suite explicitly prepares the application schema instead of using Laravel's automatic database refresh mechanism. This preserves compatibility with the baseline's intentional rollback protection.

The [development seeder tests](../backend/tests/Feature/DatabaseSeederTest.php) use the same isolated MySQL testing infrastructure.

Run the development seeder tests independently:

```bash
docker compose run --rm --build laravel_test php artisan test --filter=DatabaseSeederTest
```

The suite verifies:

- Expected demonstration record counts and attributes.
- User role assignments and password hashing.
- Sensitive attribute serialization protection.
- Equipment locations, conditions and availability.
- Active, overdue and returned loan relationships.
- Generated active-equipment identifiers.
- Loan date integrity.
- Repeated seeding and duplicate prevention.
- Existing record, identifier and timestamp preservation.
- Production and unauthorized environment rejection.
- Default database connection restrictions.
- MySQL driver, host, port, database and username validation.
- Actual selected write database validation.
- Transactional rollback following partial seeding failures.
- Successful seeding following rollback.
- Standalone seeder execution rejection.
- Coordinated execution authorization and active transaction enforcement.

The development seeder suite does not require additional application schema migrations.

#### Laravel authentication compatibility checks

Laravel authentication testing extends the existing isolated MySQL verification environment.

| Test suite                   | Tests | Responsibility                                                         |
| ---------------------------- | ----: | ---------------------------------------------------------------------- |
| `PasswordCompatibilityTest`  |     7 | Existing bcrypt credential compatibility and password handling         |
| `AuthenticationTest`         |    49 | Login, logout, session retrieval and authentication response contracts |
| `AuthenticationSecurityTest` |    31 | Session protection, rate limiting, CSRF and CORS verification          |
| Total                        |    87 | Laravel authentication regression coverage                             |

Run the individual authentication test suites:

```bash
docker compose --profile test run --build --rm laravel_test php artisan test --filter=PasswordCompatibilityTest

docker compose --profile test run --build --rm laravel_test php artisan test --filter=AuthenticationTest

docker compose --profile test run --build --rm laravel_test php artisan test --filter=AuthenticationSecurityTest
```

Authentication compatibility verification includes:

- Existing Node.js bcrypt credential compatibility.
- Password hash prefix normalization.
- Authentication through the existing `password_hash` column.
- Successful authentication for existing application roles.
- Inactive account rejection.
- Deleted account session handling.
- Invalid credential rejection.
- Login request-body validation.
- Approved authentication response attributes.
- Password hash exclusion from authentication responses.
- Current user and role retrieval.
- Session regeneration and invalidation.
- Session expiration and account revocation.
- Credential and IP-based login rate limiting.
- CSRF protection.
- Credentialed CORS configuration.
- Authentication cookie security.

Authentication tests execute through the isolated Laravel testing service using the dedicated MySQL testing environment.

The authentication test suites do not require additional application schema migrations or access to persistent development records.

Frontend authentication regression suites independently verify authentication provider selection, Sanctum CSRF handling, authentication response validation and backend isolation.

See the [Authentication and API Reference](authentication.md#automated-verification) for additional verification details.

### Check Express against a fresh Laravel schema

Run these commands in order. Continue only if the fresh installation test passes. The second command overrides the normal Express test startup to skip the SQL runner.

```bash
docker compose run --build --rm laravel_test php artisan test --filter=test_fresh_installation_creates_baseline_schema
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

Issue #23 verifies Eloquent compatibility with the isolated Laravel-created schema. Issue #22 separately established fresh installation and historical schema adoption compatibility.

Issue #24 subsequently verified backup restoration and baseline adoption using representative historical application records in an independent recovery environment.

This earlier test used fixtures. See [Story 6 development adoption](#story-6-development-adoption) for the subsequent persistent installation.

### Issue #24 local verification

| Check                          | Result                                 |
| ------------------------------ | -------------------------------------- |
| Development seeder tests       | 25 tests passed                        |
| Complete Laravel suite         | 106 tests passed with 4,212 assertions |
| Express / Jest                 | 114 tests across 10 suites passed      |
| Date utility tests             | 5 tests passed                         |
| Loan display tests             | 2 tests passed                         |
| Dashboard utility tests        | 2 tests passed                         |
| Total distinct automated tests | 229 tests passed                       |
| ESLint                         | Passed                                 |
| Vite production build          | Passed                                 |

The development seeder and Eloquent model tests are included in the complete Laravel totals.

The Laravel suite increased by 25 tests and 829 assertions following Issue #24.

All previously implemented automated tests continued to pass. No additional schema migrations were required.

### Issue #24 manual database verification

Manual verification supplemented automated testing through independent Docker Compose projects.

| Verification                              | Result |
| ----------------------------------------- | ------ |
| Historical database backup creation       | Passed |
| Backup SHA-256 verification               | Passed |
| Independent recovery database identity    | Passed |
| Backup restoration                        | Passed |
| Restored table checksum comparison        | Passed |
| Laravel baseline adoption                 | Passed |
| Historical record preservation            | Passed |
| Primary key and relationship preservation | Passed |
| Historical migration ledger preservation  | Passed |
| Repeated migration execution              | Passed |
| Independent local development seeding     | Passed |
| Demonstration record distribution         | Passed |

The historical recovery rehearsal used four users, three equipment records, two loans and eight historical migration records.

All five historical application tables remained unchanged following backup restoration, Laravel baseline adoption and repeated migration execution.

Laravel registered its baseline in the separate `migrations` table without modifying historical application records.

The independent local development seeding rehearsal verified five users, ten equipment records and six loans using a separate Docker database volume.

The original persistent development database and production databases were not modified.

### Story 4 authentication verification

Laravel authentication implementation extended the existing Sprint 2 regression suite while preserving the application database schema and isolated testing infrastructure.

| Verification                          | Result           |
| ------------------------------------- | ---------------- |
| Complete Laravel suite                | 193 tests passed |
| Laravel password compatibility        | 7 tests passed   |
| Laravel authentication functionality  | 49 tests passed  |
| Laravel authentication security       | 31 tests passed  |
| Express regression suite              | 114 tests passed |
| Existing frontend utility tests       | 9 tests passed   |
| Authentication provider tests         | 11 tests passed  |
| Sanctum client tests                  | 19 tests passed  |
| Authentication service tests          | 40 tests passed  |
| Total distinct automated tests        | 386 tests passed |
| ESLint                                | Passed           |
| Express authentication frontend build | Passed           |
| Laravel authentication frontend build | Passed           |

The 87 Laravel password compatibility, authentication functionality and authentication security tests are included in the complete Laravel suite.

The complete automated regression suite increased from 229 tests following Issue #24 to 386 tests following Laravel authentication implementation.

Authentication implementation retained the existing application schema, account identifiers, role values, password storage column and Eloquent relationships.

Existing compatible bcrypt credentials were verified through automated authentication testing.

Authentication response verification confirmed that password hashes and unapproved user attributes are excluded from authentication responses.

### Authentication browser verification

Authentication behavior was also verified through a separate Docker Compose development environment.

Browser verification included:

- Successful login and logout for all three application roles.
- Authentication state persistence following browser refresh.
- Invalid credential rejection.
- Inactive account rejection.
- Account reactivation.
- Session revocation following account deactivation.
- Login rate limiting and subsequent recovery.
- File-based session expiration.
- Invalid authentication cookie rejection.
- Standardized CSRF error responses.
- Isolation from unmigrated Express functionality.

The disposable authentication verification environment was removed after testing.

The original persistent development database and application volumes were preserved.

These verification results establish authentication compatibility within the tested development environments.

Story 6 exercised the adopted local database. Production authentication, authorization and recovery remain unverified.

### Story 5 authorization verification

The full local PHPUnit run passed 589 tests with 10,338 assertions, including 396 new authorization tests. The combined local total reached 782 tests across Laravel, Express and Node.js. The [test inventory](authorization.md#13-authorization-verification) separates policy checks from MySQL and HTTP coverage.

Run the borrower database and HTTP tests against the disposable database from the repository root.

```bash
docker compose --profile test run --build --rm laravel_test php vendor/bin/phpunit --filter 'BorrowerLoanQueryTest|BorrowerAuthorizationTest'
```

These two classes each passed 15 tests. They verify ownership, limited response fields and historical record preservation. The staff and user HTTP tests check authorization on temporary routes. Successful writes, concurrent account updates and rollback behavior require verification when the application handlers are implemented.

### Database backup and restoration procedure

The following procedure documents the isolated recovery workflow verified during Issue #24.

These commands are intended for the disposable historical MySQL testing environment. They must not be applied to a persistent or production database without separately reviewing the target configuration, credentials, privileges and recovery requirements.

#### Prepare the historical source database

From the repository root, initialize the representative historical application dataset:

```bash
docker compose -p equipment-rental run --rm --build laravel_test php artisan test --filter=test_legacy_application_data_can_be_created
```

This automated test resets application tables in the isolated Laravel testing database. Do not execute it against a database containing records that must be preserved.

Verify the source database identity and existing records:

```bash
docker compose -p equipment-rental exec -T db_test sh -ec '
    MYSQL_PWD="$MYSQL_PASSWORD" mysql \
        --user="$MYSQL_USER" \
        --database="$MYSQL_DATABASE" \
        --execute="
            SELECT DATABASE(), @@server_uuid;
            SELECT COUNT(*) FROM users;
            SELECT COUNT(*) FROM equipment;
            SELECT COUNT(*) FROM loans;
            SELECT COUNT(*) FROM schema_migrations;
            SELECT COUNT(*) FROM app_setup;
        "
'
```

The representative historical dataset contains four users, three equipment records, two loans, eight historical migration records and no application setup records.

#### Create and verify the backup

Create a backup directory outside the repository:

```bash
BACKUP_DIR="$HOME/Equipment-Rental-Backups"
mkdir -p "$BACKUP_DIR"

BACKUP_FILE="$BACKUP_DIR/legacy-$(date +%Y%m%d-%H%M%S).sql"
```

Suspend application writes and schema changes before creating a backup.

Create a consistent MySQL schema and data backup:

```bash
docker compose -p equipment-rental exec -T db_test sh -ec '
    MYSQL_PWD="$MYSQL_PASSWORD" mysqldump \
        --user="$MYSQL_USER" \
        --single-transaction \
        --quick \
        --no-tablespaces \
        --set-gtid-purged=OFF \
        --default-character-set=utf8mb4 \
        "$MYSQL_DATABASE"
' > "$BACKUP_FILE"
```

Continue only if the backup command succeeds and the backup file is not empty.

Generate and verify the backup checksum:

```bash
test -s "$BACKUP_FILE" &&
sha256sum "$BACKUP_FILE" > "$BACKUP_FILE.sha256" &&
sha256sum -c "$BACKUP_FILE.sha256"
```

A successful checksum verifies file integrity. It does not independently establish that the backup can be restored.

#### Capture historical table checksums

Define the following Git Bash function:

```bash
capture_historical_checksums() (
    set -eo pipefail

    for table in app_setup schema_migrations users equipment loans; do
        checksum=$(docker compose -p "$1" exec -T db_test sh -ec '
            MYSQL_PWD="$MYSQL_PASSWORD" mysql \
                --user="$MYSQL_USER" \
                --database="$MYSQL_DATABASE" \
                --default-character-set=utf8mb4 \
                --batch \
                --skip-column-names \
                --execute="SELECT * FROM $1 ORDER BY id;"
        ' sh "$table" | sha256sum)

        printf '%s %s\n' "$table" "${checksum%% *}"
    done
)
```

Capture the source table checksums:

```bash
capture_historical_checksums equipment-rental > "$BACKUP_FILE.before"
```

Continue only if checksum generation succeeds for all five historical tables.

These deterministic checksums compare complete ordered table records, including identifiers, timestamps and historical relationships.

#### Provision an independent recovery database

Create the separate recovery environment:

```bash
docker compose -p equipment-rental-recovery up -d --wait db_test
```

Verify the recovery database identity and empty state:

```bash
docker compose -p equipment-rental-recovery exec -T db_test sh -ec '
    MYSQL_PWD="$MYSQL_PASSWORD" mysql \
        --user="$MYSQL_USER" \
        --database="$MYSQL_DATABASE" \
        --execute="
            SELECT DATABASE(), @@server_uuid;
            SHOW TABLES;
        "
'
```

The recovery database must:

- Use the expected `equipment_rental_test` database.
- Have a different MySQL server UUID from the historical source.
- Contain no existing tables.
- Belong to the independent recovery Compose project.

Stop if any verification fails.

#### Restore the verified backup

Verify the backup checksum again immediately before restoration:

```bash
sha256sum -c "$BACKUP_FILE.sha256"
```

Continue only if the checksum passes and the independent recovery database identity and empty state have been verified.

Restore the backup:

```bash
docker compose -p equipment-rental-recovery exec -T db_test sh -ec '
    MYSQL_PWD="$MYSQL_PASSWORD" mysql \
        --user="$MYSQL_USER" \
        --database="$MYSQL_DATABASE" \
        --default-character-set=utf8mb4
' < "$BACKUP_FILE"
```

Capture and compare the restored table checksums:

```bash
capture_historical_checksums equipment-rental-recovery \
    > "$BACKUP_FILE.restored" &&
diff -u "$BACKUP_FILE.before" "$BACKUP_FILE.restored"
```

No differences should be reported. Stop if restoration or checksum comparison fails.

#### Adopt the restored database through Laravel

Verify the Laravel recovery container connects to the expected independent recovery database before executing migrations.

Apply only the application baseline:

```bash
docker compose -p equipment-rental-recovery run --rm --build \
    laravel_test php artisan migrate \
    --path=database/migrations/2026_12_19_044708_establish_equipment_rental_baseline.php
```

Inspect migration status:

The path filter deliberately excludes the Story 6 nonce migration. It can remain pending in this baseline-only rehearsal. Apply it separately on the verified rehearsal database before exercising the bridge.

```bash
docker compose -p equipment-rental-recovery run --rm \
    laravel_test php artisan migrate:status
```

Capture and compare historical records following adoption:

```bash
capture_historical_checksums equipment-rental-recovery \
    > "$BACKUP_FILE.adopted" &&
diff -u "$BACKUP_FILE.before" "$BACKUP_FILE.adopted"
```

Laravel must register the baseline without changing any of the five historical application tables.

Repeat the baseline migration:

```bash
docker compose -p equipment-rental-recovery run --rm \
    laravel_test php artisan migrate \
    --path=database/migrations/2026_12_19_044708_establish_equipment_rental_baseline.php
```

The migration command should report that there is nothing to migrate.

Verify historical records again:

```bash
capture_historical_checksums equipment-rental-recovery \
    > "$BACKUP_FILE.repeated" &&
diff -u "$BACKUP_FILE.before" "$BACKUP_FILE.repeated"
```

Verify primary keys, borrower relationships, equipment relationships, active-equipment identifiers, returned loan information and the historical migration ledger.

The Laravel migration ledger must contain the successfully registered baseline.

#### Recovery completion requirements

A successful recovery rehearsal requires:

- A readable and verified backup.
- An independently identified recovery database.
- Successful restoration.
- Matching historical table checksums.
- Successful Laravel baseline registration.
- Preserved primary keys and relationships.
- Preserved historical migration records.
- Stable repeated migration execution.

Keep the backup, checksum files and recovery evidence outside version control.

Issue #24 used representative records. Rehearse each new target independently and record restoration results before production adoption.

### Independent local development seeding rehearsal

Development seeding can be verified independently of the original persistent development database through a separate Docker Compose project.

Before starting the rehearsal, stop the original development services to release the development MySQL host port.

```bash
docker compose -p equipment-rental stop app laravel db
```

Stopping these services does not remove the original persistent MySQL volume.

Provision the separate development seeding environment:

```bash
docker compose -p equipment-rental-seeding up -d --wait db
```

Verify the independent project, database volume, MySQL server UUID and empty database state before proceeding.

Apply the Laravel baseline:

```bash
docker compose -p equipment-rental-seeding run --rm --build \
    --no-deps laravel php artisan migrate
```

Verify migration registration and confirm the application tables are empty.

Execute the development seeders:

```bash
docker compose -p equipment-rental-seeding run --rm \
    --no-deps laravel php artisan db:seed
```

Verify the resulting record counts:

```bash
docker compose -p equipment-rental-seeding exec -T db sh -ec '
    MYSQL_PWD="$MYSQL_PASSWORD" mysql \
        --user="$MYSQL_USER" \
        --database="$MYSQL_DATABASE" \
        --execute="
            SELECT COUNT(*) AS users FROM users;
            SELECT COUNT(*) AS equipment FROM equipment;
            SELECT COUNT(*) AS loans FROM loans;
            SELECT role, COUNT(*) FROM users GROUP BY role;
            SELECT status, COUNT(*) FROM equipment GROUP BY status;
        "
'
```

The expected totals are five users, ten equipment records and six loans.

Verify loan dates, borrower and equipment relationships, equipment availability and historical return information.

Capture deterministic checksums of the five application tables and Laravel migration ledger before repeating development seeding.

Repeat the seeding command:

```bash
docker compose -p equipment-rental-seeding run --rm \
    --no-deps laravel php artisan db:seed
```

Compare the database records against the previously captured checksums. Existing application records and migration ledgers must remain unchanged.

Automated development seeder tests independently verify duplicate prevention, record preservation and repeated execution behavior.

### Rehearsal environment cleanup

After reviewing recovery and seeding verification results, confirm that the intended Compose projects are disposable.

Inspect the rehearsal environments:

```bash
docker compose -p equipment-rental-recovery ps -a
docker compose -p equipment-rental-seeding ps -a
docker volume ls
```

Remove the disposable recovery environment:

```bash
docker compose -p equipment-rental-recovery down --volumes
```

Remove the disposable development seeding environment:

```bash
docker compose -p equipment-rental-seeding down --volumes
```

These commands intentionally remove resources belonging to the specified rehearsal projects.

Never substitute the original `equipment-rental` project name into these volume removal commands.

Preserve the external backup directory and recovery evidence.

After releasing the development MySQL host port, restart the original application services when required:

```bash
docker compose -p equipment-rental up -d --build app laravel
```

Starting the application services does not automatically adopt or migrate the original persistent database.

### Rollback and recovery

The baseline deliberately refuses rollback on both installation paths. Tests confirmed that the ledger entry and application data survived. A [test-only migration](../backend/tests/Fixtures/migrations/2026_12_20_000001_add_rollback_test_column.php) added and removed a temporary equipment column on both paths. Future migrations should reverse only their own changes.

**Rollback boundary.** The baseline and nonce migrations can share a batch. An unrestricted rollback could drop nonce storage before the baseline refuses rollback. For a provider change, disable forwarding, stop bridge traffic and keep both migrations. If removal is required later, review the exact scope and backup first. Retire the table with a dedicated migration after all senders and verifiers have stopped using it.

If execution stops, inspect both ledgers and the physical schema before retrying. Table creation may have partially completed. Never insert fabricated historical filenames or remove the baseline registration to bypass validation.

If a rehearsal fails, stop writes and compare the schema with both migration ledgers. Preserve diagnostics without credentials. Rebuild the disposable rehearsal copy from the verified backup before repeating the test. Resolve any divergence before touching shared data.

Never run a fresh migration, reset, development seed or volume deletion against a database containing data to preserve. Keep backups and secrets outside Git. Before a production restore, account for writes made since the backup.

Development seeder transactions roll back partially created demonstration records when a seeding operation fails.

Existing application records must never be deleted to force demonstration data creation.

If seeding fails, investigate the environment configuration, selected database, schema compatibility and reported exception before retrying.

If baseline adoption or restoration fails, preserve the original backup and diagnostic evidence. Rebuild the disposable recovery environment from the verified backup rather than attempting undocumented repairs against persistent application data.

The completed isolated recovery rehearsal does not replace a current backup and restoration rehearsal of the actual persistent database before adoption.

### Outstanding verification

The isolated backup restoration and Laravel baseline adoption rehearsal has been completed using representative historical Express records.

The independent local development seeding rehearsal has also been completed using a separate persistent Docker database volume.

The original persistent development database remains unmodified by these rehearsals.

For a new persistent adoption or a recovery rehearsal, use this checklist.

1. Create and verify a current backup of the actual persistent database.
2. Restore the backup into an independently verified recovery environment.
3. Compare existing application records, identifiers, relationships and migration ledgers.
4. Apply the Laravel baseline to the restored copy.
5. Confirm repeated migration execution preserves existing records through unchanged-record comparisons.
6. Verify both application backends against the adopted schema after completing all database preservation comparisons.
7. Resolve any discrepancies before approving persistent database adoption.

Eloquent model configuration, password hashing, sensitive attribute serialization, relationships and database constraint enforcement have been verified against isolated MySQL.

Development seeder environment restrictions, database connection safeguards, duplicate prevention, existing record preservation and transactional rollback have been verified through automated testing.

Laravel authentication, existing bcrypt credential compatibility, login, logout, session retrieval, session expiration, inactive account rejection, session revocation during session retrieval and API-level credential exclusion have been verified through automated testing and isolated development verification.

Sprint 2 verified policies and the borrower query. Issues #34–41 apply these checks to native inventory, management, checkout, returns, personal loans, staff reads and equipment history.

Before completing the authentication and database transition:

1. Verify authentication against an independently restored and adopted copy of the actual persistent development database.
2. Confirm that existing compatible account credentials remain usable.
3. Verify that existing user identifiers, account roles and historical loan relationships remain intact.
4. Distinguish intentional password rehashing from unexpected credential modifications.
5. Verify role-based authorization and resource ownership restrictions through protected Laravel endpoints.
6. Verify activation, deactivation, credential creation and preservation of existing hashes during profile edits. The edit endpoint does not change passwords.
7. Confirm session invalidation and account revocation behavior across protected application resources.
8. Verify production authentication configuration and session storage independently.

Perform authentication testing that may modify credential records only after completing the unchanged-record comparisons required for baseline adoption verification.

Check due dates, dashboard loan flags and equipment field mappings in the browser during the React transition.

Production database recovery, DreamHost hosting compatibility and production deployment remain pending.

## 7. Later sprints

Laravel session-based authentication is implemented using the existing application schema, Eloquent User model and compatible bcrypt credentials.

Issue #26 preserved the schema. Issue #27 added replay protection and verified local adoption.

Sprint 3 migrates equipment, user administration, borrower and loan workflows while preserving the verified database rules, authentication requirements and historical application relationships.

Sprint 4 rehearses deployment and recovery on staging with the intended DreamHost database privileges.

Use the Issue #24 recovery procedure when rehearsing a new installation or recovering an existing one.

Use the [resource migration checklist](authorization.md#14-resource-migration-checklist) when connecting each workflow to Laravel.

Express remains the default authentication provider until the migrated resource routes enforce the policies and pass end-to-end verification.

Persistent development adoption is complete. Production deployment and recovery remain pending.

- [Application architecture](architecture.md)
- [Authentication and API Reference](authentication.md)
- [Role-Based Authorization](authorization.md)
- [Isolated MySQL testing](adr/0008-isolated-mysql-testing.md)
- [UI data formatting and dashboard helpers](ui-design-system.md)
- [Production deployment guide](deployment.md)
