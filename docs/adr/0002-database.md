ADR - Database

Status:
Accepted

Decision:
We chose MySQL 8.0 as the database for our Equipment Checkout application.

Options Considered:
MySQL
PostgreSQL
SQLite

Why We Chose It:
Our team has experience using MySQL, and it works well with Node.js and Express. MySQL will allow us to store equipment information, user accounts, and checkout records.

What We Are Giving Up:
MySQL requires a database server to be configured and maintained, unlike SQLite, which stores data in a local file.

---

## Follow-up — December 22, 2026

The authorization work keeps MySQL 8, the existing role strings in `users.role`, the `is_active` flag and the `loans.borrower_id` foreign key. No role conversion or data migration is needed. See [Database migration](../database-migration.md) for the preservation checks.

See [ADR 0012 — Laravel Role-Based Authorization](0012-laravel-role-based-authorization.md).
