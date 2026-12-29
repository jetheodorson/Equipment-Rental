# ADR 0019 — Native borrower loans and overdue tracking

## Status

Proposed for review · December 28, 2026 · [Issue #39](https://github.com/jetheodorson/Equipment-Rental/issues/39)

## Context

After [checkout](0017-native-equipment-checkout.md) and [returns](0018-native-equipment-returns.md) moved to Laravel, borrowers still needed a signed trip to Express to see a change that had already committed in MySQL. A borrower should be able to see every outstanding item, including overdue items, using the same session as inventory.

## Existing behavior

| Source | Contract to preserve |
| --- | --- |
| [Express loan routes](../../routes/loans.js) and [getMyLoans](../../controllers/loanControllers.js) | Borrower only. Read the authenticated ID, join equipment, exclude completed loans and order by ascending due date. An empty collection adds a message. |
| [Database client](../../db.js) and [date formatter](../../src/utils/dates.mjs) | Express returns MySQL date strings. React formats the calendar portion in UTC. The browser clock has no role in deciding whether a loan is late. |
| [My Loans](../../src/MyLoans.jsx) and [API client](../../src/api.js) | Display equipment, checkout date, due date and status. Use the selected provider and distinguish a failed request from a successful empty list. |
| [Home](../../src/Home.jsx), [staff dashboard](../../src/Dashboard.jsx) and [dashboard helper](../../src/utils/dashboard.mjs) | Home previously greeted borrowers without counts. The staff dashboard expects administrative fields and numeric flags. Its requests and the staff header badge remain restricted to staff. |
| [Forwarder](../../backend/app/Services/AuthBridgeForwarder.php) | The previous Laravel entry point rejected query parameters and request bodies. Preserve these 400 responses when replacing it. |

## Decision

Serve [GET /api/loans/my](../authentication.md#borrower-loans-api) through Laravel. Remove its destination from the [allowlist](../../backend/app/Services/AuthBridgeEndpoint.php). Keep the six staff reads and the independent Express provider intact.

1. Run the active-account check before Sanctum. The borrower gate requires the active role defined by `UserRole::Borrower`. The [query](../../backend/app/Queries/BorrowerLoanQuery.php) independently authorizes `LoanPolicy::viewMyLoans` against a persisted web-session user. There is no borrower ID argument.
2. Start with `User::loans()` and join through the keys defined by `Loan::equipment()`. Select four fields in one statement. A null return date defines an outstanding loan. Neither the equipment status nor the borrower on a later checkout can establish ownership of an earlier row.
3. Compute `overdue` only for `due_date < CURDATE()`. A due date equal to the database day stays active. Use the underlying database values to keep the original DATE and DATETIME strings. Do not serialize the models or store a separate overdue flag.
4. [Borrower home and My Loans](../../src/hooks/useBorrowerLoans.js) each load the collection on entry. Count all rows as outstanding and the rows marked overdue as a subset. The account ID separates client state across identities. The server alone chooses whose records to read.

## Consequences

The next successful request reflects committed checkout and return changes. An open view is a snapshot. No timer, polling, new summary endpoint or second count query is required. Personal responses disable storage. No schema, configuration, dependency or data conversion is needed. Staff lists and history continue to depend on the [bridge](0013-react-laravel-authentication-integration.md).

## Verification and rollback

The [automated suites](../../README.md#sprint-3-borrower-verification) cover ownership, expiry, role changes, exact JSON, database midnight, checkout through reissue, query count, unchanged records, forwarding restrictions and both React views. The direct Express tests continue to exercise the original implementation.

To roll back, restore the prior route and forwarding allowlist together with the matching frontend and tests. Verify the existing Express service, shared database and bridge configuration before directing personal reads back to it. Preserve all loan rows, migration records and credentials.
