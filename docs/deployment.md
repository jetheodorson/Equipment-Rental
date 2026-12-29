# Equipment Rental — Deployment Guide

## 1. Overview

Equipment Rental is being migrated from a Node.js and Express
backend to PHP and Laravel.

The intended production hosting platform is DreamHost Shared
Growth.

This document establishes the planned production architecture,
hosting requirements, deployment procedures, and verification
requirements.

Production deployment is scheduled for Sprint 4.

Laravel session-based authentication has been implemented and
verified in isolated development and testing environments.

The authentication implementation uses Laravel Sanctum, the
Laravel web authentication guard, Eloquent user models,
server-side sessions, CSRF protection, credentialed CORS
configuration, and login rate limiting.

Express remains the default authentication provider during
the transitional backend migration.

Production Laravel authentication requires deployment-specific
configuration and verification before release.

Story 6 verified local checkout and return through a temporary Laravel-to-Express bridge. This path depends on the development Docker network. The proposed DreamHost release requires native Laravel handlers for all rental operations.
DreamHost compatibility and production verification remain pending.

| Property          | Value          |
| ----------------- | -------------- |
| Hosting provider  | DreamHost      |
| Hosting plan      | Shared Growth  |
| Backend           | Laravel 13     |
| PHP target        | PHP 8.4        |
| Frontend          | React          |
| Build tool        | Vite           |
| Database          | MySQL 8        |
| CI platform       | GitHub Actions |
| Deployment status | Planned        |
| Deployment sprint | Sprint 4       |

---

## 2. Deployment Objectives

The production environment must:

- Support the complete Equipment Rental application.
- Preserve application functionality throughout migration.
- Provide secure HTTPS communication.
- Protect application secrets and database credentials.
- Support Laravel routing and authentication.
- Serve compiled React production assets.
- Maintain persistent application data.
- Support repeatable deployments and recovery.
- Operate within DreamHost shared hosting restrictions.

---

## 3. Hosting Compatibility

### 3.1 PHP and Laravel

Laravel 13 requires PHP 8.3 or higher.

Equipment Rental targets PHP 8.4 to maintain consistency
between local development and production.

DreamHost supports PHP frameworks that can be installed
without administrative server access.

The following PHP extensions must be verified before deployment.

| Extension | Purpose                             |
| --------- | ----------------------------------- |
| Ctype     | Character classification            |
| cURL      | HTTP requests                       |
| DOM       | Document processing                 |
| Fileinfo  | File identification                 |
| Filter    | Input filtering                     |
| Hash      | Hashing operations                  |
| Mbstring  | Multibyte string processing         |
| OpenSSL   | Encryption                          |
| PCRE      | Regular expressions                 |
| PDO       | Database abstraction                |
| PDO MySQL | MySQL connectivity                  |
| Session   | Session management                  |
| Tokenizer | PHP token processing                |
| XML       | XML processing                      |
| Intl      | Internationalization and formatting |
| BCMath    | Precision arithmetic                |
| Zip       | Archive processing                  |

The final extension requirements must be validated against
the committed Composer lock file.

Both the web server PHP runtime and command-line PHP runtime
must be verified.

### 3.2 MySQL

DreamHost provides MySQL 8 database hosting.

Production database configuration will use credentials and
a database hostname supplied through the DreamHost panel.

Shared database hosting provides restricted administrative
privileges.

All Laravel migrations must be tested against the available
database permissions before production deployment.

### 3.3 React and Vite

React production assets will be compiled before deployment.

The production server will serve compiled HTML, JavaScript,
CSS, and other static assets.

Node.js will remain a development and build dependency.

The production environment will not require a running Vite
development server.

### 3.4 Shared Hosting Restrictions

The application architecture must accommodate the following
hosting restrictions.

- No administrative server access.
- No persistent application background processes.
- No persistent Express application server.
- No persistent Laravel queue workers.
- Restricted database administration privileges.
- Shared server resource limits.

Application features requiring persistent background processing
must be evaluated separately before implementation.

---

## 4. Production Architecture

### 4.1 Target Architecture

The production application will use a single HTTPS origin
for the React frontend and Laravel backend.

```mermaid
flowchart TD
    A[User Browser] --> B[DreamHost HTTPS Web Server]
    B --> C[Compiled React Assets]
    B --> D[Laravel Application]
    D --> E[MySQL 8 Database]
    D --> F[Laravel Storage]
```

The intended request flow is:

1. The browser requests the application over HTTPS.
2. The web server delivers compiled React assets.
3. React sends API requests to Laravel.
4. Laravel validates requests and enforces authorization.
5. Laravel performs the required database operations.
6. Laravel returns JSON responses to React.

### 4.2 Transitional Architecture

During development, Express and Laravel operate concurrently.

The React frontend supports configurable authentication providers
through the `VITE_AUTH_PROVIDER` environment variable.

| Responsibility        | Transitional Backend                     | Target Backend |
| --------------------- | ---------------------------------------- | -------------- |
| Authentication        | Express default, Laravel opt-in          | Laravel        |
| Session management    | Express SQLite and Laravel file sessions | Laravel        |
| Authorization | Laravel gates and policies for all rental routes in Laravel mode | Laravel |
| User management | Native in Laravel mode, also available in direct Express mode | Laravel |
| Equipment management | Native in Laravel mode, also available in direct Express mode | Laravel |
| Loan management | Laravel handles all nine loan operations and the separate equipment history route. | Laravel |
| Database access       | Express and Laravel                      | Laravel        |
| API health monitoring | Express and Laravel                      | Laravel        |

Laravel authentication currently supports:

