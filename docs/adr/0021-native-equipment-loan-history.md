# ADR 0021 — Native equipment loan history

## Status

Proposed for review · December 29, 2026 · [Issue #41](https://github.com/jetheodorson/Equipment-Rental/issues/41)

## Context

After [ADR 0020](0020-native-staff-loans.md), the equipment details panel was the final rental operation that needed Express in Laravel mode. Staff could finish a return in Laravel and still lose access to the item’s history when Express was unavailable.

The [Express controller](../../controllers/loanControllers.js) checks that the item exists before joining loans to borrower names. The routed [React details panel](../../src/Equipment.jsx) expects a bare array, derives counts from the return date and uses the shared date formatters. The existing client already selects the provider.

## Decision

Serve [the same history contract](../authentication.md#equipment-loan-history-api) through the native staff loan controller and query. Keep the positive decimal path constraint. Require an active Sanctum session, the staff gate and `LoanPolicy::viewAny` before lookup. After finding the equipment ID, enforce `EquipmentPolicy::viewHistory` before reading loans.

- Distinguish missing equipment (404) from equipment with no history (200 and an empty array). Reject query parameters and request bodies.
- Scope the read through the equipment’s loans relationship. Join the borrower once and project only the nine contract fields. Each checkout keeps its own ID. Order by checkout time and then ID, both descending.
- Return the original database dates and times. An overdue loan stays active in this view until returned. Dashboard overdue calculations remain separate.
- Remove the last forwarding destination from [the bridge](0013-react-laravel-authentication-integration.md). Retain direct Express mode, compatibility tests and nonce storage. Tests exercise transport with a synthetic destination that exists only in the test fixture.

## Consequences

All 18 operations run in Laravel mode without an Express server. History retrieval uses two queries after authentication and writes nothing. The response grows with the item’s history because the client expects the full collection. Pagination would require a separate agreement about totals and ordering.

The displayed name follows the borrower’s current account. No borrower name snapshot is stored. Staff can review prior loans after an account is deactivated or an item is retired. Return notes, account status, credentials and contact information stay out of the response.

## Verification

[Laravel tests](../../backend/tests/Feature/EquipmentLoanHistoryTest.php) exercise the real route, both staff roles, denial before lookup, policy veto, expiry, malformed input, record isolation, exact fields, repeated checkouts, returns, edits, query counts and safe errors. [React tests](../../tests/react/EquipmentInventory.vitest.jsx) cover the routed panel, request path, ordering, counts, date display, failures and stale responses. The [integration suite](../../backend/tests/Bridge/LoanBridgeIntegrationTest.php) compares separate Laravel and Express sessions against the same item before checkout, after checkout, after return and after a second checkout. See the [verification commands](../../README.md#sprint-3-equipment-history-verification).

## Rollback

Restore the previous application revision with its matching route, controller, query and bridge policy. That revision needs the original private bridge configuration, nonce storage and reachable Express service for this read. Verify staff access and borrower denial before returning traffic. Preserve equipment, users, loans and the migration ledger. No database rollback is required.
