# ADR 0014 — Native equipment inventory and availability

## Status

Proposed for review · December 27, 2026 · [Issue #34](https://github.com/jetheodorson/Equipment-Rental/issues/34)

## Context

[ADR 0013](0013-react-laravel-authentication-integration.md) introduced a bridge so React could use one Laravel session while Express handled rental operations. Inventory can now move independently because both services read the same MySQL records. An older record may say `available` while a loan is still open. React also initializes the staff edit form from the displayed inventory, so copying a calculated value into every update could change the stored status without the staff member choosing it.

## Decision

1. Serve `GET /api/equipment` through Laravel in `routes/web.php`. Remove the corresponding GET from the forwarding allowlist. Keep the other 17 operations on the bridge, including POST on the same path. Direct Express mode remains available.
2. Start the session and run `auth.active` before Sanctum authentication and route binding. This allows the session service to invalidate a deleted account’s stale session. Apply [the equipment policy](../authorization.md#4-resource-permission-matrix) with `viewAny`.
3. Use `withExists` on the equipment loan relationship. The generated active-loan key distinguishes outstanding loans from returned records. Preserve the nine-field [API contract](../authentication.md#equipment-inventory-api) and descending ID order. An outstanding loan changes a displayed `available` to `checked_out`. Preserve maintenance, retirement and existing checkout restrictions. Inventory reads never repair records.
4. Preserve the status stored at write time when a staff member edits unrelated fields. React sends the optional Boolean `preserve_status` when the final selection matches the initial display. Express applies `COALESCE(?, status)` in the UPDATE. Existing clients that omit the flag continue to submit an explicit status.

## Alternatives considered

Using stored status alone can advertise an item with an active loan. Loading loan history to determine availability transfers unnecessary personal information and increases memory use. Returning a second status field would change the client contract and still leave a stale form vulnerable to overwriting a newer checkout. A single existence check and a conditional update address these two problems independently.

## Consequences and verification

The inventory query count stays constant as the number of items grows. The response still contains the entire inventory, so its size grows with the number of records. The status flag protects one field only. Other edits retain the existing update semantics.

The inventory view is a snapshot. Checkout options and final checkout validation still run in Express. Direct Express reads and the checkout picker can differ from Laravel inventory on inconsistent records. Verify the same eligibility rule when migrating checkout in [#37](https://github.com/jetheodorson/Equipment-Rental/issues/37). Carry status preservation into [#35](https://github.com/jetheodorson/Equipment-Rental/issues/35). Equipment history remains a separate staff request until [#41](https://github.com/jetheodorson/Equipment-Rental/issues/41).

The inventory feature suites cover all eight status and loan combinations, historical and overdue loans, role access, stale sessions, redaction, errors, unchanged records and query counts through 100 items. Integration tests read inventory with forwarding disabled after Express checkout, return and repeat checkout. React tests exercise display, filtering and edit payloads. See [local results](../../README.md#sprint-3-inventory-verification).

## Rollback

No schema change is required. To restore forwarding, reinstate the GET allowlist entry and its bridge route together, restore the corresponding tests and verify the bridge is configured. Returning to the legacy read path restores stored-status semantics. Keep support for the optional update flag while deployed clients send it.
