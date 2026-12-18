# Equipment Checkout – Release Notes

## Version 1.0.0

**Release Type:** Initial Major Release

**Release Date:** December 13, 2026

**Release Status:** Released

**Development Period:** Fall 2026

**Live Application:** https://www.equipmentcheckout.online

**Repository:** https://github.com/PixelatedCodingAdventures/CIS-272

## 1. Release Overview

Version 1.0.0 represents the initial major release of the Equipment Checkout application, developed throughout CIS 272 – Agile Software Development at Spokane Community College.

The application provides a centralized solution for managing equipment inventory, user accounts, equipment checkouts, returns, overdue loans, and borrowing history.

Development followed an Agile sprint-based process with incremental implementation, automated testing, peer reviews, and continuous integration.

## 2. Application Features

### Authentication and Authorization

- Session-based user authentication.
- Password hashing using bcrypt.
- Role-based access control.
- Protected frontend routes and backend endpoints.
- Account activation and deactivation.
- Login and logout functionality.

### Equipment Management

- View equipment inventory.
- Create equipment records.
- Edit equipment information.
- Delete eligible equipment records.
- Track unique asset tags.
- Record equipment descriptions and locations.
- Track equipment availability and condition.
- View equipment checkout and return history.

### User Management

- Create user accounts.
- View registered users.
- Update user account information.
- Assign application roles.
- Activate and deactivate accounts.
- Delete eligible user records.
- View individual borrower loan history.
- View individual borrower active loans.

### Loan Management

- Check out available equipment.
- Assign equipment to borrowers.
- Establish required return dates.
- View active equipment loans.
- Process equipment returns.
- Record return conditions.
- Record optional return condition notes.
- Identify overdue equipment.
- Track the number of days equipment is overdue.
- Maintain completed loan records.
- Prevent multiple active loans for the same equipment item.

### Borrower Functionality

- View equipment inventory.
- View personal active and overdue loans.
- Review equipment checkout dates.
- Review required return dates.
- View current loan statuses.

## 3. Development Milestones

### Sprint 0 – Project Planning

- Selected the Equipment Checkout application.
- Established project scope and objectives.
- Created the team charter.
- Created the statement of work.
- Established team responsibilities and development expectations.

### Sprint 1 – Application Foundation

- Established the GitHub repository.
- Created the initial Express application.
- Configured the MySQL database connection.
- Implemented the application health endpoint.
- Established the React frontend.
- Created the Docker development environment.
- Configured GitHub Actions continuous integration.
- Established pull request procedures.
- Created architectural decision records.
- Documented production deployment procedures.

### Sprint 2 – Core Application Functionality

- Implemented the primary database schema.
- Created user, equipment, and loan tables.
- Established database migrations.
- Implemented database relationships and constraints.
- Added user authentication.
- Implemented role-based authorization.
- Added equipment and user management functionality.
- Added borrower-specific loan access.
- Expanded automated test coverage.

### Sprint 3 – Equipment Loan Operations

- Implemented equipment checkout functionality.
- Implemented equipment check-in functionality.
- Added active equipment loan retrieval.
- Added overdue equipment tracking.
- Added equipment location information.
- Added return condition tracking.
- Added optional return condition notes.
- Expanded loan-related automated tests.

### Sprint 4 – History and Additional Functionality

- Implemented individual equipment checkout history.
- Implemented individual borrower loan history.
- Added individual borrower active-loan views.
- Corrected staff access to equipment history.
- Expanded equipment and borrower record functionality.
- Continued application integration and testing.

### Sprint 5 – Hardening and Release Preparation

Sprint 5 focused on application quality, maintainability, user interface consistency, documentation, and release preparation.

## 4. Sprint 5 Code Quality Improvements

### Date Handling

- Standardized loan due dates using the MySQL DATE type.
- Prevented unintended timezone conversion of calendar dates.
- Preserved checkout and return timestamps.
- Established shared date-formatting utilities.
- Added automated date regression tests.

### Backend Organization

- Separated resource route definitions from controller logic.
- Organized equipment, user, and loan request handling.
- Improved consistency across backend resource modules.
- Removed unnecessary placeholder and leftover application code.

### Database and Seed Data

- Separated development demonstration data from schema migrations.
- The default administrator account has been moved from migration 005 into development-only seed data.
- Added a production-environment restriction to database seeding.
- Preserved existing database relationships and migration tracking.
- Improved development database initialization procedures.

