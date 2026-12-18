# Equipment Checkout

[![CI](https://github.com/PixelatedCodingAdventures/CIS-272/actions/workflows/ci.yml/badge.svg)](https://github.com/PixelatedCodingAdventures/CIS-272/actions/workflows/ci.yml)

Equipment Checkout is a full-stack web application designed for educational institutions to manage equipment inventory, borrowing, and returns. Lab staff and department leads can manage equipment and user accounts, while borrowers can browse available equipment and track their personal loans.

Developed for CIS 272 – Agile Software Development at Spokane Community College.

## Screenshots

### Equipment Inventory

![Equipment Inventory](docs/screenshots/05-equipment-list.png)

### Equipment Checkout

![Equipment Checkout](docs/screenshots/14-default-return-date.png)

### My Loans

![My Loans](docs/screenshots/24-my-loans.png)

## Live Application

**Website:** https://www.equipmentcheckout.online

**Health Check:** https://www.equipmentcheckout.online/health

### Demo Accounts

| Role      | Email                 | Password |
| --------- | --------------------- | -------- |
| Borrower  | borrower1@example.com | password |
| Lab Staff | staff@example.com     | password |

These accounts are provided for demonstration purposes only.
Please use test data and avoid unnecessary changes to existing records.

## Features by Role

### Borrower

- Browse and search equipment inventory.
- View equipment availability and details.
- View personal active and overdue loans.
- Review checkout dates, due dates, and loan statuses.

### Lab Staff

- View dashboard statistics and overdue loan notifications.
- Search, filter, and manage equipment inventory.
- Process equipment checkouts and returns.
- Record return conditions and notes.
- View active, overdue, and historical loans.
- Manage borrower accounts and review borrowing history.

### Department Lead

- Access Lab Staff functionality.
- Create, edit, and delete eligible staff accounts.
- Assign and manage staff roles.
- Oversee equipment inventory and administrative operations.

Account status and role permissions are verified on each authenticated API request. Users cannot delete their own accounts.

## Quick Start

### Prerequisites

The Equipment Rental application is transitioning from Node.js/Express to PHP/Laravel while retaining the existing React frontend and MySQL database.

#### Development Environment

| Tool               | Version / Requirement             |
| ------------------ | --------------------------------- |
| IDE                | Visual Studio Code                |
| Terminal           | Git Bash                          |
| Git                | Installed and configured          |
| PHP                | 8.4.x                             |
| Composer           | 2.x                               |
| Laravel Framework  | 13.x (planned)                    |
| Node.js            | 24.x development baseline         |
| npm                | 11.x development baseline         |
| Database           | MySQL 8.0                         |
| Containers         | Docker Desktop and Docker Compose |
| Production Hosting | DreamHost (planned)               |

#### Required PHP Extensions

- BCMath
- Ctype
- cURL
- DOM
- Fileinfo
- Mbstring
- OpenSSL
- PCRE
- PDO
- PDO MySQL
- Session
- Tokenizer
- XML
- ZIP

#### Verify Development Environment

Run the following commands in Git Bash:

```bash
php -v
composer --version
laravel --version
node -v
npm -v
php --ini
php -m
```

Laravel Herd may be used to provide PHP and Composer locally. Docker remains the primary containerized application environment.

#### Visual Studio Code Configuration

Project-specific workspace settings and recommended extensions are maintained in:

- `.vscode/settings.json`
- `.vscode/extensions.json`

Install the recommended extensions when opening the repository in Visual Studio Code.

#### Migration Notice

During the Laravel migration, the existing Node.js/Express backend will remain operational until its functionality has been migrated, tested, and verified. Laravel and DreamHost configuration will be introduced incrementally throughout the migration sprints.

### Installation

Clone the repository:

```bash
git clone https://github.com/PixelatedCodingAdventures/CIS-272.git
cd CIS-272
```

Install dependencies and configure the local environment:

```bash
npm ci
cp .env.example .env
```

Start Docker Desktop, then start the backend and database:

```bash
docker compose up -d --build
```

Optionally populate the development database with demonstration data:

```bash
docker compose exec -e NODE_ENV=development app npm run seed
```

The application container uses NODE_ENV=production by default.
The environment override permits seeding the local development
database without disabling the production seeding safeguard.
Never run this command against a production database.

Start the React frontend:

```bash
npm run dev
```

### Local Application

| Service      | URL                          |
| ------------ | ---------------------------- |
| Frontend     | http://localhost:5173        |
| Backend      | http://localhost:3000        |
| Health Check | http://localhost:3000/health |

Docker Compose automatically starts MySQL, applies pending migrations, and starts the Express backend.

Database migrations create the database schema but do not create default
user accounts. Run the development seed command to create demonstration
accounts, including the administrator.

Production administrators must be provisioned separately using secure,
unique credentials. Production deployments must also configure a strong,
unique SESSION_SECRET.

### Stop the Application

Stop Vite using Ctrl+C, then run:

```bash
docker compose down
```

Database records are preserved in the Docker volume.

## Testing

Run the automated backend tests using the dedicated Docker test container:

```bash
docker compose run --rm test
```

Run frontend utility regression tests:

```bash
npm run test:dates
npm run test:loan-display
npm run test:dashboard
```

Run code quality checks and verify the production build:

```bash
npm run lint
npm run format:check
npm run build
```

GitHub Actions automatically verifies migrations, tests, linting, formatting, and frontend builds.

## Project Structure

```text
CIS-272/
├── .github/       CI workflows
├── controllers/   Backend business logic
├── docs/          Project documentation and screenshots
├── helpers/       Shared backend utilities
├── middleware/    Authentication and authorization
├── migrations/    Database schema migrations
├── routes/        REST API endpoints
├── seed/          Development demonstration data
├── src/           React frontend
├── tests/         Automated tests
├── app.js         Express application
├── server.js      Server entry point
├── db.js          Database connection
├── Dockerfile     Container configuration
└── compose.yaml   Docker services
```

See the [Application Architecture](docs/architecture.md) for detailed technical information.

## Documentation

| Document                                     | Description                                          |
| -------------------------------------------- | ---------------------------------------------------- |
| [User Guide](docs/user-guide.md)             | Application instructions and role-specific workflows |
| [Architecture](docs/architecture.md)         | Technical design and application structure           |
| [Release Notes](docs/archive/cis-272/release-notes.md)       | Release features, improvements, and known issues     |
| [AI Usage](docs/archive/cis-272/ai-usage.md)                 | Team AI-assisted development disclosure              |
| [UI Design System](docs/ui-design-system.md) | Shared styling and reusable components               |
| [Deployment Guide](docs/archive/cis-272/deployment.md)       | Production server configuration and deployment       |
| [Architectural Decision Records](docs/adr/)  | Technology and architectural decisions               |
| [Sprint Retrospectives](docs/archive/cis-272/retro/)         | Sprint outcomes and team improvements                |
| [Application Screenshots](docs/screenshots/) | Application functionality and verification           |
| [Sprint 0 Documents](docs/archive/cis-272/planning/)                  | Project planning and statement of work               |

## Technology Stack

| Category               | Technology                           |
| ---------------------- | ------------------------------------ |
| Frontend               | React 19, Vite 8, React Router 7     |
| Backend                | Node.js, Express 5                   |
| Database               | MySQL 8.0                            |
| Authentication         | Express sessions, bcrypt             |
| Session Storage        | SQLite                               |
| Development            | Docker, Docker Compose               |
| Testing                | Jest, Supertest, Node.js Test Runner |
| Code Quality           | ESLint, Prettier                     |
| Continuous Integration | GitHub Actions                       |
| Production Hosting     | OVHcloud VPS, Ubuntu Linux           |
| Process Management     | Forever                              |

## Development Workflow

The main branch contains release-ready code. The develop branch is used for development and integration.

To begin development:

```bash
git checkout develop
git pull origin develop
git checkout -b feature/assigned-task
```

All changes should be tested, reviewed, and submitted through pull requests targeting develop.

Format the repository before submitting changes:

```bash
npm run format
npm run format:check
```

## Database Management

Database migrations run automatically when the Docker application starts.

To apply migrations manually:

```bash
npm run migrate
```

To completely reset the local development database:

```bash
docker compose down -v
docker compose up -d --build
docker compose exec -e NODE_ENV=development app npm run seed
```

**Warning:** The -v option permanently deletes the local database volume. Never reset or seed the production database.

## Production Deployment

The application is hosted on an Ubuntu VPS using Node.js, Express, MySQL, and Forever.

See the [Deployment Guide](docs/archive/cis-272/deployment.md) for server setup, environment configuration, database migrations, and deployment instructions.

## Known Issues and Future Improvements

See the [Release Notes](docs/archive/cis-272/release-notes.md) for known limitations, security issues, and potential future enhancements.

## Development Team

| Team Member       | GitHub                                                                    |
| ----------------- | ------------------------------------------------------------------------- |
| Cristian Phillips | [cristian-phillips](https://github.com/cristian-phillips)                 |
| Rolin Olvera      | [PixelatedCodingAdventures](https://github.com/PixelatedCodingAdventures) |
| James Theodorson  | [jetheodorson](https://github.com/jetheodorson)                           |
| Inessa Baraniuk   | [planktonisa](https://github.com/planktonisa)                             |

## Academic Project

**Course:** CIS 272 – Agile Software Development

**Institution:** Spokane Community College

**Term:** Fall 2026

Developed collaboratively using Agile development practices, sprint planning, version control, peer reviews, automated testing, continuous integration, and incremental delivery.
