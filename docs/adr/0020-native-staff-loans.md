# ADR 0020 — Native staff loan management and history

## Status

Proposed for review · December 28, 2026 · [Issue #40](https://github.com/jetheodorson/Equipment-Rental/issues/40)

## Context

After [checkout](0017-native-equipment-checkout.md), [returns](0018-native-equipment-returns.md) and [personal loans](0019-native-borrower-loans.md) moved to Laravel, a successful return could be followed by a failed staff list refresh when Express was offline. Staff need to verify the committed result, including earlier loans of the same equipment.

The [Express routes](../../routes/loans.js) and [controller](../../controllers/loanControllers.js) distinguish summary rows, overdue details and borrower records. [React](../../src/api.js) already selects one provider per build. The staff dashboard requires integer flags. Users and the two ID lookup views resolve equipment separately. The existing Laravel bridge rejects query strings and GET bodies.

## Decision

Serve [five staff reads](../authentication.md#staff-loan-api) in the existing protected [web routes](../../backend/routes/web.php). Apply active account verification, Sanctum, the staff gate and a distinct [LoanPolicy](../../backend/app/Policies/LoanPolicy.php) ability before lookup. A path ID selects the target account. It cannot confer staff permissions.

- [StaffLoanQuery](../../backend/app/Queries/StaffLoanQuery.php) joins equipment and borrowers using the Loan relationships. One query returns all summaries or only open summaries. A separate single query supplies overdue rows without joining account information.
- Borrower reads fetch only the account ID and use its loans relationship. That second query distinguishes an existing account with no records from a missing account. Deactivation and role changes leave history accessible to authorized staff.
- Explicit projections and raw database values preserve date strings and prevent future account or loan columns from silently entering the API. Only summaries expose borrower contact details. No status is written. A returned row takes precedence over the due date.
- The database calendar determines lateness and the Sunday cutoff in the same statement. ID ordering resolves ties for repeated checkouts within a second. React retains local filtering and sorting. Server pagination would change the array contract and break dashboard counts without separate totals.
- Remove all five paths from the [signing allowlist](../../backend/app/Services/AuthBridgeEndpoint.php). Keep direct Express routes and signed equipment history until their planned retirement. No new schema, packages or configuration.

## Consequences and verification

The staff dashboard, loan list, header and user history work independently of Express in Laravel mode. Full lists still scale with the number of records. The list and badge are separate requests and can briefly reflect different snapshots. A refresh error must never repeat a write.

[StaffLoanTest](../../backend/tests/Feature/StaffLoanTest.php) covers route ownership, sessions, ability mappings, invalid requests, privacy, database errors, date boundaries, query counts and repeated checkout cycles. [React tests](../../tests/react/StaffLoans.vitest.jsx) cover filters, ordering, badge refresh, account selection and dashboard totals. See [verification](../../README.md#sprint-3-staff-loan-verification) for commands.

## Rollback

Restore the previous route registrations and five matching bridge destinations together with the corresponding frontend build. Verify the Express service and shared signing configuration before directing staff reads back to it. Preserve all database rows, the nonce table and native checkout, return and personal loan routes. Reconcile any successful return by loan ID before attempting another action.
