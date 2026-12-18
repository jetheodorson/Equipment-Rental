# Equipment Checkout – Application Architecture

## 1. Overview

The Equipment Checkout application is a full-stack web application designed to manage equipment inventory, user accounts, equipment loans, returns, and borrowing history.

The application uses a client-server architecture with a React frontend, an Express REST API, and a MySQL relational database.

Application responsibilities are separated into frontend components, API routes, controllers, middleware, database operations, and automated tests.

## 2. Technology Stack

| Technology          | Purpose                                     |
| ------------------- | ------------------------------------------- |
| React 19            | Frontend user interface                     |
| React Router 7      | Client-side navigation and route protection |
| Vite 8              | Frontend development and production builds  |
| JavaScript          | Application programming language            |
| Node.js             | Backend runtime                             |
| Express 5           | REST API and middleware                     |
| MySQL 8.0           | Persistent application database             |
| mysql2              | Database connection and queries             |
| SQLite              | Server-side session storage                 |
| express-session     | Session management                          |
| bcrypt              | Password hashing and verification           |
| Docker              | Local development environment               |
| Jest                | Automated backend testing                   |
| Supertest           | HTTP endpoint testing                       |
| Node.js Test Runner | Shared utility regression testing           |
| ESLint              | Static code analysis                        |
| Prettier            | Consistent code formatting                  |
| GitHub Actions      | Continuous integration                      |
| OVHcloud VPS        | Production hosting                          |
| Forever             | Production Node.js process management       |

## 3. System Architecture

The application is organized into three primary layers.

```mermaid
flowchart TD
    A[User Browser] --> B[React Frontend]
    B -->|HTTP Requests| C[Express REST API]
    C --> D[Authentication and Authorization]
    D --> E[Resource Routes]
    E --> F[Controllers]
    F --> G[MySQL Connection Pool]
    G --> H[(MySQL Database)]
    C --> I[(SQLite Session Store)]
```

### Presentation Layer

The React frontend provides the user interface, navigation, forms, tables, application feedback, and role-specific functionality.

### Application Layer

The Express backend processes HTTP requests, validates application data, enforces authorization, executes business logic, and returns responses to the frontend.

### Data Layer

MySQL stores persistent application records, while SQLite stores authentication sessions.

## 4. Project Structure

```text
CIS-272/
├── .github/
│   └── workflows/
│       └── ci.yml
├── controllers/
├── docs/
│   ├── adr/
│   └── retro/
├── helpers/
├── middleware/
│   └── auth.js
├── migrations/
├── public/
├── routes/
│   ├── equipment.js
│   ├── loans.js
│   └── users.js
├── seed/
├── src/
│   ├── assets/
│   ├── components/
│   ├── context/
│   ├── utils/
│   ├── api.js
│   ├── App.jsx
│   ├── App.css
│   ├── index.css
│   └── main.jsx
├── tests/
├── app.js
├── server.js
├── db.js
├── migrate.js
├── seed.js
├── reset-database.js
├── Dockerfile
├── compose.yaml
├── package.json
├── package-lock.json
├── vite.config.js
└── README.md
```

### Directory Responsibilities

| Location        | Responsibility                               |
| --------------- | -------------------------------------------- |
| src/            | React frontend                               |
| src/components/ | Reusable UI components                       |
| src/context/    | Shared authentication state                  |
| src/utils/      | Shared formatting and display utilities      |
| controllers/    | Resource request handling and business logic |
| routes/         | API endpoint definitions                     |
| middleware/     | Authentication and authorization             |
| helpers/        | Shared backend helper functions              |
| migrations/     | Ordered database migrations                  |
| seed/           | Development and demonstration data           |
| tests/          | Automated tests                              |
| docs/           | Project documentation                        |
| .github/        | GitHub workflow and PR configuration         |

## 5. Frontend Architecture

The frontend is initialized through `src/main.jsx`, which creates the React root and wraps the application in `UserProvider`.

`src/App.jsx` manages client-side routing and access to application functionality.

### Application Layout and Navigation

The application uses a shared header and footer to provide
consistent navigation and application layout.

Navigation options are determined by the authenticated user's
role. Administrative functionality is organized into consolidated
Dashboard, Equipment, Loans, and Users interfaces.

Borrowers have access to equipment browsing and personal
loan information.

### Consolidated Management Interfaces

The Equipment and Users components consolidate record listing,
searching, filtering, creation, editing, and detail views.

Individual detail pages provide record information and
associated loan history according to user permissions.

The consolidated interfaces reuse shared styling, status badges,
tables, forms, feedback components, and confirmation dialogs.

### API Communication

The shared `src/api.js` utility handles communication between React and Express.

Its responsibilities include:

- Constructing API request URLs.
- Sending HTTP requests.
- Serializing request bodies as JSON.
- Including session cookies with requests.
- Processing JSON responses.
- Reporting unsuccessful API responses.

