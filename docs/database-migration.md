# Database Migration Strategy

## Overview

Equipment Rental is transitioning from Node.js/Express to PHP/Laravel while retaining MySQL 8 as its database platform.

Both backends currently share the existing MySQL database through Docker Compose.

## Current Database Configuration

| Component               | Configuration      |
| ----------------------- | ------------------ |
| Database Engine         | MySQL 8.0          |
| Database Name           | equipment_checkout |
| Docker Service          | db                 |
| Internal Port           | 3306               |
| Persistent Volume       | mysql_data         |
| Laravel Database Driver | PDO MySQL          |

## Existing Database Tables

- app_setup
- equipment
- loans
- schema_migrations
- users

The existing database schema remains unchanged during Sprint 1.

## Sprint 2 Migration Strategy

1. Review existing SQL migrations and database relationships.
2. Back up the existing database before making schema changes.
3. Review and adapt Laravel's default migration files.
4. Establish Laravel migration tracking without re-creating existing tables.
5. Create Laravel Eloquent models for existing database entities.
6. Configure model relationships and database constraints.
7. Preserve existing user accounts, equipment records, and loan history.
8. Migrate authentication and authorization functionality.
9. Verify database integrity and compatibility through automated tests.
10. Validate the migration against an isolated testing database before applying it to existing development data.

## Data Protection Requirements

- Do not execute destructive migrations against existing application data.
- Do not delete persistent Docker database volumes.
- Do not commit database credentials or application secrets.
- Preserve existing Express database compatibility throughout the transition.
- Use an isolated database for automated tests that modify records.
- Review and test all schema changes before deployment.

## Sprint 1 Verification

- Laravel successfully connects to MySQL 8.
- Required PHP database extensions are installed.
- Docker networking between Laravel and MySQL is operational.
- Existing database tables are accessible through Laravel.
- Automated read-only database connectivity testing passes.
- No Laravel database migrations have been executed.

## Expected Outcome

A safe, incremental transition to Laravel database management using Eloquent models and Laravel migrations while preserving existing application data and functionality.
