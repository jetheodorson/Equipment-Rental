# ADR 0017 — Native equipment checkout

## Status

Proposed for review · December 28, 2026 · [Issue #37](https://github.com/jetheodorson/Equipment-Rental/issues/37)

## Context

The React form needs both checkout options and submission. Migrating only submission would leave staff unable to load the form when Express is offline. A previously available item can be checked out by another staff member while the form is open. A borrower can also be deactivated or promoted before submission.

## Decision

1. Move both [checkout operations](../authentication.md#equipment-checkout-api) to the Laravel web session group. Remove both destinations from the [signed bridge](0013-react-laravel-authentication-integration.md). Keep direct Express sessions and the eight remaining bridged operations working.
2. Require active staff, Sanctum and the existing LoanPolicy abilities. Match [native availability](0014-native-equipment-inventory.md) by excluding open loans even when stored status says available. Limit borrower choices to active accounts with the borrower role.
3. Use positive signed INT identifiers and a calendar date supplied by React. Preserve the MySQL date and 14-day suggestion. Reject a past due date. Accept today and later dates, including dates more than 14 days away. MySQL supplies the checkout timestamp and generated active key.
4. Lock the item first, then lock the actor and borrower in ascending account ID order. Reauthorize the actor and recheck the item, borrower and database date. Associate the existing models explicitly. Insert the loan and set the item to `checked_out` in one transaction. Preserve equipment condition and all earlier loans.
5. Roll back cancelled saves and failures. Allow up to three transaction attempts for recognized concurrency errors. Map the named active-loan uniqueness violation to 409, the due date check to 400 and missing parents to 404. Return a generic 500 for unexpected storage failures. Keep SQL and bindings out of the response.

## Consequences

Selections are a snapshot. Two submissions for one available item yield one success and one conflict while the first loan stays open. After return, the same equipment can be checked out again. The database uniqueness rule protects open loans only. A client that loses the response must check current history before retrying.

The React provider and API paths stay unchanged. The existing [equipment edit protections](0015-native-equipment-management.md) and [account locks](0016-native-user-management.md) remain in effect. Express can read and return Laravel-created loans through the shared schema. The direct Express options query still relies on stored status.

## Verification

Run the [checkout suites](../../README.md#sprint-3-checkout-verification) and [browser checks](../deployment.md#equipment-checkout-verification). Verify independent concurrent requests, rollback after the loan insert, borrower privacy, inventory refresh and a bridged return.

## Rollback

Restore both previous route mappings and both allowlist entries together. Confirm Express and the bridge are available and verify checkout options, staff and borrower reads, returns and duplicate protection. Keep all committed loans and existing constraints. No schema rollback or data reset is necessary.
