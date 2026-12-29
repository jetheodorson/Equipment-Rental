# Equipment Rental

[![CI](https://github.com/jetheodorson/Equipment-Rental/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/jetheodorson/Equipment-Rental/actions/workflows/ci.yml)

Equipment Rental is a full-stack web application designed to simplify equipment inventory management, availability tracking, checkouts, returns, and rental history through a centralized, role-based management system.

The application provides an organized platform for managing equipment and user accounts while maintaining accurate records throughout the equipment rental lifecycle.

Equipment Rental is independently developed and maintained by [James Theodorson](https://github.com/jetheodorson).

## Project Status

**Active Development — Laravel Migration**

**Sprint 3 · Story 8 · [Issue #41](https://github.com/jetheodorson/Equipment-Rental/issues/41)** — Laravel now serves all 18 protected rental operations. Lab Staff and Department Leads can open an item’s [loan history](docs/authentication.md#equipment-loan-history-api) even when Express is offline. Each checkout has its own row, including repeated checkouts of the same item.

See [ADR 0021](docs/adr/0021-native-equipment-loan-history.md) and [equipment history verification](#sprint-3-equipment-history-verification). The direct Express provider remains available. The consolidated frontend review belongs to issue #42.

Story 3 passed CI and merged into `develop` through [PR #45](https://github.com/jetheodorson/Equipment-Rental/pull/45) at `657135a`. Its [account regression results](#sprint-3-account-verification) are recorded below.

See the [account API](docs/authentication.md#user-management-api), [account safeguards](docs/adr/0016-native-user-management.md), [inventory API](docs/authentication.md#equipment-inventory-api), [equipment management API](docs/authentication.md#equipment-management-api), [write safeguards](docs/adr/0015-native-equipment-management.md) and [local verification](#sprint-3-equipment-management-verification).

The [Laravel database baseline](#database-management) passed isolated tests on both a clean MySQL 8 database and a populated schema built from the original Express migrations.

Laravel Eloquent models, factories, and relationships are implemented for users, equipment, and loans. Automated tests verify model configuration, CRUD operations, attribute casting, mass-assignment protection, sensitive attribute serialization, relationships, and database constraint enforcement.

Laravel development seeders now provide demonstration accounts, equipment inventory, and active, overdue, and returned loans. Environment restrictions, database connection safeguards, transactional rollback, duplicate prevention, and existing data preservation have been verified.

Database backup, restoration, and Laravel adoption have been successfully rehearsed using separate, isolated MySQL environments. All original records, identifiers, relationships, password hashes, and historical migration records remained unchanged.

Development seeding has also been verified using the Docker local application environment and a separate persistent database volume.

Laravel session-based authentication is implemented using Laravel Sanctum, the web authentication guard, and Eloquent user models. Existing bcrypt credentials remain compatible with Laravel authentication without requiring password resets or bulk password conversion.

Laravel authentication includes login, logout, session retrieval, request validation, session regeneration, account revocation, CSRF protection, credentialed CORS configuration, and login rate limiting.

React defaults to Express. In Laravel mode, React uses one Sanctum session for all rental operations.

Story 4 verified authentication with automated tests and an isolated browser session.

Laravel now checks active accounts, assigned roles and borrower ownership through middleware, gates, resource policies and a scoped loan query. [Issue #26](https://github.com/jetheodorson/Equipment-Rental/issues/26) covers these checks with 396 tests. The original test routes exercised all 18 operations. The borrower tests now exercise the native application route.

**Sprint 2 · Story 6** — [PR #33](https://github.com/jetheodorson/Equipment-Rental/pull/33) merged into `develop` at `712d803`. That release established the bridge and verified checkout and return against the adopted development database.

For local setup, choose [Express or Laravel](#7-start-the-react-frontend). See [ADR 0013](docs/adr/0013-react-laravel-authentication-integration.md) for the transition plan.

See the [Authentication and API Reference](docs/authentication.md) for implementation details, configuration, security controls, and verification procedures.

See [Role-Based Authorization](docs/authorization.md) for the permission matrix, borrower privacy rules and verification commands.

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
- Borrower home totals and a private My Loans list ordered by due date.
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

| Category                         | Technology                                                   |
| -------------------------------- | ------------------------------------------------------------ |
| Frontend                         | React 19, Vite 8, React Router 7                             |
| Backend                          | PHP 8.4, Laravel 13                                          |
| Legacy Backend                   | Node.js, Express 5                                           |
| Database                         | MySQL 8.0                                                    |
| Authentication                   | Laravel Sanctum, Laravel web guard, Express sessions, bcrypt |
| Session Storage                  | Laravel file sessions, legacy Express SQLite sessions        |
| Containerization                 | Docker, Docker Compose                                       |
| PHP Dependency Management        | Composer                                                     |
| JavaScript Dependency Management | npm                                                          |
| Backend Testing                  | PHPUnit, Jest, Supertest                                     |
| React component testing          | Vitest, jsdom, React Testing Library and user-event          |
| Frontend Utility Testing         | Node.js Test Runner                                          |
| Code Quality                     | ESLint, Prettier, Laravel Pint                               |
| Continuous Integration           | GitHub Actions                                               |
| Version Control                  | Git, GitHub                                                  |
| Development Environment          | Visual Studio Code, Git Bash                                 |
| Planned Production Hosting       | DreamHost                                                    |

## Application Architecture

Equipment Rental currently uses a transitional architecture that allows the Laravel backend to be developed and verified independently while the existing Express application remains operational.

```mermaid
flowchart TD
    A[React and Vite Frontend]
    P[Authentication Provider Selection]
    B[Existing Express API]
    C[Laravel API]
    D[(MySQL 8)]
    E[(Express SQLite Sessions)]
    F[Laravel File Sessions]

    A --> P
    P -->|Express - default| B
    P -->|Laravel - opt-in| C

    B --> D
    C --> D
    B --> E
    C --> F
```

### Current Architecture

- React provides the application interface.
- Vite provides frontend development and production builds.
- Express serves clients that select the Express provider.
- Laravel provides health endpoints, manages schema changes after baseline registration, and implements Eloquent models and relationships for application data.
- Laravel checks permissions through `auth.active`, three role gates and the User, Equipment and Loan policies.
- Laravel provides session-based authentication through Sanctum and the web authentication guard.
- React selects the authentication provider through environment configuration.
- Express and Laravel maintain independent authentication sessions.
- Laravel checks staff access before looking up equipment history and applies the item policy before reading loans.
- MySQL stores persistent application records.
- Docker Compose manages local backend and database services.
- GitHub Actions provides automated verification.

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

On the confirmed empty database, create the schema and verify that both the baseline and nonce migrations are listed as applied.

```bash
docker compose exec laravel php artisan migrate
docker compose exec laravel php artisan migrate:status
```

#### Existing installation

If the application schema is already in place, skip initialization and seeding. Starting the services leaves migration ownership unchanged. To adopt an Express database, first back it up and rehearse on a restored copy using the [adoption procedure](docs/database-migration.md#5-installation-and-adoption).

For an adopted database, check `php artisan migrate:status` inside Laravel. Apply the reviewed nonce migration before using the bridge. If the Laravel ledger is missing on a populated database, follow the adoption procedure first.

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

Express authentication remains the default configuration and provides access to the existing application workflows.

```bash
npm run dev
```

To use Laravel, leave `AUTH_BRIDGE_ENABLED=false`, set the provider in the root `.env` and restart Vite.

```dotenv
VITE_AUTH_PROVIDER=laravel
```

Alternatively, select Laravel authentication for the current development server invocation:

```bash
VITE_AUTH_PROVIDER=laravel npm run dev
```

In Laravel mode, all rental workflows use Laravel directly. See the [equipment history guide](docs/user-guide.md#81-equipment-history) for staff access.

To select direct Express authentication again, use the following setting.

```dotenv
VITE_AUTH_PROVIDER=express
```

Restart the Vite development server after changing the authentication provider.

See the [Authentication and API Reference](docs/authentication.md) for additional configuration and verification instructions.

## Local Application Endpoints

| Service                  | URL                                       |
| ------------------------ | ----------------------------------------- |
| React Frontend           | http://localhost:5173                     |
| Express Backend          | http://127.0.0.1:3000                     |
| Express Health Check     | http://127.0.0.1:3000/health              |
| Laravel Backend          | http://127.0.0.1:8000                     |
| Laravel Health Check     | http://127.0.0.1:8000/up                  |
| Laravel API Health Check | http://127.0.0.1:8000/api/health          |
| Vite Laravel API Proxy   | http://localhost:5173/api/health          |
| Laravel CSRF Proxy       | http://localhost:5173/sanctum/csrf-cookie |
| Laravel Login Proxy      | http://localhost:5173/api/login           |
| Laravel Logout Proxy     | http://localhost:5173/api/logout          |
| Laravel Session Proxy    | http://localhost:5173/api/session         |

Laravel login and logout endpoints require POST requests with valid CSRF protection. Session retrieval and CSRF initialization use GET requests.

The authentication endpoints are documented in the [Authentication and API Reference](docs/authentication.md#authentication-api).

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

The demonstration credentials are compatible with both Express and Laravel authentication.

A provider change can require a fresh login. Protect existing accounts when adopting a database. The sample accounts above apply only where the corresponding fixtures exist.

These accounts are exclusively intended for local development and demonstration purposes. Never provision these accounts or reuse their credentials in production.

## Docker Services

| Service                                         | Responsibility                                    | Host Port     |
| ----------------------------------------------- | ------------------------------------------------- | ------------- |
| `app`                                           | Express application                               | 3000          |
| `laravel`                                       | Laravel application                               | 8000          |
| `db`                                            | Development MySQL database                        | 3306          |
| `db_test`                                       | Temporary Laravel testing database                | Internal only |
| `laravel_test`                                  | Laravel automated testing                         | Internal only |
| `db_express_test`                               | Temporary Express testing database                | Internal only |
| `test`                                          | Express automated testing                         | Internal only |
| `db_bridge_test`                                | Shared disposable MySQL database for bridge tests | Internal only |
| `laravel_bridge_migrate`, `express_bridge_test` | Bridge schema setup and Express integration tests | Internal only |
| `express_bridge_server`, `laravel_bridge_test`  | Internal Express service and Laravel HTTP tests   | Internal only |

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

If Laravel exits with a missing `SanctumServiceProvider`, the existing vendor volume may predate the lock file. Install into the same volume using a one-off container, then restart Laravel.

```bash
docker compose run --rm --no-deps laravel composer install --no-interaction --prefer-dist
docker compose up -d laravel
```

The development command uses `php artisan serve --no-reload` to preserve Compose settings in HTTP requests. Recreate the affected services after environment changes. PHP source remains bind-mounted.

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

| File                   | Responsibility                                            |
| ---------------------- | --------------------------------------------------------- |
| `.env.example`         | Express, React, and Docker Compose configuration template |
| `.env`                 | Local Express, React, and Docker Compose configuration    |
| `backend/.env.example` | Laravel configuration template                            |
| `backend/.env`         | Local Laravel configuration                               |
| `backend/phpunit.xml`  | Laravel automated testing configuration                   |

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

| Variable                   | Purpose                                         |
| -------------------------- | ----------------------------------------------- |
| `APP_NAME`                 | Application name                                |
| `APP_ENV`                  | Application environment                         |
| `APP_KEY`                  | Application encryption key                      |
| `APP_DEBUG`                | Debug configuration                             |
| `APP_URL`                  | Application URL                                 |
| `DB_CONNECTION`            | Database driver                                 |
| `DB_HOST`                  | Database hostname                               |
| `DB_PORT`                  | Database port                                   |
| `DB_DATABASE`              | Database name                                   |
| `DB_USERNAME`              | Database username                               |
| `DB_PASSWORD`              | Database password                               |
| `SANCTUM_STATEFUL_DOMAINS` | Trusted first-party SPA domains                 |
| `CORS_ALLOWED_ORIGINS`     | Trusted credentialed frontend origins           |
| `BCRYPT_ROUNDS`            | Password hashing work factor                    |
| `SESSION_DRIVER`           | Session storage driver                          |
| `SESSION_LIFETIME`         | Session idle lifetime in minutes                |
| `SESSION_ENCRYPT`          | Stored session payload encryption               |
| `SESSION_COOKIE`           | Authentication session cookie name              |
| `SESSION_PATH`             | Session cookie path                             |
| `SESSION_DOMAIN`           | Session cookie domain                           |
| `SESSION_HTTP_ONLY`        | Prevent JavaScript access to the session cookie |
| `SESSION_SAME_SITE`        | Session cookie SameSite policy                  |
| `SESSION_SECURE_COOKIE`    | Restrict session cookies to HTTPS               |
| `CACHE_STORE`              | Cache storage driver                            |
| `QUEUE_CONNECTION`         | Queue processing driver                         |

### Frontend Environment Variables

| Variable               | Purpose                           | Local Default           |
| ---------------------- | --------------------------------- | ----------------------- |
| `VITE_API_URL`         | Express API base URL              | `http://localhost:3000` |
| `VITE_LARAVEL_API_URL` | Laravel API base URL              | `/api`                  |
| `VITE_AUTH_PROVIDER`   | Authentication provider selection | `express`               |

Docker Compose supplies container-specific database connection settings.

Never commit private credentials, application keys, production secrets, or populated environment files.

Vite environment variables are included in frontend builds. Never store secrets in variables prefixed with `VITE_`.

### Authentication Configuration

The supported authentication providers are `express` and `laravel`. Express is selected when no provider is configured.

Laravel has no approved Express forwarding destinations. The root `.env` retains the development bridge settings for compatibility. `AUTH_BRIDGE_ENABLED` defaults to `false`. When enabled, both servers require the same private 64-character hexadecimal `AUTH_BRIDGE_SECRET`. Compose supplies `AUTH_BRIDGE_URL=http://app:3000` to Laravel. Keep `BRIDGE_TEST_SECRET` separate for the disposable [integration environment](docs/authentication.md#bridge-integration-tests).

Laravel authentication uses a dedicated HTTP-only session cookie named `equipment_rental_session`, file-based session storage, a default idle lifetime of 120 minutes, and a SameSite policy of Lax.

The local development configuration trusts the React frontend at `http://localhost:5173` and `http://127.0.0.1:5173`.

The Vite development proxy forwards `/api` and `/sanctum` requests to Laravel. Authentication requests include credentials, and state-changing Laravel requests initialize Sanctum CSRF protection before submission.

Express and Laravel maintain independent authentication sessions. Authentication through one provider does not establish an authenticated session with the other provider.

Production environments require HTTPS, secure cookies, trusted production origins, and appropriate session and cache storage configuration.

See the [Authentication and API Reference](docs/authentication.md) for complete authentication configuration requirements.

## Automated Testing

Run these commands from the repository root after configuring both environment files. Compose starts the required test database for each suite. The development services can stay stopped.

### Sprint 3 equipment history verification

The [Laravel feature suite](backend/tests/Feature/EquipmentLoanHistoryTest.php) covers authorization, input handling, privacy, ordering, two-query retrieval, repeated loans and history after account and equipment changes. [React inventory tests](tests/react/EquipmentInventory.vitest.jsx) exercise the routed details page with the real API client and simulated HTTP responses.

```bash
docker compose --profile test run --rm --build -T laravel_test php artisan route:list --path=api/equipment -vv
docker compose --profile test run --rm -T laravel_test php artisan test --filter=EquipmentLoanHistoryTest
npm run test:react -- tests/react/EquipmentInventory.vitest.jsx
```

Expect five equipment operations. The history route uses `StaffLoanController@equipmentHistory` with active-account verification, Sanctum, the staff gate and the loan collection policy. The controller checks the equipment policy before reading the item’s loans. No route uses `AuthBridgeController`. No new dependency, migration, seed or provider change is required.

[LoanBridgeIntegrationTest](backend/tests/Bridge/LoanBridgeIntegrationTest.php) compares the Laravel response with the direct Express API using separate sessions and the same disposable MySQL records. It checks the empty array, active loan, completed loan and second checkout. Run it with the [bridge integration suites](docs/authentication.md#bridge-integration-tests).

The December 29, 2026 isolated Linux run used snapshot `4a39fbe` plus the Story 8 changes, PHP 8.4.27, MySQL 8.0.46 and Node.js 24.24.0. All 14 focused Laravel cases passed with 356 assertions. The React inventory suite passed 26 tests, including eight new equipment history cases.

| Suite | Tests passed | PHPUnit assertions |
| --- | ---: | ---: |
| Laravel unit and feature | 1,476 | 26,317 |
| Laravel integration | 111 | 3,331 |
| Express Jest | 418 | — |
| Express integration | 30 | — |
| Node.js | 270 | — |
| React Vitest | 303 | — |
| **Total** | **2,608** | **29,648** |

The Laravel regression groups ran against separate disposable MySQL instances without Docker. Focused reruns replace earlier results in the totals. ESLint and both provider builds passed. Windows Docker verification and GitHub Actions remain separate checks. Browser testing is reserved for the consolidated Sprint 3 review.

### Sprint 3 staff loan verification

[Issue #40](https://github.com/jetheodorson/Equipment-Rental/issues/40) moves five staff GETs to Laravel. No dependency, configuration, migration or seed changes are required. The [API contract](docs/authentication.md#staff-loan-api) distinguishes an empty list from a missing account and specifies the database date rules.

```bash
docker compose --profile test run --rm --build -T laravel_test php artisan route:list --path=api/loans -vv
docker compose --profile test run --rm -T laravel_test php vendor/bin/phpunit --filter StaffLoanTest --no-progress
npm run test:react -- tests/react/StaffLoans.vitest.jsx
```

The `api/loans` listing shows nine loan operations, including five on `StaffLoanController`. Its sixth route appears under `api/equipment`. [StaffLoanTest](backend/tests/Feature/StaffLoanTest.php) exercises the real routes with both bridge settings. [StaffLoans.vitest.jsx](tests/react/StaffLoans.vitest.jsx) checks the Laravel client, dashboard, badge, local filters, sorting and borrower history with simulated HTTP responses.

The December 28, 2026 isolated Linux run used snapshot `21a2351` with Story 7 changes, PHP 8.4.27, MySQL 8.0.46 and Node.js 24.24.0. The runners used separate test databases without Docker. The 23 focused Laravel cases (679 assertions) and 12 React cases are included below.

| Suite | Passed | PHPUnit assertions |
| --- | ---: | ---: |
| Laravel PHPUnit | 1,463 | 25,921 |
| Express Jest | 418 | — |
| Laravel bridge integration | 110 | 3,281 |
| Express bridge integration | 30 | — |
| Node.js | 270 | — |
| React Vitest | 295 | — |
| **Total** | **2,586** | **29,202** |

ESLint and both Vite provider builds passed. The Story 7 route listing confirmed 17 native operations and only equipment history on the bridge. The Windows Docker runs and GitHub Actions are separate checks. Browser verification is reserved for the consolidated Sprint 3 review.

### Sprint 3 borrower verification

Issue #39 uses the existing schema, provider settings and credentials. No dependencies, migrations or seed changes are required. MySQL supplies the current day. An outstanding loan due today remains active. Returned loans stay in history and leave the personal list.

The December 28, 2026 isolated Linux run used the `ee3968e` snapshot plus Story 6 changes, PHP 8.4.27, MySQL 8.0.46 and Node.js 24.24.0. The focused suites cover 37 Laravel cases and 17 React cases. These are included in the totals below.

| Suite                      | Tests passed | PHPUnit assertions |
| -------------------------- | -----------: | -----------------: |
| Laravel PHPUnit            |        1,455 |             25,277 |
| Express Jest               |          418 |                  — |
| Laravel bridge integration |          110 |              3,281 |
| Express bridge integration |           30 |                  — |
| Node.js                    |          270 |                  — |
| React Vitest               |          283 |                  — |
| **Total**                  |    **2,566** |         **28,558** |

ESLint and both Vite provider builds passed. The Story 6 route listing confirmed 12 native operations and six staff reads on the bridge. The personal route checks the active session before Sanctum and the borrower gate. GitHub Actions passed on PR #48.

#### Story 6 local Windows verification

December 28, 2026 — All 2,566 automated tests passed locally across six regression suites with 28,558 combined PHPUnit assertions and zero failures. Results matched the isolated Linux verification exactly.

- All 37 focused Laravel borrower tests passed with 839 assertions.
- All 17 focused React borrower tests passed.
- Native borrower route ownership and middleware execution order were verified.
- ESLint and both authentication provider production builds passed.
- Git whitespace verification passed.

Manual browser verification is deferred until the consolidated Sprint 3 review.

| Issue #39 criteria                                    | Evidence                                                                                                                                                                                                                                                       |
| ----------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1–6 · Existing behavior and native integration        | [ADR 0019](docs/adr/0019-native-borrower-loans.md) traces Express, React, Eloquent and the existing query.                                                                                                                                                     |
| 7–10, 19–24 · Privacy, authorization and query count  | [BorrowerAuthorizationTest](backend/tests/Feature/BorrowerAuthorizationTest.php) and [BorrowerLoanTest](backend/tests/Feature/BorrowerLoanTest.php) exercise the actual session route, denials, exact fields and one joined read.                              |
| 11–18, 25–26 · Dates, order, empty results and errors | [API contract](docs/authentication.md#borrower-loans-api), [query tests](backend/tests/Feature/BorrowerLoanQueryTest.php) and HTTP tests cover database midnight, invalid requests and database failure.                                                       |
| 27–32 · Route ownership and loan lifecycle            | The bridge endpoint, route and forwarder tests covered the six reads remaining at Story 6. Native tests check checkout, return, reissue and preservation of all three tables. [React tests](tests/react/BorrowerLoans.vitest.jsx) cover totals, badges and session changes. |
| 33–38 · Automated coverage and regressions            | The Laravel, Express, bridge, Node.js and React suites above cover these checks.                                                                                                                                                                               |
| 39 · GitHub Actions                                   | Pending the Story 6 pull request.                                                                                                                                                                                                                              |
| 40 · Documentation                                    | See the [architecture](docs/architecture.md#borrower-loan-request-path), [authorization rules](docs/authorization.md#124-personal-loan-data) and [borrower guide](docs/user-guide.md#4-borrower-guide).                                                        |

### Sprint 3 return verification

Issue #38 uses the existing React client, MySQL schema and provider settings. No migration or reseeding is needed. The native checks cover all seven conditions, authorization, validation, database time, overdue returns, rollback, duplicate returns and concurrent checkout. The integration suites verify that signed reads reflect native writes.

The December 28, 2026 review used the `4138d6a` snapshot plus Story 5 changes in an isolated Linux environment with PHP 8.4.29 and MySQL 8.0.46. All 2,545 tests passed across six suites. Counts include 21 focused Laravel return tests and nine React check-in tests. ESLint and both Vite production builds passed. GitHub Actions requires a separate run on the pushed branch.

| Suite                      | Tests passed | PHPUnit assertions |
| -------------------------- | -----------: | -----------------: |
| Laravel PHPUnit            |        1,451 |             25,094 |
| Express Jest               |          418 |                  — |
| Laravel bridge integration |          110 |              3,280 |
| Express bridge integration |           30 |                  — |
| Node.js                    |          270 |                  — |
| React Vitest               |          266 |                  — |
| **Total**                  |    **2,545** |         **28,374** |

Separate Chromium sessions verified borrower visibility, staff check-in, checkout of the same item again, rejection of a stale return and a Department Lead’s damaged return. Both completed loans remained in All. With Express stopped after loading the list, a Missing Parts return succeeded, the refresh failed and the page retained the confirmation. MySQL showed maintenance status and the original physical grade. Separate HTTP checks confirmed CSRF rejection (419) and borrower denial (403).

```bash
docker compose --profile test run --rm --build -T laravel_test php vendor/bin/phpunit --filter EquipmentReturn --no-progress
npm run test:react -- tests/react/EquipmentReturn.vitest.jsx
```

Use the [full regression commands](#sprint-3-checkout-verification), [bridge suites](docs/authentication.md#bridge-integration-tests) and [browser procedure](docs/deployment.md#equipment-return-verification). Record GitHub Actions on the PR.

#### Story 5 local Windows verification

December 28, 2026 — All 2,545 automated tests passed locally, including 1,451 Laravel tests with 25,092 assertions and 110 Laravel bridge tests with 3,280 assertions. The combined PHPUnit assertion count was 28,372. ESLint and both production builds passed.

Manual browser and MySQL verification confirmed the following behavior.

- Native Laravel returns succeeded with Express stopped.
- Duplicate returns were rejected without overwriting completed loan details.
- Subsequent checkout created a distinct loan while preserving historical records.
- Department Lead returns correctly applied damaged condition and maintenance status.
- Maintenance equipment was excluded from checkout options.
- Completed loans disappeared from borrower outstanding loans and remained accessible through authorized history.
- Database verification confirmed five loans, three completed loans, two outstanding overdue loans and no duplicate active checkouts.

GitHub Actions passed for Story 5. [PR #47](https://github.com/jetheodorson/Equipment-Rental/pull/47) merged into `develop`.

### Sprint 3 checkout verification

Issue #37 uses the current schema, React form and provider settings. No data migration, reseeding or new dependencies are required. Use disposable records for checkout because returning equipment preserves its loan history.

Automated verification passed on December 28, 2026 in an isolated Linux environment with PHP 8.4.27 and MySQL 8.0.46. All six suites independently passed during local Windows verification. ESLint, both production builds and manual browser testing also passed. The totals count each suite once.

| Suite                      | Tests passed | PHPUnit assertions |
| -------------------------- | -----------: | -----------------: |
| Laravel PHPUnit            |        1,436 |             24,463 |
| Express Jest (16 suites)   |          418 |                  — |
| Laravel bridge integration |          110 |              3,274 |
| Express bridge integration |           30 |                  — |
| Node.js                    |          270 |                  — |
| React Vitest (9 files)     |          257 |                  — |
| **Total**                  |    **2,521** |         **27,737** |

The totals include 24 native checkout tests and 14 React checkout tests. ESLint and both provider builds passed. An HTTP check with Express disabled verified separate staff sessions, borrower denial, CSRF rejection, same-day checkout, duplicate rejection and refreshed availability.

Run the focused checks in the isolated Laravel profile. Confirm the two native routes, the active-account middleware, Sanctum and the staff gate.

```bash
docker compose --profile test run --rm --build -T laravel_test php artisan route:list --path=api/loans/checkout -vv
docker compose --profile test run --rm --build -T laravel_test php vendor/bin/phpunit --filter=EquipmentCheckout --no-progress
npm run test:react -- tests/react/EquipmentCheckout.vitest.jsx
```

The [concurrency test](backend/tests/Feature/EquipmentCheckoutConcurrencyTest.php) waits until two independent Laravel requests reach the same equipment lock. Expect one 200, one 409 and one open loan. The [integrity tests](backend/tests/Feature/EquipmentCheckoutIntegrityTest.php) force cancellations, exceptions and real MySQL constraint failures. Check the full suites separately.

```bash
docker compose --profile test run --rm --build -T laravel_test php vendor/bin/phpunit --no-progress
docker compose --profile test run --rm --build -T test
```

Run the [bridge integration suites](docs/authentication.md#bridge-integration-tests) for equipment history after native checkout and return. Then run the frontend checks in Git Bash.

```bash
node.exe --test --test-concurrency=1 tests/*.node.mjs
npm run test:react
npm run lint
VITE_AUTH_PROVIDER=laravel npm run build
VITE_AUTH_PROVIDER=express npm run build
```

Record the [browser checks](docs/deployment.md#equipment-checkout-verification) and both GitHub Actions jobs separately.

### Sprint 3 account verification

All six automated suites passed locally on December 28, 2026. The totals include each suite once. Focused reruns are excluded.

| Suite                      | Tests passed | PHPUnit assertions |
| -------------------------- | -----------: | -----------------: |
| Laravel PHPUnit            |        1,422 |             23,723 |
| Express Jest (16 suites)   |          418 |                  — |
| Laravel bridge integration |          110 |              3,274 |
| Express bridge integration |           30 |                  — |
| Node.js                    |          270 |                  — |
| React Vitest (8 files)     |          243 |                  — |
| **Total**                  |    **2,493** |         **26,997** |

The four account routes resolved to `UserController` with active-account checks, Sanctum and the staff gate. The database check after the rejected deletion confirmed that the borrower remained active with two outstanding loans and one returned loan. ESLint and both provider builds also passed.

#### Reproduce the account checks

Issue #36 uses the current MySQL schema and the existing session settings. No migration, reset, reseed, dependency installation or provider change is part of the account release. Use the existing test profiles. Rebuild copied source before testing.

```bash
docker compose --profile test run --rm --build -T laravel_test php artisan route:list --path=api/users -vv
docker compose --profile test run --rm --build -T laravel_test php artisan test --filter='UserManagement|UserPolicyTest|UserAuthorizationTest|ActiveAuthenticatedUserTest|AuthBridge|EquipmentManagementConcurrency' --compact
docker compose --profile test run --rm --build -T laravel_test php vendor/bin/phpunit --no-progress
docker compose --profile test run --rm --build -T test
```

Run the [isolated bridge suites](docs/authentication.md#bridge-integration-tests) to verify that native account changes affect checkout eligibility. In Git Bash, run the client checks from the repository root.

```bash
node.exe --test --test-concurrency=1 tests/*.node.mjs
npm run test:react
npm run lint
VITE_AUTH_PROVIDER=laravel npm run build
VITE_AUTH_PROVIDER=express npm run build
```

Confirm [the browser workflows](docs/deployment.md#account-management-verification) in separate sessions, then check the pull request for both CI jobs.

### Sprint 3 equipment management verification

Local checks for #35 passed on December 27, 2026. Check the pull request separately for GitHub Actions results.

| Suite                      |            Local result | PHPUnit assertions |
| -------------------------- | ----------------------: | -----------------: |
| Laravel PHPUnit            |            1,367 passed |             21,916 |
| Express Jest               | 417 passed in 16 suites |                  — |
| Express bridge integration |               30 passed |                  — |
| Laravel bridge integration |              109 passed |              3,234 |
| Node.js utilities          |                  Passed |                  — |
| React Vitest               |                  Passed |                  — |

The two PHPUnit runs recorded **25,150 assertions**. The full frontend runs passed without recorded counts, so the table omits a combined test total. ESLint and the Vite production build passed.

The standard Laravel run includes 385 equipment management cases. To rerun those tests from the repository root, use the isolated test profile.

```bash
docker compose --profile test run --rm --build -T laravel_test php artisan test --filter='EquipmentManagement' --compact
```

Browser checks covered both staff roles, hidden borrower controls, duplicate tags and blocked deletion for active and completed loans. With Express stopped, Lab Staff created, edited and deleted a temporary item and verified the results after reloading. After Express restarted, the dashboard and equipment history loaded again. See the [verification procedure](docs/deployment.md#equipment-management-verification).

### Sprint 3 inventory verification

Local results for Story 1 on December 27, 2026. Each suite is counted once. Focused reruns are excluded. Verify GitHub Actions separately on the pull request.

| Suite                      | Tests passed | PHPUnit assertions |
| -------------------------- | -----------: | -----------------: |
| Laravel PHPUnit            |        1,003 |             13,056 |
| Express Jest               |          401 |                  — |
| Express bridge integration |           28 |                  — |
| Laravel bridge integration |           98 |              2,756 |
| Node.js utilities          |          270 |                  — |
| React Vitest               |          182 |                  — |
| **Total**                  |    **1,982** |         **15,812** |

ESLint and the Vite production build passed. The Laravel total includes 66 new inventory cases. React includes 45 new inventory and editing cases. These are local automated results. They do not establish deployment readiness.

Run the following from the repository root in Git Bash. Rebuild the test images so they include current source files. The serial Node run avoids a WebSocket port 24678 conflict observed during concurrent execution.

```bash
docker compose --profile test run --rm --build -T laravel_test php vendor/bin/phpunit --no-progress
docker compose --profile test run --rm --build -T test
node.exe --test --test-concurrency=1 --test-reporter=tap tests/*.node.mjs
npm run test:react
npm run lint
npm run build
```

Use `node` in place of `node.exe` outside Windows. Run the [two bridge suites](docs/authentication.md#bridge-integration-tests) separately. Their shared database verifies that Laravel edits preserve checkout and return outcomes.

### Sprint 2 local verification

**Story 6 · Issue #27 · December 27, 2026**

| Local suite                | Tests passed | PHPUnit assertions |
| -------------------------- | -----------: | -----------------: |
| Laravel PHPUnit            |          940 |             11,533 |
| Express Jest               |          384 |                  — |
| Express bridge integration |           28 |                  — |
| Laravel bridge integration |           92 |              2,556 |
| Node.js regression         |          270 |                  — |
| React Vitest               |          137 |                  — |
| **Total**                  |    **1,851** |         **14,089** |

Both provider runs passed the same 137 React tests, counted once. The 270 Node.js tests include the 43 authentication error cases. The bridge suites run separately from the standard backend suites. See [bridge integration tests](docs/authentication.md#bridge-integration-tests).

ESLint and both Vite builds passed locally. Browser checkout and return each returned HTTP 200. MySQL confirmed the return timestamp, condition and available equipment status in the [adopted development database](docs/database-migration.md#story-6-development-adoption). GitHub Actions results must be verified on the pull request.

**Historical baseline · Story 5 · Issue #26 · December 22, 2026**

| Check                                 | Result                              |
| ------------------------------------- | ----------------------------------- |
| Laravel / PHPUnit                     | 589 tests with 10,338 assertions    |
| Laravel authorization (included)      | 396 tests                           |
| Eloquent model testing                | 30 tests passed with 749 assertions |
| Development seeder testing            | 25 tests passed with 829 assertions |
| Laravel authentication testing        | 87 tests passed                     |
| Express / Jest                        | 114 tests passed                    |
| Node.js utilities                     | 9 tests passed                      |
| Authentication provider testing       | 11 tests passed                     |
| Sanctum client testing                | 19 tests passed                     |
| Authentication service testing        | 40 tests passed                     |
| Total distinct automated tests        | 782 tests passed                    |
| ESLint                                | Passed                              |
| Express authentication frontend build | Passed                              |
| Laravel authentication frontend build | Passed                              |

The Laravel total includes the model, seeder, authentication and authorization suites. The four Node.js groups total 79 tests. GitHub Actions reports branch checks separately.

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

Laravel authentication implementation established session-based login, logout, session retrieval, legacy bcrypt compatibility, authentication response validation, session security, CSRF protection, credentialed CORS, login rate limiting, and frontend authentication provider isolation.

Story 4 established a baseline of 386 passing tests, including 193 Laravel tests with 5,521 assertions. Story 5 added 396 Laravel tests and increased the assertion count by 4,817. The Story 5 run passed 782 tests in total.

Isolated browser verification during Story 4 also confirmed the following behavior.

- Authentication for all three application roles.
- Session persistence and logout.
- Invalid credential rejection.
- Inactive account rejection and subsequent reactivation.
- Session revocation following account deactivation.
- Login rate limiting and subsequent recovery.
- Session expiration.
- Invalid session cookie rejection.
- CSRF error handling.
- Authentication provider isolation.

The original persistent development database and application volumes were preserved during authentication verification.

See the [compatibility and recovery procedures](docs/database-migration.md#6-verification-and-recovery) for database verification and recovery instructions.

See the [Authentication and API Reference](docs/authentication.md#automated-verification) for authentication verification instructions.

### Laravel Testing

The `laravel_test` container connects to `db_test` and selects `equipment_rental_test`. Its baseline tests verify the testing environment and database connection before dropping and recreating known tables. Keep persistent data out of both test databases.

The test image copies the backend during the build. Use `--build` after editing PHP or tests so the runner includes your changes. The development service uses a bind mount and can show newer files than an old test image.

Run the complete Laravel test suite:

```bash
docker compose --profile test run --build --rm laravel_test php vendor/bin/phpunit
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

#### Authentication Testing

Laravel authentication is verified through password compatibility, authentication functionality, and authentication security test suites.

| Test suite                   | Tests |
| ---------------------------- | ----: |
| `PasswordCompatibilityTest`  |     7 |
| `AuthenticationTest`         |    49 |
| `AuthenticationSecurityTest` |    31 |
| Total                        |    87 |

Run the individual authentication test suites:

```bash
docker compose run --rm --build laravel_test php artisan test --filter=PasswordCompatibilityTest

docker compose run --rm --build laravel_test php artisan test --filter=AuthenticationTest

docker compose run --rm --build laravel_test php artisan test --filter=AuthenticationSecurityTest
```

The authentication suites verify:

- Existing bcrypt credential compatibility.
- Successful authentication for all application roles.
- Invalid credential and malformed request rejection.
- Inactive and deleted account handling.
- Approved user response attributes.
- Session regeneration and invalidation.
- Session expiration and account revocation.
- Current user and role retrieval.
- Credential and IP-based login rate limiting.
- CSRF protection and standardized error responses.
- Trusted and untrusted CORS origins.
- Authentication cookie security.

Authentication tests execute within the isolated Laravel testing environment and do not modify persistent development records.

See the [Authentication and API Reference](docs/authentication.md#automated-verification) for additional verification details.

#### Authorization Testing

The [authorization test inventory](docs/authorization.md#13-authorization-verification) covers the role enum, session revocation, gates, policies, loan query and HTTP permissions. The HTTP tests register their own routes under `/api/testing`. The regular application route list contains no test endpoints.

Run the authorization suites from the repository root.

```bash
docker compose --profile test run --build --rm laravel_test php vendor/bin/phpunit --filter 'UserRoleTest|ActiveAuthenticatedUserTest|AuthorizationGateTest|UserPolicyTest|EquipmentPolicyTest|LoanPolicyTest|BorrowerLoanQueryTest|BorrowerAuthorizationTest|StaffAuthorizationTest|UserAuthorizationTest'
```

The borrower tests read actual isolated MySQL records. Staff and user administration HTTP tests check permission to proceed. Sprint 3 must verify the resulting writes and response contracts on the migrated routes.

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

Run all Node.js suites together from Git Bash. Vitest runs separately.

```bash
node.exe --test --test-concurrency=1 tests/*.node.mjs
npm run test:react
```

```bash
npm run test:dates
npm run test:loan-display
npm run test:dashboard
npm run test:auth-provider
npm run test:sanctum
npm run test:auth-service
npm run test:auth-errors
```

The standalone Node.js run passed 270 tests, including 43 for authentication error handling. The individual scripts above cover selected suites. Use the wildcard command to run all Node.js regression files.

The React regression suite passed. See the [suite breakdown](docs/authentication.md#frontend-authentication-tests) for inventory, editing and management coverage.

### Code Quality and Production Build

Run ESLint and verify both authentication provider configurations:

```bash
npm run lint
VITE_AUTH_PROVIDER=express npm run build
VITE_AUTH_PROVIDER=laravel npm run build
```

Both authentication provider configurations must build successfully throughout the transitional backend migration.

The authentication provider is selected at build time for production frontend assets. Changing the provider for a production installation requires rebuilding the frontend with the intended configuration.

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
- Run authentication provider regression tests.
- Run Sanctum client regression tests.
- Run authentication service regression tests.
- Run `npm run test:auth-errors` and `npm run test:react` before linting. CI runs Vitest once and builds both providers separately.
- Execute ESLint.
- Verify the React production build with Express authentication.
- Verify the React production build with Laravel authentication.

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
│   ├── screenshots/       Application screenshots
│   ├── authentication.md  Authentication architecture and API reference
│   └── authorization.md   Role permissions and enforcement tests
├── helpers/               Express testing and development helpers
├── middleware/            Existing Express authentication and authorization
├── migrations/            Existing SQL database migrations
├── public/                Frontend public assets
├── routes/                Existing Express API routes
├── seed/                  Historical Express demonstration data
├── src/                   React frontend
│   ├── components/        Reusable React components
│   ├── context/           React context providers
│   ├── hooks/             Shared logout action
│   ├── utils/             Shared frontend utilities
│   ├── authErrors.mjs     Error feedback and session revalidation rules
│   ├── api.js             Shared API communication and provider isolation
│   ├── authProvider.mjs   Authentication provider configuration
│   ├── authService.mjs    Centralized authentication operations
│   └── sanctum.mjs        Laravel Sanctum CSRF handling
├── tests/                 JavaScript and authentication regression tests
├── app.js                 Express application
├── server.js              Express server entry point
├── db.js                  Express database connection
├── Dockerfile             Express container configuration
├── compose.yaml           Docker Compose services
├── package.json           JavaScript dependency configuration
├── vitest.config.mjs      React testing configuration
└── vite.config.mjs        Vite and development proxy configuration
```

## Database Management

Both backends connect to the local `equipment_checkout` database through the `db` service. The [Laravel baseline](backend/database/migrations/2026_12_19_044708_establish_equipment_rental_baseline.php) supports two installation paths.

- **Fresh installation.** Laravel creates the five application tables without seed data. The Express ledger stays empty because no historical SQL files ran.
- **Existing Express installation.** Laravel checks all eight migration records and validates the existing structure before registering the baseline. An incomplete or incompatible schema stops adoption.

Both paths validate table properties, column definitions, generated values, indexes, foreign keys and CHECK constraints. Laravel records the successful baseline and future migrations in its own ledger.

**Do not run `npm run migrate` on a Laravel-created database.** The Express runner would interpret the empty historical ledger as pending work.

### Existing Database Tables

| Table                | Purpose                                  |
| -------------------- | ---------------------------------------- |
| `app_setup`          | Application initialization data          |
| `equipment`          | Equipment inventory                      |
| `loans`              | Equipment checkout and return records    |
| `schema_migrations`  | Historical Express SQL migration records |
| `migrations`         | Laravel baseline and subsequent changes  |
| `users`              | User accounts and roles                  |
| `auth_bridge_nonces` | Replay protection for signed requests    |

### Eloquent Models and Relationships

Laravel provides three application models under `backend/app/Models/`.

| Model     | Database table | Relationships                              |
| --------- | -------------- | ------------------------------------------ |
| User      | `users`        | Has many loans                             |
| Equipment | `equipment`    | Has many loans                             |
| Loan      | `loans`        | Belongs to a borrower and equipment record |

All three models use the existing integer primary keys and preserve MySQL-managed timestamps by disabling Eloquent timestamp management.

The User model maps Laravel authentication to the existing `password_hash` column, applies password hashing, and excludes password hashes from serialized responses.

Legacy Node.js bcrypt hashes using the `$2b$` prefix are normalized in memory to the PHP-compatible `$2y$` representation during authentication. Prefix normalization does not modify the stored password hash.

Existing compatible credentials do not require password resets or bulk password conversion. Laravel's normal password rehashing behavior may apply when a stored hash requires rehashing.

Authentication responses expose only the approved user attributes:

- `id`
- `name`
- `email`
- `role`

Mass-assignment allowlists restrict attributes that can be populated through bulk assignment. Sensitive account settings, equipment availability, loan associations, and lifecycle timestamps require explicit assignment. MySQL remains responsible for enforcing database constraints.

Loan due dates use date-only casting and serialization. Checkout, return, creation, and modification timestamps use datetime casting.

Model factories provide test data for users, equipment, and loans without requiring changes to the existing application schema.

Laravel uses these models for authentication and resource policies. The personal loan query uses the signed-in user's `loans()` relationship. The migration leaves existing keys, roles and relationships in place.

See the [Authentication and API Reference](docs/authentication.md#password-compatibility-and-data-preservation) for additional credential compatibility details.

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
- [x] Implement Laravel session-based authentication, legacy credential compatibility, security controls, and transitional frontend authentication integration.
- [x] Implement and test Laravel role gates, resource policies, active-account middleware and borrower query isolation (Issue #26).
- [x] Integrate React with Laravel and verify the signed Express bridge locally (Issue #27).
- [x] Confirm Sprint 2 regression results, GitHub Actions checks and merge to `develop`.

### Sprint 3 — Core Application Migration

- [x] Implement native Laravel inventory and availability for all three roles (#34).
- Verify permissions and stored results for each migrated resource.
- [x] Implement and verify native equipment creation, editing and deletion locally (#35).
- [x] Implement native account management (#36).
- [x] Run the local account, integration and regression suites (#36).
- [x] Confirm the browser checklist and removal of temporary accounts.
- [x] Verify CI and merge account management through PR #45.
- [x] Implement native checkout options and submission (#37).
- [x] Complete local checkout verification, including all 2,521 automated tests (#37).
- [x] Verify native checkout without Express, duplicate prevention, borrower isolation, returns and historical data preservation (#37).
- [x] Confirm CI and merge checkout through PR #46 (#37).
- [x] Implement native equipment returns and remove the last bridged write (#38).
- [x] Verify equipment returns in isolated automated suites and Chromium (#38).
- [x] Confirm GitHub Actions and merge equipment returns through PR #47 (#38).
- [x] Implement native borrower loans, overdue status and personal dashboard counts (#39).
- [x] Confirm GitHub Actions and merge borrower loans through PR #48 (#39).
- [x] Implement native staff loan management and borrower history (#40).
- [x] Confirm GitHub Actions and merge staff loans (#40).
- [x] Implement native equipment loan history (#41).
- [ ] Confirm GitHub Actions and merge equipment history (#41).
- [ ] Complete React integration and verify all 18 operations without Express (#42).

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

Laravel authentication requires HTTPS, secure session cookies, a protected application key, trusted frontend origins, and appropriately configured session and cache storage.

Express remains the default authentication provider until the migrated resource routes enforce the policies and pass end-to-end verification.

Production frontend assets must be compiled using the intended authentication provider configuration.

Production authentication behavior and deployment-specific security configuration remain subject to verification before release.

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

| Document                                                              | Description                                                                           |
| --------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| [Application Architecture](docs/architecture.md)                      | Application architecture and technical design                                         |
| [Authentication and API Reference](docs/authentication.md)            | Authentication architecture, API contracts, security, configuration, and verification |
| [Role-Based Authorization](docs/authorization.md)                     | Permissions, ownership rules, policy mapping and HTTP verification                    |
| [ADR 0012](docs/adr/0012-laravel-role-based-authorization.md)         | Laravel authorization design and integration decisions                                |
| [ADR 0013](docs/adr/0013-react-laravel-authentication-integration.md) | React integration, signed requests and bridge retirement                              |
| [ADR 0014](docs/adr/0014-native-equipment-inventory.md)               | Native inventory, active loans and status preservation                                |
| [ADR 0015](docs/adr/0015-native-equipment-management.md)              | Native equipment writes, loan protection and concurrent edits                         |
| [ADR 0016](docs/adr/0016-native-user-management.md)                   | Account permissions, credential compatibility and loan history                        |
| [ADR 0017](docs/adr/0017-native-equipment-checkout.md)                | Native checkout, borrower eligibility, date rules and duplicate prevention            |
| [ADR 0018](docs/adr/0018-native-equipment-returns.md)                 | Native returns, condition handling, loan history and concurrency                      |
| [ADR 0019](docs/adr/0019-native-borrower-loans.md)                    | Borrower isolation, outstanding loans, overdue dates and dashboard counts             |
| [ADR 0020](docs/adr/0020-native-staff-loans.md) | Staff loan retrieval, borrower history and dashboard counts |
| [ADR 0021](docs/adr/0021-native-equipment-loan-history.md) | Equipment history, borrower privacy and removal of the final forwarding destination |
| [Database Migration Strategy](docs/database-migration.md)             | Database transition and preservation strategy                                         |
| [Production Deployment Guide](docs/deployment.md)                     | DreamHost hosting, deployment, and recovery procedures                                |
| [User Guide](docs/user-guide.md)                                      | Application functionality and role-specific workflows                                 |
| [UI Design System](docs/ui-design-system.md)                          | Shared interface components and styling                                               |
| [Architectural Decision Records](docs/adr/)                           | Historical and current architectural decisions                                        |
| [Application Screenshots](docs/screenshots/)                          | Application interface examples                                                        |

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
