# Equipment Rental

[![CI](https://github.com/jetheodorson/Equipment-Rental/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/jetheodorson/Equipment-Rental/actions/workflows/ci.yml)

Equipment Rental is a full-stack web application designed to simplify equipment inventory management, availability tracking, checkouts, returns, and rental history through a centralized, role-based management system.

The application provides an organized platform for managing equipment and user accounts while maintaining accurate records throughout the equipment rental lifecycle.

Equipment Rental is independently developed and maintained by [James Theodorson](https://github.com/jetheodorson).

## Project Status

**Active Development — Laravel Migration**

Express serves the rental workflows while the backend moves to PHP and Laravel. React and MySQL remain in place.

The [Laravel database baseline](#database-management) passed isolated tests on both a clean MySQL 8 database and a populated schema built from the original Express migrations.

Laravel Eloquent models, factories, and relationships are implemented for users, equipment, and loans. Automated tests verify model configuration, CRUD operations, attribute casting, mass-assignment protection, sensitive attribute serialization, relationships, and database constraint enforcement.

Laravel development seeders now provide demonstration accounts, equipment inventory, and active, overdue, and returned loans. Environment restrictions, database connection safeguards, transactional rollback, duplicate prevention, and existing data preservation have been verified.

Database backup, restoration, and Laravel adoption have been successfully rehearsed using separate, isolated MySQL environments. All original records, identifiers, relationships, password hashes, and historical migration records remained unchanged.

Development seeding has also been verified using the Docker local application environment and a separate persistent database volume.

Adoption of the original persistent development database, Laravel authentication and authorization, and deployment to DreamHost are still pending.

## Features

### Equipment Management

- Equipment inventory management.
- Equipment availability and status tracking.
- Equipment condition and location tracking.
- Equipment creation, modification, and removal.
- Equipment rental and checkout history.

### Rental Management

- Equipment checkout and return processing.
- Due date tracking.
- Active and overdue loan management.
- Return condition documentation.
- Rental history and borrower activity.

### User Management

- User authentication.
- Role-based access control.
- Account creation and management.
- Account activation and deactivation.
- User rental history.

### Administration

- Administrative dashboard.
- Inventory statistics.
- Overdue equipment monitoring.
- Staff and borrower management.

## Application Screenshots

The following screenshots represent the existing application interface during the backend migration.

### Equipment Inventory

![Equipment Inventory](docs/screenshots/05-equipment-list.png)

### Equipment Checkout

![Equipment Checkout](docs/screenshots/14-default-return-date.png)

### My Loans

![My Loans](docs/screenshots/24-my-loans.png)

## Technology Stack

| Category                         | Technology                       |
| -------------------------------- | -------------------------------- |
| Frontend                         | React 19, Vite 8, React Router 7 |
| Backend                          | PHP 8.4, Laravel 13              |
| Legacy Backend                   | Node.js, Express 5               |
| Database                         | MySQL 8.0                        |
| Current Authentication           | Express sessions, bcrypt         |
| Current Session Storage          | SQLite                           |
| Containerization                 | Docker, Docker Compose           |
| PHP Dependency Management        | Composer                         |
| JavaScript Dependency Management | npm                              |
| Backend Testing                  | PHPUnit, Jest, Supertest         |
| Frontend Utility Testing         | Node.js Test Runner              |
| Code Quality                     | ESLint, Prettier, Laravel Pint   |
| Continuous Integration           | GitHub Actions                   |
| Version Control                  | Git, GitHub                      |
| Development Environment          | Visual Studio Code, Git Bash     |
| Planned Production Hosting       | DreamHost                        |

## Application Architecture

Equipment Rental currently uses a transitional architecture that allows the Laravel backend to be developed and verified independently while the existing Express application remains operational.

```mermaid
flowchart TD
    A[React and Vite Frontend]

    B[Existing Express API]
    C[Laravel API]

    D[(MySQL 8)]
    E[(SQLite Session Storage)]

    A -->|Existing application requests| B
    A -->|Laravel API requests| C

    B --> D
    C --> D
    B --> E
```

### Current Architecture

- React provides the application interface.
- Vite provides frontend development and production builds.
- Express handles existing application business functionality.
- Laravel provides health endpoints, manages schema changes after baseline registration, and implements Eloquent models and relationships for application data.
- MySQL stores persistent application records.
- Docker Compose manages local backend and database services.
- GitHub Actions performs automated verification.

### Target Architecture

Once the migration is complete, Laravel will handle business logic, authentication, authorization and all API endpoints. Express can then be retired.

```mermaid
flowchart TD
    A[React Frontend]
    B[Laravel REST API]
    C[(MySQL Database)]

    A -->|HTTP and JSON| B
    B -->|Eloquent ORM| C
```

The Express backend will be retired after replacement functionality has been implemented and verified.

## Development Environment

### Prerequisites

| Software           | Development Baseline         |
| ------------------ | ---------------------------- |
| Git                | Installed and configured     |
| Visual Studio Code | Current compatible release   |
| Git Bash           | Windows development terminal |
| Docker Desktop     | Docker Compose support       |
| PHP                | 8.4.x                        |
| Composer           | 2.x                          |
| Laravel Framework  | 13.x                         |
| Node.js            | 24.x                         |
| npm                | 11.x                         |
| MySQL              | 8.0 through Docker           |

The existing Express Docker image and Node.js CI workflow use Node.js 22.

Local PHP and Composer installations are required for the installation procedure documented below.

Laravel Herd may optionally provide these tools on Windows.

The Laravel framework is installed through Composer using the project's existing dependency configuration. A separate global Laravel installation is not required.

A separate local MySQL installation is not required.

### PHP Extensions

The development environment includes the following PHP extensions:

- BCMath
- Ctype
- cURL
- DOM
- Fileinfo
- Filter
- Hash
- Intl
- Mbstring
- OpenSSL
- PCRE
- PDO
- PDO MySQL
- Session
- Tokenizer
- XML
- ZIP

### Visual Studio Code

Project-specific workspace settings and recommended extensions are maintained in:

- `.vscode/settings.json`
- `.vscode/extensions.json`

Install the recommended extensions when opening the repository.

## Getting Started

### 1. Clone the Repository

```bash
git clone https://github.com/jetheodorson/Equipment-Rental.git
cd Equipment-Rental
git checkout develop
```

### 2. Install Frontend Dependencies

```bash
npm ci
```

### 3. Configure Environment Files

For a new checkout, create both environment files from the repository root. **Skip any file that already exists.**

```bash
cp -n .env.example .env
cp -n backend/.env.example backend/.env
```

Set a private, nonempty `SESSION_SECRET` in the root `.env` before running Compose. Keep both environment files out of Git.

### 4. Install Laravel Dependencies

```bash
cd backend
composer install
cd ..
```

Only if this is a new installation with an empty `APP_KEY`, generate a private key from the repository root. Keep the existing key for an established installation.

```bash
(cd backend && php artisan key:generate)
```

### 5. Start Docker Services

Start Docker Desktop. Run the following commands from the repository root. **Neither backend runs migrations automatically at startup.** Choose the path that matches your database.

#### New installation with an empty database

Start Laravel and its MySQL dependency first.

```bash
docker compose up -d --build laravel
docker compose exec laravel php artisan db:show
```

Confirm that the connection points to the local `db` service, the database is `equipment_checkout` and it contains no tables. If the volume already contains tables or the target is uncertain, stop here and follow the existing installation instructions.

On the confirmed empty database, create the schema and verify that the baseline is listed as applied.

```bash
docker compose exec laravel php artisan migrate
docker compose exec laravel php artisan migrate:status
```

#### Existing installation

If the application schema is already in place, skip initialization and seeding. Starting the services leaves migration ownership unchanged. To adopt an Express database, first back it up and rehearse on a restored copy using the [adoption procedure](docs/database-migration.md#5-installation-and-adoption).

#### Start both backends and verify connectivity

For either installation path, run the following once the schema is ready.

```bash
docker compose up -d --build app laravel
docker compose ps
```

Verify that both backend services are responding before continuing.

```bash
curl -i http://127.0.0.1:3000/health
curl -i http://127.0.0.1:8000/api/health
```

Both endpoints should return HTTP 200.

The Express health endpoint also verifies development database connectivity.

The Laravel API health endpoint verifies application availability and JSON response handling.

If either service is unavailable, review the container logs before proceeding.

### 6. Populate Development Data

Laravel manages development data seeding through the application seeders located in `backend/database/seeders/`.

For a new local development database, run the following command after successfully applying the Laravel baseline:

```bash
docker compose exec laravel php artisan db:seed
```

The development seeders create:

- Five demonstration user accounts covering all three application roles.
- Ten equipment records with asset tags, locations, conditions, and availability statuses.
- Six loan records, including two overdue, two active non-overdue, and two returned loans.

The database seeder coordinates user, equipment, and loan creation in dependency order within a single database transaction. If any operation fails, the transaction rolls back to prevent partially seeded application data.

Development seeding includes the following safeguards:

- Execution is restricted to approved local and testing environments.
- MySQL connection settings and the selected write database are validated.
- Existing application records prevent seeding.
- Repeated execution preserves existing records without creating duplicates.
- Individual seeders require coordinated execution and an active transaction.
- Demonstration passwords are securely hashed.

Seed only an empty local application database after the baseline succeeds. Skip this step when using existing records or adopting a historical Express database.

The original Express seed files remain available for historical reference. Do not run both Express and Laravel development seeders against the same database.

**Never execute development seed commands against a production database.**

### 7. Start the React Frontend

```bash
npm run dev
```

## Local Application Endpoints

| Service                  | URL                              |
| ------------------------ | -------------------------------- |
| React Frontend           | http://localhost:5173            |
| Express Backend          | http://127.0.0.1:3000            |
| Express Health Check     | http://127.0.0.1:3000/health     |
| Laravel Backend          | http://127.0.0.1:8000            |
| Laravel Health Check     | http://127.0.0.1:8000/up         |
| Laravel API Health Check | http://127.0.0.1:8000/api/health |
| Vite Laravel API Proxy   | http://localhost:5173/api/health |

### Local Demonstration Accounts

The following accounts are available after successfully running the Laravel development seeders against an empty local application database.

| Role            | Email                 | Password |
| --------------- | --------------------- | -------- |
| Department Lead | admin@example.com     | password |
| Lab Staff       | staff@example.com     | password |
| Borrower        | borrower1@example.com | password |
| Borrower        | borrower2@example.com | password |
| Borrower        | borrower3@example.com | password |

All demonstration passwords are hashed before being stored in the database.

These accounts support development and testing across all three application roles, including equipment management, administrative workflows, active loans, overdue loans, and rental history.

The demonstration credentials remain compatible with the existing Express authentication implementation during the Laravel transition.

These accounts are exclusively intended for local development and demonstration purposes. Never provision these accounts or reuse their credentials in production.

## Docker Services

| Service           | Responsibility                     | Host Port     |
| ----------------- | ---------------------------------- | ------------- |
| `app`             | Express application                | 3000          |
| `laravel`         | Laravel application                | 8000          |
| `db`              | Development MySQL database         | 3306          |
| `db_test`         | Temporary Laravel testing database | Internal only |
| `laravel_test`    | Laravel automated testing          | Internal only |
| `db_express_test` | Temporary Express testing database | Internal only |
| `test`            | Express automated testing          | Internal only |

### Persistent Volumes

| Volume           | Purpose                                  |
| ---------------- | ---------------------------------------- |
| `mysql_data`     | Persistent development database storage  |
| `laravel_vendor` | Container-specific Composer dependencies |

The test services use separate MySQL containers on internal port 3306. Each stores its data in `tmpfs` and discards it when stopped. The development database retains its records in `mysql_data`.

### Updating Laravel Dependencies

The Laravel development container maintains Composer dependencies in the persistent `laravel_vendor` volume.

When Laravel dependencies change, synchronize the installed container dependencies with the committed Composer lock file.

```bash
docker compose exec laravel composer install
```

Verify installed platform requirements.

```bash
docker compose exec laravel composer check-platform-reqs
```

The container's Composer dependencies are maintained separately from the local `backend/vendor` directory.

### Starting the Testing Databases

```bash
docker compose --profile test up -d --wait db_test db_express_test
```

### Viewing Container Status

```bash
docker compose --profile test ps
```

### Viewing Container Logs

```bash
docker compose logs --tail=30 app
docker compose logs --tail=30 laravel
docker compose logs --tail=30 db
```

### Stopping the Application

Stop Vite using `Ctrl+C`, then run:

```bash
docker compose --profile test down
```

Persistent development volumes are preserved.

**Warning:** Adding the `-v` option removes named Docker Compose volumes and may permanently delete development database records.

## Environment Configuration

The application maintains separate environment configurations during the backend migration.

| File                   | Responsibility                                    |
| ---------------------- | ------------------------------------------------- |
| `.env.example`         | Express and Docker Compose configuration template |
| `.env`                 | Local Express and Docker Compose configuration    |
| `backend/.env.example` | Laravel configuration template                    |
| `backend/.env`         | Local Laravel configuration                       |
| `backend/phpunit.xml`  | Laravel automated testing configuration           |

### Express Environment Variables

| Variable          | Purpose                     |
| ----------------- | --------------------------- |
| `WEB_SERVER_PORT` | Express application port    |
| `DB_HOST`         | Database hostname           |
| `DB_PORT`         | Database port               |
| `DB_USER`         | Database username           |
| `DB_PASSWORD`     | Database password           |
| `DB_NAME`         | Database name               |
| `SESSION_SECRET`  | Session signing secret      |
| `SECURE_COOKIES`  | Secure cookie configuration |

### Laravel Environment Variables

| Variable           | Purpose                    |
| ------------------ | -------------------------- |
| `APP_NAME`         | Application name           |
| `APP_ENV`          | Application environment    |
| `APP_KEY`          | Application encryption key |
| `APP_DEBUG`        | Debug configuration        |
| `APP_URL`          | Application URL            |
| `DB_CONNECTION`    | Database driver            |
| `DB_HOST`          | Database hostname          |
| `DB_PORT`          | Database port              |
| `DB_DATABASE`      | Database name              |
| `DB_USERNAME`      | Database username          |
| `DB_PASSWORD`      | Database password          |
| `SESSION_DRIVER`   | Session storage driver     |
| `CACHE_STORE`      | Cache storage driver       |
| `QUEUE_CONNECTION` | Queue processing driver    |

### Frontend Environment Variables

| Variable               | Purpose              | Local Default           |
| ---------------------- | -------------------- | ----------------------- |
| `VITE_API_URL`         | Express API base URL | `http://localhost:3000` |
| `VITE_LARAVEL_API_URL` | Laravel API base URL | `/api`                  |

Docker Compose supplies container-specific database connection settings.

Never commit private credentials, application keys, production secrets, or populated environment files.

## Automated Testing

Run these commands from the repository root after configuring both environment files. Compose starts the required test database for each suite. The development services can stay stopped.

### Sprint 2 local verification

| Check                            | Result                                              |
| -------------------------------- | --------------------------------------------------- |
| Laravel / PHPUnit                | 106 tests passed with 4,212 assertions              |
| Eloquent model testing           | 30 tests passed with 749 assertions                 |
| Development seeder testing       | 25 tests passed with 829 assertions                 |
| Express / Jest                   | 114 tests across 10 suites passed                   |
| Node.js utilities                | 5 date, 2 loan display and 2 dashboard tests passed |
| Total distinct automated tests   | 229 tests passed                                    |
| ESLint and Vite production build | Both passed                                         |

Eloquent model and development seeder tests are included in the complete Laravel test total.

Issue #22 verified the Express suite against both the historical SQL schema and a Laravel-created schema.

Issue #23 established Eloquent model compatibility, relationships, attribute protection, serialization, and database constraint enforcement.

Issue #24 verified development seeding, environment restrictions, database connection safeguards, transactional rollback, duplicate prevention, and existing data preservation.

Manual database verification for Issue #24 also included:

- Backup creation and SHA-256 checksum verification.
- Restoration into a separate MySQL environment.
- Laravel adoption of the restored historical database.
- Exact record comparisons before and after restoration and adoption.
- Preservation of primary keys, relationships, historical loans, and migration records.
- Repeated migration execution without modifying existing records.
- Development seeding through the Docker local application environment using a separate persistent database volume.

All 229 automated tests, ESLint checks, and the Vite production build passed following the implementation of Issue #24.

See the [compatibility and recovery procedures](docs/database-migration.md#6-verification-and-recovery) for database verification and recovery instructions.

### Laravel Testing

The `laravel_test` container connects to `db_test` and selects `equipment_rental_test`. Its baseline tests verify the testing environment and database connection before dropping and recreating known tables. Keep persistent data out of both test databases.

Run the complete Laravel test suite:

```bash
docker compose run --rm --build laravel_test
```

Run database connectivity tests:

```bash
docker compose run --rm --build laravel_test php artisan test --filter=DatabaseConnectionTest
```

Run application health-check tests:

```bash
docker compose run --rm --build laravel_test php artisan test --filter=HealthCheckTest
```

Run only the [baseline tests](backend/tests/Feature/DatabaseBaselineTest.php) to check installation, adoption, rejected schemas, concurrent checkout and rollback behavior.

```bash
docker compose run --rm --build laravel_test php artisan test --filter=DatabaseBaselineTest
```

The test container mounts the eight original SQL migrations read-only. The adoption tests compare all fixture records before and after migration. They do not use a copy of the persistent development database.

Run only the [Eloquent model tests](backend/tests/Feature/EloquentModelsTest.php):

```bash
docker compose run --rm --build laravel_test php artisan test --filter=EloquentModelsTest
```

The Eloquent test suite verifies:

- Model configuration and database isolation.
- User, equipment, and loan CRUD operations.
- Password hashing and authentication field mapping.
- Sensitive attribute serialization protection.
- Mass-assignment protection and attribute casting.
- Database-managed timestamps and default values.
- Date-only serialization for loan due dates.
- Model relationships and eager loading.
- Generated active-equipment values and duplicate active loan prevention.
- Foreign key restrictions, historical record preservation, and loan date constraints.

Eloquent tests verify the isolated MySQL environment before recreating application tables. They do not modify the persistent development database.

Run only the [development seeder tests](backend/tests/Feature/DatabaseSeederTest.php):

```bash
docker compose run --rm --build laravel_test php artisan test --filter=DatabaseSeederTest
```

The development seeder test suite verifies:

- Isolated database initialization and expected demonstration record counts.
- User accounts, role assignments, password hashing, and sensitive attribute protection.
- Equipment inventory, asset tags, locations, conditions, and availability statuses.
- Active, overdue, and returned loan records.
- Loan relationships, generated identifiers, and date integrity.
- Repeated seeding safety and duplicate prevention.
- Existing application record, identifier, timestamp, and relationship preservation.
- Production and unauthorized environment rejection.
- MySQL connection configuration and selected write database validation.
- Transactional rollback and recovery following a seeding failure.
- Individual seeder execution restrictions and coordinated transaction requirements.

The development seeder suite contains 25 automated tests. These tests execute against the isolated Laravel MySQL testing database and do not modify persistent development data.

### Express Testing

The `test` service waits for `db_express_test` to become healthy, checks its environment, applies the historical SQL migrations to `equipment_express_test` and runs Jest sequentially.

```bash
docker compose run --rm --build test
```

GitHub Actions runs Express tests against a separate temporary MySQL service. To stop both local test databases and discard their temporary data, run the following after testing.

```bash
docker compose stop db_test db_express_test
```

### Frontend Regression Testing

```bash
npm run test:dates
npm run test:loan-display
npm run test:dashboard
```

### Code Quality and Production Build

```bash
npm run lint
npm run build
```

### Optional Formatting

JavaScript and supported project documentation can be formatted using Prettier:

```bash
npm run format
```

Verify formatting:

```bash
npm run format:check
```

Laravel PHP source files can be formatted using Laravel Pint:

```bash
cd backend
php vendor/bin/pint
cd ..
```

Formatting is available as a development tool and is not a mandatory CI requirement.

## Continuous Integration

GitHub Actions automatically verifies pushes and pull requests targeting `develop` and `main`.

The CI workflow supports manual execution and maintains two independent testing jobs.

### Node.js and React — `test`

- Install Node.js dependencies.
- Configure an independent MySQL service.
- Execute the historical SQL migrations on the temporary CI database.
- Run Jest and Supertest tests.
- Run frontend utility regression tests.
- Execute ESLint.
- Verify the React production build.

### Laravel — `laravel_test`

- Prepare the Laravel environment.
- Validate Docker Compose configuration.
- Build the Laravel testing image.
- Install PHP extensions and Composer dependencies.
- Start the isolated MySQL testing database.
- Execute PHPUnit tests.
- Clean up temporary testing resources.

The workflow configuration is maintained in:

[GitHub Actions CI Workflow](.github/workflows/ci.yml)

## Project Structure

```text
Equipment-Rental/
├── .github/               GitHub Actions and pull request configuration
├── .vscode/               VS Code workspace configuration
├── backend/               Laravel backend
│   ├── app/               Laravel application logic
│   ├── bootstrap/         Framework initialization and routing
│   ├── config/            Laravel configuration
│   ├── database/          Laravel database management
│   │   ├── factories/     Eloquent model factories
│   │   ├── migrations/    Laravel-owned schema migrations
│   │   └── seeders/       Protected development data seeders
│   ├── public/            Laravel public entry point
│   ├── resources/         Laravel application resources
│   ├── routes/            Laravel web and API routes
│   ├── storage/           Application storage
│   ├── tests/             PHPUnit automated tests
│   ├── composer.json      PHP dependency configuration
│   ├── composer.lock      Locked PHP dependency versions
│   ├── Dockerfile         Laravel container configuration
│   └── phpunit.xml        PHPUnit configuration
├── controllers/           Existing Express controllers
├── docs/                  Application and development documentation
│   ├── adr/               Architectural decision records
│   ├── archive/           Historical project documentation
│   └── screenshots/       Application screenshots
├── helpers/               Express testing and development helpers
├── middleware/            Existing authentication and authorization
├── migrations/            Existing SQL database migrations
├── public/                Frontend public assets
├── routes/                Existing Express API routes
├── seed/                  Historical Express demonstration data
├── src/                   React frontend
│   ├── components/        Reusable React components
│   ├── context/           React context providers
│   ├── utils/             Shared frontend utilities
│   └── api.js             Shared API communication client
├── tests/                 Existing JavaScript automated tests
├── app.js                 Express application
├── server.js              Express server entry point
├── db.js                  Express database connection
├── Dockerfile             Express container configuration
├── compose.yaml           Docker Compose services
├── package.json           JavaScript dependency configuration
└── vite.config.mjs        Vite and development proxy configuration
```

## Database Management

Both backends connect to the local `equipment_checkout` database through the `db` service. The [Laravel baseline](backend/database/migrations/2026_12_19_044708_establish_equipment_rental_baseline.php) supports two installation paths.

- **Fresh installation.** Laravel creates the five application tables without seed data. The Express ledger stays empty because no historical SQL files ran.
- **Existing Express installation.** Laravel checks all eight migration records and validates the existing structure before registering the baseline. An incomplete or incompatible schema stops adoption.

Both paths validate table properties, column definitions, generated values, indexes, foreign keys and CHECK constraints. Laravel records the successful baseline and future migrations in its own ledger.

**Do not run `npm run migrate` on a Laravel-created database.** The Express runner would interpret the empty historical ledger as pending work.

### Existing Database Tables

| Table               | Purpose                                  |
| ------------------- | ---------------------------------------- |
| `app_setup`         | Application initialization data          |
| `equipment`         | Equipment inventory                      |
| `loans`             | Equipment checkout and return records    |
| `schema_migrations` | Historical Express SQL migration records |
| `migrations`        | Laravel baseline and subsequent changes  |
| `users`             | User accounts and roles                  |

### Eloquent Models and Relationships

Laravel provides three application models under `backend/app/Models/`.

| Model     | Database table | Relationships                              |
| --------- | -------------- | ------------------------------------------ |
| User      | `users`        | Has many loans                             |
| Equipment | `equipment`    | Has many loans                             |
| Loan      | `loans`        | Belongs to a borrower and equipment record |

All three models use the existing integer primary keys and preserve MySQL-managed timestamps by disabling Eloquent timestamp management.

The User model maps Laravel authentication to the existing `password_hash` column, applies password hashing, and excludes password hashes from serialized responses.

Mass-assignment allowlists restrict attributes that can be populated through bulk assignment. Sensitive account settings, equipment availability, loan associations, and lifecycle timestamps require explicit assignment. MySQL remains responsible for enforcing database constraints.

Loan due dates use date-only casting and serialization. Checkout, return, creation, and modification timestamps use datetime casting.

Model factories provide test data for users, equipment, and loans without requiring changes to the existing application schema.

The Eloquent models establish the Laravel data-access foundation. Authentication workflows, authorization policies, business logic, and replacement API endpoints remain separate migration tasks.

### Development Database Seeders

Laravel manages development data provisioning through `backend/database/seeders/`.

| Seeder            | Responsibility                                         |
| ----------------- | ------------------------------------------------------ |
| DevelopmentSeeder | Shared environment, database, and execution safeguards |
| DatabaseSeeder    | Coordinated execution and transactional data creation  |
| UserSeeder        | Demonstration accounts and password hashing            |
| EquipmentSeeder   | Demonstration equipment inventory and locations        |
| LoanSeeder        | Demonstration loan records and equipment availability  |

The database seeder executes individual seeders in dependency order:

1. Users.
2. Equipment.
3. Loans.

All application records are created within a single database transaction. A failure during any stage rolls back the entire seeding operation.

#### Demonstration Data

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

Demonstration loan dates are generated relative to the seeding date to support current rental workflows and overdue equipment verification.

#### Seeding Safeguards

Development seeding is restricted to the following approved database configurations:

| Environment | Host    | Port | Database              | Username     |
| ----------- | ------- | ---- | --------------------- | ------------ |
| Local       | db      | 3306 | equipment_checkout    | testuser     |
| Testing     | db_test | 3306 | equipment_rental_test | laravel_test |

The seeders validate the application environment, default database connection, MySQL driver, configured connection properties, and actual selected write database.

Individual seeders require explicit coordinated execution authorization and an active database transaction. These safeguards prevent accidental standalone execution but do not replace database access controls.

If any application records already exist in the users, equipment, or loans tables, the database seeder skips data creation. Existing records are never intentionally deleted, replaced, or updated by the development seeders.

Run development seeding only after successfully applying the Laravel baseline:

```bash
docker compose exec laravel php artisan db:seed
```

Repeated execution is safe and preserves existing application records.

The original Express seed files remain available for historical reference during the backend transition. Laravel is the preferred development seeding mechanism.

Development seeders must never be executed against production databases.

### Rollback and recovery

The baseline blocks rollback to protect all five application tables. A test-only migration verified that a later change can be applied and reversed independently on both installation paths.

Development seeding uses transactional rollback to prevent partially created demonstration data. Automated tests verify that a seeding failure preserves database integrity and permits successful subsequent seeding.

#### Backup and Restoration

Before adopting an existing database:

1. Suspend application writes and schema changes.
2. Verify the source database identity and connection configuration.
3. Create a consistent MySQL backup containing the application schema and records.
4. Store the backup outside the repository.
5. Generate and verify a SHA-256 backup checksum.
6. Restore the backup into a separate, isolated MySQL database.
7. Compare restored records against the original database.
8. Apply the Laravel baseline to the restored database.
9. Verify record preservation, identifiers, relationships, and migration ledgers.
10. Repeat migration execution to confirm that no additional changes occur.

#### Verified Recovery Rehearsal

Issue #24 successfully rehearsed backup creation, restoration, and Laravel baseline adoption using representative historical Express application records in separate Docker Compose environments.

The rehearsal verified:

- Backup file integrity through SHA-256 checksums.
- Independent source and recovery MySQL server identities.
- Restoration of all five historical application tables.
- Exact record preservation through deterministic table checksums.
- Preservation of user accounts, password hashes, roles, and account states.
- Preservation of equipment identifiers, locations, conditions, and availability.
- Preservation of active and returned loans and their relationships.
- Preservation of historical Express migration records.
- Successful Laravel baseline registration.
- Repeated migration execution without modifying historical records.

Development seeding was also verified against a separate persistent Docker database volume without modifying the original development database.

The original persistent development database and production databases were not modified during these rehearsals.

If a migration fails, inspect the physical schema and both migration ledgers before retrying. Preserve the database and follow the [recovery procedure](docs/database-migration.md#6-verification-and-recovery).

Never execute destructive migration commands, development seeders, or database volume deletion against data that must be preserved.

Keep database backups, credentials, and recovery artifacts outside version control.

## Development Workflow

Development follows an Agile methodology using GitHub Issues, Milestones, Projects, and pull requests.

### Branching Strategy

| Branch       | Purpose                       |
| ------------ | ----------------------------- |
| `main`       | Stable release baseline       |
| `develop`    | Development and integration   |
| `feature/*`  | Application features          |
| `fix/*`      | Bug fixes                     |
| `refactor/*` | Code restructuring            |
| `chore/*`    | Maintenance and configuration |
| `ci/*`       | Continuous integration        |
| `docs/*`     | Documentation                 |

### Starting Development

```bash
git checkout develop
git pull --ff-only origin develop
git checkout -b feature/example-feature
```

### Development Guidelines

- Associate development work with a GitHub Issue.
- Assign issues to the appropriate sprint milestone.
- Track progress through GitHub Projects.
- Create dedicated development branches.
- Make incremental, meaningful commits.
- Include explanatory comments where appropriate.
- Verify application functionality and automated tests.
- Submit pull requests targeting `develop`.
- Complete required CI checks before merging.
- Promote verified releases from `develop` to `main`.

### Required Status Checks

- `test`
- `laravel_test`

Branch protection rules are intended to preserve application stability throughout development and deployment.

## Development Roadmap

### Sprint 1 — Environment Setup & Laravel Foundation

- Configure PHP, Composer, and VS Code.
- Establish the Laravel application foundation.
- Configure Docker development services.
- Verify MySQL connectivity.
- Integrate React with Laravel.
- Establish isolated automated testing.
- Configure GitHub Actions.
- Update project documentation.

### Sprint 2 — Database, Authentication & Authorization

- [x] Establish Laravel schema management and verify the baseline on isolated MySQL databases.
- [x] Implement Eloquent models and relationships.
- [x] Implement protected development seeders and verify database backup, restoration, and data preservation through isolated adoption rehearsals.
- [ ] Migrate authentication functionality.
- [ ] Implement role-based authorization.
- [ ] Verify authentication and database security.

### Sprint 3 — Core Application Migration

- Migrate equipment management.
- Migrate user management.
- Implement checkout and return functionality.
- Migrate active and overdue loan management.
- Migrate equipment and borrower history.
- Integrate React components with Laravel APIs.

### Sprint 4 — Hardening, Verification & Deployment

- Complete integration and regression testing.
- Review application security.
- Resolve remaining defects.
- Improve frontend usability and consistency.
- Remove obsolete Express backend dependencies.
- Verify production hosting compatibility.
- Deploy and validate the production application.

## Production Deployment

DreamHost is the planned production hosting environment following completion of the Laravel migration.

The intended production architecture consists of:

- PHP and Laravel backend.
- Compiled React frontend assets.
- MySQL database.
- HTTPS-enabled application access.
- Environment-specific production configuration.

Production hosting compatibility and deployment procedures will be verified before release.

See the [Production Deployment Guide](docs/deployment.md) for detailed information regarding:

- DreamHost hosting requirements and compatibility.
- Production application architecture.
- Laravel and PHP configuration.
- React production builds.
- Database deployment and migration procedures.
- Security requirements.
- Backup and recovery procedures.
- Deployment and rollback verification.

The original CIS-272 deployment environment is maintained separately from the independent Equipment Rental project.

## Documentation

| Document                                                  | Description                                            |
| --------------------------------------------------------- | ------------------------------------------------------ |
| [Application Architecture](docs/architecture.md)          | Application architecture and technical design          |
| [Database Migration Strategy](docs/database-migration.md) | Database transition and preservation strategy          |
| [Production Deployment Guide](docs/deployment.md)         | DreamHost hosting, deployment, and recovery procedures |
| [User Guide](docs/user-guide.md)                          | Application functionality and role-specific workflows  |
| [UI Design System](docs/ui-design-system.md)              | Shared interface components and styling                |
| [Architectural Decision Records](docs/adr/)               | Historical and current architectural decisions         |
| [Application Screenshots](docs/screenshots/)              | Application interface examples                         |

## Project History

Equipment Rental originated from Equipment Checkout, a collaborative software development project completed during CIS 272 – Agile Software Development at Spokane Community College in Fall 2026.

The original application established the foundation for equipment inventory management, borrowing, returns, user administration, and role-based access control.

Equipment Rental continues as an independently maintained application with an expanded development roadmap, revised backend architecture, and separate deployment strategy.

### Original Development Team

| Contributor       | GitHub                                                                    |
| ----------------- | ------------------------------------------------------------------------- |
| James Theodorson  | [jetheodorson](https://github.com/jetheodorson)                           |
| Cristian Phillips | [cristian-phillips](https://github.com/cristian-phillips)                 |
| Rolin Olvera      | [PixelatedCodingAdventures](https://github.com/PixelatedCodingAdventures) |
| Inessa Baraniuk   | [planktonisa](https://github.com/planktonisa)                             |

### Historical Documentation

Original academic planning documents, release notes, deployment procedures, retrospectives, and project disclosures are preserved in the [CIS-272 Archive](docs/archive/cis-272/).

### Current Developer and Maintainer

**James Theodorson**

- [GitHub Profile](https://github.com/jetheodorson)
- [Equipment Rental Repository](https://github.com/jetheodorson/Equipment-Rental)
