# ADR 0016 — Native user account management

## Status

Proposed for review · December 28, 2026 · [Issue #36](https://github.com/jetheodorson/Equipment-Rental/issues/36)

## Context

[ADR 0013](0013-react-laravel-authentication-integration.md) established signed forwarding. The next four operations are the staff directory and account writes. Both providers share MySQL. A lead can promote a borrower while a Lab Staff member is editing the same account. Express can also begin checkout while Laravel is processing a deletion. The submitted role and a previously loaded list cannot establish the current permissions.

## Decision

1. Register the four [account operations](../authentication.md#user-management-api) on session-backed Laravel routes. Remove them from the forwarding allowlist. Keep the existing Express routes for direct Express sessions. The bridge retains nine loan operations and equipment history.
2. Apply the [existing gates and policies](0012-laravel-role-based-authorization.md). Require an active session, Sanctum and staff access. Project six public directory fields, preserving numeric status and MySQL date strings. Never serialize the authenticated model or an eager-loaded relationship as the directory response.
3. Validate JSON before mapping explicitly permitted fields. Hash the exact creation password through Laravel's configured hasher before taking locks. Hash-shaped input must remain a literal password. Reject NUL and passwords longer than bcrypt's 72-byte input limit. POST relies on MySQL for active status. PUT cannot change credentials. Each provider adapts the other provider's bcrypt prefix only for verification.
4. In a transaction, lock the acting account and any target in ascending ID order. Recheck current access and policy decisions before writing. A staff update requires a current borrower and a requested borrower role. A lead may change their own role or active status. Self-deletion is always forbidden. Existing rules do not reserve a final lead. Keep another active lead available when changing privileged access.
5. Check every loan through the borrower relationship, including returned and overdue loans. Rely on the restrictive foreign key and unique email index as final safeguards. Report expected conflicts as HTTP 409. Roll back cancelled persistence operations and exceptions. Retry recognized transaction concurrency failures up to three attempts. Keep raw query bindings and exception text out of account error responses and logs.

## Consequences

The directory can work with Express offline. The history panel still requires a bridged request. Direct Express sessions and Laravel sessions remain independent. Express login must retain PHP bcrypt compatibility while both providers exist.

The current session ends immediately on native self-deactivation. Other sessions are revoked on a protected request or session check that finds the account inactive or deleted. Reactivation cannot restore a revoked session. A dormant session that never observed the inactive state could survive a disable and re-enable cycle. This story retains the existing session model and adds no global session registry.

Row locks protect authorization and referential integrity. They do not detect all stale form values. Two independently authorized editors can overwrite one another's profile fields. New account passwords are limited to 72 bytes in the forms and the native API. Existing hash records remain usable. A loan conflict now gives the user a specific reason to deactivate the account.

## Verification

Use the [regression commands](../../README.md#sprint-3-account-verification) and [browser checklist](../deployment.md#account-management-verification). Verify the two independent database connections in the concurrency tests. Confirm promotion, actor demotion, duplicate registration and checkout are observed before the waiting operation completes. Confirm no forwarded account request, credential disclosure or change to existing history.

## Rollback

Restore the previous Laravel account routes and matching bridge allowlist together with the compatible React client. Keep the Express bcrypt comparison for accounts created in Laravel. Verify the internal bridge and sign in through each configured provider separately. Recheck directory access, staff denials, checkout options and loan history. No schema rollback, reseeding or credential conversion is required.