The API base URL is configured through `VITE_API_URL` and defaults to `http://localhost:3000` during local development.

### Authentication Context

`src/context/UserContext.jsx` provides shared authentication state throughout the React application.

When the frontend initializes, it requests the current session from the backend.

The context exposes:

- Current authenticated user.
- User state updates.
- Session loading state.

Frontend route protection uses this information to determine whether a user can access a requested page.

### Shared UI Design System

Sprint 5 introduced a centralized UI design system to maintain consistent application styling.

Shared styling includes:

- Color palette.
- Typography.
- Spacing.
- Responsive layouts.
- Tables.
- Forms.
- Buttons.
- Status badges.
- Application feedback.

Reusable components include:

| Component     | Responsibility                                     |
| ------------- | -------------------------------------------------- |
| PageHeader    | Consistent page headings and descriptions          |
| DataTable     | Shared tables and empty states                     |
| StatusBadge   | Human-readable status indicators                   |
| Feedback      | Success, error, warning, loading, and empty states |
| FormField     | Form labels and validation feedback                |
| ConfirmDialog | Destructive action confirmations                   |

Additional implementation details are available in [UI Design System](ui-design-system.md).

## 6. Backend Architecture

The backend uses Express to expose REST API endpoints and coordinate application operations.

### Application Entry Points

| File       | Responsibility                                             |
| ---------- | ---------------------------------------------------------- |
| server.js  | Loads environment configuration and starts the HTTP server |
| app.js     | Configures Express, middleware, sessions, and API routes   |
| db.js      | Creates and exports the MySQL connection pool              |
| migrate.js | Executes pending database migrations                       |
| seed.js    | Loads development and demonstration data                   |

### Routes

Resource routes are organized into separate modules.

| Route Group | Responsibility                                |
| ----------- | --------------------------------------------- |
| /equipment  | Equipment inventory and equipment history     |
| /users      | User account management                       |
| /loans      | Equipment checkout, returns, and loan records |
| /login      | User authentication                           |
| /logout     | Session termination                           |
| /session    | Current authentication state                  |
| /health     | Application and database health               |

The equipment, user, and loan resource routers require authentication.

### Controllers

Resource controllers separate request-handling logic from route definitions.

| Controller              | Responsibility                 |
| ----------------------- | ------------------------------ |
| equipmentControllers.js | Equipment inventory operations |
| loanControllers.js      | Equipment loan operations      |
| userControllers.js      | User account operations        |

This separation improves maintainability and reduces the amount of business logic contained directly in route definitions.

### Request Lifecycle

```mermaid
sequenceDiagram
    participant Browser as React Frontend
    participant API as Express API
    participant Auth as Authorization Middleware
    participant Controller
    participant DB as MySQL

    Browser->>API: HTTP request with session cookie
    API->>Auth: Validate session and role
    Auth->>Controller: Authorized request
    Controller->>DB: Execute database operation
    DB-->>Controller: Query result
    Controller-->>API: Application response
    API-->>Browser: HTTP response
```

Unauthorized requests are rejected before reaching protected controller operations.

## 7. Authentication and Authorization

The application uses session-based authentication.

### Authentication Process

1. A user submits an email address and password.
2. The backend retrieves the corresponding user record.
3. The backend verifies that the account is active.
4. bcrypt compares the submitted password against the stored password hash.
5. A successful login regenerates the session identifier.
6. The user's ID and role are stored in the server-side session.
7. The browser receives a session cookie.
8. Subsequent authenticated requests include that cookie.

Logging out destroys the server-side session and clears the session cookie.

### Session Storage

Authentication sessions are managed through `express-session` and `connect-sqlite3`.

Session information is stored in `sessions.sqlite`.

The browser receives a session identifier rather than the user's password.

### Role-Based Access Control

Three roles are supported:

- Borrower
- Lab Staff
- Department Lead

The `middleware/auth.js` module provides:

- Defined application role constants.
- Session authentication.
- Role-based authorization.

Lab Staff and Department Lead currently share administrative permissions.

Borrowers are restricted to authorized equipment viewing and their own loan information.

Frontend route protection controls navigation and page access. Backend middleware independently enforces protected resource permissions.

## 8. Database Architecture

The application uses MySQL 8.0 as its primary relational database.

### Primary Tables

#### Users

Stores user account information.

Important fields include:

- id
- name
- email
- password_hash
- role
- is_active
- Record timestamps

#### Equipment

Stores equipment inventory information.

Important fields include:

- id
- name
- asset_tag
- description
- location
- status
- equipment_condition
- Record timestamps

#### Loans

Stores equipment checkout and return records.

Important fields include:

- id
- borrower_id
- equipment_id
- checkout_date
- due_date
- return_date
- return_condition
- Return condition notes
- Record timestamps

