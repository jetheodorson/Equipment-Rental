# ADR 0018 — Native equipment returns

## Status

Proposed for review · December 28, 2026 · [Issue #38](https://github.com/jetheodorson/Equipment-Rental/issues/38)

## Context

After [native checkout](0017-native-equipment-checkout.md), return was the last write forwarded by the [authentication bridge](0013-react-laravel-authentication-integration.md). A staff member may have a stale Loans page when another staff member returns and immediately lends the same item again. Looking up the current loan by equipment alone could close the new loan.

## Review of the existing workflow

| Source | Finding and migration impact |
| --- | --- |
| [Express routes](../../routes/loans.js) and [returnEquipment](../../controllers/loanControllers.js) | The staff PATCH selects the loan by its primary key, checks for a null return date and uses MySQL time. Keep the seven condition mappings and the same success, invalid input and missing loan responses. The direct provider still serves its own sessions. |
| [React routes](../../src/App.jsx), [Loans](../../src/Loans.jsx) and [shared API](../../src/api.js) | The live page at `/view-loans` reads all staff loans and filters them locally. The separate [CheckInEquipment](../../src/CheckInEquipment.jsx) component reads active loans and uses the same PATCH shape, but has no route in App. Neither component requires a URL change. |
| [Loan model](../../backend/app/Models/Loan.php) and [checkout service](../../backend/app/Services/EquipmentCheckoutService.php) | Reuse the existing relationships, database-managed timestamps and equipment-first lock order. The loan permits two return values that the physical equipment condition column cannot store. |
| [Loan policy](../../backend/app/Policies/LoanPolicy.php) and [staff gate](../../backend/app/Providers/AppServiceProvider.php) | Apply the existing role definitions to the current actor. Keep authorization independent of whether the original borrower qualifies for another checkout. |

Two explicit failure cases supplement the legacy responses. An inconsistent relationship or a checkout later than database time produces 409. Notes beyond the TEXT byte limit produce 400 before writing. The client displays the returned error and retains the form.

## Decision

Route `PATCH /api/loans/{id}/return` to Laravel and remove the PATCH destination from the allowlist. Preserve the direct Express provider. The routed React page is [Loans.jsx](../../src/Loans.jsx). It already supplies the [required JSON](../authentication.md#equipment-return-api), initializes CSRF through the shared client and distinguishes a failed write from a failed refresh.

1. Require the active web session, Sanctum and staff gate. Accept only the path loan ID, normalized return condition and optional trimmed notes. Ignore attempts to supply timestamps, relationship keys, inventory state or generated values.
2. Inside one transaction, use an initial open loan to identify the equipment and borrower. Lock the equipment first, consistent with checkout and [equipment management](0015-native-equipment-management.md). Lock the actor and borrower in ID order. Read the original loan again with a locking read that requires a null return date.
3. Check the current actor through the existing return policy and verify the locked relationships. Staff must be able to recover equipment from a borrower whose account has since been deactivated or reassigned. The original account must still exist.
4. Close only that loan. MySQL evaluates `NOW()` in both the chronological guard and the update. A future checkout blocks the return. Past due dates are valid. Leave the generated active key, timestamps and foreign keys to MySQL.
5. Set inventory status and physical condition according to the existing rules. Save both records atomically. Laravel allows up to three transaction attempts for recognized concurrency failures. Unexpected errors roll back and expose only a generic response.

## Consequences

A second return observes a closed loan and receives 404. A competing checkout either sees an outstanding loan and fails, or sees the completed return and proceeds only if the item is available. A maintenance return prevents checkout in either order. Historical loans remain linked to the original borrower and equipment.

The seven signed reads still require Express. A GET failure after a successful PATCH can leave the page unable to refresh. Restore the read service and reload before deciding whether any further action is needed. Keep the nonce table and bridge credentials until the remaining reads migrate.

## Verification

The [native tests](../../backend/tests/Feature/EquipmentReturnTest.php) cover authorization, input, dates, data preservation and rollback. The [concurrency tests](../../backend/tests/Feature/EquipmentReturnConcurrencyTest.php) require MySQL to observe two independent requests waiting on the equipment row before proceeding. [Bridge tests](../../backend/tests/Bridge/LoanBridgeIntegrationTest.php) check borrower, staff, overdue and history reads. [React tests](../../tests/react/EquipmentReturn.vitest.jsx) exercise the selected loan, CSRF request, duplicate prevention, validation and refresh errors.

## Rollback

Restore the preceding application version as a unit, including the former route, PATCH allowlist and JSON forwarding behavior. Ensure the Express bridge is available before restoring traffic. No schema rollback is needed. Preserve committed returns and check the affected loan and current inventory before repeating a request.