### Testing Improvements

- Improved database constraint verification.
- Improved borrower loan access tests.
- Clarified test descriptions.
- Added shared loan display utility tests.
- Expanded continuous integration verification.

### Code Consistency

- Improved variable naming and readability.
- Reduced duplicated loan display logic.
- Introduced shared equipment lookup and loan sorting utilities.
- Configured Prettier for consistent repository formatting.
- Added automated formatting verification to GitHub Actions.

## 5. User Interface Improvements

Sprint 5 introduced a shared UI design system to improve consistency and usability throughout the application.

### Shared Design System

- Established a centralized dark color palette.
- Standardized typography and spacing.
- Added responsive page layouts.
- Added consistent button styles.
- Added reusable table and form styles.
- Added human-readable status badges.
- Added shared loading, success, warning, error, and empty states.
- Added reusable confirmation dialogs.
- Added visible keyboard focus indicators.
- Added horizontal scrolling for wide tables.
- Established human-readable value formatting.

### Reusable Components

- PageHeader
- DataTable
- StatusBadge
- Feedback
- FormField
- ConfirmDialog

### Borrower Interface

- Redesigned the My Loans page using shared components.
- Added consistent table styling.
- Added readable loan status indicators.
- Preserved shared date formatting.
- Improved responsive presentation.
- Improved loading, error, and empty-state presentation.

### Application Navigation

- Added a shared application header and footer.
- Added role-specific navigation.
- Added active navigation indicators.
- Added overdue loan notifications.
- Consolidated account controls into a user dropdown.

### Administrative Dashboard

- Added a centralized overview of equipment and loan activity.
- Improved visibility of outstanding and overdue loans.

### Equipment Management

- Consolidated equipment management into a unified interface.
- Added equipment searching and status filtering.
- Added individual equipment detail views.
- Integrated equipment loan history.
- Standardized equipment forms and confirmation dialogs.

### Loan Management

- Consolidated Active, Overdue, and All loan views.
- Added searchable equipment and borrower selectors.
- Added an automatically populated checkout return date.
- Improved checkout and check-in workflows.

### User Management

- Consolidated user management into a unified interface.
- Added user searching and filtering.
- Added individual user detail views.
- Integrated borrower loan history.
- Standardized user management forms and actions.

## 6. Bug Fixes

- Corrected inconsistent date storage and display.
- Reduced unintended timezone-related date discrepancies.
- Corrected staff access to equipment history.
- Improved consistency in backend request handling.
- Corrected inaccuracies in automated test coverage.
- Removed unused and placeholder code.
- Reduced duplicated frontend loan display logic.
- Improved application formatting consistency.
- Strengthened role-based account management permissions.
- Restricted staff account management and staff role assignments to Department Leads.
- Added account status and role verification to authenticated API requests.
- Prevented users from deleting their own accounts.

## 7. Database Changes

Version 1.0.0 includes the following migration files:

| Migration                          | Description                         |
| ---------------------------------- | ----------------------------------- |
| 001_initial.sql                    | Initial application setup           |
| 002_create_users.sql               | User account table                  |
| 003_create_equipment.sql           | Equipment inventory table           |
| 004_create_loans.sql               | Loan table and database constraints |
| 005_add_admin_user.sql             | Initial administrative account      |
| 009_add_return_condition_notes.sql | Return condition notes              |
| 010_add_equipment_location.sql     | Equipment location                  |
| 011_change_loan_due_date.sql       | Calendar-based loan due dates       |

Development seed data is maintained separately from database migrations.

Existing deployments should apply pending migrations rather than recreate the production database.

## 8. Testing and Quality Assurance

The application includes automated verification for:

- Application and database health.
- Database schema and constraints.
- Equipment operations.
- User operations.
- Equipment checkout and return operations.
- Borrower loan access.
- Equipment history.
- Overdue loans.
- Role-based authorization.
- Shared date formatting.
- Shared loan display utilities.
- Dashboard utility regression tests.

GitHub Actions verifies:

- Database migrations.
- Jest automated tests.
- Date regression tests.
- Loan display utility tests.
- ESLint.
- Prettier formatting.
- React production build.
- Dashboard utility regression tests.

Manual verification includes desktop and mobile usability, keyboard navigation, role-based access, application workflows, and application feedback.