### Entity Relationship Diagram

```mermaid
erDiagram
    USERS ||--o{ LOANS : borrows
    EQUIPMENT ||--o{ LOANS : assigned_to

    USERS {
        int id PK
        string name
        string email UK
        string password_hash
        string role
        boolean is_active
    }

    EQUIPMENT {
        int id PK
        string name
        string asset_tag UK
        string description
        string location
        string status
        string equipment_condition
    }

    LOANS {
        int id PK
        int borrower_id FK
        int equipment_id FK
        datetime checkout_date
        date due_date
        datetime return_date
        string return_condition
    }
```

The diagram represents the primary application entities and their relationships. Additional fields and constraints are defined in the SQL migrations.

### Database Constraints

Database constraints maintain application data integrity.

- User email addresses must be unique.
- Equipment asset tags must be unique.
- Loans must reference existing users and equipment.
- Due dates cannot precede checkout dates.
- Return dates cannot precede checkout dates.
- Equipment cannot have multiple active loans simultaneously.
- Historical loan relationships restrict deletion of referenced records.

A unique constraint on the generated `active_equipment_id` column prevents multiple active loans for the same equipment item.

### Database Connection Pool

The backend uses `mysql2/promise` to create a shared database connection pool.

The pool supports asynchronous database operations and connection reuse.

Database connection settings are supplied through environment variables.

## 9. Database Migrations and Seed Data

Database changes are maintained through versioned SQL migration files.

| Migration                          | Purpose                               |
| ---------------------------------- | ------------------------------------- |
| 001_initial.sql                    | Initial application setup             |
| 002_create_users.sql               | User account table                    |
| 003_create_equipment.sql           | Equipment inventory table             |
| 004_create_loans.sql               | Loan table and relational constraints |
| 005_add_admin_user.sql             | Initial administrative account        |
| 009_add_return_condition_notes.sql | Return condition notes                |
| 010_add_equipment_location.sql     | Equipment location                    |
| 011_change_loan_due_date.sql       | Calendar-based loan due dates         |

### Migration Process

The migration runner:

1. Creates the schema_migrations tracking table if necessary.
2. Retrieves previously completed migrations.
3. Reads SQL migration files in filename order.
4. Skips completed migrations.
5. Executes pending migrations.
6. Records successfully completed migrations.

Run migrations using:

```bash
npm run migrate
```

Docker automatically runs migrations before starting the application.

### Seed Data

Development and demonstration data are stored separately in the `seed/` directory.

Run database seeding using:

```bash
npm run seed
```

The seed runner executes SQL files in filename order within a transaction and prevents execution when `NODE_ENV` is set to `production`.

Development seed data should not be applied to the production database.

## 10. Equipment Loan Lifecycle

Equipment loans represent the relationship between a borrower and an equipment item.

```mermaid
flowchart TD
    A[Available Equipment] --> B[Staff Processes Checkout]
    B --> C[Active Loan]
    C --> D{Returned by Due Date?}
    D -->|Yes| E[Staff Processes Check-In]
    D -->|No| F[Overdue Loan]
    F --> E
    E --> G[Completed Loan History]
    G --> H[Equipment Status Updated]
```

During checkout, staff identify the equipment, borrower, and required return date.

During check-in, staff record the return condition and optional condition notes.

Completed loans remain available through equipment and borrower history.

Overdue loans represent outstanding loans whose required return date has passed.

## 11. Shared Utilities

Shared utility functions reduce duplicated logic and inconsistent formatting.

| Utility           | Responsibility                                     |
| ----------------- | -------------------------------------------------- |
| dates.mjs         | Consistent date and timestamp formatting           |
| loanDisplay.mjs   | Equipment lookup and loan sorting                  |
| formatDisplay.mjs | Human-readable values and missing-value formatting |

### Date Handling

Sprint 5 standardized loan date handling.

Loan due dates use the MySQL DATE type because they represent calendar dates rather than specific timestamps.

The database connection pool returns dates as strings to avoid automatic JavaScript timezone conversion.

Checkout and return timestamps retain their time information in the database.

Shared frontend date utilities provide consistent presentation across application pages.

## 12. Local Development Architecture

Docker provides a consistent local backend and database environment.

```mermaid
flowchart LR
    A[Browser] --> B[Vite React Frontend]
    A -->|HTTP API Requests| C[Express Container - Port 3000]
    C --> D[MySQL Container - Port 3306]
    D --> E[(mysql_data Volume)]
```

### Docker Services

| Service | Responsibility                 |
| ------- | ------------------------------ |
| app     | Node.js 22 and Express backend |
| db      | MySQL 8.0 database             |

The database service uses a health check to verify availability before the application starts.

The application container automatically runs pending migrations before starting Express.

The `mysql_data` volume preserves database records between container restarts.

### Development Commands

