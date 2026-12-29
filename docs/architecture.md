# Equipment Rental — Application Architecture

## 1. Overview

Equipment Rental is a full-stack web application designed to manage equipment inventory, user accounts, equipment availability, rental transactions, returns, and historical records.

The application follows a client-server architecture with a React frontend, REST API communication, and a MySQL relational database.

Equipment Rental is independently developed and maintained by James Theodorson.

### Architectural Objectives

The application's architecture is designed to support:

- Maintainable and reusable application components.
- Separation of frontend and backend responsibilities.
- Secure authentication and role-based authorization.
- Reliable database relationships and data integrity.
- Reproducible local development environments.
- Automated testing and continuous integration.
- Incremental application improvements.
- Production deployment using PHP-compatible hosting.

### Backend Migration

Equipment Rental is undergoing an incremental backend migration from Node.js and Express to PHP and Laravel.

The existing React frontend and MySQL database will be retained throughout the migration.

The Express backend remains responsible for existing application functionality until equivalent Laravel functionality has been implemented, tested, and verified.

**Sprint 2 · Story 5 · Issue #26.** The Laravel authorization layer now covers the permission rules for 18 Express operations. Temporary HTTP routes verify the decisions. The first production use of these policies on rental resources belongs to Sprint 3. See [Role-Based Authorization](authorization.md) and [ADR 0012](adr/0012-laravel-role-based-authorization.md).

**Sprint 2 · Story 6 · Issue #27.** [ADR 0013](adr/0013-react-laravel-authentication-integration.md) introduced the signed bridge for 18 resource operations.

**Sprint 3 · Stories 1–8 · Issues #34–41.** Laravel handles all 18 protected operations. These cover equipment, accounts, checkout, returns and [personal loans](adr/0019-native-borrower-loans.md). [Staff loans](adr/0020-native-staff-loans.md) and [equipment history](adr/0021-native-equipment-loan-history.md) share a controller and query class. See [ADR 0014](adr/0014-native-equipment-inventory.md), [ADR 0015](adr/0015-native-equipment-management.md), [ADR 0016](adr/0016-native-user-management.md), [ADR 0017](adr/0017-native-equipment-checkout.md) and [ADR 0018](adr/0018-native-equipment-returns.md).

This approach allows development to proceed without requiring a complete application rewrite or interrupting existing functionality.

### Migration Roadmap

| Sprint   | Objective                                  |
| -------- | ------------------------------------------ |
| Sprint 1 | Environment Setup and Laravel Foundation   |
| Sprint 2 | Database, Authentication and Authorization |
| Sprint 3 | Core Application Migration                 |
| Sprint 4 | Hardening, Verification and Deployment     |

The migration is considered complete when Laravel provides all required backend functionality and the existing Express runtime can be safely retired.

## 2. Technology Stack

### Frontend

| Technology     | Responsibility                                    |
| -------------- | ------------------------------------------------- |
| React 19       | Component-based user interface                    |
| React Router 7 | Client-side navigation and route protection       |
| Vite 8         | Frontend development server and production builds |
| JavaScript     | Frontend application logic                        |
| CSS            | Application styling and responsive layouts        |
| Fetch API      | HTTP communication with backend services          |

### Laravel Backend

| Technology            | Responsibility                                                        |
| --------------------- | --------------------------------------------------------------------- |
| PHP 8.4               | Backend programming language and runtime                              |
| Laravel 13            | Backend application framework                                         |
| Laravel Sanctum       | First-party SPA authentication support and CSRF initialization        |
| Laravel Web Guard     | Session-based user authentication                                     |
| Laravel Rate Limiter  | Credential and IP-based login rate limiting                           |
| Laravel Form Requests | Authentication request validation                                     |
| Composer 2            | PHP dependency management                                             |
| Artisan               | Laravel command-line operations                                       |
| PDO MySQL             | MySQL database connectivity                                           |
| Eloquent ORM          | Database models, relationships, and authentication credential mapping |
| Laravel Migrations    | Schema creation, adoption and versioning                              |
| PHPUnit               | Automated application testing                                         |
| Laravel Pint          | PHP source-code formatting                                            |

### Existing Express Backend

| Technology      | Responsibility                          |
| --------------- | --------------------------------------- |
| Node.js         | Existing backend runtime                |
| Express 5       | Existing REST API and middleware        |
| mysql2          | Database connection pooling and queries |
| express-session | Session management                      |
| connect-sqlite3 | Server-side session persistence         |
| bcrypt          | Password hashing and verification       |
| Jest            | Automated application testing           |
| Supertest       | HTTP endpoint testing                   |

### Database and Storage

| Technology            | Responsibility                                             |
| --------------------- | ---------------------------------------------------------- |
| MySQL 8.0             | Persistent application data                                |
| SQLite                | Existing Express session storage                           |
| Laravel File Sessions | Server-side Laravel development session storage            |
| Laravel File Cache    | Development cache and authentication rate limiter storage  |
| Docker Volumes        | Persistent development database and container dependencies |
| Docker tmpfs          | Disposable Laravel and Express test database storage       |

### Development and Automation

| Technology          | Responsibility                           |
| ------------------- | ---------------------------------------- |
| Visual Studio Code  | Primary development environment          |
| Git Bash            | Development terminal                     |
| Git                 | Version control                          |
| GitHub              | Repository hosting and collaboration     |
| GitHub Issues       | Story and acceptance criteria management |
| GitHub Milestones   | Sprint organization                      |
| GitHub Projects     | Development progress tracking            |
| GitHub Actions      | Automated continuous integration         |
| Docker Desktop      | Local container management               |
| Docker Compose      | Multi-container service orchestration    |
| ESLint              | JavaScript code quality analysis         |
| Prettier            | Optional source-code formatting          |
| Node.js Test Runner | Frontend utility regression testing      |

### Planned Production Environment

| Technology            | Responsibility                        |
| --------------------- | ------------------------------------- |
| DreamHost             | Production hosting provider           |
| PHP                   | Production backend runtime            |
| Laravel               | Production application framework      |
| MySQL                 | Production relational database        |
| Compiled React Assets | Production frontend delivery          |
| HTTPS                 | Encrypted client-server communication |

Production environment compatibility and deployment configuration will be verified before release.

## 3. System Architecture

The application currently uses a transitional architecture that allows the existing Express backend and the replacement Laravel backend to operate simultaneously.

### 3.1 Current Application Architecture

The two backends keep separate session stores. In Laravel mode, unmigrated operations also depend on the internal Express service.

Express continues to provide existing equipment rental workflows and remains the default authentication provider.

Laravel provides database management, Eloquent models and relationships, protected development seeders, health verification, and session-based authentication.

The React frontend selects its authentication provider through environment configuration.

```mermaid
flowchart TD
    A[User Browser]
    B[React Frontend]
    C[Authentication Service]
    D[Authentication Provider Selection]
    E[Shared API Client]
    F[Express REST API]
    G[Vite Development Proxy]
    H[Laravel Backend]
    I[Express Authentication and Authorization]
    J[Laravel Web Guard and Sanctum]
    K[Express Controllers]
    L[Eloquent Models]
    M[(MySQL 8 Database)]
    N[(SQLite Session Store)]
    O[Laravel File Sessions]

    A --> B
    B --> C
    C --> D
    D -->|Express or Laravel| E
    B -->|Application requests| E

    E -->|Express requests| F
    E -->|Laravel requests| G
    G --> H

    F --> I
    I --> K
    I --> N
    K --> M

    H --> J
    J --> O
    J --> L
    L --> M
    J -->|Inventory and staff writes| P[EquipmentController]
    P -->|Read inventory| L
    P --> S[EquipmentManagementService]
    S --> L
    J -->|Accounts| T[UserController]
    T -->|Directory| L
    T --> U[UserManagementService]
    U --> L
    J -->|Checkout| V[EquipmentCheckoutController]
    V --> W[EquipmentCheckoutService]
    W --> L
    J -->|Returns| X[EquipmentReturnController]
    X --> Y[EquipmentReturnService]
    Y --> L
    J -->|Personal loans| Z[BorrowerLoanController]
    Z --> AA[BorrowerLoanQuery]
    AA --> L
    J -->|Staff loans and equipment history| AB[StaffLoanController]
    AB --> AC[StaffLoanQuery]
    AC --> L
```

Both backends use the existing MySQL application schema while maintaining independent authentication sessions.

| Responsibility                    | Express               | Laravel                                    |
| --------------------------------- | --------------------- | ------------------------------------------ |
| Authentication                    | Operational           | Implemented                                |
| Session management                | SQLite                | File-based development sessions            |
| Existing bcrypt credentials       | Supported             | Supported                                  |
| Role-based resource authorization | Resource rules | Active account and route gates |
| Inventory collection | Stored equipment status | Native read with active loan check |
| Equipment writes | Operational | Native transactions and policy checks |
| Equipment loan history | Operational | Native staff read scoped to one item |
| User administration | Operational | Native directory, staff gate and transactional policy checks |
| Checkout options and submission | Operational | Native policy, validation and transaction |
| Returns | Operational | Native check-in transaction |
| Personal loans | Operational | Native borrower query and overdue status |
| Staff loan reads | Operational | Five native Laravel requests |
| Database schema management        | Historical migrations | Laravel baseline and subsequent migrations |
| Development data seeding          | Historical reference  | Implemented                                |

#### Example checkout through Laravel

```mermaid
sequenceDiagram
    participant UI as React
    participant L as Laravel
    participant DB as MySQL
    UI->>L: GET /api/loans/checkout-options
    L->>DB: Read eligible records and database dates
    L-->>UI: Options and suggested due date
    UI->>L: GET /sanctum/csrf-cookie
    L-->>UI: CSRF cookie
    UI->>L: POST /api/loans/checkout
    L->>L: Check session, staff permission and input
    L->>DB: Begin transaction and lock item and accounts
    alt Current permission, eligible borrower, available item and valid date
        L->>DB: Insert loan, set checked_out and commit
        L-->>UI: 200 success
        UI->>L: Refresh checkout options
    else Rejected checkout or failed write
        L->>DB: Roll back
        L-->>UI: Return error
    end
```

The form does not submit a checkout timestamp. MySQL supplies it. Laravel handles `GET /api/loans` and `PATCH /api/loans/{id}/return` directly. Both providers use the same committed rows.

The Laravel authentication implementation is documented in the [Authentication and API Reference](authentication.md).

### 3.2 Presentation Layer

The React frontend provides the application interface and is responsible for:

- Page rendering and navigation.
- User input and form handling.
- Equipment inventory presentation.
- Administrative dashboards.
- Authentication state presentation.
- Role-specific navigation.
- Application feedback and error messages.
- Communication with backend APIs.

Frontend components do not directly access the application database.

### 3.3 API Communication Layer

The React frontend communicates with both application backends through shared API and authentication modules.

| Module                        | Responsibility                                                                                  |
| ----------------------------- | ----------------------------------------------------------------------------------------------- |
| `src/api.js`                  | Shared HTTP communication, credential configuration, response processing, and backend isolation |
| `src/authProvider.mjs`        | Authentication provider selection, normalization, and validation                                |
| `src/authService.mjs`         | Centralized login, logout, session retrieval, and authentication response validation            |
| `src/sanctum.mjs`             | Laravel CSRF initialization and token handling                                                  |
| `src/context/UserContext.jsx` | Shared frontend authentication state                                                            |

#### Shared API Functions

| Function       | Responsibility                            |
| -------------- | ----------------------------------------- |
| `request()`    | Shared HTTP request and response handling |
| `api()`        | Existing Express API communication        |
| `laravelApi()` | Laravel API communication                 |

The shared request implementation provides:

- HTTP request construction.
- JSON request serialization.
- JSON response processing.
- Credentialed HTTP requests.
- HTTP response status verification.
- Server-provided error message handling.
- HTTP error status preservation.

#### Authentication Provider Configuration

Frontend API base URLs and authentication provider selection are configurable through environment variables.

| Environment Variable   | Local Default           |
| ---------------------- | ----------------------- |
| `VITE_API_URL`         | `http://localhost:3000` |
| `VITE_LARAVEL_API_URL` | `/api`                  |
| `VITE_AUTH_PROVIDER`   | `express`               |

The supported authentication providers are `express` and `laravel`.

Provider values are normalized by trimming whitespace and converting the configured value to lowercase. Unsupported provider values are rejected.

Express remains the default provider when no authentication provider is configured.

#### Laravel API Communication

During local development, Vite forwards `/api` and `/sanctum` requests to the Laravel development service.

State-changing Laravel requests initialize Sanctum CSRF protection before submission. The frontend reads and URL-decodes the `XSRF-TOKEN` cookie and submits the token through the `X-XSRF-TOKEN` request header.

Authentication session cookies are included through credentialed HTTP requests.

#### Backend Isolation

The shared client chooses one provider per build or development server. In Laravel mode, it sends resource requests through the Laravel base URL. It never retries a failed request with a browser Express session.

Server-side authentication and authorization remain responsible for enforcing access to protected backend resources.

### 3.4 Existing Application Layer

The Express backend currently manages:

- User authentication.
- Session management.
- Role-based authorization.
- Equipment inventory operations.
- Equipment checkout and return processing.
- Equipment and borrower history.
- User account administration.
- Existing database transactions.
- Historical SQL migrations for explicit legacy setup and isolated tests.

Express functionality will be replaced incrementally as equivalent Laravel features become available.

### 3.5 Laravel Application Layer

Laravel provides the foundation for the application's replacement backend and supports incremental migration of existing Express functionality.

#### Implemented Functionality

- Application framework initialization.
- API routing.
- JSON health-check endpoint.
- Application health monitoring endpoint.
- MySQL database connectivity.
- MySQL baseline creation and validation of inherited Express databases.
- Docker container integration.
- Environment-based configuration.
- Automated PHPUnit testing.
- Isolated MySQL testing environment.
- GitHub Actions integration.
- Eloquent models for users, equipment, and loans.
- Explicit model relationships using existing database foreign keys.
- Model factories for automated testing.
- Attribute casting, mass-assignment protection, and sensitive attribute serialization.
- Automated Eloquent model and database constraint verification.
- Protected Laravel development seeders for users, equipment, and loans.
- Coordinated database seeding with transactional rollback.
- Development and testing environment restrictions.
- Database connection validation and existing record preservation.
- Demonstration data provisioning for active, overdue, and returned loans.
- Verified isolated database backup, restoration, and baseline adoption.
- Automated development seeder and data preservation verification.
- Laravel Sanctum integration for first-party SPA authentication.
- Session-based authentication through the Laravel web guard.
- Login, logout, and current session endpoints.
- Login request validation through Laravel Form Requests.
- Existing Node.js bcrypt credential compatibility.
- Active account verification.
- Session identifier regeneration following successful authentication.
- Session invalidation and CSRF token regeneration during logout.
- Session expiration and account revocation handling.
- CSRF protection and standardized authentication error responses.
- Explicit credentialed CORS configuration.
- Credential and IP-based login rate limiting.
- Authentication response attribute restrictions.
- React authentication provider integration.
- Automated authentication functionality and security verification.
- Shared session lookup and invalidation for the controller and protected requests.
- Native staff loan lists, borrower lookups and equipment history. Bridge components remain for compatibility tests.
- Active-account middleware, three gates and three resource policies.
- Authenticated borrower query with ownership and output field restrictions.
- HTTP authorization tests using isolated MySQL data.
- Native equipment reads and transactional writes with separate status and condition controls.
- Native account management with explicit response fields and locked permission checks.
- Native checkout options, transactional loan creation and returns for both staff roles.
- Native borrower loan retrieval with database-calendar overdue status.

#### Planned Functionality

- Consolidated React verification with the Laravel provider and Express offline.
- Application logging and exception handling improvements.
- Retirement of transitional infrastructure after verification.
- Production authentication and deployment verification.

Direct Express mode retains its own routes and session. The Laravel provider runs all rental operations independently.

### 3.6 Data Layer

MySQL stores persistent application records, including:

- User accounts.
- Equipment inventory.
- Equipment loans.
- Checkout and return information.
- Equipment condition records.
- Application initialization information.
- Database migration history.

Both application backends currently connect to the same development database.

Laravel manages schema changes after baseline registration. Both backends can use the same schema. See [Database Migration Strategy](database-migration.md) for the handoff procedure.

Express authentication sessions continue to use SQLite during the transition.

Laravel authentication uses independent server-side file sessions during local development. The default Laravel development session cookie is named `equipment_rental_session`.

Both authentication providers use the existing MySQL `users` table and its `password_hash` column.

Laravel supports existing compatible bcrypt credentials without requiring a replacement user table, bulk password conversion, or mandatory password resets.

Authentication session storage remains independent between the two backends. Neither backend relies on the other backend's session storage to establish user identity.

### 3.7 Target Application Architecture

The intended production architecture removes the dependency on the Express backend after the Laravel migration has been completed and verified.

```mermaid
flowchart TD
    A[User Browser]
    B[React Frontend]
    C[Laravel REST API]
    D[Authentication Middleware]
    E[Authorization Policies]
    F[Request Validation]
    G[API Controllers]
    H[Application Services]
    I[Eloquent Models]
    J[(MySQL Database)]

    A --> B
    B -->|HTTPS and JSON| C
    C --> D
    D --> E
    E --> F
    F --> G
    G --> H
    H --> I
    I --> J
```

The diagram represents the intended processing flow for protected application operations. Public endpoints may have different middleware requirements.

### 3.8 Architectural Principles

The following principles guide ongoing application development:

- Maintain separation of concerns.
- Keep business logic within the backend.
- Centralize reusable application functionality.
- Validate incoming application data.
- Enforce authorization on the server.
- Protect sensitive configuration and credentials.
- Preserve existing database records and relationships.
- Maintain independent development and testing environments.
- Verify functionality through automated testing.
- Document significant architectural decisions.
- Introduce application changes through incremental development.

## 4. Project Structure

The repository contains the existing Express application, React frontend, Laravel backend, development infrastructure, testing configuration, and project documentation.

```text
Equipment-Rental/
├── .github/
│   └── workflows/
│       └── ci.yml
├── .vscode/
│   ├── extensions.json
│   └── settings.json
├── backend/
│   ├── app/
│   │   ├── Enums/UserRole.php
│   │   ├── Http/
│   │   │   ├── Controllers/
│   │   │   │   ├── AuthBridgeController.php
│   │   │   │   ├── AuthController.php
│   │   │   │   └── BorrowerLoanController.php
│   │   │   ├── Middleware/EnsureActiveAuthenticatedUser.php
│   │   │   └── Requests/
│   │   │       └── LoginRequest.php
│   │   ├── Models/
│   │   ├── Policies/
│   │   │   ├── EquipmentPolicy.php
│   │   │   ├── LoanPolicy.php
│   │   │   └── UserPolicy.php
│   │   ├── Providers/AppServiceProvider.php
│   │   ├── Queries/BorrowerLoanQuery.php
│   │   └── Services/
│   │       ├── AuthBridgeConfiguration.php
│   │       ├── AuthBridgeSigner.php
│   │       └── SessionAuthenticationService.php
│   ├── bootstrap/
│   │   └── app.php
│   ├── config/
│   ├── database/
│   │   ├── factories/
│   │   ├── migrations/
│   │   └── seeders/
│   ├── public/
│   ├── resources/
│   ├── routes/
│   │   ├── api.php
│   │   ├── console.php
│   │   └── web.php
│   ├── storage/
│   ├── tests/
│   │   ├── Feature/
│   │   │   ├── ActiveAuthenticatedUserTest.php
│   │   │   ├── BorrowerAuthorizationTest.php
│   │   │   ├── StaffAuthorizationTest.php
│   │   │   ├── UserAuthorizationTest.php
│   │   │   └── ...
│   │   ├── Fixtures/migrations/
│   │   ├── Unit/
│   │   │   └── UserRoleTest.php
│   │   └── TestCase.php
│   ├── .dockerignore
│   ├── .env.example
│   ├── artisan
│   ├── composer.json
│   ├── composer.lock
│   ├── Dockerfile
│   └── phpunit.xml
├── controllers/
├── docs/
│   ├── adr/
│   ├── archive/
│   │   └── cis-272/
│   │       ├── planning/
│   │       ├── retro/
│   │       ├── ai-usage.md
│   │       ├── deployment.md
│   │       └── release-notes.md
│   ├── screenshots/
│   ├── architecture.md
│   ├── authentication.md
│   ├── authorization.md
│   ├── database-migration.md
│   ├── deployment.md
│   ├── ui-design-system.md
│   └── user-guide.md
├── helpers/
├── middleware/
│   ├── auth.js
│   ├── authBridgeConfig.js
│   └── authBridgeVerifier.js
├── migrations/
├── public/
├── routes/
│   ├── equipment.js
│   ├── loans.js
│   └── users.js
├── seed/
├── src/
│   ├── components/
│   │   └── LaravelHealthCheck.jsx
│   ├── context/
│   ├── utils/
│   ├── api.js
│   ├── authErrors.mjs
│   ├── hooks/useLogout.js
│   ├── authProvider.mjs
│   ├── authService.mjs
│   ├── sanctum.mjs
│   ├── App.jsx
│   ├── App.css
│   ├── index.css
│   └── main.jsx
├── tests/
│   ├── bridge/
│   └── react/
├── .dockerignore
├── .env.example
├── .gitignore
├── app.js
├── compose.yaml
├── db.js
├── Dockerfile
├── eslint.config.mjs
├── migrate.js
├── package.json
├── package-lock.json
├── reset-database.js
├── seed.js
├── server.js
├── vite.config.mjs
├── vitest.config.mjs
└── README.md
```

The directory structure above highlights significant application files and excludes generated dependencies and temporary runtime files.

### Directory Responsibilities