Final production verification was completed successfully on
December 13, 2026, following deployment and hotfix verification.

## 9. Known Limitations and Security Issues

### Application Limitations

- Borrowers must contact authorized staff to process equipment checkouts and returns.
- Equipment and user records referenced by existing loans may be protected from deletion.
- Automated overdue email reminders are not implemented.

### Security Improvements and Known Issues

The following security improvements address GitHub issues
[#118](https://github.com/PixelatedCodingAdventures/CIS-272/issues/118)
and [#119](https://github.com/PixelatedCodingAdventures/CIS-272/issues/119).

| Security Area          | Status   | Details                                                                                                              |
| ---------------------- | -------- | -------------------------------------------------------------------------------------------------------------------- |
| Default administrator  | Resolved | Moved to development-only seed data. Production administrator password rotated and previous sessions invalidated.    |
| Session secret         | Resolved | Requires a configured SESSION_SECRET. A unique production secret has been configured.                                |
| Session cookie         | Resolved | Secure cookies enabled through SECURE_COOKIES and successfully verified in production.                               |
| Database configuration | Resolved | Multiple SQL statements disabled in the application connection pool and restricted to the migration connection pool. |

All 114 automated backend tests across 10 test suites passed.
Production testing verified authentication, secure session cookies,
role-based access, equipment management, and loan workflows.

A frontend equipment deletion permission issue was identified,
corrected through a hotfix, redeployed, and successfully verified.

### Statement of Work – Unimplemented Functionality

The following functionality described in the original Statement of Work
was not included in Version 1.0.0:

| Functionality                              | Reason                                                                                          |
| ------------------------------------------ | ----------------------------------------------------------------------------------------------- |
| Student-submitted checkout requests        | The application uses a staff-managed checkout workflow.                                         |
| Automatic Student ID verification          | Student identity verification was not implemented in the current authentication system.         |
| Automatic checkout approval                | Authorized staff process and approve equipment checkouts directly.                              |
| Digital borrower agreements and signatures | Checkout records track borrower information and due dates but do not include signed agreements. |

Development focused on the core equipment inventory, checkout,
return, overdue tracking, loan history, and authorization workflows.

These additional capabilities remain potential future enhancements.

## 10. Future Improvements

Potential improvements for future releases include:

- Automated overdue equipment reminders.
- Email notifications.
- Equipment reservation functionality.
- Barcode or QR code scanning.
- Advanced inventory search and filtering capabilities.
- Advanced reporting and analytics.
- More granular administrative permissions.
- Borrower self-service functionality.
- Expanded automated frontend testing.
- Additional application security hardening.
- Automated production deployment.

These items are potential future enhancements and are not requirements for Version 1.0.0.

## 11. Installation and Deployment

The application supports local development using Docker and production deployment on a Linux VPS.

The documented production environment uses Node.js, Express, MySQL, React, and Forever.

Local installation and testing instructions are provided in the
[Project README](../../../README.md).

Production server configuration and deployment instructions are
provided in the [Deployment Guide](deployment.md).

Additional architectural information is available in the [Application Architecture](../../architecture.md).

## 12. Release Verification Checklist

- [x] All required application stories completed.
- [x] All required UI changes merged.
- [x] Automated tests passing.
- [x] Date regression tests passing.
- [x] Loan display utility tests passing.
- [x] ESLint passing.
- [x] Prettier formatting verification passing.
- [x] React production build successful.
- [x] GitHub Actions CI passing.
- [x] Manual application workflows verified.
- [x] Role-based access verified.
- [x] Dashboard regression tests passing.
- [x] Desktop layout verified.
- [x] Required screenshots collected.
- [x] Project documentation completed.
- [x] Changes merged into main.
- [x] Production deployment verified.
- [ ] Version v1.0.0 tagged.
- [ ] GitHub release published.

## 13. Additional Documentation

- [Project README](../../../README.md)
- [User Guide](../../user-guide.md)
- [Application Architecture](../../architecture.md)
- [AI Usage Documentation](ai-usage.md)
- [UI Design System](../../ui-design-system.md)
- [Deployment Guide](deployment.md)
- [Application Screenshots](../../screenshots/)
- [Architectural Decision Records](../../adr/)
- [Sprint Retrospectives](retro/)

---

Equipment Checkout Application

Version 1.0.0

CIS 272 – Agile Software Development

Spokane Community College – Fall 2026