Start the backend and database:

```bash
docker compose up -d --build
```

Start the React development server:

```bash
npm run dev
```

Local application endpoints:

| Endpoint        | URL                          |
| --------------- | ---------------------------- |
| React frontend  | http://localhost:5173        |
| Express backend | http://localhost:3000        |
| Health check    | http://localhost:3000/health |

Stop the Docker environment:

```bash
docker compose down
```

## 13. Production Architecture

The production application is hosted on an OVHcloud VPS running Ubuntu Linux.

The documented production environment consists of:

- Node.js 24.
- Express.
- MySQL 8.0.
- Production React build.
- Forever process manager.
- Public domain.

Unlike the local development environment, the documented production environment runs directly on the VPS rather than inside Docker.

### Production Endpoints

- Application: https://www.equipmentcheckout.online
- Health check: https://www.equipmentcheckout.online/health

Production deployment and database migrations are coordinated with the team member responsible for the VPS.

## 14. Testing Architecture

The application uses multiple testing approaches.

### Backend Testing

Jest and Supertest verify application behavior, database operations, and HTTP endpoints.

| Test File                | Coverage Area                    |
| ------------------------ | -------------------------------- |
| app.test.js              | Application and health endpoints |
| database.test.js         | Database schema and constraints  |
| equipment.test.js        | Equipment operations             |
| equipmentHistory.test.js | Equipment history                |
| loans.test.js            | Loan operations                  |
| myLoans.test.js          | Borrower loan access             |
| overdue.test.js          | Overdue loan operations          |
| roles.test.js            | Role-based authorization         |
| users.test.js            | User account operations          |

### Utility Regression Testing

The Node.js test runner verifies shared frontend utilities.

- dates.node.mjs
- loanDisplay.node.mjs

### Manual Testing

Manual application verification includes:

- Authentication.
- Role-based navigation.
- Equipment management.
- User management.
- Checkout and check-in.
- Active and overdue loans.
- Equipment and borrower history.
- Responsive layouts.
- Keyboard navigation.
- Application feedback and error handling.

## 15. Continuous Integration

GitHub Actions executes the CI workflow on pushes and pull requests targeting `main` and `develop`.

The CI environment uses Ubuntu, Node.js 22, and MySQL 8.0.

```mermaid
flowchart TD
    A[Push or Pull Request] --> B[Initialize CI Environment]
    B --> C[Install Dependencies]
    C --> D[Run Database Migrations]
    D --> E[Run Jest Tests]
    E --> F[Run Date Regression Tests]
    F --> G[Run Loan Display Tests]
    G --> H[Run ESLint]
    H --> I[Check Prettier Formatting]
    I --> J[Build React Frontend]
    J --> K[CI Verification Complete]
```

The CI workflow is located at `.github/workflows/ci.yml`.

## 16. Version Control and Development Workflow

The project uses Git and GitHub for collaborative development.

### Branch Structure

| Branch        | Purpose                                      |
| ------------- | -------------------------------------------- |
| main          | Production and release branch                |
| develop       | Shared development and integration branch    |
| Task branches | Individual stories, fixes, and documentation |

### Development Process

1. Update the local development branch.
2. Create a branch for the assigned issue.
3. Implement and test the assigned work.
4. Create meaningful Git commits.
5. Push the branch to GitHub.
6. Open a pull request targeting develop.
7. Complete peer review and CI verification.
8. Merge approved changes into develop.
9. Complete integration and release verification.
10. Merge release-ready changes into main.

GitHub Issues, pull requests, sprint planning, and retrospectives support the team's Agile development process.

## 17. Architectural Decision Records

Major architectural decisions are documented through ADRs.

- [ADR 0001 – Web Framework](adr/0001-web-framework.md)
- [ADR 0002 – Database](adr/0002-database.md)
- [ADR 0003 – Testing Framework](adr/0003-testing-framework.md)
- [ADR 0004 – Deployment Platform](adr/0004-deployment-platform.md)

These records preserve the reasoning behind major technology and infrastructure decisions.

## 18. Maintainability and Future Development

The application architecture supports continued development through:

- Separated resource routes and controllers.
- Centralized authentication middleware.
- Versioned database migrations.
- Separate development seed data.
- Reusable frontend components.
- Shared formatting utilities.
- Automated regression tests.
- Continuous integration.
- Consistent code formatting.
- Project documentation.

Future improvements can build upon these existing architectural foundations without requiring a complete application redesign.

## 19. Additional Documentation

- [Project README](../README.md)
- [User Guide](user-guide.md)
- [Release Notes](archive/cis-272/release-notes.md)
- [AI Usage Documentation](archive/cis-272/ai-usage.md)
- [UI Design System](ui-design-system.md)

---

Equipment Checkout Application

CIS 272 – Agile Software Development

Spokane Community College – Fall 2026