| Location                        | Responsibility                                                    |
| ------------------------------- | ----------------------------------------------------------------- |
| `backend/`                      | Laravel application and replacement backend                       |
| `backend/app/`                  | Laravel application classes and business logic                    |
| `backend/app/Http/Controllers/` | Laravel HTTP request handling and authentication controllers      |
| `backend/app/Http/Requests/`    | Laravel request validation                                        |
| `backend/app/Providers/`        | Application service registration and authentication rate limiting |
| `backend/bootstrap/`            | Laravel initialization and middleware configuration               |
| `backend/config/`               | Laravel application configuration                                 |
| `backend/database/`             | Laravel database management                                       |
| `backend/database/migrations/`  | Laravel-owned schema migrations                                   |
| `backend/database/factories/`   | Eloquent model factories                                          |
| `backend/database/seeders/`     | Protected Laravel development seeders                             |
| `backend/routes/`               | Laravel API, web, and console routes                              |
| `backend/storage/`              | Runtime storage, sessions, cache, and logs                        |
| `backend/tests/`                | Laravel PHPUnit automated tests                                   |
| `src/`                          | React frontend                                                    |
| `src/components/`               | Reusable application components                                   |
| `src/context/`                  | Shared React application state                                    |
| `src/utils/`                    | Shared formatting and display utilities                           |
| `controllers/`                  | Existing Express request handling and business logic              |
| `routes/`                       | Existing Express API endpoint definitions                         |
| `middleware/`                   | Existing authentication and authorization                         |
| `helpers/`                      | Existing backend helper functions                                 |
| `migrations/`                   | Existing ordered SQL migrations                                   |
| `seed/`                         | Historical Express demonstration data                             |
| `tests/`                        | JavaScript automated tests                                        |
| `docs/`                         | Current application documentation                                 |
| `docs/adr/`                     | Architectural decision records                                    |
| `docs/archive/`                 | Historical project documentation                                  |
| `.github/`                      | GitHub Actions and repository workflows                           |
| `.vscode/`                      | Project-specific development settings                             |

### Dependency Management

The frontend and existing Express backend share the root `package.json` and `package-lock.json` files.

Laravel PHP dependencies are managed separately through `backend/composer.json` and `backend/composer.lock`.

The Laravel application also contains its default frontend dependency configuration. The existing React application at the repository root remains the primary frontend.

Generated dependency directories are excluded from version control.

### Configuration Separation

The application maintains independent environment configuration for the existing Express backend and Laravel backend.

- Root `.env` — Express, React, authentication provider selection, and Docker Compose configuration.
- `backend/.env` — Laravel development configuration.
- `backend/phpunit.xml` — Laravel automated testing configuration.
- `compose.yaml` — Container-specific service configuration.

Environment templates are maintained in version control. Populated environment files and private credentials must remain excluded.

## 5. Frontend Architecture

The Equipment Rental frontend is a React single-page application responsible for presenting application data, managing user interactions, and communicating with backend APIs.

The frontend remains independent of the underlying backend implementation, allowing individual application features to transition from Express to Laravel incrementally.

### 5.1 Application Initialization

The frontend is initialized through `src/main.jsx`.

Application initialization includes:

- Creating the React application root.
- Enabling React StrictMode.
- Loading global application styles.
- Initializing shared authentication context.
- Rendering the primary application component.

The primary application component is maintained in `src/App.jsx`.

### 5.2 Application Routing

React Router provides client-side navigation without requiring a complete browser page reload.

The application uses `BrowserRouter` to manage navigation and associate URL paths with React components.

