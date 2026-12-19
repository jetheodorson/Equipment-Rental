# Equipment Rental

[![CI](https://github.com/jetheodorson/Equipment-Rental/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/jetheodorson/Equipment-Rental/actions/workflows/ci.yml)

Equipment Rental is a full-stack web application designed to simplify equipment inventory management, availability tracking, checkouts, returns, and rental history through a centralized, role-based management system.

The application provides an organized platform for managing equipment and user accounts while maintaining accurate records throughout the equipment rental lifecycle.

Equipment Rental is independently developed and maintained by [James Theodorson](https://github.com/jetheodorson).

## Project Status

**Active Development — Laravel Migration**

The application is undergoing an incremental backend migration from Node.js and Express to PHP and Laravel while retaining the React frontend and MySQL database.

The existing Express backend remains operational throughout the transition to preserve application functionality.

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
- Laravel provides the foundation for the replacement backend.
- MySQL stores persistent application records.
- Docker Compose manages local backend and database services.
- GitHub Actions performs automated verification.

### Target Architecture

Following completion of the backend migration, Laravel will assume responsibility for application business logic, authentication, authorization, database management, and API endpoints.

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

Create the Express and Docker Compose environment file:

```bash
cp .env.example .env
```

Create the Laravel environment file:

```bash
cp backend/.env.example backend/.env
```

These commands are intended for initial installation. Do not overwrite existing environment files.

### 4. Install Laravel Dependencies

```bash
cd backend
composer install
php artisan key:generate
cd ..
```

The generated application key must remain private.

### 5. Start Docker Services

Start Docker Desktop and wait for the Docker engine to become available.

From the repository root, run:

```bash
docker compose up -d --build app laravel
```

Verify container status:

```bash
docker compose ps
```

Docker Compose starts the Express backend, Laravel backend, and MySQL database.

The existing Express service automatically executes pending SQL migrations during startup.

Laravel database migrations are not automatically executed.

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

For a new local development database, demonstration accounts and equipment records can be created using:

```bash
docker compose exec -e NODE_ENV=development app npm run seed
```

The Express application container uses `NODE_ENV=production` by default. The command temporarily overrides this value for local database seeding.

Database seeding is intended for initial development environment setup.

Allow the Express startup migrations to complete successfully before executing the seed command.

Existing development databases containing application records should be reviewed before re-running seed scripts to prevent duplicate records or unintended changes.

Never execute development seed commands against a production database.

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

The following accounts are available after successfully seeding the local development database.

| Role      | Email                 | Password |
| --------- | --------------------- | -------- |
| Borrower  | borrower1@example.com | password |
| Lab Staff | staff@example.com     | password |

These accounts are exclusively intended for local development and demonstration purposes.

## Docker Services

| Service        | Responsibility                     | Host Port     |
| -------------- | ---------------------------------- | ------------- |
| `app`          | Express application                | 3000          |
| `laravel`      | Laravel application                | 8000          |
| `db`           | Development MySQL database         | 3306          |
| `db_test`      | Temporary Laravel testing database | Internal only |
| `laravel_test` | Laravel automated testing          | Internal only |
| `test`         | Existing Express automated testing | Internal only |

### Persistent Volumes

| Volume           | Purpose                                  |
| ---------------- | ---------------------------------------- |
| `mysql_data`     | Persistent development database storage  |
| `laravel_vendor` | Container-specific Composer dependencies |

The Laravel testing database uses temporary memory-backed storage to separate test data from persistent development data.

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

### Starting the Testing Database

```bash
docker compose up -d --wait db_test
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

### Laravel Testing

Laravel uses PHPUnit and a dedicated Docker testing environment.

The testing service connects to an isolated MySQL database named `equipment_rental_test`.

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

Current Laravel automated testing covers:

- Application environment verification.
- Database configuration isolation.
- MySQL database connectivity.
- Read-only database queries.
- Laravel application availability.
- Laravel health-check availability.
- API response content type.
- API JSON response structure.

### Express Testing

The existing Express application uses Jest and Supertest.

GitHub Actions executes Express tests against a temporary MySQL service using sequential test execution.

The existing local Express testing container currently shares the development database configuration. Database-modifying Express tests should be executed against an isolated database.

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
- Execute existing SQL migrations.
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
│   ├── database/          Laravel migrations, factories, and seeders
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
├── seed/                  Development demonstration data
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

Equipment Rental uses MySQL 8 for persistent application data.

Both application backends currently connect to the existing `equipment_checkout` development database.

### Existing Database Tables

| Table               | Purpose                               |
| ------------------- | ------------------------------------- |
| `app_setup`         | Application initialization data       |
| `equipment`         | Equipment inventory                   |
| `loans`             | Equipment checkout and return records |
| `schema_migrations` | Existing SQL migration tracking       |
| `users`             | User accounts and roles               |

Laravel database schema management and Eloquent model development are planned for Sprint 2.

Existing application data and database relationships must be preserved throughout the migration.

See the [Database Migration Strategy](docs/database-migration.md) for additional information.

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

- Transition database management to Laravel.
- Implement Eloquent models and relationships.
- Migrate authentication functionality.
- Implement role-based authorization.
- Preserve existing database records.
- Verify authentication and database security.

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
