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

| Responsibility        | Transitional Backend | Target Backend |
| --------------------- | -------------------- | -------------- |
| Authentication        | Express              | Laravel        |
| Authorization         | Express              | Laravel        |
| User management       | Express              | Laravel        |
| Equipment management  | Express              | Laravel        |
| Loan management       | Express              | Laravel        |
| Database access       | Express and Laravel  | Laravel        |
| API health monitoring | Express and Laravel  | Laravel        |

Production deployment requires completion of the remaining
Express functionality migration.

### 4.3 Production Routing

The proposed production routing structure is:

| Route         | Responsibility                    |
| ------------- | --------------------------------- |
| `/`           | React application                 |
| `/login`      | React login page                  |
| `/equipment`  | React equipment interface         |
| `/users`      | React user management interface   |
| `/my-loans`   | React borrower interface          |
| `/api/*`      | Laravel API endpoints             |
| `/api/health` | Laravel JSON health endpoint      |
| `/up`         | Laravel framework health endpoint |
| `/assets/*`   | Compiled frontend assets          |

Production routing must support direct navigation and browser
refreshes on React routes.

API requests must remain under Laravel control.

Unknown API routes must return appropriate API error responses
instead of the React application.

The existing Laravel welcome route must be reconciled with
the React application entry point before deployment.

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

The following example documents the intended configuration.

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

SESSION_DRIVER=file
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

CACHE_STORE=file
QUEUE_CONNECTION=sync
```

These values are examples only.

Production secrets must never be committed to Git.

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

The intended Laravel API base path is:

```dotenv
VITE_LARAVEL_API_URL=/api
```

Production frontend builds must exclude dependencies on local
development addresses and the legacy Express server.

Variables exposed through Vite must never contain secrets.

---

## 7. Frontend Build Process

React production assets will be generated from the repository
root.

```bash
npm ci
npm run lint
npm run build
```

Vite generates the production build inside:

```text
dist/
```

The build must be verified before deployment.

Verification includes:

- Successful compilation.
- Correct production API configuration.
- Correct asset references.
- Working client-side navigation.
- Working browser refreshes.
- Absence of development-only health checks.
- Absence of localhost API dependencies.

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

Laravel migrations will become the authoritative database
schema management mechanism following migration.

Before production migrations are executed:

1. Confirm a database backup exists.
2. Verify the backup can be restored.
3. Review pending migrations.
4. Test migrations in staging.
5. Verify application compatibility.
6. Establish a recovery procedure.

### 9.3 Prohibited Production Operations

The following development operations must never be executed
against production databases.

- Database reset scripts.
- Destructive development seed scripts.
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
- [ ] Complete Laravel authentication.
- [ ] Complete Laravel authorization.
- [ ] Complete database migration.
- [ ] Complete production frontend configuration.
- [ ] Remove development-only functionality.
- [ ] Verify application routing.
- [ ] Verify production dependency installation.
- [ ] Verify production environment configuration.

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
3. Restore the previous compatible application release.
4. Evaluate database schema compatibility.
5. Perform database recovery only when necessary.
6. Verify application configuration.
7. Verify application functionality.
8. Document the failure and corrective actions.

Database rollback must account for production data created
after deployment.

Application rollback must never automatically trigger
destructive database operations.

---

## 17. Deployment Roadmap

| Sprint   | Deployment Responsibility                         |
| -------- | ------------------------------------------------- |
| Sprint 1 | Establish architecture and hosting requirements   |
| Sprint 2 | Implement database and authentication foundations |
| Sprint 3 | Complete application migration                    |
| Sprint 4 | Harden, verify, and deploy the application        |

Production deployment remains deferred until the required
migration and verification activities are complete.

---

## 18. Related Documentation

- [Project README](../README.md)
- [System Architecture](architecture.md)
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