Both providers use the same React route tree. The current role determines navigation and page access. Laravel mode uses only native endpoints. The [development bridge](authentication.md#development-bridge) has no application destinations.

| Route                     | Component       | Responsibility               |
| ------------------------- | --------------- | ---------------------------- |
| `/`                       | Home            | Guest welcome or role-specific dashboard |
| `/login`                  | Login           | User authentication          |
| `/logout`                 | Logout          | Session termination          |
| `/about`                  | About           | Application information      |
| `/equipment`              | Equipment       | Equipment management         |
| `/equipment/:equipmentId` | Equipment       | Individual equipment details |
| `/users`                  | Users           | User management              |
| `/users/:userId`          | Users           | Individual user details      |
| `/add-user`               | AddUser         | Account creation             |
| `/user-history`           | UserHistory     | Borrower history             |
| `/active-user-loans`      | ActiveUserLoans | Active borrower loans        |
| `/view-loans`             | Loans           | Loan management              |
| `/checkout-equipment`     | Checkout        | Equipment checkout           |
| `/my-loans`               | MyLoans         | Personal borrower loans      |
| `/view-users` | ViewUsers | Staff user listing |
| `/view-equipment` | Navigate | Redirect authenticated users to `/equipment` |

The `PageTitle` component dynamically updates the browser document title according to the active route.

### 5.3 Frontend Route Protection

The same `ProtectedRoute` component handles all three cases.

| Component        | Responsibility                               |
| ---------------- | -------------------------------------------- |
| `ProtectedRoute` | Requires an authenticated user               |
| `allowedRoles={STAFF_ROLES}` | Requires Lab Staff or Department Lead access |
| `allowedRoles={BORROWER_ROLES}` | Requires Borrower access |

Route protection components evaluate the current authentication state before rendering protected content.

Unauthenticated users are redirected to the login page when accessing protected routes.

Users attempting to access role-restricted functionality without sufficient permissions receive an access-denied message.

While the session check is pending, the route displays **Checking session...** and keeps protected content unmounted.

The selected authentication provider determines which backend supplies the current authentication state.

Frontend route protection provides navigation and presentation controls. Backend authorization remains responsible for enforcing actual access permissions.

### 5.4 Application Layout and Navigation

The application uses shared header and footer components to provide consistent navigation and page structure.

Borrowers see Browse Equipment and My Loans. The home page shows their outstanding and overdue counts with a link to My Loans. Staff see Dashboard, Equipment, Loans and Users. The header requests the overdue count only for staff.

The shared header delegates logout operations to the centralized authentication service.

Both configurations expose the following interfaces to authorized roles.

Administrative functionality is organized around the following interfaces:

- Dashboard.
- Equipment.
- Loans.
- Users.
- Equipment history.
- Borrower history.

Borrowers have access to equipment browsing and personal loan information.

### 5.5 Consolidated Management Interfaces

The Equipment and Users components consolidate related management operations into reusable interfaces.

These interfaces support applicable functionality such as:

- Record listing.
- Searching.
- Filtering.
- Record creation.
- Record modification.
- Detailed record views.
- Historical information.
- Confirmation dialogs.
- Application feedback.

Individual detail pages provide additional information and associated loan history according to user permissions.

### 5.6 Shared API Client

The shared API client is maintained in `src/api.js`.

This module centralizes communication between React and both application backends during the incremental Laravel migration.

#### API Client Functions

| Function       | Responsibility                            |
| -------------- | ----------------------------------------- |
| `request()`    | Shared HTTP request and response handling |
| `api()`        | Existing Express API communication        |
| `laravelApi()` | Laravel API communication                 |

The shared request implementation handles:

- API base URL selection through its callers.
- HTTP request methods.
- JSON request serialization.
- JSON response processing.
- Credentialed HTTP requests.
- HTTP response status verification.
- Server-provided error messages.
- HTTP error status preservation.

#### Authentication Provider Selection

Authentication provider configuration is maintained in `src/authProvider.mjs`.

The React application supports the following authentication providers:

| Provider | Configuration                | Responsibility                                             |
| -------- | ---------------------------- | ---------------------------------------------------------- |
| Express  | `VITE_AUTH_PROVIDER=express` | Existing application authentication and rental workflows   |
| Laravel | `VITE_AUTH_PROVIDER=laravel` | Sanctum session and native handlers for all 18 rental operations |

Express is the default authentication provider.

Provider configuration is normalized by trimming whitespace and converting the configured value to lowercase. Unsupported values are rejected.

Authentication provider configuration is evaluated through Vite environment variables.

#### Centralized Authentication Service

The `src/authService.mjs` module centralizes authentication operations across both providers.

Its responsibilities include:

- Login request submission.
- Logout request submission.
- Current session retrieval.
- Authentication provider selection.
- Authentication response validation.
- Approved user attribute extraction.
- Authentication error propagation.

The authentication service retains only the approved user attributes:

- `id`
- `name`
- `email`
- `role`

Authentication response validation prevents unexpected backend response attributes from becoming part of the frontend authentication state.

#### Shared Resource Requests

Components use `api()` for resource requests. It selects the Express base URL or delegates to `laravelApi()` according to the provider.

```javascript
// Request inventory through the selected provider.
const equipment = await api("/equipment");
```

The Express API base URL is configured through `VITE_API_URL`.

The default development value is:

```text
http://localhost:3000
```

#### Laravel Communication

Laravel API functionality uses the `laravelApi()` function.

```javascript
// Verify connectivity with the Laravel API through Vite.
const health = await laravelApi("/health");
```

The Laravel API base URL is configured through `VITE_LARAVEL_API_URL`.

The default development value is:

```text
/api
```

#### Laravel Sanctum Client

The `src/sanctum.mjs` module manages Laravel CSRF initialization and token handling.

Before submitting state-changing Laravel requests, the client performs the following operations:

1. Resolve the Sanctum CSRF initialization endpoint.
2. Request `/sanctum/csrf-cookie` with credentials.
3. Read the JavaScript-accessible `XSRF-TOKEN` cookie.
4. URL-decode the CSRF token.
5. Submit the token through the `X-XSRF-TOKEN` request header.
6. Include the authentication session cookie through credentialed requests.

If CSRF initialization fails or the required token is unavailable, the client prevents submission of the state-changing request.

GET, HEAD, and OPTIONS requests do not require CSRF initialization.

The Laravel authentication session cookie remains HTTP-only and is not directly accessed by frontend JavaScript.

#### Authentication Provider Isolation

The selected provider authenticates the browser and handles all rental requests. Neither service reads the other service’s session store.

Server-side authentication and authorization remain responsible for enforcing access to protected resources.

See the [Authentication and API Reference](authentication.md) for detailed request contracts and authentication behavior.

### 5.7 Vite Development Proxy

The frontend development server is configured through the root `vite.config.mjs` file.

The configuration uses ES module syntax and supports communication with both application backends.

| Request Path    | Development Proxy Destination |
| --------------- | ----------------------------- |
| `/api/*`        | `http://127.0.0.1:8000`       |
| `/sanctum/*`    | `http://127.0.0.1:8000`       |
| `/loans` prefix | `http://localhost:3000`       |

Existing Express requests made through an absolute API base URL communicate directly with Express.

Relative Laravel API requests are forwarded through the Vite development proxy.

Laravel authentication requests and Sanctum CSRF initialization also use the development proxy.

This configuration allows the React frontend to use relative Laravel API URLs while maintaining browser-managed authentication cookies.

Developers should use a consistent frontend hostname throughout an authentication session. Cookies associated with `localhost` and `127.0.0.1` are maintained independently.

```mermaid
sequenceDiagram
    participant React as React Component
    participant Client as Shared API Client
    participant Vite as Vite Development Proxy
    participant Laravel as Laravel API

    React->>Client: laravelApi("/health")
    Client->>Vite: GET /api/health
    Vite->>Laravel: GET /api/health
    Laravel-->>Vite: HTTP 200 JSON
    Vite-->>Client: JSON response
    Client-->>React: Parsed response data
```

The Vite development proxy is intended for local development.

Production API routing must be configured separately through the production hosting environment or frontend build configuration.

### 5.8 Laravel Connectivity Diagnostics

The development-only connectivity component is maintained in:

```text
src/components/LaravelHealthCheck.jsx
```

This component verifies communication between React and Laravel when the application initializes during development.

The component performs the following operations:

1. Requests the Laravel API health endpoint.
2. Processes the returned JSON response.
3. Verifies the expected backend identifier.
4. Verifies the application status.
5. Reports successful connectivity through the browser console.
6. Reports unexpected responses or communication failures.

Expected response:

```json
{
  "app": "Equipment Rental",
  "backend": "Laravel",
  "status": "up"
}
```

The component is conditionally rendered using:

```jsx
{
  /* Run Laravel connectivity diagnostics during development only. */
}
{
  import.meta.env.DEV && <LaravelHealthCheck />;
}
```

This prevents development diagnostics from executing in production builds.

The diagnostic component does not render visible application content, require authentication, or modify database records.

### 5.9 Authentication Context

The `src/context/UserContext.jsx` module provides shared authentication state throughout the React application.

During frontend initialization, the application retrieves the current authentication session through the centralized authentication service.

The configured authentication provider determines whether session retrieval is performed through Express or Laravel.

The authentication context exposes:

- Current authenticated user.
- User state updates.
- Session loading state.
- Dismissible authentication feedback.

React components use this information to determine available navigation options, authenticated application content, and route accessibility.

#### Authentication State Initialization

```mermaid
sequenceDiagram
    participant React as React Application
    participant Context as User Context
    participant Service as Authentication Service
    participant API as Selected Backend

    React->>Context: Initialize application
    Context->>Service: Retrieve current session
    Service->>API: Credentialed session request
    API-->>Service: Authentication state

    alt Authenticated session
        Service-->>Context: Validated user information
        Context-->>React: Authenticated application state
    else Unauthenticated session
        Service-->>Context: No authenticated user
        Context-->>React: Unauthenticated application state
    end
```

#### Authentication State Updates

Successful login updates the shared authentication state using the validated authentication response.

Successful logout removes the authenticated user from frontend application state.

Session retrieval allows authentication state to be restored following browser refreshes when the selected backend session remains valid.

Laravel session retrieval also reflects current account information and role changes retrieved from the database.

#### Shared Authentication Components

| Component                     | Authentication Responsibility                                 |
| ----------------------------- | ------------------------------------------------------------- |
| `src/Login.jsx`               | Submit credentials through the authentication service         |
| `src/Logout.jsx`              | Terminate the selected authentication session                 |
| `src/Header.jsx`              | Provide authentication-aware navigation and logout            |
| `src/App.jsx` | Protect routes by role and display authentication feedback |
| `src/Home.jsx`                | Present the appropriate authenticated landing page            |
| `src/context/UserContext.jsx` | Maintain shared authentication state                          |
| `src/hooks/useLogout.js` | Share the logout action between the menu and logout page |
| `src/authErrors.mjs` | Choose safe messages and determine when to verify a session |

After a resource 401 or 419, the context rechecks the current session. It coalesces concurrent checks and ignores responses from a previous identity. Login, logout, session and health calls skip this path. See [session recovery](authentication.md#resource-failures-and-session-recovery).

### 5.10 Shared UI Design System

The existing application uses a centralized UI design system to maintain consistent styling across application features.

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

| Component          | Responsibility                                     |
| ------------------ | -------------------------------------------------- |
| PageHeader         | Consistent page headings and descriptions          |
| DataTable          | Shared tables and empty states                     |
| StatusBadge        | Human-readable status indicators                   |
| Feedback           | Success, error, warning, and loading feedback      |
| FormField          | Form labels and validation feedback                |
| ConfirmDialog      | Destructive action confirmations                   |
| LaravelHealthCheck | Development-only Laravel connectivity verification |

Frontend visual refinements, responsive layout improvements, and production asset verification are planned for Sprint 4.

Additional implementation details are available in the [UI Design System](ui-design-system.md).

## 6. Backend Architecture

Equipment Rental currently maintains two backend implementations within the same repository.

The existing Node.js and Express application provides operational business functionality, while the Laravel application establishes the replacement backend architecture.

Both implementations operate independently through separate Docker containers.

### 6.1 Backend Responsibilities

| Responsibility                    | Express     | Laravel              |
| --------------------------------- | ----------- | -------------------- |
| Application initialization        | Operational | Operational          |
| REST API routing                  | Operational | Operational          |
| Application health verification   | Operational | Operational          |
| MySQL connectivity                | Operational | Operational          |
| Automated testing                 | Operational | Operational          |
| Authentication                    | Operational | Implemented          |
| Session management                | Operational | Implemented          |
| Authentication request validation | Operational | Implemented          |
| Authorization                     | Operational | Policies implemented |
| Database schema management        | Legacy SQL  | Baseline implemented |
| Inventory and availability | Operational | Native |
| Equipment writes | Operational | Native |
| User management | Operational | Native |
| Equipment checkout                | Operational | Native               |
| Equipment returns                 | Operational | Sprint 3             |
| Equipment history                 | Operational | Sprint 3             |
| Borrower history                  | Operational | Sprint 3             |
| Overdue loan management           | Operational | Sprint 3             |

### 6.2 Existing Express Architecture

The Express application exposes REST API endpoints and coordinates existing application operations.

#### Application Entry Points

| File                | Responsibility                                             |
| ------------------- | ---------------------------------------------------------- |
| `server.js`         | Loads environment configuration and starts the HTTP server |
| `app.js`            | Configures Express, middleware, sessions, and API routes   |
| `db.js`             | Creates and exports the MySQL connection pool              |
| `migrate.js`        | Executes pending SQL database migrations                   |
| `seed.js`           | Loads development demonstration data                       |
| `reset-database.js` | Existing database reset utility                            |

#### Express API Routes

Resource routes are organized into separate modules.

| Route Group  | Responsibility                                |
| ------------ | --------------------------------------------- |
| `/equipment` | Equipment inventory and history               |
| `/users`     | User account management                       |
| `/loans`     | Equipment checkout, returns, and loan records |
| `/login`     | User authentication                           |
| `/logout`    | Session termination                           |
| `/session`   | Current authentication state                  |
| `/health`    | Application and database health               |

Protected resource operations require appropriate authentication and authorization.

#### Express Controllers

Resource controllers separate request-handling logic from route definitions.

| Controller                | Responsibility                 |
| ------------------------- | ------------------------------ |
| `equipmentControllers.js` | Equipment inventory operations |
| `loanControllers.js`      | Equipment loan operations      |
| `userControllers.js`      | User account operations        |

This separation improves maintainability and reduces the amount of business logic contained directly in route definitions.

#### Express Request Lifecycle

```mermaid
sequenceDiagram
    participant Browser as React Frontend
    participant API as Express API
    participant Auth as Authorization Middleware
    participant Controller
    participant DB as MySQL

    Browser->>API: HTTP request with session cookie
    API->>Auth: Validate session and role

    alt Authorized request
        Auth->>Controller: Forward request
        Controller->>DB: Execute database operation
        DB-->>Controller: Query result
        Controller-->>API: Application response
        API-->>Browser: HTTP response
    else Unauthorized request
        Auth-->>API: Reject request
        API-->>Browser: Authentication or authorization error
    end
```

Unauthorized requests are rejected before protected controller operations are executed.

### 6.3 Laravel Backend Architecture

The Laravel application is maintained in the `backend/` directory.

Laravel provides a structured framework for routing, middleware, dependency management, request validation, database access, authentication, authorization, and automated testing.

The framework is initialized independently from the existing Express application.

#### Laravel Application Entry Points

| File                                              | Responsibility                                                  |
| ------------------------------------------------- | --------------------------------------------------------------- |
| `backend/public/index.php`                        | HTTP application entry point                                    |
| `backend/bootstrap/app.php`                       | Application initialization and route registration               |
| `backend/artisan`                                 | Command-line application entry point                            |
| `backend/routes/api.php`                          | API route definitions                                           |
| `backend/routes/web.php`                          | Web routes and session-based authentication endpoints           |
| `backend/app/Http/Controllers/AuthController.php` | Login, logout, and current session handling                     |
| `backend/app/Http/Requests/LoginRequest.php`      | Login request validation                                        |
| `backend/app/Providers/AppServiceProvider.php` | Login rate limiter and three role gates |
| `backend/app/Enums/UserRole.php` | Supported MySQL role strings |
| `backend/app/Services/SessionAuthenticationService.php` | Retrieve the current account and invalidate stale sessions |
| `backend/app/Http/Middleware/EnsureActiveAuthenticatedUser.php` | Require a session, active user and recognized role |
| `backend/app/Http/Controllers/EquipmentController.php` | Inventory, write authorization and JSON responses |
| `backend/app/Http/Middleware/ValidateEquipmentManagementRequest.php` | Request method, query, content type and JSON checks |
| `backend/app/Http/Requests/EquipmentManagementRequest.php` | Body validation and normalization |
| `backend/app/Services/EquipmentManagementService.php` | Transactions, equipment row locks and loan protections |
| `backend/app/Http/Controllers/UserController.php` | Public directory and account response mapping |
| `backend/app/Http/Requests/UserManagementRequest.php` | Native account request format and validation |
| `backend/app/Services/UserManagementService.php` | Locked permission checks, credentials and loan history |
| `backend/app/Policies/` | User, equipment and loan permissions |
| `backend/app/Http/Controllers/BorrowerLoanController.php` | Bodyless personal loan requests, empty collections and sanitized errors |
| `backend/app/Queries/BorrowerLoanQuery.php` | Outstanding loan reads scoped to the signed-in borrower |
| `backend/config/auth.php`                         | Authentication guard and Eloquent user provider configuration   |
| `backend/config/session.php`                      | Session storage and cookie configuration                        |
| `backend/config/cors.php`                         | Trusted frontend origins and credentialed cross-origin requests |
| `backend/routes/console.php`                      | Console route definitions                                       |
| `backend/config/database.php`                     | Database connection configuration                               |
| `backend/composer.json`                           | PHP dependency configuration                                    |
| `backend/phpunit.xml`                             | PHPUnit testing configuration                                   |

#### Laravel Application Models

| File                               | Responsibility                               |
| ---------------------------------- | -------------------------------------------- |
| `backend/app/Models/User.php`      | User accounts and borrower relationships     |
| `backend/app/Models/Equipment.php` | Equipment inventory and loan history         |
| `backend/app/Models/Loan.php`      | Loan records and associated application data |

The User model supports the implemented Laravel authentication workflow through the existing application schema and authentication credential mapping.

Authentication request validation is implemented through Laravel Form Requests.

Resource policies define who may perform each operation. The application handlers still need request validation, transaction management and business logic as each workflow migrates.

Corresponding model factories are maintained in `backend/database/factories/` and provide application records for automated testing.

Eloquent models describe records and relationships. A controller must authorize the operation before returning protected data or modifying a record.

### 6.4 Laravel API Routing

Laravel routing is registered through `backend/bootstrap/app.php`.

HTTP routes are organized according to their middleware and session requirements.

| Route Source                     | Responsibility                                         |
| -------------------------------- | ------------------------------------------------------ |
| `backend/routes/api.php`         | Laravel API routes, including JSON health verification |
| `backend/routes/web.php`         | Web routes and session-based authentication endpoints  |
| Laravel Sanctum                  | CSRF cookie initialization                             |
| Laravel framework health routing | Application health monitoring                          |

Laravel automatically applies the `/api` prefix to routes registered through the API routing configuration.

Authentication routes are explicitly grouped under the `/api` prefix in `backend/routes/web.php`.

This preserves the application's JSON API interface while providing the web middleware required for session management and CSRF protection.

Laravel Sanctum stateful API middleware is also enabled to support first-party SPA communication and subsequent protected resource migration.

#### Current Laravel Endpoints

| Method | Endpoint               | Responsibility                      |
| ------ | ---------------------- | ----------------------------------- |
| GET    | `/`                    | Laravel welcome page                |
| GET    | `/up`                  | Framework health verification       |
| GET    | `/api/health`          | JSON API connectivity verification  |
| GET    | `/sanctum/csrf-cookie` | CSRF protection initialization      |
| POST   | `/api/login`           | Active user authentication          |
| GET    | `/api/session`         | Current authentication state        |
| POST   | `/api/logout`          | Authentication session invalidation |
| GET | `/api/equipment` | Native `EquipmentController@index` |
| POST | `/api/equipment` | Native `EquipmentController@store` |
| PUT | `/api/equipment/{id}` | Native `EquipmentController@update` |
| DELETE | `/api/equipment/{id}` | Native `EquipmentController@destroy` |
| GET | `/api/users` | Native `UserController@index` |
| POST | `/api/users` | Native `UserController@store` |
| PUT | `/api/users/{id}` | Native `UserController@update` |
| DELETE | `/api/users/{id}` | Native `UserController@destroy` |
| GET | `/api/loans/checkout-options` | Native `EquipmentCheckoutController@options` |
| POST | `/api/loans/checkout` | Native `EquipmentCheckoutController@store` |
| PATCH | `/api/loans/{id}/return` | Native `EquipmentReturnController` |
| GET | `/api/loans/my` | Native `BorrowerLoanController` |
| GET | `/api/loans` | Native `StaffLoanController@index` |
| GET | `/api/loans/active` | Native `StaffLoanController@active` |
| GET | `/api/loans/overdue` | Native `StaffLoanController@overdue` |
| GET | `/api/loans/borrower/{borrower_id}` | Native `StaffLoanController@borrower` |
| GET | `/api/loans/borrower/history/{borrower_id}` | Native `StaffLoanController@history` |
| GET | `/api/equipment/{id}/history` | Native `StaffLoanController@equipmentHistory` |

The Laravel framework also registers local storage routes according to its filesystem configuration.

#### Equipment history request path

The [equipment details panel](../src/Equipment.jsx) requests one [history array](authentication.md#equipment-loan-history-api) for the selected item. Changing items unmounts the old panel. A late response cannot populate the next item’s table.

After the active-account, Sanctum, staff and loan checks, [StaffLoanController](../backend/app/Http/Controllers/StaffLoanController.php) validates the request, looks up the equipment ID and checks `EquipmentPolicy::viewHistory`. [StaffLoanQuery](../backend/app/Queries/StaffLoanQuery.php) starts with `Equipment::loans()` and joins users using `Loan::borrower()`. The item lookup and joined read cost two queries regardless of the number of loans. Selecting raw database strings preserves the calendar date and wall time for the shared React formatters.

#### Equipment checkout request path

[Checkout.jsx](../src/Checkout.jsx) uses the shared API client. In Laravel mode the two [checkout routes](authentication.md#equipment-checkout-api) resolve to [EquipmentCheckoutController](../backend/app/Http/Controllers/EquipmentCheckoutController.php). [EquipmentCheckoutRequest](../backend/app/Http/Requests/EquipmentCheckoutRequest.php) checks the appropriate class-level LoanPolicy ability and validates the original request. The controller passes only the authenticated actor, the two IDs and the date to the service.

[EquipmentCheckoutService](../backend/app/Services/EquipmentCheckoutService.php) filters out open loans even when the stored status is stale. Submission locks the equipment first, then both accounts in ID order. The service reauthorizes the actor, checks availability and eligibility, compares the database day again and saves both changes in one transaction. [ADR 0017](adr/0017-native-equipment-checkout.md) covers conflicts and recovery.

#### Equipment return request path

[Loans.jsx](../src/Loans.jsx) sends the selected loan ID, condition and optional notes. The [Form Request](../backend/app/Http/Requests/EquipmentReturnRequest.php) restricts input to the [return contract](authentication.md#equipment-return-api). The [controller](../backend/app/Http/Controllers/EquipmentReturnController.php) obtains the actor from the session.

[EquipmentReturnService](../backend/app/Services/EquipmentReturnService.php) uses an initial open loan only to locate lock keys. It locks equipment first, then accounts in ID order, then reads the current open loan under lock. The policy checks the current actor. The service verifies both relationships before closing the loan and saving inventory together. [ADR 0018](adr/0018-native-equipment-returns.md) details competing requests and recovery. Both list requests now use Laravel.

#### Staff loan request path

After the [staff gate and policy checks](authorization.md#42-loan-permissions), [StaffLoanController](../backend/app/Http/Controllers/StaffLoanController.php) rejects unsupported inputs before calling [StaffLoanQuery](../backend/app/Queries/StaffLoanQuery.php). The dashboard reads the active list and counts numeric flags. The header uses the overdue collection. Both rely on the MySQL session calendar. [ADR 0020](adr/0020-native-staff-loans.md) explains the projections, query counts and rollback.

#### Borrower loan request path

[Home](../src/Home.jsx) and [My Loans](../src/MyLoans.jsx) share [useBorrowerLoans](../src/hooks/useBorrowerLoans.js). Each view loads `/loans/my` through the configured client on entry. The hook ignores late responses after an account change or unmount. A failed request leaves the totals unknown. Only a successful empty collection displays zero outstanding and zero overdue loans.

In Laravel mode the web session, active-account middleware, Sanctum and borrower gate protect [GET /api/loans/my](authentication.md#borrower-loans-api). [BorrowerLoanController](../backend/app/Http/Controllers/BorrowerLoanController.php) rejects query parameters and request bodies. [BorrowerLoanQuery](../backend/app/Queries/BorrowerLoanQuery.php) authorizes the persisted session user through `LoanPolicy` and selects their open loans using one joined query.

MySQL derives status and sorts by due date. The four projected strings avoid model serialization and per-item lookups. Counts come from that result, without a second query or staff API access. [ADR 0019](adr/0019-native-borrower-loans.md) records the date boundary and rollback plan.

#### User account request path

The staff group in [web.php](../backend/routes/web.php) requires an active session, Sanctum and the staff gate. [UserManagementRequest](../backend/app/Http/Requests/UserManagementRequest.php) checks the original JSON and exposes only validated fields. [UserController](../backend/app/Http/Controllers/UserController.php) projects the six public fields and maps application errors to the [account API](authentication.md#user-management-api).

[UserManagementService](../backend/app/Services/UserManagementService.php) loads the current actor and target in ID order under a write lock. It checks the actor again, runs the matching policy and writes in one transaction. Deletion checks `User::loans()` before MySQL enforces the restrictive borrower key. [ADR 0016](adr/0016-native-user-management.md) explains why permissions must be checked after waiting for the lock.

React resolves user details from the directory. The history panel loads native borrower history and inventory together and matches equipment by ID.

#### Inventory read path

`backend/routes/web.php` registers the collection under the session-backed `api` group. After session startup, `auth.active` revokes deleted or inactive accounts before `auth:sanctum`. The controller authorizes `viewAny` against `Equipment::class`. The middleware priority in `backend/bootstrap/app.php` also places account checks before model binding.

The controller selects nine equipment columns and uses `withExists` on `Equipment::loans()` with a non-null `active_equipment_id`. One inventory query covers both data sources. No loan models are hydrated. For an active loan, only a stored `available` value changes to `checked_out` in the response. The mapper passes through raw MySQL timestamps and excludes the internal existence flag.

React resolves details from the array and applies search and filters locally. Test-only routes under `/api/testing` remain separate.

#### Equipment write path

1. The session-backed route group checks CSRF, active account, Sanctum authentication and staff access. The request middleware checks the HTTP method and payload format. POST and PUT use a Form Request to validate the original JSON body.
2. The controller authorizes creation against the equipment class. For update and deletion it loads the requested item for the policy check. The service then reads the row again with `lockForUpdate()` inside a transaction. This second read observes committed checkout or return changes after a lock wait.
3. The service writes only approved fields. It checks active loans before a conflicting status change and checks all loan history before deletion. It leaves status and condition untouched independently when React requests preservation. MySQL enforces asset tag uniqueness and foreign keys.
4. React refreshes inventory after successful creation or modification and removes a deleted row locally. See the [request and response contract](authentication.md#equipment-management-api).

The bridge rejects all destinations, including equipment history. No application route resolves to `AuthBridgeController`.

#### Authentication Route Responsibilities

Authentication requests are handled through `AuthController`.

The login endpoint uses `LoginRequest` for request-body validation and the named login rate limiter registered through `AppServiceProvider`.

Login and logout requests require valid CSRF protection.

Session retrieval returns the current authentication state and approved user information without requiring a new CSRF initialization request.

Authentication endpoint contracts, response examples, and error status codes are documented in the [Authentication and API Reference](authentication.md#authentication-api).

#### Laravel Health Verification

The built-in `/up` endpoint verifies that Laravel can initialize and process an HTTP request.

The custom `/api/health` endpoint verifies API routing and JSON response handling.

```json
{
  "app": "Equipment Rental",
  "backend": "Laravel",
  "status": "up"
}
```

The current Laravel health endpoint does not independently verify database connectivity.

Database connectivity is verified separately through automated PHPUnit tests and database diagnostics.

### 6.5 Laravel Request Lifecycle

The current Laravel API health endpoint uses a direct route handler.

```mermaid
sequenceDiagram
    participant Client as React API Client
    participant Router as Laravel Router
    participant Handler as Health Route Handler

    Client->>Router: GET /api/health
    Router->>Handler: Execute route
    Handler-->>Router: JSON response
    Router-->>Client: HTTP 200 OK
```

#### Laravel Authentication Request Lifecycle

Laravel authentication requests use web middleware, server-side sessions, request validation, the web authentication guard, and Eloquent user retrieval.

```mermaid
sequenceDiagram
    participant Client as React Authentication Client
    participant Web as Laravel Web Middleware
    participant Auth as Authentication Controller
    participant Guard as Web Guard
    participant DB as MySQL

    Client->>Web: Initialize CSRF protection
    Web-->>Client: Session and CSRF cookies
    Client->>Web: POST /api/login with CSRF token
    Web->>Web: Validate CSRF and apply rate limits
    Web->>Auth: Forward validated login request
    Auth->>Guard: Authenticate active account
    Guard->>DB: Retrieve user credentials
    DB-->>Guard: User account

    alt Valid credentials and active account
        Guard-->>Auth: Authenticated user
        Auth->>Auth: Regenerate session identifier
        Auth-->>Client: Approved user information
    else Authentication rejected
        Guard-->>Auth: Authentication failure
        Auth-->>Client: Generic authentication error
    end
```

Invalid login request bodies, CSRF failures, and rate-limited requests are rejected before successful authentication can occur.

#### Future Protected Resource Lifecycle

As application functionality is migrated, protected business operations will use an expanded request lifecycle.

```mermaid
sequenceDiagram
    participant Client as React Frontend
    participant Router as Laravel Router
    participant Auth as Authentication Middleware
    participant Policy as Authorization
    participant Controller
    participant Service as Application Service
    participant Model as Eloquent Model
    participant DB as MySQL

    Client->>Router: API request
    Router->>Auth: Verify authentication
    Auth->>Policy: Verify permissions

    alt Authorized request
        Policy->>Controller: Forward validated request
        Controller->>Service: Execute application operation
        Service->>Model: Perform data operation
        Model->>DB: Execute database query
        DB-->>Model: Query result
        Model-->>Service: Application data
        Service-->>Controller: Operation result
        Controller-->>Client: JSON response
    else Unauthorized request
        Policy-->>Client: Authorization error
    end
```

The expanded lifecycle represents the intended architecture for future application features. Implementation details may vary according to the requirements of each operation.

### 6.6 Incremental Backend Migration

Existing application functionality will be migrated through individual, testable development stories.

Each migrated feature should follow a consistent verification process.

1. Review the existing Express implementation.
2. Identify functional and authorization requirements.
3. Review database relationships and constraints.
4. Implement the corresponding Laravel functionality.
5. Implement automated Laravel tests.
6. Verify API response compatibility.
7. Update the applicable React API requests.
8. Perform integration and regression testing.
9. Verify existing functionality remains operational.
10. Retire obsolete Express functionality after verification.

This process reduces migration risk and allows individual features to be reviewed independently.

### 6.7 Backend Retirement Criteria

The existing Express backend will remain available until the following conditions have been satisfied:

- Required business operations are implemented in Laravel.
- Authentication and authorization requirements are satisfied.
- Database relationships and existing records are preserved.
- React communicates successfully with the replacement endpoints.
- Automated integration and regression tests pass.
- Production deployment requirements are verified.
- Obsolete dependencies and configuration are identified.
- Application documentation reflects the replacement architecture.

Express retirement is planned for Sprint 4.

Node.js may remain part of the frontend development and build environment after the Express backend is retired.

## 7. Authentication and Authorization

Equipment Rental supports session-based authentication through both Express and Laravel during the transitional backend migration.

Authentication determines the identity of a user.

Authorization determines which application resources and operations that user is permitted to access.

Express remains the default authentication provider and continues to enforce existing application resource authorization.

Laravel authentication is implemented through Laravel Sanctum, the Laravel web authentication guard, Eloquent user models, and server-side sessions.

Laravel now has server-side gates and policies. Express continues to handle the protected application operations while the replacement routes are developed.

| Capability                  | Express     | Laravel                         |
| --------------------------- | ----------- | ------------------------------- |
| User login                  | Implemented | Implemented                     |
| User logout                 | Implemented | Implemented                     |
| Current session retrieval   | Implemented | Implemented                     |
| Existing bcrypt credentials | Supported   | Supported                       |
| Session storage             | SQLite      | File-based development sessions |
| Role retrieval              | Implemented | Implemented                     |
| Resource authorization | Resource and target checks | Active session and role gates |
| Rental workflows | Implemented | Native equipment and account management, checkout, return, personal and staff loans, borrower and equipment history |

The complete Laravel authentication API, development configuration, and verification procedures are documented in the [Authentication and API Reference](authentication.md).

### 7.1 Existing Express Authentication Process

The existing authentication process consists of the following operations:

1. A user submits an email address and password.
2. Express retrieves the corresponding user record from MySQL.
3. The backend verifies that the account is active.
4. bcrypt compares the submitted password with the stored password hash.
5. A successful login regenerates the session identifier.
6. The user's ID and role are stored in the server-side session.
7. The browser receives a session cookie.
8. Subsequent authenticated requests include the session cookie.

Logging out destroys the server-side session and clears the associated session cookie.

```mermaid
sequenceDiagram
    participant User
    participant React as React Frontend
    participant Express as Express Backend
    participant DB as MySQL
    participant Session as SQLite Session Store

    User->>React: Submit login credentials
    React->>Express: POST /login
    Express->>DB: Retrieve user account
    DB-->>Express: User record

    alt Valid credentials and active account
        Express->>Express: Verify password hash
        Express->>Session: Create authenticated session
        Session-->>Express: Session stored
        Express-->>React: Session cookie and user information
        React-->>User: Display authorized interface
    else Invalid credentials or inactive account
        Express-->>React: Authentication error
        React-->>User: Display login feedback
    end
```

### 7.2 Existing Express Session Storage

Authentication sessions are managed through:

- `express-session`
- `connect-sqlite3`

Existing session information is stored in:

```text
sessions.sqlite
```

The browser receives a session identifier while authenticated session information is maintained on the server.

Session configuration is controlled through application environment variables, including:

| Variable         | Responsibility              |
| ---------------- | --------------------------- |
| `SESSION_SECRET` | Session signing             |
| `SECURE_COOKIES` | Secure cookie configuration |
| `NODE_ENV`       | Application environment     |

Production session configuration requires separate verification and secure environment-specific credentials.

### 7.3 Role-Based Access Control

The application currently supports three user roles.

| Role            | Primary Responsibilities                                 |
| --------------- | -------------------------------------------------------- |
| Borrower        | Equipment browsing and personal outstanding loan access  |
| Lab Staff       | Equipment, checkout, return, and borrower management     |
| Department Lead | Administrative oversight and authorized staff management |

The existing `middleware/auth.js` module provides authentication and authorization functionality.

Responsibilities include:

- Application role definitions.
- Session authentication.
- Account status verification.
- Role-based authorization.
- Protected resource access controls.

#### Laravel authorization flow

On native equipment and account requests, `auth.active` runs after session startup and before Sanctum and route binding. Direct Express mode enforces its own resource rules.

```mermaid
flowchart TD
    A[Session-backed request] --> B{Active account?}
    B -->|No| C[401 and revoke stale session]
    B -->|Yes| D{Recognized role?}
    D -->|No| E[403]
    D -->|Yes| F{Bound resource missing?}
    F -->|Yes| G[404]
    F -->|No| H{Policy allows operation?}
    H -->|No| E
    H -->|Yes| I[Continue to handler]
```

The diagram starts after any applicable CSRF checks. `GET /api/session` remains a separate lookup that returns a signed-out state to guests.

| Gate | Active roles | Use |
| --- | --- | --- |
| `access-borrower` | Borrower | Personal outstanding loans |
| `access-staff` | Lab Staff and Department Lead | Shared operational permissions |
| `access-department-lead` | Department Lead | Privileged account changes |

Laravel discovers the policies in `app/Policies`. The policies consult these gates using the actor supplied by the authorization system. A Department Lead cannot bypass the borrower-only or self-deletion rules.

- `UserPolicy` checks both the target account and requested role for updates. Lab Staff can only keep an existing borrower in the borrower role. Production writes must preserve that condition if the target changes concurrently.
- `EquipmentPolicy` permits browsing by all active roles. Equipment history and inventory changes require a staff role.
- `LoanPolicy` separates personal access from the eight staff operations. For a single personal loan, ownership and a null return date are required. For the collection, `BorrowerLoanQuery` resolves the web guard user, authorizes personal access and limits the SQL query through `loans()`. Only item name, checkout date, due date and status leave the query.

See the [endpoint mapping](authorization.md#4-resource-permission-matrix) for the exact ability assigned to each operation.

### 7.4 Frontend and Backend Authorization

Authorization is implemented across multiple application layers.

#### Frontend Responsibilities

- Display appropriate navigation options.
- Restrict access to role-specific pages.
- Redirect unauthenticated users.
- Display authorization feedback.
- Maintain the current user's authentication state.

#### Backend Responsibilities

- Validate authenticated sessions.
- Verify account status.
- Enforce role-based permissions.
- Validate ownership of protected resources.
- Reject unauthorized requests.
- Prevent unauthorized changes to application data.

Backend authorization is the authoritative access control mechanism.

### 7.5 Laravel Authentication Architecture

Laravel authentication uses session-based authentication designed for the first-party React application.

The implementation integrates Laravel Sanctum, the web authentication guard, Eloquent user retrieval, server-side sessions, CSRF protection, and login rate limiting.

#### Authentication Components

| Component                  | Responsibility                                                        |
| -------------------------- | --------------------------------------------------------------------- |
| `AuthController`           | Login, logout, current session retrieval, and approved user responses |
| `LoginRequest`             | Login request-body validation                                         |
| `User`                     | Authentication credential mapping and existing bcrypt compatibility   |
| `AppServiceProvider` | Credential and IP-based login rate limiting and role gates |
| `SessionAuthenticationService` | Shared web guard lookup, logout and stale session revocation |
| `EnsureActiveAuthenticatedUser` | Enforce session and role requirements on protected routes |
| Laravel web guard          | Session-based authentication                                          |
| Laravel Sanctum            | First-party SPA authentication support and CSRF initialization        |
| Laravel session middleware | Server-side session persistence                                       |
| Laravel CSRF middleware    | State-changing request protection                                     |
| Laravel CORS configuration | Credentialed requests from trusted frontend origins                   |

#### Authentication Architecture

```mermaid
flowchart TD
    A[React Authentication Service]
    B[Shared API Client]
    C[Sanctum CSRF Initialization]
    D[Laravel Web Middleware]
    E[Login Rate Limiter]
    F[Login Request Validation]
    G[Authentication Controller]
    H[Laravel Web Guard]
    I[Eloquent User Model]
    J[(MySQL Users)]
    K[Server-Side File Sessions]

    A --> B
    B -->|State-changing requests| C
    C --> D
    B -->|Session retrieval| D
    D -->|Login| E
    E --> F
    F --> G
    D -->|Session or logout| G
    G --> H
    H --> I
    I --> J
    H --> K
```

Laravel authentication operates independently from Express authentication sessions.

The frontend selects the active authentication provider through `VITE_AUTH_PROVIDER`.

### 7.6 Laravel Authentication Workflows

#### Login

The Laravel login workflow performs the following operations:

1. Initialize Sanctum CSRF protection.
2. Submit the email address and password through the request body.
3. Verify CSRF protection.
4. Apply credential and IP-based login rate limits.
5. Validate the submitted request body.
6. Retrieve and authenticate an active user through the web guard.
7. Regenerate the session identifier following successful authentication.
8. Return the approved user information.
9. Update the shared React authentication state.

Login credentials must be supplied through the request body. Query parameters cannot supply or complete authentication credentials.

Email addresses must be valid email strings containing no more than 255 characters. Passwords must be nonempty strings.

Inactive accounts, nonexistent accounts, and invalid credentials receive the same generic authentication error.

#### Current Session Retrieval

The frontend retrieves authentication state through `GET /api/session`.

Authenticated responses include the current user's approved attributes.

Unauthenticated, expired, and invalid sessions return an unauthenticated response.

The session endpoint retrieves current account information through the authentication provider and reflects changes to existing user roles.

Sessions associated with inactive or deleted accounts are invalidated when the session endpoint detects the account change.

Session responses include `Cache-Control: no-store` to prevent caching of authentication state.

#### Logout

The Laravel logout workflow performs the following operations:

1. Initialize CSRF protection.
2. Submit a credentialed logout request.
3. Remove authentication information through the web guard.
4. Invalidate the existing session.
5. Regenerate the CSRF token.
6. Return the logout response.
7. Clear the authenticated frontend user state following successful logout.

Guest logout is supported when the request satisfies CSRF requirements.

#### Authentication Response Attributes

Authentication responses expose only the following user attributes:

| Attribute | Responsibility                       |
| --------- | ------------------------------------ |
| `id`      | Existing application user identifier |
| `name`    | User display name                    |
| `email`   | User email address                   |
| `role`    | Current application role             |

Password hashes and other unapproved account attributes are excluded from authentication responses.

#### Authentication Error Handling

| HTTP Status | Responsibility                             |
| ----------- | ------------------------------------------ |
| 400         | Invalid authentication request body        |
| 401         | Invalid credentials or unavailable account |
| 419         | CSRF token mismatch                        |
| 429         | Login rate limit exceeded                  |

Authentication failures preserve the application's existing JSON error response structure.

The frontend API client preserves HTTP error status codes and extracts server-provided error messages.

### 7.7 Laravel Session Configuration

Laravel uses file-based session storage during local development.

| Configuration                     | Development Value                         |
| --------------------------------- | ----------------------------------------- |
| Session driver                    | `file`                                    |
| Session lifetime                  | 120 minutes                               |
| Session cookie                    | `equipment_rental_session`                |
| Session cookie path               | `/`                                       |
| Session cookie domain             | Host-specific                             |
| HTTP-only session cookie          | Enabled                                   |
| SameSite policy                   | `lax`                                     |
| Secure cookie                     | Disabled for local HTTP                   |
| Stored session payload encryption | Disabled                                  |
| Session cookie encryption         | Enabled through Laravel cookie middleware |
| Cache store                       | `file`                                    |
| Queue connection                  | `sync`                                    |

The dedicated Laravel session cookie distinguishes Laravel authentication from existing Express authentication cookies.

Laravel file-based development sessions and cache storage operate without requiring additional application database tables.

Session cookie encryption and stored session payload encryption are separate configuration controls.

The authentication session cookie is HTTP-only and cannot be accessed directly through frontend JavaScript.

The Laravel automated testing environment uses independent in-memory session and cache configuration.

Production session storage, cookie configuration, and authentication behavior require deployment-specific verification.

### 7.8 Cross-Site Request Forgery Protection

Laravel authentication retains the framework's CSRF middleware for state-changing requests.

The React frontend initializes CSRF protection through `GET /sanctum/csrf-cookie`.

```mermaid
sequenceDiagram
    participant React as React API Client
    participant Sanctum as Laravel Sanctum
    participant Laravel as Laravel Web Routes

    React->>Sanctum: GET /sanctum/csrf-cookie
    Sanctum-->>React: HTTP 204 and cookies
    React->>React: Read and decode XSRF-TOKEN
    React->>Laravel: POST with X-XSRF-TOKEN and session cookie

    alt Valid CSRF token
        Laravel-->>React: Authentication response
    else Invalid or missing CSRF token
        Laravel-->>React: HTTP 419 JSON error
    end
```

The JavaScript-accessible `XSRF-TOKEN` cookie allows the frontend to submit the required CSRF header.

The authentication session cookie remains HTTP-only.

Authentication routes are not exempted from CSRF protection.

The Laravel bootstrap configuration standardizes authentication CSRF failures as JSON responses for the login and logout endpoints.

### 7.9 Cross-Origin Resource Sharing

Laravel supports credentialed requests from explicitly configured frontend origins.

The local development configuration includes:

| Configuration           | Development Value       |
| ----------------------- | ----------------------- |
| Trusted frontend origin | `http://localhost:5173` |
| Trusted frontend origin | `http://127.0.0.1:5173` |
| Sanctum stateful domain | `localhost:5173`        |
| Sanctum stateful domain | `127.0.0.1:5173`        |
| Credential support      | Enabled                 |
| API CORS path           | `api/*`                 |
| Sanctum CORS path       | `sanctum/csrf-cookie`   |

CORS configuration controls browser cross-origin request permissions.

Sanctum stateful domain configuration identifies trusted first-party frontend domains for stateful API requests.

Both configurations must reflect the intended deployment environment.

Production origins and domains require explicit environment-specific configuration.

### 7.10 Login Rate Limiting

Laravel registers a named login rate limiter through `AppServiceProvider`.

Two independent rate limits are applied to login requests.

| Rate Limit               | Maximum Requests | Window     |
| ------------------------ | ---------------: | ---------- |
| IP address               |               30 | One minute |
| Email and IP combination |                5 | One minute |

Email addresses are trimmed and converted to lowercase when constructing credential-based rate limiter keys.

Credential-based rate limiter keys are hashed using SHA-256 to avoid storing plaintext email addresses in those keys.

Rate limiting applies to login requests, including requests that contain valid credentials.

Exceeding either applicable limit returns HTTP `429 Too Many Requests` with rate limiting response headers.

Authentication becomes available again after the applicable limit expires.

Development rate limiter state uses the configured Laravel cache store.

### 7.11 Existing Credential Compatibility

Laravel authentication uses the existing MySQL `users` table and its `password_hash` column.

The Eloquent User model maps Laravel's authentication credential retrieval to the existing password column.

Legacy Node.js bcrypt hashes using the `$2b$` prefix are normalized in memory to the PHP-compatible `$2y$` representation.

Prefix normalization does not modify the stored password hash.

Existing compatible credentials do not require password resets or bulk password conversion.

Laravel's normal password rehashing behavior may apply when a stored password hash requires rehashing.

The default development bcrypt work factor is 12.

The existing application schema does not include a remember-token column. Persistent remember-me authentication is disabled.

### 7.12 Authentication and Authorization Boundaries

Laravel authentication establishes the user's identity and returns the user's current application role.

The existing application roles remain:

- `borrower`
- `lab_staff`
- `department_lead`

Express continues to enforce resource authorization for existing application functionality.

Sprint 2 verified policies and queries in isolation and through temporary HTTP routes. Issue #39 moves the borrower authorization suite to the live route. Issue #40 exercises all five staff reads through their production routes.

The following requirements must be maintained during subsequent resource migration:

- Preserve existing user accounts and identifiers.
- Preserve historical relationships between users and loans.
- Enforce appropriate resource access restrictions for each role.
- Prevent inactive accounts from accessing protected functionality.
- Prevent unauthorized access to borrower information.
- Protect stored credentials and session information.
- Verify authorization through automated tests.
- Enforce account revocation requirements on protected resources.
- Review session invalidation requirements during backend transition.

Frontend route restrictions and navigation controls supplement server-side access control.

Each migrated Laravel resource must independently enforce its authentication and authorization requirements.

Keep Express available until the replacement workflows pass end-to-end authentication, authorization and data integrity checks.

## 8. Database Architecture

Equipment Rental uses MySQL 8.0 as its primary relational database management system.

The database maintains persistent application records, relationships between application entities, equipment availability, and historical rental information.

During the backend migration, both Express and Laravel connect to the existing development database.

### 8.1 Database Environments

Local development shares one persistent database. Each test suite has a separate disposable database by default.

| Configuration     | Development          | Laravel tests           | Express tests            |
| ----------------- | -------------------- | ----------------------- | ------------------------ |
| MySQL version     | 8.0                  | 8.0                     | 8.0                      |
| Database          | `equipment_checkout` | `equipment_rental_test` | `equipment_express_test` |
| Compose host      | `db`                 | `db_test`               | `db_express_test`        |
| Internal port     | 3306                 | 3306                    | 3306                     |
| Published address | `127.0.0.1:3306`     | None                    | None                     |
| Storage           | `mysql_data` volume  | `tmpfs`                 | `tmpfs`                  |

The separate `bridge-test` profile runs both backends against `equipment_bridge_test` on `db_bridge_test:3306`. This temporary database has no published host port.

The existing development database name is retained during the migration to preserve compatibility with the Express backend.

Any future database renaming will require a separate migration decision.

### 8.2 Database Connectivity

Express and Laravel use independent database connection implementations.

| Backend | Connection Technology |
| ------- | --------------------- |
| Express | `mysql2/promise`      |
| Laravel | PDO MySQL             |

Database connection settings are supplied through environment variables and Docker Compose service configuration.

Within the Docker network, application containers communicate with MySQL through Docker service names.

```mermaid
flowchart TD
    A[Express app] -->|mysql2| D[(db)]
    B[Laravel app] -->|PDO MySQL| D
    D --> F[mysql_data volume]
    C[Laravel tests] --> E[(db_test)]
    X[Express tests] --> Y[(db_express_test)]
    E --> G[Laravel tmpfs]
    Y --> Z[Express tmpfs]
```

The diagram shows default connections. For the compatibility check, the Express test container connects to `db_test` after Laravel creates the schema. The command bypasses the historical SQL runner. See [verification and recovery](database-migration.md#6-verification-and-recovery).

### 8.3 Existing Database Tables

The original database has five application tables. Laravel adds a separate `migrations` ledger during installation or adoption. Its presence alone does not prove the baseline succeeded.

| Table               | Responsibility                                       |
| ------------------- | ---------------------------------------------------- |
| `app_setup`         | Application initialization information               |
| `equipment`         | Equipment inventory and availability                 |
| `loans`             | Equipment checkout and return records                |
| `schema_migrations` | Existing SQL migration execution history             |
| `users`             | User accounts, roles, and authentication information |
| `migrations` | Laravel migration history |
| `auth_bridge_nonces` | Unique request nonces with indexed expiration times |

### 8.4 Primary Application Entities

#### Users

The `users` table stores application account information.

Important fields include:

| Field           | Responsibility                   |
| --------------- | -------------------------------- |
| `id`            | Unique user identifier           |
| `name`          | User display name                |
| `email`         | Unique account email address     |
| `password_hash` | Hashed authentication credential |
| `role`          | Assigned application role        |
| `is_active`     | Account activation status        |

Additional timestamp fields support record tracking.

User records are associated with equipment loans through the borrower identifier.

#### Equipment

The `equipment` table stores inventory information.

Important fields include:

| Field                 | Responsibility                         |
| --------------------- | -------------------------------------- |
| `id`                  | Unique equipment identifier            |
| `name`                | Equipment name                         |
| `asset_tag`           | Unique inventory asset identifier      |
| `description`         | Equipment description                  |
| `location`            | Equipment storage or assigned location |
| `status`              | Current equipment status               |
| `equipment_condition` | Recorded physical condition            |

Equipment records are associated with historical and active loans.

#### Loans

The `loans` table maintains equipment checkout and return transactions.

Important fields include:

| Field                 | Responsibility                                         |
| --------------------- | ------------------------------------------------------ |
| `id`                  | Unique loan identifier                                 |
| `borrower_id`         | Reference to the borrowing user                        |
| `equipment_id`        | Reference to the equipment item                        |
| `checkout_date`       | Checkout date and time                                 |
| `due_date`            | Required return calendar date                          |
| `return_date`         | Actual return date and time                            |
| `return_condition`    | Equipment condition upon return                        |
| `active_equipment_id` | Generated identifier supporting active loan uniqueness |

Additional information includes return condition notes and record timestamps.

### 8.5 Entity Relationship Diagram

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

The diagram represents the primary application entities and their relationships.

Additional fields, generated columns, indexes, and constraints are defined in the existing SQL migration files.

### 8.6 Database Relationships

#### User to Loans

A user may have multiple historical or active equipment loans.

Each loan references a single borrower through `borrower_id`.

#### Equipment to Loans

An equipment item may have multiple historical loan records.

Each loan references a single equipment item through `equipment_id`.

An equipment item may have only one active loan at a time.

#### Historical Relationships

Existing relationships between users, equipment, and completed loans must remain intact during backend and database migration.

Changes to account or inventory records must preserve historical transaction integrity.

### 8.7 Database Constraints

Existing database constraints and application validation maintain data integrity.

Key requirements include:

- User email addresses must be unique.
- Equipment asset tags must be unique.
- Loans must reference existing users.
- Loans must reference existing equipment.
- Due dates cannot precede checkout dates.
- Return dates cannot precede checkout dates.
- Equipment cannot have multiple active loans simultaneously.
- Historical loan relationships restrict deletion of referenced records.

A unique constraint on the generated `active_equipment_id` column prevents multiple active loans for the same equipment item.

The Laravel baseline validates these protections. On return, MySQL sets the generated value to NULL so another checkout can succeed without deleting the earlier loan.

### 8.8 Express Database Connection Pool

The existing Express backend uses `mysql2/promise` to create a shared MySQL connection pool.

The connection pool is maintained in:

```text
db.js
```

Responsibilities include:

- Reusing database connections.
- Supporting asynchronous database operations.
- Applying database connection configuration.
- Supporting consistent date handling.

Database connection pooling reduces the overhead of establishing a separate database connection for every application request.

### 8.9 Laravel Database Connectivity

Laravel database configuration is maintained through:

```text
backend/config/database.php
```

The development container receives its database connection settings through Docker Compose.

Laravel database connectivity requires the PDO MySQL extension.

The PHP internationalization extension is also available to support framework functionality, including database diagnostic output.

Development database information can be inspected using:

```bash
docker compose exec laravel php artisan db:show
```

This command provides database information without intentionally modifying existing application records.

Laravel database connectivity was established and verified during Sprint 1.

### 8.10 Eloquent Models and Relationships

Laravel Eloquent model integration was implemented during Sprint 2 under Issue #23.

The implementation preserves the existing application database schema without introducing additional schema migrations.

#### Model Configuration

| Model     | Database Table | Primary Key | Timestamp Management |
| --------- | -------------- | ----------- | -------------------- |
| User      | `users`        | `id`        | MySQL                |
| Equipment | `equipment`    | `id`        | MySQL                |
| Loan      | `loans`        | `id`        | MySQL                |

All three models explicitly configure their database tables and primary keys. Eloquent timestamp management is disabled because MySQL manages creation and modification timestamps.

#### Model Relationships

| Model     | Relationship | Related Model | Foreign Key    |
| --------- | ------------ | ------------- | -------------- |
| User      | HasMany      | Loan          | `borrower_id`  |
| Equipment | HasMany      | Loan          | `equipment_id` |
| Loan      | BelongsTo    | User          | `borrower_id`  |
| Loan      | BelongsTo    | Equipment     | `equipment_id` |

```mermaid
erDiagram
    USER ||--o{ LOAN : borrows
    EQUIPMENT ||--o{ LOAN : associated_with
```

The User model retrieves associated borrower loans through `loans()`. The Equipment model retrieves equipment loan history through `loans()`.

The Loan model retrieves its associated user through `borrower()` and its associated equipment through `equipment()`.

Relationships support lazy and eager loading. Database foreign key restrictions preserve historical records by preventing deletion of referenced users and equipment.

#### Mass-Assignment Protection

Each model defines an explicit allowlist of attributes permitted for mass assignment.

| Model     | Fillable Attributes                                                   |
| --------- | --------------------------------------------------------------------- |
| User      | `name`, `email`                                                       |
| Equipment | `name`, `asset_tag`, `description`, `location`, `equipment_condition` |
| Loan      | `due_date`, `return_condition`, `return_condition_notes`              |

Sensitive attributes, account roles, activation settings, equipment status, loan associations, and lifecycle timestamps are excluded from mass assignment.

These protections restrict bulk attribute assignment. They do not prevent explicit attribute assignment and are not a substitute for authorization or request validation.

The generated `active_equipment_id` column remains controlled by MySQL and must not be assigned by application code.

#### Attribute Casting

The models configure attribute casting to maintain consistent PHP representations of database values.

| Model     | Attributes                                           | Cast           |
| --------- | ---------------------------------------------------- | -------------- |
| User      | `password_hash`                                      | Hashed         |
| User      | `is_active`                                          | Boolean        |
| User      | `created_at`, `updated_at`                           | Datetime       |
| Equipment | `created_at`, `updated_at`                           | Datetime       |
| Loan      | `borrower_id`, `equipment_id`, `active_equipment_id` | Integer        |
| Loan      | `due_date`                                           | Date (`Y-m-d`) |
| Loan      | `checkout_date`, `return_date`                       | Datetime       |
| Loan      | `created_at`, `updated_at`                           | Datetime       |

Loan due dates preserve calendar-date semantics during serialization. Checkout and return timestamps retain date and time information.

#### Authentication Field Compatibility

The User model extends Laravel's authenticatable model and maps authentication password retrieval to the existing `password_hash` column.

The model applies Laravel's hashed attribute cast and excludes `password_hash` from array and JSON serialization.

Remember-token support is disabled because the existing application schema does not contain a remember-token column.

Existing role values remain unchanged:

- `borrower`
- `lab_staff`
- `department_lead`

The implemented Laravel authentication workflow uses the existing user identifiers, account status, email addresses, roles, and password hashes.

Existing Node.js bcrypt credentials using the `$2b$` prefix are normalized in memory to the `$2y$` representation during authentication.

This compatibility behavior preserves the stored password hash during prefix normalization.

Compatible existing credentials do not require password resets, replacement user accounts, or bulk password conversion. Laravel's normal password rehashing behavior may apply when necessary.

Authentication responses explicitly restrict returned user attributes to `id`, `name`, `email`, and `role`.

Existing user identifiers and historical loan relationships remain compatible with Laravel authentication.

The authorization layer reads existing role and activation fields without changing the model casts or the database schema. Role values remain strings when serialized.

#### Model Factories

| Factory                | Responsibility                               |
| ---------------------- | -------------------------------------------- |
| `UserFactory.php`      | Generate compatible user account records     |
| `EquipmentFactory.php` | Generate equipment inventory records         |
| `LoanFactory.php`      | Generate loans with associated model records |

Factories provide synthetic application records for automated testing.

The Loan factory creates associated borrower and equipment records by default. Factory-generated associations do not replace production checkout transaction logic.

#### Database Integrity

MySQL remains responsible for enforcing:

- Unique email addresses.
- Unique equipment asset tags.
- Valid borrower and equipment references.
- Historical record preservation through restricted foreign keys.
- Valid checkout, due, and return date relationships.
- Generated active-equipment values.
- Prevention of multiple simultaneous active loans for the same equipment.

Eloquent provides the application data-access foundation without replacing database constraints or modifying the existing schema.

### 8.11 Database Testing Isolation

Laravel automated testing uses an independent MySQL service.

The testing environment is configured through:

- `compose.yaml`
- `backend/phpunit.xml`
- `backend/tests/Feature/DatabaseConnectionTest.php`

Automated verification currently confirms:

- Laravel is running in the testing environment.
- The configured database driver is MySQL.
- The configured database host is `db_test`.
- The configured database name is `equipment_rental_test`.
- The expected testing database username is configured.
- MySQL confirms the selected testing database.
- Read-only database queries execute successfully.

Before resetting tables, `DatabaseBaselineTest` calls `assertIsolatedTestDatabase()` in [TestCase.php](../backend/tests/TestCase.php). It checks the testing environment, configured driver, host, port, database and username, then queries `SELECT DATABASE()` on the write connection. Keep table resets confined to the verified test database. Account for nonce storage when recreating the full schema.

`EloquentModelsTest` also calls `assertIsolatedTestDatabase()` before resetting application tables and applying Laravel migrations. This ensures that model operations and constraint verification execute exclusively against the isolated MySQL testing database.

The Eloquent suite uses explicit schema preparation instead of Laravel's automatic database refresh mechanism because the application baseline intentionally prevents destructive rollback.

`DatabaseSeederTest` uses the same isolated MySQL testing infrastructure to verify development data creation, existing record preservation, environment restrictions, connection safeguards, transactional rollback, and coordinated seeder execution.

The development seeders independently validate the application environment, default database connection, MySQL driver, configured host, port, database name, username, and actual selected write database.

The approved local development and testing database configurations are explicitly defined in the shared `DevelopmentSeeder` class.

Database recovery rehearsals use separate Docker Compose projects to isolate restored historical records from the original development database.

Automated database resets, backup restoration rehearsals, and development seeding verification must never modify the original persistent development database.

The default Express `test` command checks `NODE_ENV`, host, database and username before running the historical migrations and Jest. Overriding the command bypasses those checks. Verify the actual connection before any manual compatibility run.

## 9. Database Migrations and Seed Data

The [Laravel baseline](../backend/database/migrations/2026_12_19_044708_establish_equipment_rental_baseline.php) supports empty databases and compatible Express installations. Issue #22 verified both paths on isolated MySQL 8. Adoption of the persistent development database and deployment to DreamHost remain pending.

### 9.1 Existing SQL Migrations

Existing SQL migrations are maintained in the root `migrations/` directory.

| Migration                            | Responsibility                        |
| ------------------------------------ | ------------------------------------- |
| `001_initial.sql`                    | Initial application setup             |
| `002_create_users.sql`               | User account table                    |
| `003_create_equipment.sql`           | Equipment inventory table             |
| `004_create_loans.sql`               | Loan table and relational constraints |
| `005_add_admin_user.sql`             | Historical administrator migration    |
| `009_add_return_condition_notes.sql` | Equipment return condition notes      |
| `010_add_equipment_location.sql`     | Equipment location information        |
| `011_change_loan_due_date.sql`       | Calendar-based loan due dates         |

Migration 005 retains its historical filename and now executes only `SELECT 1`.

Default administrator provisioning was moved into development-only seed data during the original application hardening process.

New development installations require database seeding to populate demonstration accounts.

### 9.2 Existing Migration Process

The Express migration runner is maintained in:

```text
migrate.js
```

The migration process performs the following operations:

1. Establishes a database connection.
2. Creates the `schema_migrations` tracking table when necessary.
3. Retrieves previously completed migrations.
4. Reads SQL migration files in filename order.
5. Skips previously completed migrations.
6. Executes pending migrations.
7. Records successfully completed migrations.

The Compose `app` service runs `npm start` without executing SQL migrations. The diagram describes the explicit legacy runner used by the isolated Express suite and the Node.js CI job. Never run it against a Laravel-created schema. Its empty Express ledger would trigger a replay.

```mermaid
flowchart TD
    A[Run npm run migrate]
    B[Connect to MySQL]
    C[Read Migration History]
    D[Identify Pending Migrations]
    E{Pending Migrations?}
    F[Execute SQL Migration]
    G[Record Completed Migration]
    H[Exit successfully]

    A --> B
    B --> C
    C --> D
    D --> E
    E -->|Yes| F
    F --> G
    G --> D
    E -->|No| H
```

Migration failures must be investigated before continuing application startup or deployment.

### 9.3 Development Seed Data

Laravel manages development demonstration data separately from database schema migrations.

The application seeders are maintained in:

```text
backend/database/seeders/
├── DatabaseSeeder.php
├── DevelopmentSeeder.php
├── EquipmentSeeder.php
├── LoanSeeder.php
└── UserSeeder.php
```

#### Seeder Responsibilities

| Seeder            | Responsibility                                         |
| ----------------- | ------------------------------------------------------ |
| DevelopmentSeeder | Shared environment, database, and execution safeguards |
| DatabaseSeeder    | Coordinated execution and transaction management       |
| UserSeeder        | Demonstration accounts and password hashing            |
| EquipmentSeeder   | Equipment inventory, locations, and conditions         |
| LoanSeeder        | Loan records and equipment availability                |

#### Seeder Execution Architecture

The database seeder validates the execution environment and database connection before creating demonstration records.

The presence of existing users, equipment, or loans prevents demonstration data creation.

All individual seeders execute in dependency order within a single database transaction.

```mermaid
flowchart TD
    A[Run php artisan db:seed]
    B[Validate environment and database connection]
    C{Approved configuration?}
    D[Reject execution]
    E[Begin database transaction]
    F{Existing application records?}
    G[Skip demonstration data creation]
    H[Execute UserSeeder]
    I[Execute EquipmentSeeder]
    J[Execute LoanSeeder]
    K[Commit transaction]
    L[Roll back transaction]

    A --> B
    B --> C
    C -->|No| D
    C -->|Yes| E
    E --> F
    F -->|Yes| G
    F -->|No| H
    H --> I
    I --> J
    J --> K
    H -->|Failure| L
    I -->|Failure| L
    J -->|Failure| L
```

A failure during any seeding operation rolls back the transaction, preventing partially created demonstration records.

Individual seeders require explicit coordinated execution authorization and an active transaction. These safeguards prevent accidental standalone execution but do not replace database permissions or production access controls.

#### Demonstration Data Distribution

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

The complete demonstration dataset contains five users, ten equipment records, and six loans.

Loan dates are generated relative to the seeding date. Outstanding loans maintain the corresponding equipment availability status, while returned loans preserve historical borrower and equipment relationships.

User passwords are hashed through the Eloquent User model.

Demonstration credentials remain compatible with both Express and Laravel authentication.

Laravel authentication has been verified for demonstration accounts representing all three application roles.

The existing development seeders provide authentication test accounts without requiring separate Laravel user tables or independent account provisioning.

Demonstration credentials remain restricted to approved local development and testing environments.

#### Historical Express Seed Data

The original Express seed files remain in the root `seed/` directory.

| Seed File                    | Responsibility                    |
| ---------------------------- | --------------------------------- |
| `006_seed_other_users.sql`   | Demonstration user accounts       |
| `007_seed_equipment.sql`     | Demonstration equipment inventory |
| `008_seed_overdue_loans.sql` | Demonstration overdue loans       |

The historical `seed.js` runner remains available for reference during the backend transition.

Laravel is now responsible for documented development data provisioning. Do not execute both seeding implementations against the same database.

### 9.4 Local Development Seeding

Development seeding is performed through the Laravel application container after the database baseline has been successfully applied.

```bash
docker compose exec laravel php artisan db:seed
```

The shared development seeder permits only the following database configurations.

| Environment | Host    | Port | Database              | Username     |
| ----------- | ------- | ---- | --------------------- | ------------ |
| Local       | db      | 3306 | equipment_checkout    | testuser     |
| Testing     | db_test | 3306 | equipment_rental_test | laravel_test |

The seeder validates:

- The Laravel application environment.
- The default database connection.
- The configured MySQL database driver.
- The configured database host and port.
- The configured database name and username.
- The actual database selected by the write connection.
- Coordinated execution authorization for individual seeders.
- Active transaction requirements for individual seeders.

Development seeding must only populate an empty application database.

If any existing user, equipment, or loan records are present, the database seeder skips demonstration data creation.

Repeated execution preserves existing application records without creating duplicates or intentionally updating existing records.

Development seeding is not a database reset, synchronization, or historical data repair mechanism.

Development demonstration data must never be applied to a production database.

### 9.5 Laravel Migration Transition

The baseline replaces the conflicting Laravel scaffold migrations. It counts the application tables in section 8.3 before choosing a path.

| Starting state          | Action                                                                    | Successful outcome                                      |
| ----------------------- | ------------------------------------------------------------------------- | ------------------------------------------------------- |
| None of the five tables | Create all five and validate the resulting structure                      | Empty application tables, including `schema_migrations` |
| Some tables missing     | Stop without creating missing application tables                          | No baseline registration                                |
| All five present        | Require exactly the eight historical filenames and validate the structure | Preserve the Express ledger and application records     |

Both paths check the InnoDB engine, `utf8mb4_0900_ai_ci` table default collation, column definitions, generated expressions, ordered indexes, foreign keys and enforced CHECK constraints. Laravel records successful completion in `migrations`. A second run skips the registered baseline.

The baseline refuses rollback on both paths to protect application data. Subsequent migrations own their changes and can reverse them independently. A test-only migration under `backend/tests/Fixtures/migrations/` demonstrates this by adding and removing a temporary equipment column.

Before adopting a persistent database, back up the schema and data and rehearse on a separate restored copy. Verify the selected database, compare records before and after adoption and exercise both backends. If creation fails midway, stop and inspect the tables and both ledgers before retrying. See [Database Migration Strategy](database-migration.md) for recovery steps.

### 9.6 Database Protection Requirements

The following requirements apply throughout the database migration:

- Preserve existing development and production records.
- Maintain verified database backups before significant schema changes.
- Avoid destructive migrations against persistent databases.
- Keep testing and recovery environments separate from application data.
- Protect database credentials and backup contents.
- Preserve primary keys, foreign keys, and historical relationships.
- Preserve existing password hashes and account states.
- Preserve historical and Laravel migration records.
- Verify migration behavior through automated testing.
- Rehearse backup restoration before persistent database adoption.
- Verify development seeding safeguards.
- Establish recovery procedures before production migration.

The following operations require particular caution:

| Operation                         | Potential Impact                         |
| --------------------------------- | ---------------------------------------- |
| Laravel `migrate:fresh`           | Drops database tables before rebuilding  |
| Laravel `migrate:refresh`         | Rolls back and reapplies migrations      |
| Docker Compose volume removal     | Deletes persistent database storage      |
| Existing database reset utilities | May remove application records or schema |
| Database restoration              | May overwrite existing database records  |
| Development seed execution        | Adds demonstration data                  |

Destructive operations must only be performed against explicitly verified disposable environments or as part of an approved recovery procedure.

Development seeders provide application-level safeguards against accidental execution. These safeguards supplement database access controls and operational verification.

Additional information is maintained in the [Database Migration Strategy](database-migration.md).

### 9.7 Database Backup and Recovery Architecture

Database backup and recovery procedures are designed to preserve existing application records throughout the Laravel migration.

The recovery process consists of:

1. Suspending application writes and schema changes.
2. Verifying the source database identity.
3. Creating a consistent MySQL schema and data backup.
4. Storing the backup outside version control.
5. Generating and verifying a SHA-256 backup checksum.
6. Provisioning an independent recovery database.
7. Verifying the recovery database identity and empty state.
8. Restoring the verified backup.
9. Comparing restored records with the source database.
10. Applying the Laravel baseline to the recovered database.
11. Verifying record preservation and migration registration.
12. Repeating migration execution to verify stability.

#### Recovery Rehearsal Architecture

Issue #24 verified the recovery process using representative historical Express records.

```mermaid
flowchart LR
    A[(Isolated historical MySQL database)]
    B[MySQL backup]
    C[SHA-256 verification]
    D[(Independent recovery MySQL database)]
    E[Laravel baseline adoption]
    F[Record and relationship verification]
    G[Repeated migration verification]

    A --> B
    B --> C
    C --> D
    D --> E
    E --> F
    F --> G
```

The source and recovery databases used separate Docker Compose project environments with independently verified MySQL server identities.

The historical database contained:

| Record category              | Quantity |
| ---------------------------- | -------- |
| User accounts                | 4        |
| Equipment records            | 3        |
| Loan records                 | 2        |
| Historical migration records | 8        |
| Application setup records    | 0        |

Deterministic SHA-256 table checksums were generated from records ordered by their primary keys.

All five historical application tables remained unchanged following backup restoration, Laravel baseline adoption, and repeated migration execution.

The rehearsal verified preservation of:

- Primary keys and existing identifiers.
- User roles, account states, and password hashes.
- Equipment inventory and availability.
- Active and returned loan records.
- Borrower and equipment relationships.
- Generated active-equipment identifiers.
- Historical migration records.
- Existing timestamps and return information.

Laravel registered its baseline in the separate `migrations` table without modifying historical application records.

#### Recovery Verification Limitations

The completed rehearsal establishes backup restoration and baseline adoption behavior using representative historical application data.

The original persistent development database and production databases were not modified.

Story 6 subsequently [adopted the persistent development database](database-migration.md#story-6-development-adoption). Production recovery remains a separate exercise.

Backups, checksums, credentials, and recovery artifacts must remain outside version control.

## 10. Equipment Loan Lifecycle

Equipment loans represent the relationship between a borrower and an equipment item.

The equipment loan lifecycle is a core business process that must remain consistent throughout the backend migration.

### 10.1 Loan Workflow

```mermaid
flowchart TD
    A[Available Equipment]
    B[Staff Processes Checkout]
    C[Active Loan]
    D{Returned?}
    E{Past Due Date?}
    F[Overdue Loan]
    G[Staff Processes Check-In]
    H[Record Return Condition]
    I[Complete Loan Record]
    J[Update Equipment Status]
    K[Preserve Loan History]

    A --> B
    B --> C
    C --> D
    D -->|Yes| G
    D -->|No| E
    E -->|No| C
    E -->|Yes| F
    F --> G
    G --> H
    H --> I
    I --> J
    J --> K
```

### 10.2 Equipment Checkout

During checkout, authorized staff identify:

- The equipment being borrowed.
- The borrowing user.
- The required return date.

The application must validate applicable checkout requirements before creating a loan record.

These requirements include:

- Equipment availability.
- Borrower eligibility.
- Valid equipment and borrower identifiers.
- Valid checkout and due dates.
- Appropriate staff authorization.
- Absence of another active loan for the equipment item.

A successful checkout creates an active loan and updates equipment availability.

### 10.3 Active Loans

An active loan represents equipment that has been checked out and has not yet been returned.

Active loan information includes:

- Equipment identification.
- Borrower information.
- Checkout date.
- Required return date.
- Current loan status.

Borrowers see only their own outstanding items. Their response omits borrower information and identifiers. See the [personal loan response](authentication.md#borrower-loans-api).

Authorized staff can review loan information required to manage equipment operations.

### 10.4 Overdue Loans

An overdue loan is an active loan whose required return date has passed.

Overdue calculations must account for:

- The current calendar date.
- The recorded loan due date.
- Whether the equipment has already been returned.

Equipment due on the current calendar date should not be classified as overdue solely because the time of day has advanced.

Completed loans must not remain classified as active overdue loans.

### 10.5 Equipment Check-In

During equipment check-in, authorized staff record:

- The equipment being returned.
- The associated active loan.
- The equipment return condition.
- Optional return condition notes.

MySQL records the return date and time. A successful check-in completes the active loan and updates inventory according to the [condition rules](authentication.md#equipment-return-api).

### 10.6 Historical Records

Completed loan records support:

- Equipment rental history.
- Borrower rental history.
- Equipment condition tracking.
- Administrative review.
- Historical accountability.

Historical information must remain accessible according to applicable authorization requirements.

### 10.7 Laravel Migration Requirements

The Laravel implementation must preserve existing equipment loan business rules.

Particular attention must be given to:

- Preventing duplicate active loans.
- Preventing unauthorized checkout and return operations.
- Maintaining accurate equipment availability.
- Preserving historical loan relationships.
- Maintaining consistent date calculations.
- Recording return conditions and notes.
- Preventing incomplete database updates.

Related changes to equipment and loan records should be handled through appropriate database transactions to maintain consistency.

Automated tests must verify checkout, return, overdue, and historical record behavior before the corresponding Express endpoints are retired.

## 11. Shared Utilities

Shared utility functions reduce duplicated application logic and maintain consistent data presentation across frontend components.

Existing frontend utilities are maintained in:

```text
src/utils/
```

### 11.1 Frontend Utility Modules

| Utility             | Responsibility                                     |
| ------------------- | -------------------------------------------------- |
| `dates.mjs`         | Consistent date and timestamp formatting           |
| `loanDisplay.mjs`   | Equipment lookup and loan sorting                  |
| `formatDisplay.mjs` | Human-readable values and missing-value formatting |

Shared utilities should be reused whenever equivalent functionality is required by multiple frontend components.

### 11.2 Date Handling

The original application's final development sprint standardized loan date handling to prevent inconsistent date presentation and unintended timezone conversions.

Loan due dates use the MySQL `DATE` type because they represent calendar dates.

Checkout and return information retains the applicable timestamp information.

The existing Express database connection pool returns dates as strings to avoid unintended automatic JavaScript timezone conversion.

Shared frontend date utilities provide consistent presentation across application pages.

### 11.3 Laravel Date Handling Requirements

Laravel date casting and API serialization must preserve the distinction between calendar dates and timestamps.

| Data Category       | Expected Behavior                   |
| ------------------- | ----------------------------------- |
| Loan due date       | Preserve the recorded calendar date |
| Checkout timestamp  | Preserve checkout date and time     |
| Return timestamp    | Preserve return date and time       |
| Overdue calculation | Compare applicable calendar dates   |

The Laravel implementation must be tested for:

- Unintended timezone conversion.
- Incorrect date serialization.
- Off-by-one-day display errors.
- Incorrect overdue status calculations.
- Compatibility with existing React date utilities.

Date handling behavior must be verified before migrating loan management functionality.

### 11.4 Shared Display Formatting

Shared display utilities provide consistent formatting for application values.

Responsibilities include:

- Converting stored values into readable labels.
- Formatting missing or unavailable values.
- Maintaining consistent equipment status presentation.
- Supporting consistent date presentation.
- Reducing duplicated frontend formatting logic.

Changes to API response formats must account for existing frontend display utilities.

### 11.5 Utility Regression Testing

Frontend utility regression tests are maintained separately from Laravel PHPUnit tests.

The existing Node.js test runner verifies:

- Date handling.
- Loan display behavior.
- Dashboard utility behavior.

These tests can be executed from the repository root:

```bash
npm run test:dates
npm run test:loan-display
npm run test:dashboard
```

Utility regression tests are also executed through GitHub Actions.

These tests will continue to support frontend verification throughout the backend migration.

## 12. Local Development Architecture

Equipment Rental uses Docker and Docker Compose to establish a consistent, reproducible local backend and database environment.

The React frontend runs through the Vite development server, while Express, Laravel, and MySQL operate through dedicated Docker services.

This architecture supports incremental backend migration without requiring separate local installations of each database or application runtime.

### 12.1 Development Environment

The primary development environment consists of:

| Technology                | Development Configuration       |
| ------------------------- | ------------------------------- |
| Operating System          | Windows 11                      |
| IDE                       | Visual Studio Code              |
| Terminal                  | Git Bash                        |
| Container Management      | Docker Desktop                  |
| Service Orchestration     | Docker Compose                  |
| PHP                       | 8.4.x                           |
| Composer                  | 2.x                             |
| Laravel                   | 13.x                            |
| Local Node.js             | 24.x                            |
| Express Container Runtime | Node.js 22                      |
| npm                       | 11.x local development baseline |
| MySQL                     | 8.0                             |
| Version Control           | Git and GitHub                  |

Local PHP and Composer installations support development operations outside Docker.

Laravel Herd may be used to provide local PHP and Composer installations on Windows.

Docker remains the primary backend application runtime during development.

### 12.2 Local Development Topology

```mermaid
flowchart TD
    A[Developer Workstation]
    B[Visual Studio Code]
    C[Git Bash]
    D[React and Vite - Port 5173]

    subgraph Docker Development Environment
        E[Express - Port 3000]
        F[Laravel - Port 8000]
        G[(MySQL 8 - Port 3306)]
        H[(mysql_data Volume)]
        I[(laravel_vendor Volume)]
    end

    subgraph Laravel Testing Environment
        J[Laravel PHPUnit Container]
        K[(db_test)]
        L[Temporary Memory Storage]
    end

    subgraph Express Testing Environment
        M[Express Jest Container]
        N[(db_express_test)]
        O[Temporary Memory Storage]
    end

    A --> B
    A --> C
    A --> D

    D -->|Express mode| E
    F -->|Signed rental requests| E
    D -->|Laravel API Proxy| F

    E --> G
    F --> G

    G --> H
    F --> I

    J --> K
    K --> L
    M --> N
    N --> O
```

The diagram shows the default development and test services. The optional `bridge-test` profile uses its own network and database shared by the two integration runners.

### 12.3 Docker Configuration Files

Docker configuration is maintained through multiple files within the repository.

| File                    | Responsibility                                              |
| ----------------------- | ----------------------------------------------------------- |
| `Dockerfile`            | Existing Express application and testing images             |
| `.dockerignore`         | Express Docker build exclusions                             |
| `backend/Dockerfile`    | Laravel development and testing image                       |
| `backend/.dockerignore` | Laravel Docker build exclusions                             |
| `compose.yaml`          | Application services, networking, volumes, and dependencies |

Separate Docker build contexts prevent unnecessary application files and dependencies from being included in unrelated container images.

### 12.4 Docker Services

Docker Compose defines seven services.

| Service           | Responsibility                        | Host Port     |
| ----------------- | ------------------------------------- | ------------- |
| `app`             | Existing Express application          | 3000          |
| `laravel`         | Laravel development application       | 8000          |
| `db`              | Persistent development MySQL database | 3306          |
| `db_test`         | Isolated Laravel testing database     | Internal only |
| `laravel_test`    | Automated Laravel PHPUnit testing     | Internal only |
| `db_express_test` | Isolated Express testing database     | Internal only |
| `test`            | Existing Express automated testing    | Internal only |
| `db_bridge_test` | Shared temporary bridge database | Internal only |
| `laravel_bridge_migrate` | Prepare the bridge schema | Internal only |
| `express_bridge_server` | Verify signed requests on the isolated network | Internal only |
| `express_bridge_test`, `laravel_bridge_test` | Integration runners | Internal only |

Use the `test` profile for PHPUnit and Jest. Use [bridge-test](authentication.md#bridge-integration-tests) for the separate cross-service suites.

#### Express Application Service

The `app` service provides the existing Node.js and Express application.

Responsibilities include:

- Installing JavaScript production dependencies.
- Connecting to the development MySQL database.
- Using the explicitly provisioned schema without replaying migrations.
- Starting the Express application server.
- Providing existing application API endpoints.

The Express Dockerfile uses multiple build stages to separate testing dependencies from production runtime dependencies.

#### Laravel Application Service

The `laravel` service provides the PHP and Laravel development environment.

Responsibilities include:

- Providing PHP 8.4.
- Installing required PHP extensions.
- Providing Composer dependency management.
- Installing locked PHP dependencies.
- Connecting to the development MySQL database.
- Serving Laravel HTTP requests.
- Supporting source-code synchronization.

Compose starts `php artisan serve --host=0.0.0.0 --port=8000 --no-reload`. The flag preserves Compose overrides in the HTTP process. Without it, Artisan could connect to `db` while HTTP requests used the host setting `127.0.0.1`. Recreate the service after environment changes.

The Artisan development server is intended exclusively for development.

#### Development Database Service

The `db` service provides the persistent MySQL 8 development database.

The service:

- Stores application records.
- Provides database access to Express and Laravel.
- Uses a persistent Docker volume.
- Performs an authenticated database health check.
- Accepts connections through the internal Docker network.

Application services depend on successful database health verification before starting.

#### Laravel Testing Database Service

The `db_test` service provides an independent MySQL 8 database for Laravel automated testing.

The service:

- Uses dedicated testing credentials.
- Uses the `equipment_rental_test` database.
- Stores database files in temporary memory-backed storage.
- Does not expose a MySQL port to the host.
- Performs an authenticated database health check.

The testing database is disposable and must not contain persistent application records.

#### Laravel Testing Service

The `laravel_test` service executes Laravel automated tests using an independently configured container.

The testing service uses the Laravel Dockerfile and committed Composer dependency configuration.

Its responsibilities include:

- Establishing the Laravel testing environment.
- Connecting to the dedicated MySQL testing database.
- Providing testing-specific environment variables.
- Creating an empty temporary environment file.
- Executing PHPUnit tests.
- Supporting individual test execution.

The testing service uses application files copied during the Docker image build. Source-code changes require rebuilding the testing image before verification. The root `migrations/` directory mounts read-only at `/app/tests/Fixtures/legacy-migrations` so PHPUnit can rebuild the Express schema from the eight original SQL files.

#### Existing Express Testing Service

The `test` service executes the existing Express automated test suite.

The service uses a dedicated Docker build stage containing JavaScript development dependencies.

The `test` service waits for `db_express_test` to become healthy. Its default command checks the test configuration, runs `npm run migrate` on `equipment_express_test` and then runs Jest sequentially. A failed check or migration stops execution.

### 12.5 Docker Networking

Docker Compose establishes an internal network for communication between application services.

Service names provide internal hostname resolution.

| Source Service | Destination Host  | Internal Port |
| -------------- | ----------------- | ------------- |
| `app`          | `db`              | 3306          |
| `laravel`      | `db`              | 3306          |
| `laravel_test` | `db_test`         | 3306          |
| `test`         | `db_express_test` | 3306          |

Application containers use Docker service names when communicating with other containers.

Host applications communicate with containers through published ports.

Development binds MySQL, Express and Laravel to `127.0.0.1` on ports 3306, 3000 and 8000. Laravel reaches Express internally at `http://app:3000`.

### 12.6 Docker Volumes and Storage

Docker volumes separate persistent application data from disposable container instances.

| Volume           | Container Location | Responsibility                          |
| ---------------- | ------------------ | --------------------------------------- |
| `mysql_data`     | `/var/lib/mysql`   | Persistent development database records |
| `laravel_vendor` | `/app/vendor`      | Laravel Composer dependencies           |

#### MySQL Persistence

The `mysql_data` volume preserves development database records when containers are stopped, restarted, or recreated without removing their associated volumes.

#### Laravel Dependency Storage

The `laravel_vendor` volume separates Linux container dependencies from locally installed Windows Composer dependencies.

This reduces compatibility issues between Windows and Linux development environments.

Changes to Composer dependencies may require synchronizing the dependency volume through Composer inside the Laravel container.

#### Testing Storage

The `db_test` and `db_express_test` services each mount a separate `tmpfs` at `/var/lib/mysql`.

Testing database contents are discarded when the container stops.

#### Isolated Recovery and Seeding Environments

Issue #24 used separate Docker Compose project names to isolate database recovery and development seeding verification.

| Compose project           | Purpose                                      |
| ------------------------- | -------------------------------------------- |
| equipment-rental          | Original application and testing environment |
| equipment-rental-recovery | Historical database restoration and adoption |
| equipment-rental-seeding  | Independent local development seeding        |

The recovery project used an independent `db_test` service with temporary MySQL storage.

The development seeding project used a separate `db` service and project-scoped persistent MySQL volume.

The separate project names provided independent Docker networks, containers, and applicable named volumes.

MySQL server identities were verified to confirm that the recovery and seeding environments were independent of the source database.

The original persistent development database remained stopped during the separate local seeding rehearsal to prevent host port conflicts.

Compose project isolation does not automatically prevent host port conflicts or incorrect database connections. Verify the selected project, database service, volume, and MySQL server identity before performing recovery or database modification operations.

Disposable rehearsal resources may be removed only after verifying the intended Compose project. Never remove the original persistent development database volume as part of rehearsal cleanup.

### 12.7 Source-Code Synchronization

The Laravel development service uses a bind mount between the local backend directory and the container application directory.

| Host Directory | Container Directory |
| -------------- | ------------------- |
| `./backend`    | `/app`              |

This allows developers to modify Laravel source files through Visual Studio Code and inspect changes without rebuilding the Docker image for every source-code modification.

The following changes may require rebuilding or reconfiguring the container:

- Dockerfile modifications.
- PHP extension changes.
- System dependency changes.
- Composer dependency changes.
- Environment configuration changes.
- Docker Compose service configuration changes.

The Express runtime currently uses application files copied during the Docker image build and may require rebuilding after source-code modifications.

### 12.8 Local Application Startup

Start Docker Desktop and wait for the Docker engine to become available.

For an already provisioned development database, start both applications from the repository root. For a new or inherited database, review the [installation and adoption procedure](database-migration.md#5-installation-and-adoption) first. Starting the services does not apply migrations.

```bash
docker compose up -d --build app laravel
```

The development database starts automatically through service dependencies.

Verify container status:

```bash
docker compose ps
```

Start the React development server in a separate terminal:

```bash
npm run dev
```

To start both test databases without the development services, run the following command.

```bash
docker compose --profile test up -d --wait db_test db_express_test
```

Inspect development and testing services:

```bash
docker compose --profile test ps
```

#### Authentication Provider Selection

The React frontend supports independent Express and Laravel authentication configurations.

The root `.env` file contains the frontend authentication provider configuration.

```dotenv
VITE_API_URL=http://localhost:3000
VITE_LARAVEL_API_URL=/api
VITE_AUTH_PROVIDER=express
```

Start the frontend using the configured authentication provider:

```bash
npm run dev
```

With forwarding disabled, select Laravel authentication for the current Git Bash invocation.

```bash
VITE_AUTH_PROVIDER=laravel npm run dev
```

Start the frontend using Express authentication for the current Git Bash invocation:

```bash
VITE_AUTH_PROVIDER=express npm run dev
```

Restart the development server after changing persistent frontend environment configuration.

#### Laravel Authentication Environment

The local Laravel authentication environment includes:

```dotenv
SANCTUM_STATEFUL_DOMAINS=localhost:5173,127.0.0.1:5173
CORS_ALLOWED_ORIGINS=http://localhost:5173,http://127.0.0.1:5173

BCRYPT_ROUNDS=12

SESSION_DRIVER=file
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_COOKIE=equipment_rental_session
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_SECURE_COOKIE=false

CACHE_STORE=file
```

Laravel requires an existing application key and writable session and cache storage directories.

The Laravel development session and cache configuration is independent of the existing Express SQLite session store.

Development authentication configuration must remain separate from production credentials and environment settings.

### 12.9 Local Application Endpoints

| Endpoint                       | URL                                       |
| ------------------------------ | ----------------------------------------- |
| React Frontend                 | http://localhost:5173                     |
| Express Backend                | http://127.0.0.1:3000                     |
| Express Health Check           | http://127.0.0.1:3000/health              |
| Laravel Backend                | http://127.0.0.1:8000                     |
| Laravel Framework Health Check | http://127.0.0.1:8000/up                  |
| Laravel API Health Check       | http://127.0.0.1:8000/api/health          |
| Vite Laravel API Proxy         | http://localhost:5173/api/health          |
| Laravel CSRF Initialization    | http://localhost:5173/sanctum/csrf-cookie |
| Laravel Login                  | http://localhost:5173/api/login           |
| Laravel Logout                 | http://localhost:5173/api/logout          |
| Laravel Session Retrieval      | http://localhost:5173/api/session         |

The authentication URLs above use the Vite development proxy.

Laravel login and logout require POST requests with valid CSRF protection. Session retrieval and CSRF initialization use GET requests.

The complete authentication request and response contracts are maintained in the [Authentication and API Reference](authentication.md#authentication-api).

### 12.10 Environment Verification

Verify Express application and database availability:

```bash
curl -i http://127.0.0.1:3000/health
```

Verify Laravel framework availability:

```bash
curl -i http://127.0.0.1:8000/up
```

Verify Laravel API availability:

```bash
curl -i http://127.0.0.1:8000/api/health
```

Verify Laravel database connectivity:

```bash
docker compose exec laravel php artisan db:show
```

Verify Laravel platform requirements:

```bash
docker compose exec laravel composer check-platform-reqs
```

Inspect registered Laravel routes:

```bash
docker compose exec laravel php artisan route:list
```

### 12.11 Container Diagnostics

Container logs assist with identifying startup failures, application errors, dependency problems, and database connectivity issues.

```bash
docker compose logs --tail=30 app
docker compose logs --tail=30 laravel
docker compose logs --tail=30 db
docker compose logs --tail=30 db_test db_express_test
```

Validate the complete Docker Compose configuration:

```bash
docker compose --profile test config --quiet
```

A successful validation completes without displaying configuration errors.

### 12.12 Windows and Git Bash Considerations

Git Bash may automatically convert Linux-style absolute paths into Windows filesystem paths when executing Docker commands.

When passing absolute container paths, automatic path conversion can be disabled for an individual command.

```bash
MSYS_NO_PATHCONV=1 docker compose exec laravel ls -la /app
```

This setting applies only to the associated command.

### 12.13 Application Shutdown

Stop the React development server using `Ctrl+C`.

Stop and remove development and testing containers:

```bash
docker compose --profile test down
```

Persistent named volumes are retained by default.

Removing named volumes will permanently delete the associated development database and stored container dependencies.

Database volume removal must be treated as a destructive maintenance operation.

## 13. Production Architecture

Production deployment is planned for Sprint 4 following completion of the Laravel migration, application hardening, and release verification.

DreamHost is the intended production hosting provider.

The target production environment will use PHP, Laravel, MySQL, and compiled React frontend assets.

### 13.1 Intended Production Topology

```mermaid
flowchart TD
    A[User Browser]
    B[HTTPS Web Server]
    C[Compiled React Assets]
    D[Laravel Public Entry Point]
    E[Laravel Application]
    F[Authentication and Authorization]
    G[Application Services]
    H[Eloquent Models]
    I[(Production MySQL Database)]

    A -->|HTTPS| B
    B -->|Frontend Requests| C
    B -->|API Requests| D
    D --> E
    E --> F
    F --> G
    G --> H
    H --> I
```

This diagram represents the proposed production architecture.

Final web server configuration, document roots, API routing, and hosting compatibility must be verified before deployment.

### 13.2 Production Hosting Objectives

The production architecture is intended to:

- Support PHP and Laravel application execution.
- Deliver compiled React frontend assets.
- Provide reliable MySQL database connectivity.
- Support HTTPS communication.
- Protect private application files.
- Separate application configuration from source code.
- Eliminate the requirement for a continuously running Express server.
- Support repeatable deployment and recovery procedures.

### 13.3 Frontend Production Build

The React frontend is compiled through Vite.

Authentication provider selection is incorporated into the compiled frontend through Vite environment configuration.

Both Express and Laravel authentication provider builds are verified during transitional development.

The production frontend must be compiled using the authentication provider intended for the deployed backend.

Changing the authentication provider for compiled production assets requires rebuilding and redeploying the frontend.

No private application keys, authentication secrets, database credentials, or production passwords may be included in frontend environment variables.

The production build is generated from the repository root:

```bash
npm ci
npm run build
```

Compiled frontend assets are generated in:

```text
dist/
```

The production deployment process must account for:

- Static asset delivery.
- Client-side React Router navigation.
- Direct navigation to application routes.
- API base URL configuration.
- Production caching behavior.
- Correct asset paths.
- Error page handling.

The Vite development server and development proxy are not included in the production application runtime.

Node.js remains available as a development and build dependency.

### 13.4 Laravel Production Requirements

The intended Laravel production environment requires verification of:

- Compatible PHP runtime.
- Required PHP extensions.
- Composer dependency compatibility.
- MySQL connectivity.
- Application encryption key configuration.
- Writable Laravel storage directories.
- Writable framework cache directories.
- Secure environment configuration.
- Web server routing and rewrite support.
- Production error handling.

The Laravel public directory contains the application HTTP entry point.

Private application directories and environment files must remain inaccessible through public web requests.

The final document root arrangement will be determined during deployment planning.

### 13.5 Production Environment Configuration

Production configuration must be maintained separately from development and testing configuration.

The following settings require explicit production configuration:

| Setting               | Production Requirement                       |
| --------------------- | -------------------------------------------- |
| `APP_ENV`             | Production environment                       |
| `APP_DEBUG`           | Disabled                                     |
| `APP_KEY`             | Unique production application key            |
| `APP_URL`             | Production HTTPS application URL             |
| Database credentials  | Dedicated production credentials             |
| Session configuration | Secure production configuration              |
| Cache configuration   | Compatible production storage                |
| Mail configuration    | Verified production mail delivery settings   |
| Logging               | Appropriate production logging configuration |

Development credentials, testing credentials, and demonstration accounts must not be reused in production.

#### Production Authentication Requirements

Production Laravel authentication requires environment-specific verification of:

- HTTPS enforcement.
- A securely stored and preserved Laravel application key.
- Disabled application debugging.
- Secure authentication session cookies.
- HTTP-only authentication session cookies.
- Appropriate SameSite and cookie domain configuration.
- Trusted Sanctum stateful domains.
- Explicit credentialed CORS origins.
- Protected and writable session storage.
- Protected and writable cache storage.
- Authentication rate limiting.
- CSRF initialization and rejection behavior.
- Session expiration and invalidation.
- Inactive account rejection and session revocation.
- Server-side authorization for protected application resources.

The production web server must route Laravel authentication and Sanctum requests to the appropriate Laravel application entry point.

The Vite development proxy is unavailable in the compiled production application.

The production session and cache storage strategy must be evaluated against the selected hosting environment before release.

Production authentication behavior and DreamHost deployment compatibility remain subject to verification.

### 13.6 Production Database Management

Production database deployment must include:

- Verified database backups.
- Controlled schema migration procedures.
- Restricted database access.
- Appropriate database account privileges.
- Data integrity verification.
- Recovery and rollback procedures.
- Validation of existing application records.

Production schema changes must be reviewed and tested before execution.

Laravel development seeders are restricted to approved local and testing environments and database configurations.

Production account provisioning must use a separately authorized and verified procedure. Demonstration accounts, shared development passwords, and development equipment or loan records must never be provisioned in production.

Before production database adoption, verify backup restoration using an isolated recovery environment and the intended production database privileges.

The Issue #24 recovery rehearsal used isolated local MySQL environments. It does not establish DreamHost backup restoration or production deployment readiness.

### 13.7 Deployment Verification

Production deployment verification will include:

- Frontend asset availability.
- Laravel application availability.
- API endpoint availability.
- Database connectivity.
- Authentication and logout.
- Role-based authorization.
- Equipment management.
- User management.
- Equipment checkout and check-in.
- Active and overdue loans.
- Equipment and borrower history.
- Responsive layouts.
- HTTPS configuration.
- Production error handling.

### 13.8 Deployment Limitations and Pending Decisions

The following hosting considerations require verification before release:

- Available PHP versions and extensions.
- Command-line PHP availability and configuration.
- Composer execution and dependency deployment.
- Hosting resource limitations.
- Database service configuration.
- Scheduled task support.
- Background worker requirements.
- Filesystem permissions.
- Web server rewrite configuration.
- Automated deployment capabilities.

Production deployment procedures must be adapted to the capabilities of the selected DreamHost hosting plan.

Detailed production hosting requirements, deployment procedures, security considerations, and recovery strategies are documented in the [Production Deployment Guide](deployment.md).

### 13.9 Historical Deployment Architecture

The original CIS-272 Equipment Checkout application was deployed using:

- OVHcloud VPS.
- Ubuntu Linux.
- Node.js and Express.
- MySQL.
- Compiled React frontend assets.
- Forever process management.

The original deployment configuration is preserved for historical reference.

See the [Archived CIS-272 Deployment Guide](archive/cis-272/deployment.md).

## 14. Testing Architecture

Equipment Rental maintains multiple automated testing environments to verify application functionality throughout the backend migration.

Testing responsibilities are divided between Laravel, Express, frontend utilities, static analysis, production builds, and manual integration verification.

### 14.1 Testing Objectives

Automated testing is intended to:

- Detect functional regressions.
- Verify database connectivity.
- Maintain database integrity.
- Verify application health.
- Validate API response behavior.
- Protect authentication and authorization requirements.
- Support incremental backend migration.
- Prevent unintended changes to development and production data.

### 14.2 Testing Frameworks

| Technology           | Responsibility                               |
| -------------------- | -------------------------------------------- |
| PHPUnit              | Laravel automated testing                    |
| Laravel HTTP Testing | Laravel endpoint and response verification   |
| Jest                 | Express automated testing                    |
| Supertest            | Existing Express HTTP endpoint verification  |
| Node.js Test Runner  | Frontend utility regression testing          |
| ESLint               | JavaScript static analysis                   |
| Vite                 | Production build verification                |
| Laravel Pint         | Optional PHP formatting verification         |
| Prettier             | Optional source-code formatting verification |

### 14.3 Laravel Testing Architecture

Laravel automated testing is maintained within:

```text
backend/tests/
├── Feature/
│   ├── ActiveAuthenticatedUserTest.php
│   ├── AuthenticationSecurityTest.php
│   ├── AuthenticationTest.php
│   ├── AuthorizationGateTest.php
│   ├── BorrowerAuthorizationTest.php
│   ├── BorrowerLoanQueryTest.php
│   ├── BorrowerLoanTest.php
│   ├── DatabaseBaselineTest.php
│   ├── DatabaseConnectionTest.php
│   ├── DatabaseSeederTest.php
│   ├── EloquentModelsTest.php
│   ├── EquipmentPolicyTest.php
│   ├── HealthCheckTest.php
│   ├── LoanPolicyTest.php
│   ├── PasswordCompatibilityTest.php
│   ├── StaffAuthorizationTest.php
│   ├── UserAuthorizationTest.php
│   └── UserPolicyTest.php
├── Fixtures/migrations/
├── Unit/
│   └── UserRoleTest.php
└── TestCase.php
```

Laravel tests execute through a dedicated Docker Compose service using PHPUnit.

```mermaid
flowchart TD
    A[Developer or GitHub Actions]
    B[Laravel Testing Container]
    C[PHPUnit Configuration]
    D[Feature Tests]
    E[Unit Tests]
    F[Database Isolation Verification]
    G[Application Health Verification]
    H[(Dedicated Testing MySQL)]

    A --> B
    B --> C
    C --> D
    C --> E
    D --> F
    D --> G
    F --> H
    D --> I[Baseline migration tests]
    I --> H
    D --> J[Eloquent model tests]
    J --> H
    D --> K[Development seeder tests]
    K --> H
    D --> L[Borrower query and HTTP tests]
    L --> H
    E --> M[Role enum tests]
```

The test service copies the backend into its image at build time. Rebuild after editing source or tests. If a class is absent from discovery, check the rebuilt image with `docker compose --profile test run --build --rm laravel_test php vendor/bin/phpunit --list-tests`.

The testing environment is independent of the running Laravel development container.

### 14.4 PHPUnit Configuration

PHPUnit configuration is maintained in:

```text
backend/phpunit.xml
```

The configuration defines:

- Unit and feature test suites.
- Application source directories.
- Testing environment identification.
- Database connection settings.
- Temporary session storage.
- Temporary cache storage.
- Synchronous queue operation.
- Testing mail configuration.
- Reduced password hashing overhead.

The Docker testing service explicitly supplies testing environment variables to prevent inherited development database settings from taking precedence.

The testing container creates an empty temporary `.env` file during initialization to prevent missing environment file warnings.

Private development environment files are excluded from Docker image builds.

### 14.5 Laravel Testing Environment

| Configuration           | Value                   |
| ----------------------- | ----------------------- |
| Application Environment | `testing`               |
| Database Driver         | `mysql`                 |
| Database Host           | `db_test`               |
| Database Port           | `3306`                  |
| Database Name           | `equipment_rental_test` |
| Session Driver          | `array`                 |
| Cache Store             | `array`                 |
| Queue Connection        | `sync`                  |
| Mail Driver             | `array`                 |
| Broadcast Connection    | `null`                  |

Testing credentials are dedicated to the disposable testing environment.

### 14.6 Database Connectivity Tests

The database connectivity test suite is maintained in:

```text
backend/tests/Feature/DatabaseConnectionTest.php
```

Current automated tests verify:

| Test                             | Responsibility                              |
| -------------------------------- | ------------------------------------------- |
| Application testing environment  | Confirms Laravel is running in testing mode |
| Database configuration isolation | Confirms expected database configuration    |
| Testing database selection       | Confirms the database selected by MySQL     |
| Read-only query execution        | Confirms successful query execution         |

These tests were established to detect incorrect test environment configuration and accidental connections to the development database.

Database connectivity tests use read-only queries.

### 14.7 Application Health Tests

Application health tests are maintained in:

```text
backend/tests/Feature/HealthCheckTest.php
```

Current automated tests verify:

| Endpoint      | Verification                                 |
| ------------- | -------------------------------------------- |
| `/`           | Successful application root response         |
| `/up`         | Successful Laravel framework health response |
| `/api/health` | Successful JSON response and content type    |
| `/api/health` | Exact expected JSON response structure       |

The API response structure is verified to preserve compatibility with the React development connectivity component.

### 14.8 Laravel Test Execution

Run all Laravel automated tests:

```bash
docker compose run --rm --build laravel_test
```

Run database connectivity tests independently:

```bash
docker compose run --rm --build laravel_test php artisan test --filter=DatabaseConnectionTest
```

Run application health tests independently:

```bash
docker compose run --rm --build laravel_test php artisan test --filter=HealthCheckTest
```

The `--build` option ensures that source-code changes are incorporated into the testing image.

The `--rm` option removes the temporary testing container following execution.

#### Sprint 2 verification for Issue #22

The local Laravel run passed 51 tests with 2,634 assertions. The 43 [baseline tests](../backend/tests/Feature/DatabaseBaselineTest.php) supplement four connection tests and four health checks. They cover both installation paths, repeat execution, fixture data preservation, incompatible schemas, constraint enforcement, checkout after return and rollback behavior.

The concurrent checkout test starts a second PHP process while the first insert remains uncommitted. It observes the competing query in MySQL before committing, then checks that the unique index rejected the second loan. The data preservation checks used synthetic records. A restored copy of the persistent database still needs a separate rehearsal.

#### Sprint 2 verification for Issue #23

Issue #23 introduced 30 [Eloquent model tests](../backend/tests/Feature/EloquentModelsTest.php) with 749 assertions.

Run the Eloquent suite independently:

```bash
docker compose run --rm --build laravel_test php artisan test --filter=EloquentModelsTest
```

The suite verifies:

- Database isolation and model configuration.
- User, equipment, and loan CRUD operations.
- Password hashing and authentication field compatibility.
- Sensitive attribute serialization protection.
- Mass-assignment restrictions.
- Attribute casting and database-managed timestamps.
- Date-only loan due date serialization.
- Database defaults and generated columns.
- Model relationships and eager loading.
- Borrower-specific loan retrieval.
- Equipment loan history.
- Unique asset tag enforcement.
- Duplicate active loan prevention.
- Foreign key restrictions and historical record preservation.
- Invalid foreign key and loan date rejection.

The complete local regression verification produced the following results.

| Verification                   | Result                              |
| ------------------------------ | ----------------------------------- |
| Laravel / PHPUnit              | 81 tests passed                     |
| Laravel assertions             | 3,383 assertions passed             |
| Eloquent model tests           | 30 tests passed with 749 assertions |
| Express / Jest                 | 114 tests across 10 suites passed   |
| Standalone Node.js tests       | 9 tests passed                      |
| Total distinct automated tests | 204 tests passed                    |
| ESLint                         | Passed                              |
| Vite production build          | Passed                              |

The Eloquent tests and assertions are included in the Laravel totals.

All previously implemented automated tests continued to pass. No database schema changes were required for the Eloquent implementation.

These results establish model-level compatibility with the isolated MySQL schema. They do not establish completion of Laravel authentication, authorization, or production rental workflows.

#### Sprint 2 verification for Issue #24

Issue #24 introduced 25 [development seeder tests](../backend/tests/Feature/DatabaseSeederTest.php).

Run the development seeder suite independently:

```bash
docker compose run --rm --build laravel_test php artisan test --filter=DatabaseSeederTest
```

The suite verifies:

- Isolated database initialization.
- Expected demonstration record counts.
- User account attributes and role assignments.
- Password hashing and sensitive attribute protection.
- Equipment asset tags, locations, conditions, and availability.
- Active, overdue, and returned loan records.
- Loan relationships and generated active-equipment identifiers.
- Loan date integrity.
- Repeated seeding and duplicate prevention.
- Existing application record preservation.
- Primary key, timestamp, and relationship preservation.
- Production and unauthorized environment rejection.
- Default database connection restrictions.
- MySQL driver, host, port, database, and username validation.
- Actual selected write database validation.
- Transactional rollback following a seeding failure.
- Successful seeding following transaction rollback.
- Standalone seeder execution rejection.
- Explicit coordinated execution authorization.
- Active transaction enforcement.

The complete local regression verification produced the following results.

| Verification                   | Result                              |
| ------------------------------ | ----------------------------------- |
| Laravel / PHPUnit              | 106 tests passed                    |
| Laravel assertions             | 4,212 assertions passed             |
| Eloquent model tests           | 30 tests passed with 749 assertions |
| Development seeder tests       | 25 tests passed                     |
| Express / Jest                 | 114 tests across 10 suites passed   |
| Standalone Node.js tests       | 9 tests passed                      |
| Total distinct automated tests | 229 tests passed                    |
| ESLint                         | Passed                              |
| Vite production build          | Passed                              |

The Eloquent model and development seeder tests are included in the complete Laravel test total.

The complete Laravel suite increased by 25 tests and 829 assertions following Issue #24.

All previously implemented automated tests continued to pass.

No additional database schema migrations were required for the development seeder implementation.

#### Issue #24 Manual Database Verification

Manual verification supplemented automated testing through independent Docker Compose environments.

| Verification                              | Result |
| ----------------------------------------- | ------ |
| Historical database backup creation       | Passed |
| Backup SHA-256 verification               | Passed |
| Independent recovery database identity    | Passed |
| Backup restoration                        | Passed |
| Historical table checksum comparisons     | Passed |
| Laravel baseline adoption                 | Passed |
| Primary key and relationship preservation | Passed |
| Historical migration ledger preservation  | Passed |
| Repeated migration execution              | Passed |
| Independent local development seeding     | Passed |
| Demonstration record distribution         | Passed |

The recovery rehearsal preserved all five historical application tables.

The local development seeding rehearsal used a separate persistent Docker database volume and verified the expected five users, ten equipment records, and six loans.

The original persistent development database and production databases were not modified.

These results establish development seeding and isolated recovery compatibility. At the completion of Issue #24, persistent database adoption, Laravel authentication, authorization, and production deployment remained separate requirements.

#### Sprint 2 Laravel Authentication Verification

Laravel authentication verification extends the existing isolated PHPUnit testing architecture.

| Test Suite                         | Tests |
| ---------------------------------- | ----: |
| `PasswordCompatibilityTest`        |     7 |
| `AuthenticationTest`               |    49 |
| `AuthenticationSecurityTest`       |    31 |
| Total Laravel authentication tests |    87 |

Authentication testing verifies:

- Existing Node.js bcrypt credential compatibility.
- Password hash prefix normalization.
- Successful authentication for existing application roles.
- Invalid credential rejection.
- Login request-body validation.
- Rejection of query-string authentication credentials.
- Inactive account rejection.
- Deleted account handling.
- Approved authentication response attributes.
- Session identifier regeneration.
- Session persistence and invalidation.
- Session expiration.
- Account deactivation and session revocation.
- Current user and role retrieval.
- Login rate limiting.
- CSRF initialization and rejection behavior.
- Trusted and untrusted CORS origins.
- Authentication cookie configuration.
- Standardized authentication error responses.

Run the authentication test suites independently:

```bash
docker compose --profile test run --build --rm laravel_test php artisan test --filter=PasswordCompatibilityTest

docker compose --profile test run --build --rm laravel_test php artisan test --filter=AuthenticationTest

docker compose --profile test run --build --rm laravel_test php artisan test --filter=AuthenticationSecurityTest
```

Run the complete Laravel regression suite:

```bash
docker compose --profile test run --build --rm laravel_test php vendor/bin/phpunit
```

Authentication tests use the dedicated Laravel testing environment and isolated MySQL testing database.

#### Sprint 3 checkout verification

The [checkout tests](../README.md#sprint-3-checkout-verification) cover role and account changes, malformed requests, MySQL date boundaries, constraint failures and rollback. For simultaneous submissions, the parent test holds the equipment row until MySQL reports both Laravel processes waiting on their locking reads. Releasing that row lets one request commit. The other must return 409. The test matches the loan to the winning borrower. Integration tests check My Loans, staff lists and history against the same database after native returns. The [return tests](../README.md#sprint-3-return-verification) use the same two-process barrier to verify duplicate returns and competing checkout requests.

#### Sprint 3 account verification

The `UserManagement` feature suites exercise the real controller, validation, credentials, CSRF, role matrix, session revocation, history conflicts and transaction rollback. The equipment and account concurrency suites share `RunsConcurrentManagementTransactions`. Its independent MySQL process waits until it observes the competing query, then commits. The isolated `UserBridgeIntegrationTest` checks the permissions matrix and how native checkout options respond to native changes. See the [test commands](../README.md#sprint-3-account-verification).

#### Sprint 3 equipment management verification

The [local regression summary](../README.md#sprint-3-equipment-management-verification) includes five Laravel equipment management suites. Their 385 cases cover CRUD (34), validation (218), security (66), integrity (52) and concurrency (15). The independent MySQL process holds a transaction until it observes the competing Laravel query. Tests cover stale forms, conflicting writes, duplicate tags and deletion during checkout or return. Separate integration tests now exercise native checkout and returns with Express reads against the shared test database.

#### Sprint 2 local regression results after Story 6

The [December 27 local run](../README.md#sprint-2-local-verification) passed 1,851 distinct tests. The standard backend suites contributed 940 Laravel and 384 Express tests. The isolated bridge suites added 92 Laravel and 28 Express tests. PHPUnit reported 11,533 standard assertions and 2,556 bridge assertions, totaling 14,089.

The frontend contributed 270 Node.js and 137 React tests. Both provider runs exercised the same React cases. The [bridge procedure](authentication.md#bridge-integration-tests) uses a shared disposable database and one temporary credential per run. Check GitHub Actions separately.

#### Local Regression Results After Story 5

| Verification                          | Result           |
| ------------------------------------- | ---------------- |
| Laravel / PHPUnit                     | 589 tests passed |
| Laravel assertions                    | 10,338 passed    |
| Laravel authorization tests           | 396 tests passed |
| Laravel authentication tests          | 87 tests passed  |
| Express / Jest                        | 114 tests passed |
| Existing frontend utility tests       | 9 tests passed   |
| Authentication provider tests         | 11 tests passed  |
| Sanctum client tests                  | 19 tests passed  |
| Authentication service tests          | 40 tests passed  |
| Total distinct automated tests        | 782 tests passed |
| ESLint                                | Passed           |
| Express authentication frontend build | Passed           |
| Laravel authentication frontend build | Passed           |

The Laravel count includes the 87 authentication tests and 396 Story 5 tests. The four frontend groups total 79. The previous Story 4 run passed 386 tests overall, including 193 Laravel tests with 5,521 assertions.

#### Authorization Verification

The [ten new test classes](authorization.md#13-authorization-verification) cover role values, session checks, gate and policy decisions, borrower isolation and HTTP access. The SQL tests use separate accounts with active, overdue and returned loans. The HTTP tests exercise server-side restrictions without React.

The original authorization fixtures test permissions only. Use the native account suites to verify persistence and the [integration checklist](authorization.md#14-resource-migration-checklist) for the remaining loan operations.

#### Isolated Authentication Browser Verification

Additional browser verification was performed using an isolated Docker Compose development environment.

Manual verification included:

- Successful authentication for Borrower, Lab Staff, and Department Lead accounts.
- Authentication state persistence following browser refresh.
- Successful logout.
- Invalid credential rejection.
- Inactive account rejection.
- Account reactivation.
- Session revocation following account deactivation.
- Login rate limiting and subsequent recovery.
- File-based session expiration.
- Invalid authentication cookie rejection.
- Standardized CSRF error responses.
- Isolation from unmigrated Express functionality.

The disposable verification environment was removed following testing.

The original persistent development database and application volumes were preserved.

These results establish Laravel authentication functionality within the tested development environments.

Story 6 added local browser checks against the adopted database. The checkout and return responses were both HTTP 200. A database read confirmed the returned loan and available equipment. Production verification and native resource migration remain open.

### 14.9 Existing Express Testing

Existing JavaScript backend tests are maintained in the root `tests/` directory.

Jest and Supertest verify application behavior, database operations, authentication, authorization, and HTTP endpoints.

| Test File                  | Coverage Area                    |
| -------------------------- | -------------------------------- |
| `app.test.js`              | Application and health endpoints |
| `database.test.js`         | Database schema and constraints  |
| `equipment.test.js`        | Equipment management             |
| `equipmentHistory.test.js` | Equipment history                |
| `loans.test.js`            | Equipment loan operations        |
| `myLoans.test.js`          | Borrower loan access             |
| `overdue.test.js`          | Overdue loan operations          |
| `roles.test.js`            | Role-based authorization         |
| `sessionCookies.test.js`   | Session cookie behavior          |
| `users.test.js`            | User account operations          |

For local verification, run `docker compose run --rm --build test` from the repository root. All 114 Jest tests across ten suites passed on the historical SQL schema and again on a fresh Laravel schema. The [compatibility check](database-migration.md#6-verification-and-recovery) uses a separate command to avoid replaying SQL.

GitHub Actions runs Jest sequentially against its own temporary MySQL service.

```bash
npm test -- --runInBand
```

Sequential execution reduces concurrent access to the existing SQLite session database and mitigates database locking issues observed during automated testing.

### 14.10 Frontend Utility Regression Testing

The Node.js test runner verifies shared frontend utilities.

| Test File              | Coverage Area              |
| ---------------------- | -------------------------- |
| `dates.node.mjs`       | Date handling              |
| `loanDisplay.node.mjs` | Loan display and sorting   |
| `dashboard.node.mjs`   | Dashboard utility behavior |

Execute these regression tests using:

```bash
npm run test:dates
npm run test:loan-display
npm run test:dashboard
```

The Issue #22 local run passed all nine utility tests (five date, two loan display and two dashboard tests). ESLint and the Vite production build also passed.

#### Frontend Authentication Regression Testing
Node.js tests cover utility and service logic. Vitest runs React components in jsdom using React Testing Library.
Frontend authentication tests use the existing Node.js test runner.

| Test Suite              | Tests | Responsibility                                                                   |
| ----------------------- | ----: | -------------------------------------------------------------------------------- |
| Node.js regression | 270 | Utilities, provider selection, Sanctum, API and authentication behavior, including 43 error tests |
| React components | 283 | Authentication, protected routes, equipment and account management, checkout, returns and personal loans |

Run the focused frontend authentication suites below. For the complete Node.js run in Git Bash, use `node.exe --test --test-concurrency=1 tests/*.node.mjs`.

```bash
npm run test:auth-provider
npm run test:sanctum
npm run test:auth-service
npm run test:auth-errors
npm run test:react
```

The authentication regression suites supplement the nine existing frontend utility tests.

React tests use mocked service calls or HTTP responses. The [integration suites](authentication.md#bridge-integration-tests) verify shared database behavior and compatibility. The sprint review covers browser workflows with Express offline.

#### Authentication Provider Build Verification

Both supported authentication provider configurations are compiled during regression verification.

```bash
VITE_AUTH_PROVIDER=express npm run build
VITE_AUTH_PROVIDER=laravel npm run build
```

These builds verify that the React application compiles successfully with either supported authentication provider.

Browser verification remains necessary to establish runtime session behavior, CSRF handling, and backend integration.

### 14.11 Static Analysis and Code Formatting

ESLint provides JavaScript code analysis.

The ESLint configuration is maintained in:

```text
eslint.config.mjs
```

The configuration accounts for:

- Existing Node.js and Express source files.
- Browser-side JavaScript.
- React JSX parsing.
- Jest testing environments.
- Laravel JavaScript resources.
- Generated application assets.
- Third-party Composer dependencies.

Run JavaScript linting:

```bash
npm run lint
```

Prettier provides optional formatting:

```bash
npm run format
npm run format:check
```

Laravel Pint provides PHP formatting:

```bash
cd backend
php vendor/bin/pint
php vendor/bin/pint --test
cd ..
```

Formatting tools remain available for local development.

Mandatory formatting enforcement is excluded from the current continuous integration workflow.

### 14.12 Manual Integration Testing

Manual application verification includes:

- Application startup.
- Authentication and logout.
- Session persistence.
- Role-specific navigation.
- Equipment management.
- User management.
- Equipment checkout and check-in.
- Active and overdue loans.
- Equipment and borrower history.
- React and Laravel API communication.
- Existing Express API compatibility.
- Responsive layouts.
- Keyboard navigation.
- Application feedback and error handling.

Manual verification supplements automated testing throughout the migration.

### 14.13 Future Testing Requirements

Future Laravel development will expand automated coverage to include:

- Subsequent database migrations and schema compatibility.
- Expanded Eloquent model coverage as business functionality evolves.
- Expanded authentication coverage for newly migrated application resources.
- Protected resource session validation and account revocation on migrated routes.
- Authorization integration with real reads, writes and transactional rollback.
- Production authentication configuration verification.
- Policy coverage for new operations and concurrent changes to target roles.
- Request validation.
- User account management.
- Equipment inventory management.
- Equipment checkout and returns.
- Overdue loan calculations.
- Historical records.
- Transaction integrity.
- API error responses.
- Unauthorized access prevention.

Equivalent automated coverage must be established before existing Express functionality and its associated tests are retired.

## 15. Continuous Integration

Equipment Rental uses GitHub Actions to automatically verify application changes and support reliable development throughout the Laravel migration.

The continuous integration workflow is maintained in:

```text
.github/workflows/ci.yml
```

The current workflow executes two independent jobs.

### 15.1 Workflow Triggers

| Trigger                          | Purpose                               |
| -------------------------------- | ------------------------------------- |
| Push to `develop`                | Verify integrated development changes |
| Push to `main`                   | Verify release baseline changes       |
| Pull request targeting `develop` | Verify proposed development changes   |
| Pull request targeting `main`    | Verify proposed release changes       |
| Manual workflow dispatch         | Allow manually initiated verification |

### 15.2 Continuous Integration Architecture

```mermaid
flowchart TD
    A[Push, Pull Request or Manual Dispatch]
    B[GitHub Actions CI Workflow]

    subgraph JavaScript Verification
        C[Initialize Node.js Environment]
        D[Install npm Dependencies]
        E[Initialize MySQL Service]
        F[Execute SQL Migrations]
        G[Execute Jest Tests]
        H[Execute Utility Regression Tests]
        R[Execute Authentication Provider Tests]
        S[Execute Sanctum Client Tests]
        T[Execute Authentication Service Tests]
        AA[Authentication error tests]
        AB[React component tests]
        I[Run ESLint]
        J[Build Express Authentication Frontend]
        U[Build Laravel Authentication Frontend]
    end

    subgraph Laravel Verification
        K[Prepare Laravel Environment]
        L[Validate Docker Compose]
        M[Build Laravel Testing Image]
        N[Start Isolated MySQL Database]
        O[Execute PHPUnit Regression Suite]
        P[Clean Up Testing Containers]
    end

    Q[Required Status Checks]

    A --> B
    B --> C
    B --> K

    C --> D
    C --> E
    D --> F
    E --> F
    F --> G
    G --> H
    H --> R
    R --> S
    S --> T
    T --> AA
    AA --> AB
    AB --> I
    I --> J
    J --> U

    K --> L
    L --> M
    M --> N
    N --> O
    O --> P

    U --> Q
    P --> Q
```

The two jobs execute independently and may run concurrently.

Each job uses its own temporary GitHub Actions runner environment.

### 15.3 Node.js and React Verification

The existing JavaScript verification job is identified as:

```text
test
```

The job uses:

- Ubuntu GitHub Actions runner.
- Node.js 22.
- npm dependency caching.
- MySQL 8.0 service.
- Temporary CI database configuration.
- Dedicated CI session configuration.

The job performs the following operations:

1. Checks out the repository.
2. Configures Node.js.
3. Installs dependencies using `npm ci`.
4. Executes existing SQL database migrations.
5. Executes Jest tests sequentially.
6. Executes date regression tests.
7. Executes loan display regression tests.
8. Executes dashboard regression tests.
9. Executes authentication provider regression tests.
10. Executes Sanctum client regression tests.
11. Executes authentication service regression tests.
12. Runs authentication error tests with Node.js.
13. Runs React tests with Vitest.
14. Executes ESLint.
15. Builds the React frontend for Express.
16. Builds the React frontend for Laravel.

The MySQL service exists independently of local development and production databases.

### 15.4 Laravel Verification

The Laravel verification job is identified as:

```text
laravel_test
```

The Laravel job uses the same Docker configuration established for local automated testing.

The job performs the following operations:

1. Checks out the repository.
2. Creates a temporary Laravel environment file from the tracked template.
3. Validates Docker Compose configuration.
4. Builds the Laravel testing image.
5. Installs required PHP extensions and Composer dependencies.
6. Starts the isolated MySQL testing database.
7. Waits for successful database health verification.
8. Executes the Laravel PHPUnit test suite.
9. Removes temporary testing containers and network resources.

The workflow executes the automated Laravel test suite using:

```bash
docker compose run --rm -T laravel_test
```

The `-T` option disables interactive terminal allocation for automated execution.

The Laravel job has a configured timeout of 15 minutes to prevent stalled testing infrastructure from consuming excessive runner resources.

Cleanup is configured to run following earlier step failures.

The complete Laravel PHPUnit suite includes database baseline, database connectivity, development seeder, Eloquent model, application health, password compatibility, authentication functionality, and authentication security verification.

Laravel authentication regression tests execute through the existing isolated Laravel verification job.

Authentication verification includes request validation, credential compatibility, session management, account revocation, CSRF protection, CORS configuration, login rate limiting, and authentication response security.

The authentication implementation uses the existing Laravel testing infrastructure without introducing an additional GitHub Actions verification job.

Issue #24 extends the existing Laravel verification job through additional development seeder tests without requiring a separate CI job.

Issue #26 adds one unit test class and nine feature test classes to the same PHPUnit discovery paths. The local Story 5 results are separate from GitHub Actions status for a particular commit.

The development seeder tests use the isolated MySQL testing configuration and verify production rejection, unauthorized database connection rejection, existing record preservation, and transactional rollback.

Manual database backup and restoration rehearsals remain separate from the automated CI workflow.

### 15.5 CI Environment Isolation

GitHub Actions uses temporary execution environments for automated verification.

The JavaScript and Laravel jobs operate independently from:

- Local development containers.
- Persistent development databases.
- Production databases.
- Local application environment files.
- Production credentials.

Laravel automated tests use the dedicated `equipment_rental_test` database.

Existing Express tests use a separate MySQL service created within the JavaScript CI job.

### 15.6 Required Status Checks

The following GitHub Actions status checks are intended to protect the `develop` and `main` branches.

| Status Check   | Verification                                                               |
| -------------- | -------------------------------------------------------------------------- |
| `test`         | Express, React, JavaScript regression tests, linting, and production build |
| `laravel_test` | Laravel Docker environment, isolated database, and PHPUnit tests           |

Required checks must complete successfully before protected changes are merged, subject to the configured repository rulesets and any authorized bypass permissions.

### 15.7 CI Failure Management

When a continuous integration check fails, the associated workflow logs should be reviewed before modifying application code or infrastructure.

Common failure categories include:

- Dependency installation errors.
- Database startup failures.
- Database connectivity errors.
- SQL migration failures.
- Automated test failures.
- JavaScript linting errors.
- React production build failures.
- PHP extension compatibility issues.
- Docker configuration errors.
- Incorrect testing environment configuration.

Corrections should be committed to the associated development branch and verified through the existing pull request.

Automated tests should not be disabled solely to obtain a successful CI result.

### 15.8 Continuous Delivery and Deployment

The current GitHub Actions workflow provides continuous integration.

Automated production deployment has not been implemented.

Continuous delivery and deployment capabilities will be evaluated during Sprint 4 after production hosting requirements have been verified.

Future deployment automation may include:

- Production frontend build artifacts.
- PHP production dependency installation.
- Deployment package preparation.
- Production environment verification.
- Controlled database migrations.
- Automated post-deployment health checks.
- Deployment rollback and recovery procedures.

Production deployment automation must preserve application data and protect production credentials.

## 16. Version Control and Development Workflow

Equipment Rental uses Git and GitHub to manage source code, development activities, documentation, automated verification, and release preparation.

The project follows an Agile development methodology organized around incremental development, defined acceptance criteria, dedicated development branches, and automated testing.

### 16.1 Repository Information

| Property                | Configuration      |
| ----------------------- | ------------------ |
| Repository              | Equipment-Rental   |
| Repository Owner        | James Theodorson   |
| Version Control         | Git                |
| Repository Hosting      | GitHub             |
| Default Branch          | `develop`          |
| Release Branch          | `main`             |
| Development Environment | Visual Studio Code |
| Terminal                | Git Bash           |
| Continuous Integration  | GitHub Actions     |
| Project Management      | GitHub Projects    |

Repository:

https://github.com/jetheodorson/Equipment-Rental

### 16.2 Branching Strategy

The repository maintains separate branches for active development, application integration, and stable releases.

| Branch       | Responsibility                                          |
| ------------ | ------------------------------------------------------- |
| `main`       | Stable application release baseline                     |
| `develop`    | Development and integration                             |
| `feature/*`  | New application functionality                           |
| `fix/*`      | Defect corrections                                      |
| `refactor/*` | Application restructuring and code quality improvements |
| `chore/*`    | Maintenance, dependencies, and configuration            |
| `ci/*`       | Continuous integration and automation                   |
| `docs/*`     | Documentation development and maintenance               |

Development branches are created from the latest verified version of `develop`.

Completed development work is submitted through pull requests targeting `develop`.

Verified release candidates are subsequently promoted from `develop` to `main`.

```mermaid
flowchart TD
    A[GitHub Issue]
    B[Update develop]
    C[Create Dedicated Branch]
    D[Implement Changes]
    E[Local Testing]
    F[Meaningful Git Commits]
    G[Push Development Branch]
    H[Pull Request into develop]
    I[GitHub Actions Verification]
    J{Required Checks Pass?}
    K[Merge into develop]
    L[Integration and Release Verification]
    M[Pull Request into main]
    N[Stable Release Baseline]

    A --> B
    B --> C
    C --> D
    D --> E
    E --> F
    F --> G
    G --> H
    H --> I
    I --> J
    J -->|No| D
    J -->|Yes| K
    K --> L
    L --> M
    M --> N
```

### 16.3 Branch Naming Conventions

Branch names should clearly identify their development purpose.

Examples include:

```text
feature/laravel-foundation
feature/laravel-database-connectivity
feature/react-laravel-integration
chore/php-development-environment
chore/laravel-docker
ci/laravel-testing
docs/laravel-architecture
```

Branch names should use lowercase characters and hyphens to maintain consistent naming conventions.

### 16.4 Development Branch Initialization

Before beginning an assigned development story, verify that the current working tree is clean.

```bash
git status
```

Update the local development branch:

```bash
git checkout develop
git pull --ff-only origin develop
```

Create a dedicated development branch:

```bash
git checkout -b feature/example-feature
```

Verify the active branch:

```bash
git branch --show-current
git status
```

Development work should remain isolated within the associated branch until verification is complete.

### 16.5 Commit Management

Development changes should be organized into meaningful, incremental commits.

Each commit should represent an identifiable unit of completed work.

Examples include:

```text
Initialize Laravel 13 backend foundation
Configure Laravel environment for Equipment Rental
Add isolated MySQL 8 testing container
Implement automated Laravel health checks
Configure Laravel testing through GitHub Actions
Document application architecture and development workflow
```

Commit guidelines include:

- Use clear and descriptive commit messages.
- Group logically related changes.
- Separate unrelated maintenance changes.
- Avoid committing generated dependencies.
- Avoid committing temporary testing files.
- Exclude sensitive environment configuration.
- Review changes before committing.
- Preserve useful development history.

Review pending modifications using:

```bash
git status
git --no-pager diff --stat
git --no-pager diff --check
```

Review staged modifications using:

```bash
git --no-pager diff --cached
```

Review development branch commits using:

```bash
git --no-pager log --oneline develop..HEAD
```

### 16.6 GitHub Issues

GitHub Issues provide the primary mechanism for managing development requirements.

Each development issue should include:

- Descriptive issue title.
- User story or technical objective.
- Acceptance criteria.
- Definition of Done.
- Dependencies.
- Applicable labels.
- Sprint milestone.
- Project assignment.
- Priority and estimated effort where applicable.

Issues may represent:

- Application features.
- Infrastructure configuration.
- Database development.
- Defect corrections.
- Security improvements.
- Automated testing.
- Documentation.
- Technical debt.
- Deployment preparation.

Development work should remain traceable to its associated GitHub Issue.

### 16.7 Sprint Management

GitHub Milestones organize development work into defined sprints.

Each sprint establishes:

- A primary development objective.
- A collection of related GitHub Issues.
- Defined acceptance criteria.
- Estimated development effort.
- Completion objectives.
- Verification requirements.

The initial Laravel migration roadmap consists of four development sprints.

| Sprint   | Primary Objective                          |
| -------- | ------------------------------------------ |
| Sprint 1 | Environment Setup and Laravel Foundation   |
| Sprint 2 | Database, Authentication and Authorization |
| Sprint 3 | Core Application Migration                 |
| Sprint 4 | Hardening, Verification and Deployment     |

Additional development sprints may be established following completion of the migration.

### 16.8 GitHub Project Management

GitHub Projects provides centralized development progress tracking.

Project views organize development issues and sprint activities.

The project uses the following development statuses:

| Status      | Definition                                  |
| ----------- | ------------------------------------------- |
| Backlog     | Identified work awaiting implementation     |
| In Progress | Work currently being developed or verified  |
| Merged      | Changes integrated into `develop`           |
| Deployed    | Changes released and verified in production |

```mermaid
flowchart LR
    A[Backlog] --> B[In Progress]
    B --> C[Merged]
    C --> D[Deployed]
```

The distinction between merged and deployed work allows development progress to be tracked independently from production releases.

### 16.9 Pull Request Workflow

Completed development work is submitted through GitHub pull requests.

A pull request should include:

- A descriptive title.
- An explanation of the changes.
- The related GitHub Issue.
- Applicable change categories.
- Instructions for testing.
- Testing and verification results.
- Known limitations or outstanding concerns.
- Screenshots when applicable.

Pull requests should identify related issues using supported GitHub issue references.

Example:

```text
Closes #13
```

Before merging, verify:

- The correct base branch is selected.
- Changes remain within the intended development scope.
- Required automated checks have passed.
- Merge conflicts have been resolved.
- Sensitive configuration is excluded.
- Applicable acceptance criteria are satisfied.
- Documentation reflects relevant changes.

### 16.10 Branch Protection

The repository uses GitHub rulesets to protect development and production branches.

| Ruleset                       | Target Branch |
| ----------------------------- | ------------- |
| Development Branch Protection | `develop`     |
| Production Branch Protection  | `main`        |

The intended protection configuration requires pull request-based development and successful automated verification.

Required status checks include:

| Status Check   | Responsibility                                                |
| -------------- | ------------------------------------------------------------- |
| `test`         | Existing Express, React, and JavaScript verification          |
| `laravel_test` | Laravel automated testing and database isolation verification |

Development branches should remain up to date with their target branches before merging where required by repository rules.

Repository protection settings should be reviewed whenever automated workflows or required status checks are modified.

### 16.11 Release Management

The `main` branch serves as the stable release baseline.

During the Laravel migration, completed development work is integrated into `develop` while the existing release baseline is preserved.

Release preparation includes:

1. Completing applicable sprint requirements.
2. Verifying automated testing results.
3. Performing application integration testing.
4. Reviewing database migration requirements.
5. Reviewing security and production configuration.
6. Updating application documentation.
7. Preparing release notes.
8. Creating a pull request from `develop` into `main`.
9. Verifying required status checks.
10. Merging the approved release.
11. Deploying the application.
12. Completing production verification.

A successful merge into `main` does not independently confirm successful production deployment.

Deployment status must be verified separately.

### 16.12 Dependency Management

JavaScript dependencies are managed through npm.

PHP dependencies are managed through Composer.

Dependency manifests and lock files are maintained in version control.

| File                    | Responsibility                                  |
| ----------------------- | ----------------------------------------------- |
| `package.json`          | JavaScript dependency definitions               |
| `package-lock.json`     | Reproducible JavaScript dependency installation |
| `backend/composer.json` | PHP dependency definitions                      |
| `backend/composer.lock` | Reproducible PHP dependency installation        |

Dependency updates are reviewed and performed manually through dedicated development branches.

Dependency changes should include:

- Compatibility verification.
- Security advisory review.
- Dependency lock file updates.
- Automated regression testing.
- Production build verification.
- Review of applicable breaking changes.

Automated dependency update pull requests are not currently enabled.

## 17. Architectural Decision Records

Architectural Decision Records (ADRs) document significant technical decisions, their supporting context, alternatives, and long-term consequences.

ADRs provide a historical record of application architecture and help explain why specific technologies and implementation strategies were selected.

### 17.1 Decision Record Location

Architectural Decision Records are maintained in:

```text
docs/adr/
```

Each decision is stored in a separate Markdown document using a sequential identifier and descriptive filename.

### 17.2 Existing Architectural Decisions

The following decisions originated during the original CIS-272 Equipment Checkout project.

| ADR                                     | Decision            | Current Relevance                              |
| --------------------------------------- | ------------------- | ---------------------------------------------- |
| [0001](adr/0001-web-framework.md)       | Web Framework       | Original Express and React architecture        |
| [0002](adr/0002-database.md)            | Database            | MySQL remains the selected relational database |
| [0003](adr/0003-testing-framework.md)   | Testing Framework   | Jest remains operational for Express testing   |
| [0004](adr/0004-deployment-platform.md) | Deployment Platform | Historical OVHcloud deployment architecture    |

These records are preserved to maintain the original architectural reasoning and development history.

Subsequent architectural decisions should document changes to the application's technical direction without removing the original decision history.

### 17.3 Independent Application Decisions

The following architectural decisions were established during independent development of Equipment Rental.

These decisions document the transition toward Laravel, the development infrastructure, automated testing strategy, and intended production environment.

| ADR                                                   | Architectural Decision                     | Status   |
| ----------------------------------------------------- | ------------------------------------------ | -------- |
| [0005](adr/0005-laravel-backend-migration.md)         | PHP and Laravel Backend Migration          | Accepted |
| [0006](adr/0006-transitional-backend-architecture.md) | Transitional Dual-Backend Architecture     | Accepted |
| [0007](adr/0007-docker-development-environment.md)    | Docker Development Environment             | Accepted |
| [0008](adr/0008-isolated-mysql-testing.md)            | Isolated MySQL Testing Environment         | Accepted |
| [0009](adr/0009-laravel-continuous-integration.md)    | PHPUnit and Laravel Continuous Integration | Accepted |
| [0010](adr/0010-dreamhost-production-hosting.md)      | DreamHost Production Hosting Strategy      | Proposed |
| [0011](adr/0011-laravel-spa-authentication.md)        | Laravel SPA Authentication                 | Accepted |
| [0012](adr/0012-laravel-role-based-authorization.md) | Laravel Role-Based Authorization | Proposed |
| [0013](adr/0013-react-laravel-authentication-integration.md) | React Authentication and the Laravel-to-Express Bridge | Proposed |
| [0014](adr/0014-native-equipment-inventory.md) | Native Equipment Inventory and Availability | Proposed |
| [0015](adr/0015-native-equipment-management.md) | Native Equipment Management | Proposed |
| [0016](adr/0016-native-user-management.md) | Native User Account Management | Proposed |
| [0017](adr/0017-native-equipment-checkout.md) | Native Equipment Checkout | Proposed |
| [0018](adr/0018-native-equipment-returns.md) | Native Equipment Returns | Proposed |
| [0019](adr/0019-native-borrower-loans.md) | Native Borrower Loans and Overdue Tracking | Proposed |
| [0020](adr/0020-native-staff-loans.md) | Native Staff Loan Management and History | Proposed |
| [0021](adr/0021-native-equipment-loan-history.md) | Native Equipment Loan History | Proposed |

#### Decision Relationships

The independent application architecture builds upon several original technical decisions.

- ADR 0005 revises the backend technology direction established in ADR 0001.
- ADR 0006 establishes the incremental migration strategy.
- ADR 0007 expands the existing Docker development infrastructure.
- ADR 0008 establishes isolated Laravel database testing.
- ADR 0009 supplements the original Jest testing strategy established in ADR 0003.
- ADR 0010 proposes replacing the historical deployment strategy established in ADR 0004.
- ADR 0011 establishes Laravel session-based SPA authentication, existing credential compatibility, and transitional authentication provider isolation under ADR 0005 and ADR 0006.
- ADR 0012 documents how the web guard from ADR 0011 supplies the identity for the policies and borrower query. It retains the transition described in ADR 0006.
- ADR 0013 defines the signed request path and the conditions for retiring each forwarded operation.
- ADR 0014 applies that retirement process to inventory retrieval and describes how edits preserve the stored status.
- ADR 0015 extends preservation to physical condition and moves the three equipment writes off the bridge.
- ADR 0016 moves four account operations to Laravel and rechecks the actor and target under lock.
- ADR 0017 moves checkout options and submission to Laravel and protects the loan and inventory update in one transaction.
- ADR 0018 moved returns to Laravel and retired the last forwarded write.
- ADR 0019 moves personal loans to Laravel.
- ADR 0020 moved staff loan reads to Laravel.
- ADR 0021 moves equipment history to Laravel and closes the final forwarding destination.

The original MySQL database decision established in ADR 0002 remains applicable.

The Laravel authentication implementation introduces session-based SPA authentication using Laravel Sanctum, the web authentication guard, existing bcrypt credential compatibility, and configurable frontend authentication providers.

Express remains the default authentication provider during the transitional architecture.

The implementation and associated security controls are documented in the [Authentication and API Reference](authentication.md).

The selected authentication architecture, alternatives considered, implementation consequences, and verification requirements are documented in [ADR 0011 — Laravel SPA Authentication](adr/0011-laravel-spa-authentication.md).

Additional architectural decisions will be documented during future development sprints.

Anticipated decision areas include:

- Future database schema evolution.
- Eloquent transaction management and service-layer integration.
- Production authentication session storage and deployment configuration.
- Production resource routing and authorization error contracts.
- API response conventions.
- Database transaction management.
- Production deployment automation.
- Backup and recovery procedures.

### 17.4 Decision Record Structure

New architectural decisions should include the following sections:

- Title.
- Status.
- Date.
- Context.
- Decision.
- Alternatives Considered.
- Consequences.
- Implementation Considerations.
- Related Decisions.

### 17.5 Decision Statuses

| Status     | Meaning                                        |
| ---------- | ---------------------------------------------- |
| Proposed   | Decision remains under consideration           |
| Accepted   | Decision has been approved for implementation  |
| Deprecated | Decision is no longer recommended              |
| Superseded | Decision has been replaced by a subsequent ADR |
| Rejected   | Decision was considered but not adopted        |

Accepted decisions should remain available for historical reference.

When a decision is superseded, the replacement decision should reference the original record.

### 17.6 Architectural Review Criteria

Significant architectural decisions should consider:

- Application maintainability.
- Development complexity.
- Existing application compatibility.
- Database integrity.
- Security implications.
- Testing requirements.
- Deployment compatibility.
- Infrastructure costs.
- Long-term support requirements.
- Future application scalability.

Architectural decisions should be based on documented application requirements and verified technical constraints.

## 18. Maintainability and Future Development

Equipment Rental is designed to support continued development through incremental improvements, modular application architecture, automated testing, and documented technical decisions.

### 18.1 Maintainability Principles

The following principles guide application development:

- Separation of application responsibilities.
- Consistent directory organization.
- Reusable frontend components.
- Centralized API communication.
- Reusable backend services.
- Consistent naming conventions.
- Clear authentication and authorization boundaries.
- Controlled database schema changes.
- Automated regression testing.
- Meaningful source-code documentation.
- Incremental version control history.

Application complexity should be introduced only when supported by functional or technical requirements.

### 18.2 Source-Code Documentation

Source-code comments should explain significant implementation decisions and behavior that may require additional context.

Comments are particularly valuable when documenting:

- Business rules.
- Authentication requirements.
- Authorization restrictions.
- Database relationships.
- Database transactions.
- Date and timestamp handling.
- Environment-specific configuration.
- External service integrations.
- Migration compatibility requirements.
- Error handling and recovery behavior.

Comments should remain consistent with the implementation and be updated when related functionality changes.

### 18.3 Technical Debt Management

Technical debt is tracked through GitHub Issues and prioritized according to application risk, development impact, and maintenance requirements.

Identified technical debt includes:

- Temporary coexistence of Express and Laravel.
- Existing Express SQLite session dependencies.
- Duplicate backend functionality during migration.
- Legacy application configuration files.
- Existing frontend references to Equipment Checkout.
- Default Laravel scaffolding that may become unnecessary.
- Development container dependency synchronization.
- Production deployment configuration.

Technical debt should be addressed through dedicated development work when practical.

Unrelated application restructuring should be avoided during isolated feature development unless required for correctness or security.

### 18.4 Security Considerations

Application development must account for security throughout the software development lifecycle.

Security objectives include:

- Secure password hashing.
- Authentication and session protection.
- Server-side authorization.
- Request validation.
- Appropriate database access restrictions.
- Protection against unauthorized data access.
- Protection of application credentials.
- Controlled production error reporting.
- Secure production communication through HTTPS.
- Dependency vulnerability assessment.
- Database backup and recovery procedures.
- Separation of development, testing, and production data.

Sensitive configuration must remain outside version control.

Development and testing credentials must remain separate from production credentials.

Application security reviews should be performed before production releases and whenever significant authentication, authorization, database, or infrastructure changes are introduced.

#### Authentication Security Maintenance

The implemented Laravel authentication architecture requires continued verification of:

- Existing bcrypt credential compatibility.
- Authentication request-body validation.
- Active account enforcement.
- Generic invalid credential responses.
- Authentication response attribute restrictions.
- Session identifier regeneration.
- Session invalidation and expiration.
- Account revocation behavior.
- HTTP-only authentication session cookies.
- CSRF protection.
- Credentialed CORS configuration.
- Credential and IP-based login rate limiting.
- Authentication provider isolation.
- Protection against cached authentication state.

Changes to authentication controllers, request validation, the User model, session configuration, rate limiting, Sanctum integration, or frontend authentication modules must be evaluated against the existing automated regression coverage.

New protected Laravel resources must enforce authentication and applicable authorization independently of frontend navigation and route restrictions.

Production authentication changes require verification against the deployed HTTPS environment, cookie configuration, trusted origins, session storage, and cache configuration.

#### Development Data and Credential Protection

Development demonstration accounts and shared development credentials must remain restricted to approved local and testing environments.

Development seeder environment restrictions, database connection validation, coordinated execution requirements, and transaction safeguards provide additional protection against accidental database modification.

These safeguards do not replace restricted database privileges, secure environment configuration, or operational access controls.

Database backups may contain sensitive application records and password hashes. Store backup files and recovery artifacts outside version control with appropriate access restrictions.

### 18.5 Database Maintainability

Database development should preserve consistency between application models, database relationships, constraints, and migration history.

Future database changes should include:

- Documented schema changes.
- Versioned migrations.
- Database relationship verification.
- Appropriate indexing.
- Data integrity checks.
- Automated regression testing.
- Compatibility verification.
- Recovery planning.

Existing application records must be protected throughout the backend migration.

Development data provisioning is managed separately from schema migrations through protected Laravel seeders.

Development seeders must preserve existing application records, maintain referential integrity, and avoid duplicate demonstration data creation.

Changes to development seeders should include automated verification of environment restrictions, database connection safeguards, record preservation, and transactional rollback.

Database recovery procedures should verify backup integrity, independent recovery database identity, restored records, primary keys, relationships, and migration ledgers before persistent database adoption.

Issue #24 established these procedures through isolated MySQL backup, restoration, adoption, and development seeding rehearsals.

### 18.6 Frontend Maintainability

React development should continue to prioritize:

- Reusable components.
- Centralized API communication.
- Shared application state where appropriate.
- Consistent application feedback.
- Responsive layouts.
- Accessibility.
- Consistent date and value presentation.
- Separation of presentation and business logic.
- Predictable error handling.

Existing shared components and application utilities should be evaluated before introducing duplicate functionality.

Frontend layout improvements and production asset delivery verification are planned for Sprint 4.

### 18.7 Backend Maintainability

Laravel backend development should prioritize clearly defined responsibilities across application layers.

| Application Layer | Responsibility                                  |
| ----------------- | ----------------------------------------------- |
| Routes            | Endpoint registration                           |
| Middleware        | Request filtering and authentication            |
| Policies          | Resource authorization                          |
| Form Requests     | Request validation and applicable authorization |
| Controllers       | HTTP request coordination                       |
| Services          | Reusable business operations                    |
| Models            | Database relationships and persistence          |
| API Resources     | Consistent response transformation              |
| Tests             | Automated behavioral verification               |

These responsibilities represent the intended Laravel architecture.

Specific classes and application layers should be introduced according to implementation requirements.

### 18.8 Performance Considerations

Future performance evaluations should consider:

- Database query efficiency.
- Appropriate database indexes.
- Unnecessary database queries.
- Eloquent relationship loading.
- API response size.
- Pagination for large datasets.
- Frontend asset optimization.
- Component rendering behavior.
- Application caching.
- Production hosting resource limitations.

Performance improvements should be supported by measurable application behavior and appropriate testing.

### 18.9 Future Application Development

Following completion of the Laravel migration, additional application enhancements may be evaluated through future product backlog planning.

Potential improvements include:

- Equipment reservation management.
- Automated overdue notifications.
- Barcode and QR code integration.
- Equipment maintenance scheduling.
- Expanded administrative reporting.
- Equipment utilization analytics.
- Application audit logging.
- Additional authorization capabilities.
- Enhanced search and filtering.
- Improved mobile accessibility.
- Automated production deployment.
- Automated backup verification.

These features represent potential future development opportunities and are outside the current four-sprint migration scope.

### 18.10 Migration Completion Criteria

The initial Laravel migration will be considered complete when the following objectives have been satisfied:

- Laravel manages all required backend application functionality.
- Authentication and authorization requirements are implemented.
- Existing application records and relationships are preserved.
- Database schema management is established through Laravel.
- React communicates with the replacement Laravel endpoints.
- Required automated tests pass.
- Integration and regression testing are complete.
- Application security requirements have been reviewed.
- Obsolete Express dependencies have been removed where appropriate.
- Production hosting compatibility has been verified.
- Production deployment procedures have been documented.
- The application has been successfully deployed and verified.
- Application documentation reflects the released architecture.

## 19. Additional Documentation

Application documentation is maintained within the repository to support development, testing, maintenance, deployment, and future architectural decisions.

### 19.1 Current Application Documentation

| Document                                              | Responsibility                                                                                         |
| ----------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| [Project README](../README.md)                        | Project overview, installation, and development instructions                                           |
| [Authentication and API Reference](authentication.md) | Authentication architecture, API contracts, provider configuration, session security, and verification |
| [Role-Based Authorization](authorization.md) | Operation permissions, policies, borrower privacy, HTTP tests and resource integration |
| [Database Migration Strategy](database-migration.md)  | Database transition and data preservation strategy                                                     |
| [Production Deployment Guide](deployment.md)          | DreamHost hosting, production configuration, and recovery procedures                                   |
| [User Guide](user-guide.md)                           | Application functionality and role-specific workflows                                                  |
| [UI Design System](ui-design-system.md)               | Shared frontend components and styling conventions                                                     |
| [Architectural Decision Records](adr/)                | Technical decisions and architectural history                                                          |
| [Application Screenshots](screenshots/)               | Application interface examples                                                                         |

### 19.2 Development Configuration References

| File                                               | Responsibility                                   |
| -------------------------------------------------- | ------------------------------------------------ |
| [Docker Compose](../compose.yaml)                  | Application services and container orchestration |
| [Express Dockerfile](../Dockerfile)                | Existing Express container configuration         |
| [Laravel Dockerfile](../backend/Dockerfile)        | Laravel container configuration                  |
| [GitHub Actions](../.github/workflows/ci.yml)      | Continuous integration workflow                  |
| [PHPUnit Configuration](../backend/phpunit.xml)    | Laravel automated testing                        |
| [Composer Configuration](../backend/composer.json) | Laravel PHP dependencies                         |
| [JavaScript Dependencies](../package.json)         | JavaScript dependencies and development scripts  |
| [Vite Configuration](../vite.config.mjs)           | Frontend development and API proxy configuration |
| [ESLint Configuration](../eslint.config.mjs)       | JavaScript code analysis                         |
| [VS Code Settings](../.vscode/settings.json)       | Development workspace configuration              |
| [VS Code Extensions](../.vscode/extensions.json)   | Recommended development extensions               |

### 19.3 Historical Project Documentation

Equipment Rental originated from the Equipment Checkout application developed during CIS 272 – Agile Software Development at Spokane Community College in Fall 2026.

Original academic project documentation is preserved separately from current application documentation.

| Historical Document                                            | Description                                        |
| -------------------------------------------------------------- | -------------------------------------------------- |
| [CIS-272 Archive](archive/cis-272/)                            | Original academic project documentation            |
| [Project Planning](archive/cis-272/planning/)                  | Product selection and statement of work            |
| [Sprint Retrospectives](archive/cis-272/retro/)                | Original development sprint retrospectives         |
| [Original Deployment Guide](archive/cis-272/deployment.md)     | Historical OVHcloud deployment procedures          |
| [Original Release Notes](archive/cis-272/release-notes.md)     | Equipment Checkout version 1.0.0                   |
| [Original AI Usage Documentation](archive/cis-272/ai-usage.md) | Original team's AI-assisted development disclosure |

Historical deployment instructions and application configurations are retained for reference and may differ from current Equipment Rental development requirements.

### 19.4 Documentation Maintenance

Application documentation should be reviewed whenever significant changes are introduced to:

- Application architecture.
- Development environment requirements.
- Database schema and relationships.
- Authentication and authorization.
- API endpoints.
- Docker services.
- Automated testing.
- Continuous integration.
- Production hosting.
- Deployment procedures.
- Application functionality.

Documentation updates should accompany the associated development changes whenever practical.

Architecture documentation must distinguish implemented functionality from proposed or planned functionality.

---

## Project Information

| Property                 | Information                              |
| ------------------------ | ---------------------------------------- |
| Application              | Equipment Rental                         |
| Developer and Maintainer | James Theodorson                         |
| Development Status       | Active Development                       |
| Current Architecture     | Transitional Express and Laravel Backend |
| Target Architecture      | React, Laravel, and MySQL                |
| Planned Hosting          | DreamHost                                |
| Original Project         | Equipment Checkout                       |
| Original Institution     | Spokane Community College                |
| Original Course          | CIS 272 – Agile Software Development     |
| Original Academic Term   | Fall 2026                                |

**Repository:** [Equipment-Rental](https://github.com/jetheodorson/Equipment-Rental)

**Maintainer:** [James Theodorson](https://github.com/jetheodorson)
