# ADR 0015 — Native equipment management

## Status

Proposed for review · December 27, 2026 · [Issue #35](https://github.com/jetheodorson/Equipment-Rental/issues/35)

## Context

[ADR 0013](0013-react-laravel-authentication-integration.md) established temporary forwarding to Express. [ADR 0014](0014-native-equipment-inventory.md) moved inventory reads to Laravel and protected the stored status when an edit form displayed calculated availability. Equipment writes now share MySQL with checkout and return operations that still run in Express.

A staff member opens a checked-out camera recorded as good. Another staff member returns it damaged, which puts it into maintenance. Saving a location edit from the first form can write the old condition back even if the stored status is protected. Four of seven concurrent return scenarios initially exposed this issue. A row lock alone cannot tell which fields the editor intended to change.

## Decision

1. Route POST on `/api/equipment` and PUT and DELETE on `/api/equipment/{id}` to Laravel. Remove those method and path pairs from the forwarding allowlist. Keep history on the bridge until #41. Four of 18 protected operations are native.
2. Require the web session, CSRF verification, an active account, Sanctum, staff access and the matching equipment policy. Validate request format before field rules. Keep the [React API contract](../authentication.md#equipment-management-api), including HTTP 400 validation errors and the 150-character location limit.
3. Use a transaction for each mutation. For updates and deletions, lock the equipment row before evaluating loan restrictions. The independent checkout flow locks equipment first. Returns lock the loan first. Avoid a second explicit exclusive loan lock in the management path. Allow up to three transaction attempts for recognized concurrency errors.
4. Reject conflicting status changes while a loan is active. Allow unrelated edits. A completed loan still prevents deletion. Retain the unique asset tag index, generated active-loan key and foreign key restrictions. Return 409 on conflicts and roll back failed mutations.
5. React compares each final selection to its starting value. Send `preserve_status: true` and `preserve_condition: true` independently for unchanged selections. Require valid status and condition on every PUT. Laravel skips assignment for preserved fields. Direct Express uses two independent SQL `COALESCE` expressions. False or omitted flags retain the existing explicit write behavior.

## Alternatives considered

Replaying the full form under a lock still writes stale values. Blocking all edits during a loan prevents staff from correcting a location. A single flag for both fields would prevent changing one while preserving the other. Independent flags allow those edits without a schema change.

## Consequences and verification

Older clients can still submit explicit values. The flags protect only status and condition. Concurrent edits to other attributes can still overwrite one another. A status edit never creates or closes a loan. Direct Express remains available during migration and does not implement Laravel's additional active-loan status guard.

All 15 concurrency tests passed after the correction. Separate integration tests verify Laravel edits after real Express checkout and all seven return conditions. Browser checks exercised the full equipment lifecycle with Express stopped. See the [local results](../../README.md#sprint-3-equipment-management-verification) and [deployment checks](../deployment.md#equipment-management-verification).

## Rollback

If forwarding must resume, restore all three bridge routes and matching allowlist entries together, restore their forwarding tests and verify the internal Express service. Retain both preservation flags in React and Express. Recheck permissions, deletion restrictions and concurrent edits before enabling writes. Resolve the active-loan status guard difference before relying on Express for equivalent protection. No database rollback or reseeding is needed.