- Login.
- Logout.
- Current session retrieval.
- Existing bcrypt credential compatibility.
- Active account verification.
- Session regeneration and invalidation.
- CSRF protection.
- Credentialed CORS configuration.
- Login rate limiting.

Express and Laravel maintain independent authentication sessions.

### Equipment management verification

Issue #35 requires no schema change. Release the React form and both compatible handlers together. An older client can omit `preserve_condition` and overwrite a condition recorded during a return. Rebuild changed services before testing.

1. Use the Laravel provider and a disposable item. Check `docker compose exec -T laravel php artisan route:list --path=api/equipment -vv`. Expect five native operations, including the history read. Confirm the staff gate, Sanctum and request validation on each write.
2. In local development, open the staff inventory before running `docker compose stop app`. Keep Vite, Laravel and MySQL running. Reload inventory, create the item (201), edit it (200) and delete it (200). Verify a CSRF cookie request before each write and reload to check persistence.
3. Restore Express with `docker compose up -d --build --no-deps app` even if a check fails. Verify the staff dashboard and equipment history. Use temporary test records to check duplicate asset tags and deletion conflicts for active and returned loans (409).
4. Verify borrower controls are hidden and direct writes with valid CSRF credentials return 403. Use the isolated integration tests to check stale edits after checkout and return. Rehearse the [rollback procedure](adr/0015-native-equipment-management.md#rollback) before release.

### Account management verification

Release the React changes, native account routes, reduced bridge allowlist and Express login compatibility together. No schema change is required. Keep the configured Laravel bcrypt driver and production cost. Use disposable accounts and keep a separate working lead.

1. Inspect `docker compose exec -T laravel php artisan route:list --path=api/users -vv`. Confirm the four actions belong to `UserController`, with web sessions, active-account verification, Sanctum and the staff gate.
2. In Laravel mode, open **Users** as Lab Staff. Stop only the development Express service with `docker compose stop app`. Create, edit, deactivate, reactivate and delete a temporary borrower without history. Reload after each save. Check the six list fields and CSRF initialization before writes. The borrower history panel and staff dashboard should also work with Express offline.
3. Restore Express even after a failed check with `docker compose up -d --build --no-deps app`. Equipment history should work with Express both offline and online. Test login for a Laravel-created account separately in direct Express mode, then return to Laravel mode.
4. Verify borrower denial, staff restrictions, lead-only promotions, self-deletion denial and duplicate-email conflicts. Use a second browser session to check a deactivated account receives 401 on a protected read. Reactivate it and verify the revoked cookie still fails until a fresh login.
5. Use isolated test data for active, overdue and returned loan conflicts. Confirm deactivation keeps each record and the checkout options exclude inactive or promoted accounts. Run the [automated checks](../README.md#sprint-3-account-verification) and review [rollback](adr/0016-native-user-management.md#rollback).

### Equipment checkout verification

Deploy the [native checkout routes](authentication.md#equipment-checkout-api) and the reduced forwarding allowlist together. No new configuration, migration or seed data is required. Use an isolated disposable database for manual writes. A successful loan permanently links its borrower and equipment, even after return.

1. Inspect `docker compose exec -T laravel php artisan route:list --path=api/loans/checkout -vv`. Check both actions, the web session, CSRF middleware, active-account verification, Sanctum and the staff gate.
2. In Laravel mode, open `/checkout-equipment` as Lab Staff and a Department Lead in independent browser sessions. In local development, stop only `app` with `docker compose stop app`. Reload the form directly in each window. Dashboard loan lists should load independently.
3. Confirm options use eligible borrowers, available equipment and the database date plus 14 days. Select the same item in both sessions. Submit once, then submit the stale second form. Expect one 200, one 409 and a single new loan. Check the refreshed options and native inventory. Test a same-day loan, invalid date, inactive target and borrower denial with valid CSRF separately.
4. Restore Express with `docker compose up -d --build --no-deps app` even if a check fails. Confirm the new loan in staff lists and the selected borrower's My Loans. Verify another borrower cannot see it. Return it through Laravel and confirm the new inventory condition, status, checkout options and retained history.
5. Compare results with the [automated checks](../README.md#sprint-3-checkout-verification). Review [rollback](adr/0017-native-equipment-checkout.md#rollback) before release. Never remove real history to undo a test.

### Equipment return verification

Release the [native return route](authentication.md#equipment-return-api), controller, request, services and associated tests together. History retrieval now runs in Laravel. There are no new dependencies, settings or migrations.

1. Run the [return tests](../README.md#sprint-3-return-verification) with disposable data. Confirm the PATCH resolves to `EquipmentReturnController` with the web session, CSRF, active-account check, Sanctum and staff gate.
2. Load **Loans** in independent Laravel staff and lead sessions. Select the same outstanding loan in both. In local development, stop only `app` after loading. Submit Working once. Expect PATCH 200, a refreshed list and an updated overdue count. A stale submission in the second session must return 404. Restore `app` with `docker compose up -d --build --no-deps app` even if a check fails.
3. Reload and confirm the item is available. Check **All**, borrower history and equipment history for the original loan. Confirm it is absent from My Loans, Active and Overdue. Check it out again and ensure the new loan has a distinct ID. Repeat with a damaged item and verify that maintenance prevents checkout.
4. With valid CSRF credentials, a borrower must receive 403 even on their own loan. An invalid token should produce 419. Verify neither changes the records. Check [rollback](adr/0018-native-equipment-returns.md#rollback) and record GitHub Actions separately.

### Borrower loan deployment

Deploy the [native personal read](authentication.md#borrower-loans-api), reduced forwarding allowlist and React bundle together. Preserve the existing provider configuration and shared database. No new packages, environment variables, migrations or seed data are required. The [automated checks](../README.md#sprint-3-borrower-verification) cover disabled forwarding and both client modes. See [ADR 0019](adr/0019-native-borrower-loans.md#verification-and-rollback) for rollback.

Reserve the borrower walkthrough for the consolidated Sprint 3 review. Include independent borrower accounts, home totals, My Loans, a same-day deadline, a past-due item, checkout and return visibility, session expiry and staff denial. In Laravel mode the two borrower views must work with Express unavailable.

### Staff loan deployment

Deploy the [five staff routes](authentication.md#staff-loan-api), query, controller, reduced bridge allowlist and React build together. Verify [route ownership and automated tests](../README.md#sprint-3-staff-loan-verification). Keep the existing schema and provider settings. For the consolidated sprint review, include the staff dashboard and header, filtered lists, borrower history after repeated checkout and return, and both staff roles with Express offline. See [ADR 0020](adr/0020-native-staff-loans.md#rollback) for rollback.

### Equipment history deployment

Release the [native history route](authentication.md#equipment-loan-history-api), staff controller, query and forwarding restriction together. No additional package, secret or migration is needed. Run the [automated history checks](../README.md#sprint-3-equipment-history-verification). Confirm the pull request’s CI results separately.

During the consolidated Sprint 3 review, use both staff roles with Express offline. Check an unused item, repeated loans, a return and the resulting counts. Verify borrower denial on the API and absence of the panel in the borrower view. See [ADR 0021](adr/0021-native-equipment-loan-history.md#rollback) for the application rollback boundary.

### Bridge retirement before production

Track the [18 resource operations](authorization.md#4-resource-permission-matrix) by method and path. Five equipment operations, four account operations and nine loan operations now run in Laravel.

1. On disposable staging records, check the [inventory contract](authentication.md#equipment-inventory-api) with each role. Confirm guest denial, revoked sessions and correct availability after checkout and return. Compare the stored status and condition before and after editing only the location. Repeat the appropriate checks for each migrated operation.
2. Keep the bridge disabled and omit its credentials from production configuration. Confirm no protected operation requires the internal Docker host `app`, a legacy session or a Vite proxy.
3. Use the production Laravel build and test with Express unavailable. Include login, session restoration, My Loans, administrative denials, checkout, return and logout.
4. Retire the nonce table only after all bridge traffic has stopped and the rollback plan no longer depends on it. Keep the original migration history.

Keep `AUTH_BRIDGE_SECRET` and `BRIDGE_TEST_SECRET` out of frontend builds and logs. The development `artisan serve --no-reload` command is specific to local Docker. Use the production web server and PHP entry point described below.

Before switching production traffic, apply the [authorization policies](authorization.md)
to each migrated route and verify the actual read and write operations.
A successful frontend build only confirms that the selected configuration compiles.

The production application must operate independently of the
legacy Express backend and its SQLite session database.

### 4.3 Production Routing

The proposed production routing structure uses the same HTTPS
origin for the compiled React frontend and Laravel backend.

| Route                  | Responsibility                      |
| ---------------------- | ----------------------------------- |
| `/`                    | React application                   |
| `/login`               | React login page                    |
| `/logout`              | React logout interface              |
| `/equipment`           | React equipment interface           |
| `/users`               | React user management interface     |
| `/my-loans`            | React borrower interface            |
| `/api/*`               | Laravel API endpoints               |
| `/api/health`          | Laravel JSON health endpoint        |
| `/sanctum/csrf-cookie` | Laravel Sanctum CSRF initialization |
| `/api/login`           | Laravel authentication              |
| `/api/logout`          | Laravel session invalidation        |
| `/api/session`         | Laravel authentication state        |
| `/up`                  | Laravel framework health endpoint   |
| `/assets/*`            | Compiled frontend assets            |

Production routing must support direct navigation and browser
refreshes on React routes.

API and Sanctum requests must remain under Laravel control.

Unknown API routes must return appropriate API error responses
instead of the React application.

The existing Laravel welcome route must be reconciled with
the React application entry point before deployment.

#### Authentication Routing

| Method | Endpoint               | Expected Behavior              |
| ------ | ---------------------- | ------------------------------ |
| GET    | `/sanctum/csrf-cookie` | Initialize CSRF protection     |
| POST   | `/api/login`           | Authenticate an active account |
| GET    | `/api/session`         | Retrieve authentication state  |
| POST   | `/api/logout`          | Invalidate the current session |

Laravel authentication endpoints are registered through
`backend/routes/web.php` under the `/api` prefix.

The production web server must forward these requests to the
Laravel application while preserving HTTP methods, request
headers, cookies, query strings, and request bodies.

The production routing configuration must ensure that:

- Sanctum requests reach Laravel.
- Authentication requests reach Laravel.
- React history fallback excludes Laravel API routes.
- React history fallback excludes Sanctum routes.
- Compiled frontend assets remain directly accessible.
- Authentication responses retain their original HTTP status codes.
- Authentication cookies and CSRF headers are preserved.

#### Production Authentication Request Flow

```mermaid
sequenceDiagram
    participant Browser as User Browser
    participant React as React Frontend
    participant Web as Production Web Server
    participant Laravel as Laravel Application

    Browser->>React: Submit login credentials
    React->>Web: GET /sanctum/csrf-cookie
    Web->>Laravel: Forward CSRF initialization
    Laravel-->>React: Session and CSRF cookies
    React->>Web: POST /api/login with CSRF token
    Web->>Laravel: Forward authentication request
    Laravel-->>React: Authentication response
    React->>Web: GET /api/session
    Web->>Laravel: Forward session request
    Laravel-->>React: Current authentication state
    React-->>Browser: Display authenticated interface
```

The Vite development proxy is unavailable after the frontend
has been compiled.

Production routing must provide the required Laravel and React
routing behavior independently of the development server.

The final DreamHost routing configuration requires staging
verification before production release.

---

## 5. Production Directory Structure

The Laravel application must reside outside the publicly
accessible document root.

The proposed directory structure is:

```text
equipment-rental/
    app/
    bootstrap/
    config/
    database/
    public/
        assets/
        index.php
        .htaccess
    resources/
    routes/
    storage/
    vendor/
    .env
    artisan
    composer.json
    composer.lock
```

The DreamHost domain must point to the Laravel `public`
directory.

Only files intended for public access may be placed inside
this directory.

The React production entry point and routing configuration
will be finalized during Sprint 4.

### Protected Files and Directories

The following resources must remain inaccessible through
public HTTP requests.

- `.env`
- `.git/`
- `app/`
- `bootstrap/`
- `config/`
- `database/`
- `routes/`
- `storage/` except explicitly published files
- `vendor/`
- `composer.json`
- `composer.lock`
- Database backups
- Application logs

Laravel's public entry point must remain intact.

---

## 6. Environment Configuration

### 6.1 Production Environment Variables

Production credentials must be maintained independently
from local development and automated testing credentials.

The following example documents the intended configuration
for a same-origin HTTPS deployment.

```dotenv
APP_NAME="Equipment Rental"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://example.com

LOG_CHANNEL=stack
LOG_LEVEL=error

DB_CONNECTION=mysql
DB_HOST=production-database-host
DB_PORT=3306
DB_DATABASE=production_database
DB_USERNAME=production_user
DB_PASSWORD=

SANCTUM_STATEFUL_DOMAINS=example.com
CORS_ALLOWED_ORIGINS=https://example.com

BCRYPT_ROUNDS=12

SESSION_DRIVER=file
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_COOKIE=equipment_rental_session
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

CACHE_STORE=file
QUEUE_CONNECTION=sync
```

These values are examples only.

Replace `example.com` and all database placeholders with the
verified production environment configuration.

The application key and database password must be populated
through protected production configuration.

The proposed file-based session and cache configuration requires
verification against the selected hosting environment.

The session lifetime, stored session payload encryption setting,
and bcrypt work factor must be reviewed before production release.

Production secrets must never be committed to Git.

#### Authentication Environment Requirements

| Variable                   | Production Requirement                             |
| -------------------------- | -------------------------------------------------- |
| `APP_URL`                  | Verified HTTPS application URL                     |
| `APP_DEBUG`                | Disabled                                           |
| `SANCTUM_STATEFUL_DOMAINS` | Approved first-party frontend domains              |
| `CORS_ALLOWED_ORIGINS`     | Explicit trusted HTTPS origins                     |
| `BCRYPT_ROUNDS`            | Reviewed password hashing work factor              |
| `SESSION_DRIVER`           | Verified production session storage                |
| `SESSION_LIFETIME`         | Approved idle session lifetime                     |
| `SESSION_ENCRYPT`          | Reviewed stored session encryption policy          |
| `SESSION_COOKIE`           | Dedicated Laravel session cookie name              |
| `SESSION_PATH`             | Appropriate application cookie path                |
| `SESSION_DOMAIN`           | Appropriate production cookie scope                |
| `SESSION_SECURE_COOKIE`    | Enabled                                            |
| `SESSION_HTTP_ONLY`        | Enabled                                            |
| `SESSION_SAME_SITE`        | Reviewed SameSite policy                           |
| `CACHE_STORE`              | Verified production cache and rate limiter storage |

Local development domains, development ports, and testing
database credentials must be excluded from active production
configuration.

### 6.2 Application Encryption Key

A unique Laravel application encryption key must be generated
during initial production configuration.

The production key must be:

- Stored securely.
- Excluded from version control.
- Preserved between deployments.
- Included in secure recovery planning.

Unplanned key replacement can invalidate encrypted application
data and existing sessions.

### 6.3 Frontend Environment Variables

The frontend must use production-compatible API endpoints.

The intended configuration following completion of the Laravel
backend migration is:

```dotenv
VITE_LARAVEL_API_URL=/api
VITE_AUTH_PROVIDER=laravel
```

The production frontend must be compiled using Laravel
authentication after the remaining backend migration and
authorization requirements have been satisfied.

Authentication provider selection is incorporated into the
compiled frontend assets through Vite.

Changing the authentication provider for an existing production
build requires rebuilding and redeploying the frontend.

Production frontend builds must exclude runtime dependencies
on local development addresses and the legacy Express server.

Variables exposed through Vite must never contain secrets.

### 6.4 Authentication Session Configuration

Laravel authentication uses server-side session storage.

The proposed production configuration uses the dedicated
`equipment_rental_session` cookie.

Production session configuration must provide:

- HTTPS-only session cookie transmission.
- HTTP-only authentication session cookies.
- An appropriate SameSite policy.
- An appropriate cookie domain and path.
- A reviewed session expiration policy.
- Protected server-side session storage.
- Session identifier regeneration following successful login.
- Session invalidation during logout.
- CSRF token regeneration during logout.

Session cookie encryption and stored session payload encryption
are separate configuration controls.

The production storage configuration must protect session
records from unauthorized access.

If file-based sessions are retained, verify the availability,
permissions, persistence, cleanup behavior, and storage limits
of the hosting environment.

If database-backed sessions are introduced, review and apply
the required schema changes through the Laravel migration
process.

### 6.5 Sanctum and CORS Configuration

Laravel Sanctum supports first-party SPA authentication and
CSRF initialization.

Production configuration must identify the intended frontend
domains through `SANCTUM_STATEFUL_DOMAINS`.

Trusted cross-origin frontend locations must be explicitly
configured through `CORS_ALLOWED_ORIGINS`.

For the proposed same-origin production architecture:

| Configuration            | Example Value          |
| ------------------------ | ---------------------- |
| Application URL          | `https://example.com`  |
| Sanctum stateful domain  | `example.com`          |
| Trusted frontend origin  | `https://example.com`  |
| Laravel API base path    | `/api`                 |
| CSRF initialization path | `/sanctum/csrf-cookie` |

Additional domains and subdomains must be evaluated individually
before being included in trusted configuration.

Wildcard credentialed origins must not be introduced.

Production authentication must be verified using the actual
public hostname and HTTPS configuration.

### 6.6 Authentication Rate Limiting

Laravel authentication currently applies two login rate limits.

| Limit                    | Maximum Requests | Window     |
| ------------------------ | ---------------: | ---------- |
| IP address               |               30 | One minute |
| Email and IP combination |                5 | One minute |

The production cache store must reliably support authentication
rate limiting.

Verify cache permissions, persistence, expiration behavior, and
storage availability before release.

If a reverse proxy or CDN is introduced, verify trusted proxy
configuration and client IP identification before relying on
IP-based authentication rate limiting.

---

## 7. Frontend Build Process

React production assets are generated from the repository root.

### 7.1 Transitional Build Verification

During the backend migration, both authentication provider
configurations must compile successfully.

```bash
npm ci
npm run lint
VITE_AUTH_PROVIDER=express npm run build
VITE_AUTH_PROVIDER=laravel npm run build
```

These commands use Git Bash environment variable syntax.

The two builds verify frontend compatibility with both
authentication providers.

Each build generates frontend assets in the configured output
directory. Running the second build may replace the output
generated by the first build.

### 7.2 Laravel Production Build

Following completion of the Laravel backend migration, generate
the intended production frontend using the verified production
environment configuration.

```bash
npm ci
npm run lint
VITE_AUTH_PROVIDER=laravel VITE_LARAVEL_API_URL=/api npm run build
```

Vite generates the production build inside:

```text
dist/
```

Only the verified release build should be published to the
production environment.

### 7.3 Production Build Verification

Verification includes:

- Successful compilation.
- Laravel authentication provider selection.
- Correct production API configuration.
- Correct asset references.
- Working client-side navigation.
- Working browser refreshes.
- Successful Sanctum CSRF initialization.
- Successful login and logout.
- Authentication state restoration.
- Absence of development-only health checks.
- Absence of localhost API dependencies.
- Absence of runtime dependencies on the legacy Express server.
- Absence of private credentials in compiled frontend assets.

Successful compilation alone does not establish runtime
authentication compatibility.

Authentication and session behavior must also be verified
through the deployed staging application.

The deployment process must preserve Laravel's public entry
point and web server configuration when publishing frontend
assets.

---

## 8. Backend Dependencies

Laravel dependencies are managed through Composer.

Production dependency installation must use the committed
Composer lock file.

The intended installation command is:

```bash
composer install --no-dev --optimize-autoloader --no-interaction
```

Production platform requirements must subsequently be verified.

```bash
composer check-platform-reqs --no-dev
```

Dependency updates must be performed and tested in development
before deployment.

The production server must never be used to introduce untested
dependency upgrades.

---

## 9. Database Deployment

### 9.1 Database Isolation

Development, automated testing, staging, and production must
use independent databases.

| Environment       | Database                      |
| ----------------- | ----------------------------- |
| Development       | equipment_checkout            |
| Automated testing | equipment_rental_test         |
| Staging           | Dedicated staging database    |
| Production        | Dedicated production database |

Production database credentials must never be used by automated
tests.

### 9.2 Database Migrations

Laravel migrations manage application schema changes following
successful baseline registration.

The Laravel baseline supports fresh installation and adoption
of compatible existing Express database schemas.

The existing user schema supports authentication. Story 6 adds a separate migration for `auth_bridge_nonces`. Review its status alongside the baseline when preparing a release. A Laravel-only installation does not need a live bridge secret.

Existing user identifiers, account roles, account activation
states, password hashes, and historical loan relationships
must be preserved.

Existing compatible bcrypt credentials do not require mandatory
password resets or bulk password conversion.

Before production migrations are executed:

1. Confirm a database backup exists.
2. Verify the backup can be restored.
3. Review pending migrations.
4. Test migrations in staging.
5. Verify application compatibility.
6. Establish a recovery procedure.

#### Authentication Data Verification

Before approving production database adoption:

1. Restore a verified database backup into an isolated environment.
2. Compare existing application records and historical migration ledgers.
3. Apply the Laravel baseline to the restored database.
4. Verify unchanged application records and relationships.
5. Confirm repeated migration execution preserves existing records.
6. Verify authentication using approved existing accounts.
7. Verify inactive account rejection and current role retrieval.
8. Investigate unexpected credential or account modifications.

Complete unchanged-record comparisons before authentication
testing that may trigger legitimate password rehashing.

The authentication implementation normalizes compatible legacy
bcrypt prefixes in memory during credential verification.

Normal password rehashing behavior may apply when a stored
password hash requires rehashing.

See the [Database Migration Guide](database-migration.md)
for preservation and recovery procedures.

### 9.3 Prohibited Production Operations

The following development operations must never be executed
against production databases.

- Database reset scripts.
- Destructive development seed scripts.
- Laravel demonstration data seeders.
- Historical Express demonstration seeders.
- Development authentication account provisioning.
- Shared demonstration password provisioning.
- Automated test suites.
- `php artisan migrate:fresh`
- `php artisan migrate:refresh`
- `php artisan db:wipe`

Production data must be preserved throughout application
updates.

See the [Database Migration Guide](database-migration.md)
for additional information.

---

## 10. File Permissions

Laravel requires write access to the following directories.

```text
storage/
bootstrap/cache/
```

Production permissions must follow the principle of least
privilege.

Application source files must remain protected against
unnecessary modification.

World-writable permissions must be avoided.

Directory ownership and permissions must be verified against
the DreamHost account configuration.

### Authentication Storage Permissions

When file-based sessions and cache storage are used, verify
the following Laravel runtime directories relative to the
Laravel application root:

```text
storage/framework/sessions/
storage/framework/cache/
storage/framework/cache/data/
storage/logs/
bootstrap/cache/
```

Authentication storage verification must confirm:

- The PHP application can create and update session records.
- Session records remain inaccessible through public URLs.
- The application can read and update authentication rate limits.
- Cache expiration operates correctly.
- Existing session storage is handled appropriately during releases.
- Storage ownership and permissions follow least-privilege requirements.
- Authentication credentials and session identifiers are excluded from logs.

Production session and cache directories must not be replaced
with development or automated testing data during deployment.

Hosting storage quotas, file limits, and cleanup behavior
must be evaluated before selecting the final production
session and cache configuration.

---

## 11. Security Requirements

Production deployment requires the following security controls.

### Application Security

- Disable Laravel debug mode.
- Enforce HTTPS.
- Protect environment configuration.
- Validate incoming requests.
- Enforce server-side authorization.
- Protect authenticated sessions.
- Enable appropriate CSRF protection.
- Restrict cross-origin requests.
- Prevent sensitive information disclosure.
- Apply appropriate authentication rate limiting.

### Authentication Security

Production Laravel authentication requires verification of
the following controls:

- Secure HTTPS authentication requests.
- Explicit trusted frontend origins.
- Explicit Sanctum stateful domains.
- HTTP-only authentication session cookies.
- Secure authentication session cookies.
- Appropriate SameSite configuration.
- Protected server-side session storage.
- Session identifier regeneration after successful login.
- Session invalidation during logout.
- Session expiration enforcement.
- Inactive account rejection.
- Account revocation enforcement.
- Generic invalid credential responses.
- Authentication request validation.
- Approved authentication response attributes.
- Password hash exclusion from API responses.
- Credential and IP-based login rate limiting.
- Server-side authorization of protected resources.
- Protection against cached authentication responses.

Authentication and authorization controls must be verified
independently of frontend navigation restrictions.

### CSRF Protection

The production frontend must initialize CSRF protection
through `/sanctum/csrf-cookie` before submitting state-changing
Laravel requests.

The frontend must submit the URL-decoded `XSRF-TOKEN`
cookie value through the `X-XSRF-TOKEN` request header.

The authentication session cookie must remain HTTP-only.

The production web server must preserve authentication cookies
and CSRF request headers.

Login and logout endpoints must reject requests that fail
CSRF validation.

Authentication routes must not be exempted from CSRF
protection to resolve deployment configuration problems.

### Authentication Response and Cache Protection

Authentication responses must exclude sensitive account
attributes and stored password hashes.

Session retrieval responses must retain their
`Cache-Control: no-store` behavior.

If a CDN, reverse proxy, or server-side caching layer is
introduced, verify that authentication, session, and CSRF
responses are excluded from shared caching.

Authentication credentials, session cookies, CSRF tokens,
and private application keys must be excluded from application
diagnostics and deployment logs.

### Database Security

- Use dedicated production credentials.
- Restrict database privileges.
- Protect database backups.
- Use parameterized database operations.
- Prevent unauthorized database access.

### Repository Security

- Preserve branch protection rules.
- Require successful automated checks.
- Exclude production secrets from Git.
- Review deployment changes before release.

---

## 12. Continuous Integration

GitHub Actions currently validates the application through
independent automated testing jobs.

| Job            | Responsibility                              |
| -------------- | ------------------------------------------- |
| `test`         | Express, React, and JavaScript verification |
| `laravel_test` | Laravel and isolated MySQL verification     |

The Node.js and React verification job includes:

- Existing Express regression testing.
- Frontend utility regression testing.
- Authentication provider regression testing.
- Sanctum client regression testing.
- Authentication service regression testing.
- Authentication error handling and Vitest component tests.
- ESLint verification.
- Express authentication frontend build verification.
- Laravel authentication frontend build verification.

The Laravel verification job includes:

- Application and database connectivity verification.
- Database baseline verification.
- Eloquent model and relationship testing.
- Development seeder and data preservation testing.
- Existing bcrypt credential compatibility testing.
- Authentication functionality testing.
- Authentication security testing.

Authentication regression testing uses the existing isolated
testing infrastructure.

The dedicated `bridge-test` profile is separate from these jobs. Record the commit and results of local integration runs, then verify the required GitHub Actions checks on the PR.

Successful CI execution is a release prerequisite.

CI verification does not establish DreamHost hosting
compatibility, production routing correctness, or production
authentication readiness.

Both jobs must satisfy applicable repository protection
requirements.

Production deployment automation has not yet been implemented.

Deployment automation will be evaluated during Sprint 4.

The initial deployment procedure may use a controlled manual
release process until automated deployment has been verified.

---

## 13. Predeployment Verification

### Hosting Environment

- [ ] Confirm DreamHost hosting plan compatibility.
- [ ] Confirm domain configuration.
- [ ] Confirm custom document root configuration.
- [ ] Verify SSH shell access.
- [ ] Verify PHP 8.4 web server availability.
- [ ] Verify PHP 8.4 command-line availability.
- [ ] Verify required PHP extensions.
- [ ] Verify Composer availability.
- [ ] Verify MySQL connectivity.
- [ ] Verify database privileges.
- [ ] Verify writable Laravel directories.
- [ ] Verify HTTPS certificate configuration.

### Application Readiness

- [ ] Complete Express backend migration.
- [x] Implement Laravel session-based authentication.
- [x] Verify existing bcrypt credential compatibility in isolated testing.
- [x] Verify Laravel authentication in isolated development environments.
- [x] Verify Laravel role gates, policies and borrower isolation in local automated tests.
- [ ] Verify all rental operations with the bridge disabled and Express offline.
- [ ] Apply `auth.active` and the relevant policy to each migrated resource route.
- [ ] Check the deployed route inventory and ensure test routes are absent.
- [ ] Verify the permission matrix against the real application handlers in staging.
- [ ] Complete database migration.
- [ ] Complete production frontend configuration.
- [ ] Remove development-only functionality.
- [ ] Verify application routing.
- [ ] Verify production dependency installation.
- [ ] Verify production environment configuration.

### Authentication Readiness

- [ ] Configure the production application URL.
- [ ] Verify the production Laravel application key.
- [ ] Verify HTTPS enforcement.
- [ ] Disable application debugging.
- [ ] Configure trusted Sanctum stateful domains.
- [ ] Configure trusted CORS origins.
- [ ] Verify credentialed authentication requests.
- [ ] Verify production session storage.
- [ ] Verify production cache storage.
- [ ] Verify authentication rate limiting.
- [ ] Enable secure authentication cookies.
- [ ] Verify HTTP-only session cookies.
- [ ] Verify SameSite and cookie domain configuration.
- [ ] Verify CSRF initialization through production routing in staging.
- [ ] Verify login, logout, and current session retrieval.
- [ ] Verify session expiration and invalidation.
- [ ] Verify inactive account rejection.
- [ ] Verify account revocation across protected resources.
- [ ] Verify authentication response attribute restrictions.
- [ ] Verify existing credentials against the adopted staging database.
- [ ] Verify role-based authorization and resource ownership restrictions.
- [ ] Verify authentication responses are excluded from shared caching.
- [ ] Compile and verify the Laravel production frontend.
- [ ] Confirm production functionality is independent of Express.

Local implementation and isolated authentication verification
do not establish production authentication readiness.

### Release Readiness

- [ ] Complete automated testing.
- [ ] Complete staging verification.
- [ ] Review security configuration.
- [ ] Create production backups.
- [ ] Verify recovery procedures.
- [ ] Confirm release approval.
- [ ] Confirm release version.

---

## 14. Postdeployment Verification

The following application functionality must be verified
after deployment.

| Verification            | Expected Result                     |
| ----------------------- | ----------------------------------- |
| Application homepage    | React loads successfully            |
| Laravel health endpoint | HTTP 200                            |
| API health endpoint     | Valid JSON response                 |
| Database connectivity   | Successful database query           |
| Authentication          | Valid users can log in              |
| Authorization           | Restricted actions remain protected |
| Equipment management    | Authorized operations succeed       |
| Equipment checkout      | Loan records are created correctly  |
| Equipment check-in      | Loan records are updated correctly  |
| Borrower history        | Correct user-specific records       |
| Session persistence     | Sessions remain functional          |
| Browser refresh         | React routes load correctly         |
| HTTPS                   | Secure connection established       |
| Environment protection  | Sensitive files remain inaccessible |

The API health endpoint alone does not establish database
connectivity.

Database connectivity must be verified independently.

### Authentication Endpoint Verification

Verify the deployed authentication endpoints through the
production HTTPS origin.

| Method | Endpoint               | Expected Result                            |
| ------ | ---------------------- | ------------------------------------------ |
| GET    | `/sanctum/csrf-cookie` | HTTP 204 and required cookies              |
| POST   | `/api/login`           | HTTP 200 for approved active credentials   |
| GET    | `/api/session`         | HTTP 200 with current authentication state |
| POST   | `/api/logout`          | HTTP 200 and session invalidation          |

Verify that the deployed frontend communicates with Laravel
without requiring the Vite development proxy or Express server.

### Authentication Browser Verification

Using an approved release verification account:

1. Open the application through the production HTTPS hostname.
2. Confirm that the React application loads successfully.
3. Confirm that CSRF initialization succeeds.
4. Authenticate using approved credentials.
5. Verify the authenticated account identity and role.
6. Refresh the browser and confirm session persistence.
7. Verify access to authorized application functionality.
8. Log out and confirm authenticated access is removed.
9. Refresh the browser and confirm the session remains unauthenticated.

### Authentication Security Verification

The following scenarios must be verified in staging before
production release:

| Scenario                      | Expected Result                |
| ----------------------------- | ------------------------------ |
| Invalid login request         | HTTP 400                       |
| Invalid credentials           | HTTP 401                       |
| Inactive account              | Authentication rejected        |
| Invalid CSRF token            | HTTP 419                       |
| Excessive login requests      | HTTP 429                       |
| Expired session               | Unauthenticated state          |
| Invalid session cookie        | Unauthenticated state          |
| Account deactivation          | Authenticated access revoked   |
| Unauthorized resource request | Access rejected                |
| Password hash disclosure      | No stored credentials returned |

Verify session cookie security attributes using browser
developer tools.

Verify that authentication responses do not expose sensitive
attributes or become publicly cached.

Rate limit exhaustion, account deactivation, session corruption,
and other disruptive verification scenarios should use isolated
staging accounts and environments.

Automated development and database test suites must never
be executed against production databases.

### Resource authorization verification in staging

Use isolated staging accounts for two borrowers, a Lab Staff member and a Department Lead. Use a separate staging database with representative active, overdue and returned loans. Confirm the target environment before testing changes.

1. From the deployed Laravel directory, inspect `php artisan route:list -vv`. For inventory, confirm session startup, `auth.active`, Sanctum and route binding in that order. Verify `viewAny` in the controller with an authorization test.
2. Check a protected read as a guest. Expect 401. A guest checking `GET /api/session` should receive 200 with a signed-out state. Repeat the protected read with a valid session and insufficient permissions to verify 403.
3. As each borrower, verify that My Loans shows only that account's outstanding items. Confirm that returned items, other borrowers' details and administrative notes stay private. Both staff roles must use the staff loan views.
4. Exercise a permitted and a denied write for each staff role using valid CSRF credentials. Verify the stored result. Lab Staff may edit borrowers but cannot promote them. No user may delete their own account. Test a CSRF failure separately so a 419 cannot be mistaken for an authorization denial.
5. Change an account's role during an active session and check the next protected request. Deactivate the account and confirm that the session is revoked. Reactivation must leave that revoked session invalid.
6. Check the remaining operations against the [18-operation matrix](authorization.md#4-resource-permission-matrix). Record the route, role, expected status, actual status and data changes without session cookies or private account details.

If a restricted operation succeeds or another borrower's information appears, stop the rollout and investigate before switching providers. Use the rollback procedure below if a release is already active.

---

## 15. Backup and Recovery

Production backups must include:

- Application database.
- Required persistent application files.
- Uploaded user content, where applicable.
- Secure environment configuration.
- Laravel application encryption key.
- Previous stable application release.

Backups must be stored securely outside the public document
root.

Recovery procedures must be tested before production release.

---

## 16. Rollback Strategy

Every production release must have an established rollback
procedure.

If a deployment introduces a critical application failure:

1. Restrict application access when necessary.
2. Identify the failed release.
3. Evaluate database schema compatibility with the previous release.
4. Evaluate authentication, session, and environment compatibility.
5. Determine whether database recovery is necessary.
6. Perform verified database recovery only when required.
7. Restore the previous compatible application release.
8. Verify application configuration.
9. Verify authentication, authorization, and application functionality.
10. Document the failure and corrective actions.

Database rollback must account for production data created
after deployment.

Application rollback must never automatically trigger
destructive database operations.

### Authentication Rollback Requirements

Authentication recovery must account for compatibility between
the deployed frontend, Laravel backend, application database,
session storage, cache configuration, and application key.

The authentication rollback procedure consists of the following steps:

1. Identify the affected authentication components.
2. Confirm compatibility with the current database schema.
3. Confirm compatibility with existing password hashes.
4. Verify the intended authentication provider configuration.
5. Preserve the existing application encryption key.
6. Assess whether existing authentication sessions remain compatible.
7. Determine whether session invalidation is required.
8. Restore compatible frontend and backend release artifacts.
9. Verify login, logout, session retrieval, and resource authorization.

A frontend configured for Express authentication must not be
deployed unless the corresponding Express infrastructure,
session storage, and application compatibility have been
explicitly verified.

Changing the frontend authentication provider alone does not
constitute a complete application rollback.

If a release introduces an authentication security failure,
evaluate affected sessions and invalidate them when necessary
before restoring normal application access.

Authentication recovery must preserve application records,
existing user identifiers, historical loan relationships, and
compatible account credentials.

Application keys must not be regenerated as a routine rollback
operation.

---

## 17. Deployment Roadmap

| Sprint   | Deployment Responsibility                         |
| -------- | ------------------------------------------------- |
| Sprint 1 | Establish architecture and hosting requirements   |
| Sprint 2 | Implement database, authentication and authorization foundations |
| Sprint 3 | Complete application migration                    |
| Sprint 4 | Harden, verify, and deploy the application        |

Production deployment remains deferred until the required
migration and verification activities are complete.

---

## 18. Related Documentation

- [Project README](../README.md)
- [System Architecture](architecture.md)
- [Authentication and API Reference](authentication.md)
- [Role-Based Authorization](authorization.md)
- [ADR 0012 — Laravel Role-Based Authorization](adr/0012-laravel-role-based-authorization.md)
- [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](adr/0013-react-laravel-authentication-integration.md)
- [Database Migration Guide](database-migration.md)
- [Laravel Backend Migration](adr/0005-laravel-backend-migration.md)
- [Transitional Backend Architecture](adr/0006-transitional-backend-architecture.md)
- [Docker Development Environment](adr/0007-docker-development-environment.md)
- [Isolated MySQL Testing](adr/0008-isolated-mysql-testing.md)
- [Laravel Continuous Integration](adr/0009-laravel-continuous-integration.md)
- [DreamHost Production Hosting](adr/0010-dreamhost-production-hosting.md)

## 19. External References

- [Laravel Deployment Documentation](https://laravel.com/docs/13.x/deployment)
- [DreamHost Supported Technologies](https://help.dreamhost.com/hc/en-us/articles/217141627-Supported-and-unsupported-technologies)
- [DreamHost PHP Command Line](https://help.dreamhost.com/hc/en-us/articles/214202238-Command-line-PHP-overview)
- [DreamHost MySQL Overview](https://help.dreamhost.com/hc/en-us/articles/215099117-MySQL-overview)
- [DreamHost Persistent Processes](https://help.dreamhost.com/hc/en-us/articles/214869648-Persistent-processes)
- [DreamHost Web Directory Configuration](https://help.dreamhost.com/hc/en-us/articles/360041534491-Changing-the-web-directory-assigned-to-a-domain)
