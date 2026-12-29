# Authentication and API Reference

## Overview

Equipment Rental supports session-based authentication through both
Node.js/Express and Laravel during the transitional backend migration.

Laravel authentication uses Laravel Sanctum, the Laravel web authentication
guard, Eloquent user models, and server-side session storage.

Express remains the default provider. Laravel serves all 18 rental operations when selected. See [Role-Based Authorization](authorization.md) for the permissions implemented in Story 5.

## Authentication Providers

| Provider | Configuration                | Supported functionality                                          |
| -------- | ---------------------------- | ---------------------------------------------------------------- |
| Express  | `VITE_AUTH_PROVIDER=express` | Existing application functionality                               |
| Laravel | `VITE_AUTH_PROVIDER=laravel` | Sanctum session and all rental operations, including equipment history |

Only one authentication provider is selected by the React application at a
time.

Express and Laravel maintain independent authentication sessions. A session
established through one backend does not authenticate requests to the other.

In Laravel mode, React sends resource requests to `/api`. Laravel handles equipment, accounts, checkout, returns and personal loans directly. Staff loans and equipment history also run in Laravel. The browser uses one session. A failed request never triggers a fallback to an independent Express login.

These frontend restrictions do not replace server-side authorization.

## Authentication Architecture

### Laravel Backend

| Component                                         | Responsibility                                                |
| ------------------------------------------------- | ------------------------------------------------------------- |
| `backend/app/Http/Controllers/AuthController.php` | Login, logout, session retrieval, and approved user responses |
| `backend/app/Http/Requests/LoginRequest.php`      | Login request validation                                      |
| `backend/app/Models/User.php`                     | User authentication and legacy password compatibility         |
| `backend/app/Services/SessionAuthenticationService.php` | Shared account lookup, session revocation and logout |
| `backend/app/Http/Middleware/EnsureActiveAuthenticatedUser.php` | Session and role checks on protected requests |
| `backend/app/Providers/AppServiceProvider.php` | Login rate limiting and role gates |
| `backend/bootstrap/app.php` | Sanctum, CSRF responses and `auth.active` registration and priority |
| `backend/routes/web.php`                          | Session-based authentication routes                           |
| `backend/config/auth.php`                         | Authentication guard and Eloquent user provider               |
| `backend/config/session.php`                      | Session storage and cookie configuration                      |
| `backend/config/cors.php`                         | Trusted origins and credentialed requests                     |

Authentication endpoints are registered in `backend/routes/web.php` under
the `/api` prefix. This provides the web middleware required for session
management and CSRF protection while preserving the application's JSON API
interface.

Laravel Sanctum stateful API middleware is also enabled to support the
first-party React application and subsequent Laravel API migration.

### React Frontend

| Component                     | Responsibility                                   |
| ----------------------------- | ------------------------------------------------ |
| `src/authProvider.mjs`        | Authentication provider selection and validation |
| `src/authService.mjs`         | Centralized login, logout, and session retrieval |
| `src/sanctum.mjs`             | CSRF initialization and cookie handling          |
| `src/api.js`                  | Credentialed API requests and backend isolation  |
| `src/context/UserContext.jsx` | Application authentication state                 |
| `src/Login.jsx`               | User login                                       |
| `src/Logout.jsx`              | User logout                                      |
| `src/Header.jsx`              | Authentication-aware navigation and logout       |
| `src/App.jsx`                 | Application route protection                     |
| `src/Home.jsx` | Staff dashboard or borrower welcome page |
| `src/hooks/useLogout.js` | Shared logout action and pending state |
| `src/hooks/useBorrowerLoans.js` | Session-scoped reads for borrower home and My Loans |
| `src/authErrors.mjs` | Safe messages and session recheck decisions |
| `vite.config.mjs`             | Development API proxy configuration              |

The authentication service selects the configured backend and validates
authentication responses before updating application state.

Only the approved user attributes are retained by the frontend authentication
service.

## Development Configuration

### React Environment

Configure the root `.env` file using the following settings:

```dotenv
VITE_API_URL=http://localhost:3000
VITE_LARAVEL_API_URL=/api
VITE_AUTH_PROVIDER=express
```

To enable Laravel authentication:

```dotenv
VITE_AUTH_PROVIDER=laravel
```

Restart the Vite development server after changing environment configuration.

Authentication provider values are normalized by trimming whitespace and
converting the value to lowercase. Unsupported values are rejected.

If the authentication provider is not configured, Express is selected.

Vite environment variables are included in frontend builds. Never store
passwords, application keys, or other secrets in `VITE_` variables.

### Development bridge

Leave `AUTH_BRIDGE_ENABLED=false` for Laravel development. The application has no registered forwarding routes and the forwarder denies every production destination, even when the setting is enabled. Preserve the existing Express `SESSION_SECRET`. No bridge credential is needed to read history.

After [database setup](database-migration.md#story-6-development-adoption), select `VITE_AUTH_PROVIDER=laravel` and restart Vite. Use the same host throughout the session. The isolated [bridge integration tests](#bridge-integration-tests) still use a temporary secret for compatibility checks. See [ADR 0013](adr/0013-react-laravel-authentication-integration.md) for the original bridge design.

| Symptom | Check |
| --- | --- |
| Laravel exits with a missing Sanctum provider | [Synchronize the persistent vendor volume](../README.md#updating-laravel-dependencies) from the lock file. |
| Login returns 500 and MySQL reports `127.0.0.1` while Artisan reports `db` | Verify the Compose server command includes `--no-reload`. Recreate Laravel and retry login. Keep the host-side database setting separate. |
| Inventory works but My Loans fails | Check the active borrower session, the native route and the database connection. This request does not use Express in Laravel mode. |
| Equipment history fails but staff loans work | Check staff access, the item ID and the [native history endpoint](#equipment-loan-history-api). |
| Staff loan lists fail | Check the active staff session, Laravel routes and MySQL connection. |
| Provider changes have no effect | Restart Vite for development. Rebuild the frontend for compiled deployments. |

To return to direct Express development, set `VITE_AUTH_PROVIDER=express`, disable the bridge on both servers, recreate them and restart Vite. Sign in to Express separately. Keep the adopted database and migration history intact.

### Laravel Environment

Configure `backend/.env` using the authentication settings provided in
`backend/.env.example`:

```dotenv
APP_URL=http://localhost:8000

SANCTUM_STATEFUL_DOMAINS=localhost:5173,127.0.0.1:5173
CORS_ALLOWED_ORIGINS=http://localhost:5173,http://127.0.0.1:5173

BCRYPT_ROUNDS=12

SESSION_DRIVER=file
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_COOKIE=equipment_rental_session
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_SECURE_COOKIE=false

CACHE_STORE=file
```

Laravel requires a valid application key and writable session and cache
storage directories.

Generate an application key during initial environment setup if one does not
already exist. Do not regenerate an existing application key as part of
routine authentication configuration.

The development configuration supports local HTTP connections. Production
environments require HTTPS and secure cookie configuration.

### Development Proxy

The Vite development server forwards the following requests:

| Path       | Destination             |
| ---------- | ----------------------- |
| `/api`     | `http://127.0.0.1:8000` |
| `/sanctum` | `http://127.0.0.1:8000` |
| `/loans`   | `http://localhost:3000` |

The `/loans` proxy remains available for legacy Express functionality.

Use a consistent frontend hostname throughout an authentication session.
Cookies associated with `localhost` are not interchangeable with cookies
associated with `127.0.0.1`.

## Authentication API

The following endpoint contracts describe Laravel authentication.

### Endpoint Summary

| Method | Endpoint               | Purpose                               |
| ------ | ---------------------- | ------------------------------------- |
| GET    | `/sanctum/csrf-cookie` | Initialize CSRF protection            |
| POST   | `/api/login`           | Authenticate an active user           |
| GET    | `/api/session`         | Retrieve current authentication state |
| POST   | `/api/logout`          | Invalidate the current session        |

Authentication API requests use JSON responses and credentialed HTTP
requests.

### Initialize CSRF Protection

```http
GET /sanctum/csrf-cookie
Accept: application/json
```

Successful initialization returns HTTP `204 No Content` and establishes
the cookies required for subsequent state-changing requests.

The frontend reads and URL-decodes the `XSRF-TOKEN` cookie and submits its
value through the `X-XSRF-TOKEN` request header.

The frontend does not read the HTTP-only authentication session cookie.

### Login

```http
POST /api/login
Accept: application/json
Content-Type: application/json
X-XSRF-TOKEN: <csrf-token>
```

Example request:

```json
{
  "email": "borrower@example.com",
  "password": "example-password"
}
```

Credentials must be supplied in the request body. Query parameters cannot
supply or complete login credentials.

The email address must be a valid email string containing no more than
255 characters. The password must be a nonempty string.

Only active user accounts may authenticate.

Successful response — HTTP `200 OK`:

```json
{
  "message": "Login successful",
  "user": {
    "id": 1,
    "name": "Example Borrower",
    "email": "borrower@example.com",
    "role": "borrower"
  }
}
```

Successful authentication regenerates the session identifier to prevent
session fixation.

Invalid credentials, nonexistent accounts, and inactive accounts return
the same generic authentication error.

### Retrieve Current Session

```http
GET /api/session
Accept: application/json
```

Authenticated response — HTTP `200 OK`:

```json
{
  "loggedIn": true,
  "user": {
    "id": 1,
    "name": "Example Borrower",
    "email": "borrower@example.com",
    "role": "borrower"
  }
}
```

Unauthenticated response — HTTP `200 OK`:

```json
{
  "loggedIn": false,
  "user": null
}
```

Session retrieval does not require CSRF initialization.

Session responses include `Cache-Control: no-store` to prevent caching
of authentication state.

Expired, invalid, and unauthenticated sessions return the unauthenticated
response.

Sessions associated with inactive or deleted accounts are invalidated
when the session endpoint detects the account change.

Current user information, including role changes, is retrieved from the
database rather than relying exclusively on previously stored user
attributes.

### Logout

```http
POST /api/logout
Accept: application/json
X-XSRF-TOKEN: <csrf-token>
```

Successful response — HTTP `200 OK`:

```json
{
  "message": "Logged out successfully"
}
```

Logout removes authentication information, invalidates the existing
session, and regenerates the CSRF token.

Guest logout also returns a successful response when the request satisfies
CSRF protection requirements.

### Authentication Error Responses

| HTTP status | Meaning                                    |
| ----------- | ------------------------------------------ |
| 400         | Invalid login request                      |
| 401         | Invalid credentials or unavailable account |
| 419         | CSRF token mismatch                        |
| 429         | Login rate limit exceeded                  |

Invalid login request:

```json
{
  "error": "A valid email address and password are required"
}
```

Invalid credentials:

```json
{
  "error": "Invalid email or password"
}
```

CSRF token mismatch:

```json
{
  "error": "CSRF token mismatch."
}
```

Login rate limit exceeded:

```json
{
  "error": "Too many login attempts. Please try again later."
}
```

The React API client preserves HTTP error status codes and extracts the
server-provided error message.

Laravel authentication errors preserve the existing application's
`error` response structure.

## Password Compatibility and Data Preservation

Laravel authenticates existing application users through the `users`
table and its existing `password_hash` column.

The Eloquent User model maps Laravel's authentication password attribute
to `password_hash`.

Legacy Node.js bcrypt hashes use the `$2b$` prefix. The User model
normalizes this prefix to the PHP-compatible `$2y$` representation in
memory during authentication.

Prefix normalization does not modify the stored password hash.

Existing compatible bcrypt hashes do not require password resets or
bulk password conversion. Laravel's normal password rehashing behavior
may still apply when a stored hash requires rehashing.

The configured bcrypt work factor is 12 for development.

The existing database schema does not contain a remember-token column.
Persistent remember-me authentication is not enabled.

Password hashes are hidden from Eloquent serialization and excluded from
authentication API responses.

Authentication responses expose only:

- `id`
- `name`
- `email`
- `role`

Existing user identifiers, account roles, and loan relationships remain
compatible with Laravel authentication.

## Session Security

Laravel uses server-side file sessions during local development.

The authentication session cookie is named `equipment_rental_session`
to distinguish it from legacy Express authentication cookies.

| Setting                           | Development behavior                      |
| --------------------------------- | ----------------------------------------- |
| Session driver                    | File                                      |
| Idle lifetime                     | 120 minutes                               |
| Session cookie encryption         | Enabled through Laravel cookie middleware |
| Stored session payload encryption | Disabled                                  |
| HTTP-only session cookie          | Enabled                                   |
| SameSite policy                   | Lax                                       |
| Cookie path                       | `/`                                       |
| Cookie domain                     | Host-specific                             |
| Secure cookie                     | Disabled for local HTTP                   |

Cookie encryption and stored session payload encryption are separate
security controls.

The authentication session cookie is not accessible to frontend
JavaScript.

The `XSRF-TOKEN` cookie is intentionally JavaScript-readable so the
frontend can submit the required CSRF request header.

Authentication session protections include:

- Session identifier regeneration after successful login.
- Session invalidation during logout.
- CSRF token regeneration during logout.
- Rejection of expired and invalid sessions.
- Revocation of sessions associated with inactive or deleted accounts
  during session retrieval and on requests using `auth.active`.
- Prevention of cached session responses.

## CSRF Protection

The Laravel API client initializes Sanctum CSRF protection before
state-changing requests.

The initialization process:

1. Resolve `/sanctum/csrf-cookie` against the configured Laravel API origin.
2. Send a credentialed GET request without caching.
3. Read and URL-decode the `XSRF-TOKEN` cookie.
4. Submit the token using the `X-XSRF-TOKEN` request header.
5. Include authentication cookies with the API request.

If CSRF initialization fails or the required cookie is unavailable,
the state-changing API request is not submitted.

GET, HEAD, and OPTIONS requests do not require CSRF initialization.

Laravel's CSRF middleware remains enabled. Authentication routes are not
exempted from CSRF protection.

Authentication CSRF failures returning HTTP 419 are standardized as JSON
responses for the login and logout endpoints.

## Cross-Origin Resource Sharing

Laravel permits credentialed cross-origin requests only from explicitly
configured frontend origins.

The development configuration trusts:

- `http://localhost:5173`
- `http://127.0.0.1:5173`

CORS applies to `/api/*` and `/sanctum/csrf-cookie`.

Supported request headers include:

- `Accept`
- `Content-Type`
- `X-Requested-With`
- `X-XSRF-TOKEN`
- `X-CSRF-TOKEN`

Wildcard origins are not permitted.

CORS configuration and Sanctum stateful domain configuration serve
different purposes. Both must reflect the intended frontend environment.

## Login Rate Limiting

Laravel applies two independent rate limits to the login endpoint.

| Limit                    | Maximum requests | Window     |
| ------------------------ | ---------------- | ---------- |
| IP address               | 30               | One minute |
| Email and IP combination | 5                | One minute |

Email addresses are trimmed and converted to lowercase when constructing
credential-based rate limiter keys.

Credential-based keys are hashed using SHA-256 to avoid storing plaintext
email addresses in the rate limiter keys.

Rate limiting applies to login requests rather than exclusively to failed
password attempts.

Requests exceeding either limit receive HTTP `429 Too Many Requests`
with the appropriate rate limiting response headers.

Valid credentials do not bypass an active rate limit.

Authentication becomes available again after the applicable rate limit
expires.

## Authentication and Authorization Boundaries

Authentication establishes the identity of an application user.

Authorization determines which application resources and operations that
user may access.

The existing application roles are:

- `borrower`
- `lab_staff`
- `department_lead`

### How session checks differ by request

`AuthController` and the `auth.active` middleware use `SessionAuthenticationService` to resolve the web guard's current user. If the session points to a deleted account or the account is inactive, the service logs out the guard, invalidates the session and regenerates the CSRF token. Logout uses the same invalidation method. React keeps the original login, logout and session response formats.

| Request | Missing or revoked identity | Active account |
| --- | --- | --- |
| `GET /api/session` | HTTP 200 with `loggedIn: false` and `user: null` | HTTP 200 with the current approved user fields |
| Resource request using `auth.active` | HTTP 401 with `Authentication required` | Check the role and the requested operation. An unknown role or a denied policy returns HTTP 403. |

An active session alone cannot authorize an operation. The server resolves the account role for each request. Changing a role affects the next permission check. Reactivating an account after the service revoked its session requires a new login.

### Where the checks run

Story 5 tests use session-backed routes with `auth.active` before route model binding. The public session lookup still allows guests to check whether they are signed in. The login and logout routes retain their CSRF handling. A CSRF failure can return 419 before any resource permission check.

All 18 rental operations require an active account. Laravel uses `EquipmentPolicy` for equipment, `UserPolicy` for accounts and `LoanPolicy` for every loan operation. For equipment history, Laravel checks the staff role and both the loan and equipment policies. See [authorization](authorization.md#12-laravel-authorization).

### Resource failures and session recovery

The shared API client preserves HTTP status and notifies the current session handler on resource failures with status 401 or 419. Login, logout, session and health requests skip that callback to avoid recursive checks.

- Recheck the session once for concurrent failures. Ignore stale results after logout or an identity change.
- When the session has expired, clear protected state, redirect protected routes to login and display “Your session has expired. Please log in again.”
- Keep a verified active account signed in. On 419, show the token retry message. On 403, keep the session and show the denial.
- A temporary service failure does not prove logout. Show safe feedback and check the stored outcome before repeating a write.

### Equipment inventory API

**GET `/api/equipment`** · Laravel mode · [Issue #34](https://github.com/jetheodorson/Equipment-Rental/issues/34)

Send the session cookie and `Accept: application/json` with no query parameters or body. Borrowers, Lab Staff and Department Leads can read inventory. This GET requires no CSRF token. It works with forwarding disabled and never contacts Express.

**HTTP 200** returns a JSON array ordered by descending numeric ID. An empty inventory returns `[]`. The following example shows one item.

```json
[
  {
    "id": 42,
    "name": "Digital Camera",
    "asset_tag": "CAM-042",
    "description": null,
    "location": "Room 204",
    "status": "checked_out",
    "equipment_condition": "good",
    "created_at": "2026-12-15 08:30:00",
    "updated_at": "2026-12-20 10:15:00"
  }
]
```

Only `description` and `location` may be null. The ID is an integer. All other values are strings. Timestamps retain MySQL formatting. The response excludes borrower identities, loan details and the internal active-loan flag.

| Stored status | No active loan | Active loan |
| --- | --- | --- |
| `available` | `available` | `checked_out` |
| `checked_out` | `checked_out` | `checked_out` |
| `maintenance` | `maintenance` | `maintenance` |
| `retired` | `retired` | `retired` |

Overdue loans remain active until returned. Completed loans have no effect. Reads leave the stored records unchanged. Direct Express mode still reads the stored status.

| Scenario | HTTP result |
| --- | --- |
| Unexpected query | 400 · `Unsupported resource request.` |
| Nonempty GET body | 400 · `Unexpected request body.` |
| Missing, deleted or inactive account | 401 · `Authentication required` |
| Unknown role or denied policy | 403 |
| Inventory query failure | 500 · `{"error":"Failed to retrieve equipment"}` |

React looks up `/equipment/:equipmentId` in the returned array. A missing item displays **Equipment not found.** There is no individual GET endpoint. A direct GET on `/api/equipment/999999` matches a write-only path and returns 405. A malformed path such as `/api/equipment/invalid` returns 404. The separate [history request](#equipment-loan-history-api) is restricted to staff.

#### Preserving status during an edit

Compare the final status and condition selections independently with the values shown when the edit form opened. This includes changing a selection and then reverting it. See the [management API](#equipment-management-api) for both flags.

### Equipment management API

Lab Staff and Department Leads use the Laravel session and a valid CSRF token. React requests `GET /sanctum/csrf-cookie` with credentials before each write, decodes the cookie and sends `X-XSRF-TOKEN`. Send `Accept: application/json` and use JSON for nonempty bodies. Use positive decimal IDs without leading zeros. Omit query parameters and method overrides.

| Request | Success | JSON response example |
| --- | --- | --- |
| `POST /api/equipment` | 201 | `{"message":"Equipment added successfully","equipmentId":42}` |
| `PUT /api/equipment/{id}` | 200 | `{"message":"Equipment updated successfully"}` |
| `DELETE /api/equipment/{id}` | 200 | `{"message":"Equipment deleted successfully"}` |

The creation response includes a numeric ID. React sends DELETE without a body. The following PUT changes only the location of the example inventory item while preserving both selections.

```json
{
  "name": "Digital Camera",
  "asset_tag": "CAM-042",
  "description": null,
  "location": "Room 305",
  "status": "checked_out",
  "equipment_condition": "good",
  "preserve_status": true,
  "preserve_condition": true
}
```

| Field | POST and PUT behavior |
| --- | --- |
| `name`, `asset_tag` | Required strings, nonempty after trimming. Maximum submitted lengths are 150 and 100 UTF-16 code units respectively. Store trimmed values. Asset tags must be unique. |
| `description`, `location` | Optional text or null. Omitted and empty values clear the column on PUT. The API trims location before checking its 150-unit limit. React also trims description. |
| `status` | One of `available`, `checked_out`, `maintenance`, `retired`. POST defaults to `available`. Required on PUT. |
| `equipment_condition` | One of `excellent`, `good`, `fair`, `poor`, `damaged`. POST defaults to `good`. Required on PUT. |
| `preserve_status`, `preserve_condition` | PUT only. Boolean true retains the corresponding value at write time. False or omission writes the submitted value. Both fields still require valid selections. POST ignores the flags. |

React sends each flag only when the final selection matches the initial value. IDs, timestamps and loan relationships are outside the writable fields. The server uses the route ID to identify the target.

#### Equipment write errors

Validation and business errors use the JSON `error` field. The client also accepts Laravel's `message` field for authorization failures.

| HTTP | Cause and response |
| --- | --- |
| 400 | Unsupported method override or query (`Unsupported resource request.`), malformed JSON (`Invalid JSON request.`) or invalid update (`Invalid equipment data`) |
| 400 | Creation returns the first applicable field error, listed below. |
| 401 / 403 | Authentication required, unrecognized role or denied permission |
| 404 | `Equipment not found` for a missing record on a valid item path |
| 409 | `Asset tag already exists` |
| 409 | `Equipment status cannot be changed while an active loan exists.` |
| 409 | `Equipment has related records and cannot be deleted` |
| 415 / 419 | `Unsupported content type.` or `CSRF token mismatch.` |
| 500 | `Failed to add equipment`, `Failed to update equipment` or `Failed to delete equipment`. Diagnostics stay server-side. |

Creation checks identifiers, status, condition, description and location in order.

- `Valid equipment name and asset tag are required`
- `Invalid equipment status`
- `Invalid equipment condition`
- `Description must be text`
- `Location must be text and no longer than 150 characters`

A failed inventory refresh after a successful POST or PUT does not undo the write. Reload and verify the stored result before submitting again.

### User management API

In Laravel mode these four staff routes use the session-backed web group, active account check, Sanctum, staff gate and [UserPolicy](authorization.md#43-user-administration-permissions). Send `Accept: application/json` and browser credentials. Initialize the Sanctum CSRF cookie before each write. The React client adds the `/api` prefix.

| Request | Body | Success |
| --- | --- | --- |
| `GET /api/users` | None | 200, bare array in descending ID order with caching disabled |
| `POST /api/users` | `name`, `email`, `password`, `role` | 201, `{"message":"User created successfully","userId":42}` |
| `PUT /api/users/{id}` | `name`, `email`, `role`, `is_active` | 200, `{"message":"User updated successfully"}` |
| `DELETE /api/users/{id}` | None required | 200, `{"message":"User deleted successfully"}` |

Each row has integer `id`, string `name`, `email` and `role`, numeric `is_active` (0 or 1) and the original MySQL `created_at` string. The list contains all roles, including inactive accounts. The response omits credentials, update timestamps and relationships. React selects the row for `/users/:userId` locally. There is no individual GET API.

Name and email are nonblank strings with limits of 100 and 255 UTF-16 code units before trimming. Laravel checks email format and the dotted domain used by the main form. MySQL enforces uniqueness under the existing collation. Roles must exactly match `borrower`, `lab_staff` or `department_lead`. PUT accepts only JSON booleans or integer 0 and 1 for status. POST always uses the active database default. Extra fields cannot set IDs, timestamps, hashes or actor identity.

Creation requires a nonblank password. Laravel hashes the original bytes, including spaces. New passwords cannot contain NUL or exceed 72 UTF-8 bytes. The limit prevents silent bcrypt truncation. Profile updates leave the stored hash untouched. The Laravel model maps Node bcrypt `$2b$` to `$2y$` for comparison. Express login performs the reverse mapping in memory for PHP credentials. No bulk rewrite is required.

| Status | Account response or condition |
| --- | --- |
| 400 | `All fields are required` on incomplete creation, otherwise `Invalid user data` for field errors |
| 400 | `Unsupported resource request.` for query parameters or effective method overrides, `Unexpected request body.` for GET content, `Invalid JSON request.` for malformed JSON |
| 401 | `Authentication required` for an absent, inactive or deleted identity |
| 403 | Staff gate denial, `Only department leads can manage staff accounts` or `You cannot delete your own account` |
| 404 | `User not found` for a missing target or oversized ID. Noncanonical IDs fail the route constraint |
| 409 | `Email already exists` or `User has loan history and cannot be deleted` |
| 415 | `Unsupported content type.` for nonempty writes without JSON content type |
| 419 | `CSRF token mismatch.` |
| 500 | `Failed to retrieve users`, `Internal server error`, `Failed to update user` or `Failed to delete user` |

Application errors use `error`. Framework denials may use `message`. React reads either. The history conflict replaces a generic failure from the old forwarded deletion. Deactivate the account to retain all loans. See [ADR 0016](adr/0016-native-user-management.md) for revocation timing and concurrency.

### Equipment checkout API

Both endpoints require a current Lab Staff or Department Lead session. Send `Accept: application/json` and credentials. Neither endpoint accepts query parameters. In Laravel mode they run with the bridge disabled. The direct Express provider retains its own session and handlers.

**GET `/api/loans/checkout-options`** takes no body. A 200 response contains two arrays and two MySQL calendar dates. Empty lists are `[]`. The response uses `Cache-Control: no-store`.

```json
{
  "equipment": [{"id": 15, "name": "Camera", "asset_tag": "CAM-15"}],
  "borrowers": [{"id": 9, "name": "Sam", "email": "sam@example.com"}],
  "today": "2032-02-15",
  "default_due_date": "2032-02-29"
}
```

Equipment must have stored status `available` and no open loan, including overdue loans. Results sort by name then asset tag. Only active borrowers appear, ordered by name then email. Dates and identifiers above are illustrative. The form should use the current response.

**POST `/api/loans/checkout`** requires JSON and the current Sanctum CSRF header. The two IDs are positive JSON integers within the signed MySQL INT range. The due date is a real calendar date in `YYYY-MM-DD` format. Today is valid. The 14-day suggestion is a default with no business-rule maximum. MySQL supplies the checkout timestamp. Extra attributes cannot set the loan ID, return details, timestamps, generated key or equipment status.

```json
{"equipment_id": 15, "borrower_id": 9, "due_date": "2032-02-29"}
```

Success returns HTTP 200 with `{"message":"Equipment checked out successfully!"}`. The same commit creates the loan and sets the equipment status to `checked_out`. React refreshes the options after success. A failed refresh does not reverse the checkout.

| HTTP | Response or cause |
| --- | --- |
| 400 | `A due date is required for equipment checkout.` or `Due date must be a valid date in YYYY-MM-DD format.` |
| 400 | `Due date cannot be earlier than today's date.` |
| 400 | `A valid equipment ID is required.` or `A valid borrower ID is required.` |
| 400 | `Invalid JSON request.`, `Unexpected request body.` or `Unsupported resource request.` |
| 401 | `Authentication required` |
| 403 | Staff permission denied or unrecognized role |
| 404 | `Equipment not found.` or `Borrower not found.` |
| 409 | `Equipment is not available.` or `Only active borrowers can receive equipment.` |
| 415 | `Unsupported content type.` |
| 419 | `CSRF token mismatch.` |
| 500 | `An internal server error occurred.` |

Application failures use `error`. Authorization middleware may use `message`. Check the loan list after a lost response before repeating a write. See [ADR 0017](adr/0017-native-equipment-checkout.md) for locking and conflict handling.

### Equipment return API

**PATCH `/api/loans/{id}/return`** closes one outstanding loan, including an overdue loan. Supply its positive signed INT loan ID in the path. Lab Staff and Department Leads use the same session and Sanctum CSRF headers as checkout. Send JSON without query parameters or method overrides.

```json
{"condition":"missing_parts","conditionNotes":"Lens cap missing"}
```

The server trims and lowercases the required condition. Notes are optional text. Omitted, null or blank notes become SQL NULL. Other notes are trimmed and must fit the 65,535-byte TEXT column. Extra fields cannot change IDs, dates, the generated key, inventory state or timestamps. MySQL sets the return time. The UI offers Working, Damaged and Missing Parts. The API also accepts the existing inventory grades.

| Normalized condition | Inventory status | Physical condition |
| --- | --- | --- |
| `working` | `available` | Keep existing value |
| `excellent`, `good`, `fair` | `available` | Use submitted grade |
| `poor`, `damaged` | `maintenance` | Use submitted grade |
| `missing_parts` | `maintenance` | Keep existing value |

HTTP 200 returns `{"message":"Equipment returned successfully!"}`. The loan retains the exact normalized return condition, including values that cannot be stored on equipment. The staff list is a separate GET. A failed refresh cannot undo the PATCH.

| HTTP | Response or cause |
| --- | --- |
| 400 | `A valid return condition is required.` or `Invalid return condition.` |
| 400 | `Condition notes must be text.` or `Condition notes exceed 65535 bytes.` |
| 400 | `Invalid JSON request.` or `Unsupported resource request.` |
| 401 / 403 | Missing or revoked session / staff access denied |
| 404 | `No active loans with the id provided.` for an absent or closed loan. Malformed paths can fail routing first. |
| 409 | `Return date cannot precede checkout date.` or `The loan has an invalid equipment or borrower reference.` |
| 415 / 419 | `Unsupported content type.` / `CSRF token mismatch.` |
| 500 | `An internal server error occurred.` |

React reads `error` first, then `message`. Resolve conflicts by checking current data. Repeated submissions cannot alter an earlier return. See [ADR 0018](adr/0018-native-equipment-returns.md).

### Borrower loans API

`GET /api/loans/my` requires an active borrower web session, Sanctum and the borrower gate. Send credentials and `Accept: application/json`. Omit the body and query string. The route accepts no account identifier. The [controller](../backend/app/Http/Controllers/BorrowerLoanController.php) calls the authorized [borrower query](authorization.md#124-personal-loan-data) directly. Successful responses use `Cache-Control: private, no-store`.

**200 with outstanding loans** returns a `loans` array in ascending due-date order. For example, when the database date is March 1, 2032, the response could be

```json
{
  "loans": [
    {"item_name": "Camera", "checkout_date": "2032-02-28 23:59:59", "due_date": "2032-02-29", "status": "overdue"},
    {"item_name": "Tripod", "checkout_date": "2032-03-01 08:10:00", "due_date": "2032-03-01", "status": "active"}
  ]
}
```

Each row contains exactly four strings. MySQL supplies the name, original checkout timestamp and date-only deadline. Only outstanding loans due before `CURDATE()` are overdue. Loans due today or later are active. The client displays calendar dates without shifting them to the browser time zone.

**200 with no outstanding loans** returns the same empty state for a first-time borrower and one who has returned everything.

```json
{"message":"You currently have no active loans.","loans":[]}
```

| HTTP status | JSON field and value |
| --- | --- |
| 400 | `error` · `Unsupported resource request.` for query parameters or a rejected method at the controller |
| 400 | `error` · `Unexpected request body.` for a nonempty GET body |
| 401 | `error` · `Authentication required` for missing, expired or revoked sessions |
| 403 | `message` · `This action is unauthorized.` for either staff role. An unknown role receives `error` · `Unrecognized role`. |
| 404 / 405 | Routing rejects a personal path with an appended ID or an unsupported method. |
| 500 | `error` · `Failed to fetch loans` on a loan query failure |

The direct Express provider retains `GET /loans/my`. In Laravel mode, React never retries a failed request through Express. A failed read shows an error and supplies no counts. The [decision record](adr/0019-native-borrower-loans.md) explains the separate staff contract.

### Staff loan API

Lab Staff and Department Leads send credentialed GETs with `Accept: application/json`. Each success returns an array with HTTP 200 and private, no-store caching. An existing user with no matching records gets `[]`. Direct Express mode uses the same paths without `/api`.

| GET path | Scope and order | Response fields |
| --- | --- | --- |
| `/api/loans` | All loans, earliest checkout first, then ascending ID | Summary |
| `/api/loans/active` | Outstanding including late items, same order | Summary |
| `/api/loans/overdue` | Open and due before today, most days late first, then ascending ID | Detail plus `equipment_name` and integer `days_overdue` |
| `/api/loans/borrower/{borrower_id}` | One user's open loans, ascending ID | Detail |
| `/api/loans/borrower/history/{borrower_id}` | One user's open and returned loans, newest checkout first, then descending ID | Detail |

Both shapes include integer `id`, `equipment_id` and `borrower_id`, date-only `due_date` and MySQL datetime strings `checkout_date` and nullable `return_date`. The API keeps the database calendar and time without converting to UTC.

- Summary adds `equipment_name`, `asset_tag`, `borrower_name`, `borrower_email`, `status`, `is_overdue` and `due_this_week`. Returned rows have status `returned` and two zero flags. Outstanding rows are `overdue` before the database day or `active` otherwise. The integer flags identify late items and items due from today through Sunday, inclusive.
- Detail adds nullable `return_condition`, `return_condition_notes` and `active_equipment_id` plus `created_at` and `updated_at`. Borrower views resolve names and tags from inventory. No account object is serialized.

The Laravel client submits no query or body. React handles view filters, user search and ordering locally. No loan pagination or server search parameters exist. A query returns 400 with `Unsupported resource request.` and a GET body returns 400 with `Unexpected request body.`. Positive decimal IDs without leading zeros match the borrower paths. Invalid paths return 404. Missing accounts return 404 with `User not found.`, including IDs beyond the signed INT range.

An absent, expired or inactive session gets 401. Borrowers get 403 even for their own administrative history. Lookup failures return 500 with `An internal server error occurred.` in `error`. Denials may use `message`. Read failures never trigger a second checkout or return.

### Equipment loan history API

`GET /api/equipment/{id}/history` returns one item’s entire loan history to active Lab Staff and Department Leads. Include the session cookie and `Accept: application/json`. Send no query parameters or body. No CSRF initialization is required for this read.

A successful response is a bare JSON array with `Cache-Control: private, no-store`. An existing item with no loans returns `200 []`. Sort by checkout timestamp descending, then loan ID descending. The endpoint has no server-side filters, sorting options or pagination.

| Fields | JSON type and meaning |
| --- | --- |
| `id`, `equipment_id`, `borrower_id` | Integer loan, equipment and borrower identifiers |
| `borrower_name` | Current display name, including for a deactivated account |
| `checkout_date`, `due_date` | Database strings in `YYYY-MM-DD HH:mm:ss` and `YYYY-MM-DD` formats respectively |
| `return_date`, `return_condition` | Recorded timestamp and condition strings, or null where absent |
| `status` | `active` while the return date is null, otherwise `returned` |

React formats the recorded date and time without timezone conversion. An overdue item remains active here until returned. The [staff dashboard](#staff-loan-api) calculates overdue status separately. The response omits email, passwords, account state, return notes and internal tracking columns.

| HTTP result | Meaning |
| --- | --- |
| 400 | `Unsupported resource request.` for query parameters or `Unexpected request body.` for a nonempty body |
| 401 | Missing, expired or revoked session. The application returns `Authentication required` |
| 403 | A borrower, unrecognized role or denied policy cannot read history |
| 404 | Malformed IDs fail routing. A missing positive ID or one above 2147483647 gives `Equipment not found.` |
| 405 | Unsupported methods, including a POST attempting to override the method to GET |
| 500 | A lookup failure gives `An internal server error occurred.` without database diagnostics |

Application errors use `error`. Laravel framework responses may use `message`. Direct Express mode retains `GET /equipment/:id/history` and its independent session.

### Signed resource requests

[Issue #41](adr/0021-native-equipment-loan-history.md) removed the last Laravel forwarding destination. No application route signs requests for Express. The compatibility suites still exercise the signer, Express verifier, nonce protection and transport. The transport tests use a synthetic destination scoped to the test instance.

## Automated Verification

### Laravel Authentication Tests

| Test suite                         | Tests |
| ---------------------------------- | ----: |
| `PasswordCompatibilityTest`        |     7 |
| `AuthenticationTest`               |    49 |
| `AuthenticationSecurityTest`       |    31 |
| Total Laravel authentication tests |    87 |

The authentication test suites verify:

- Existing bcrypt password compatibility.
- Active account authentication.
- Invalid credential and request rejection.
- Approved authentication response attributes.
- Session regeneration and invalidation.
- Session expiration and account revocation.
- Current role retrieval.
- Credential and IP-based rate limiting.
- CSRF initialization and rejection behavior.
- Trusted and untrusted CORS origins.
- Authentication cookie security.

Run the authentication suites using the isolated Laravel testing service:

```bash
docker compose --profile test run --build --rm laravel_test php artisan test --filter=PasswordCompatibilityTest

docker compose --profile test run --build --rm laravel_test php artisan test --filter=AuthenticationTest

docker compose --profile test run --build --rm laravel_test php artisan test --filter=AuthenticationSecurityTest
```

Run the complete Laravel regression suite:

```bash
docker compose --profile test run --build --rm laravel_test php vendor/bin/phpunit
```

### Frontend Authentication Tests

| Test suite                          | Tests |
| ----------------------------------- | ----: |
| Authentication error handling (Node.js subset) | 43 |
| React login | 22 |
| React logout | 17 |
| React session context | 28 |
| React route protection | 70 |
| React inventory | 18 |
| React interactions | 36 |
| React equipment management | 38 |
| React account management | 14 |
| React equipment checkout | 14 |
| React equipment returns | 9 |
| React borrower home and My Loans | 17 |
| **React total** | **283** |

The Node.js provider, Sanctum, service and error suites are part of the full 270-test Node.js run. The historical counts below describe the earlier Story 5 versions.

Run the frontend authentication regression suites:

```bash
node.exe --test --test-concurrency=1 tests/*.node.mjs

# Optional focused runs
npm run test:auth-provider
npm run test:sanctum
npm run test:auth-service
npm run test:auth-errors
VITE_AUTH_PROVIDER=express npm run test:react
VITE_AUTH_PROVIDER=laravel npm run test:react
```

Vitest uses jsdom and the shared setup in `tests/react/setup.mjs`. The Story 3 React suite includes 14 account cases across the primary and legacy screens. The suites mock authentication calls or HTTP responses, so verify actual server communication separately. The 43 error tests also passed locally.

Verify both frontend authentication build configurations:

```bash
VITE_AUTH_PROVIDER=express npm run build
VITE_AUTH_PROVIDER=laravel npm run build
```

### Bridge integration tests

Run this block from the repository root in Windows Git Bash with Docker Desktop running. It uses the isolated `bridge-test` profile. The first run starts the disposable database and migration dependency. Recreate the internal server with the same temporary secret that the Laravel runner will receive.

```bash
(
  set -eo pipefail
  BRIDGE_TEST_SECRET="$(node.exe -e 'process.stdout.write(require("node:crypto").randomBytes(32).toString("hex"))')"
  if [[ ! "$BRIDGE_TEST_SECRET" =~ ^[a-f0-9]{64}$ ]]; then
    echo "Invalid temporary bridge secret." >&2
    exit 1
  fi
  export BRIDGE_TEST_SECRET

  docker compose --profile bridge-test run --build --rm -T express_bridge_test
  docker compose --profile bridge-test up -d --build --force-recreate --no-deps --wait express_bridge_server
  docker compose --profile bridge-test run --build --rm --no-deps -T laravel_bridge_test
)
```

In Git Bash, `node.exe` avoids the interactive wrapper that produced `stdout is not a tty` during command substitution. The format check stops the run before Docker starts if generation fails. The subshell limits the export to this sequence. Recreating the server supplies the fresh secret to both sides. Use `node` on Linux or macOS.

Use `--no-deps` only after the first command has prepared the database. If the server exits, inspect `docker compose --profile bridge-test logs --tail=15 express_bridge_server`. Do not print the secret or substitute the development credential.

The migration service prepares `db_bridge_test`. Express runs `tests/bridge/*.integration.cjs` and Laravel runs `tests/Bridge` against the internal server. Keep both sides on the same test secret. Record these results separately from the normal PHPUnit and Jest runs. The CI workflow shown for Story 6 does not launch this profile.

### Complete Regression Coverage

#### Sprint 3 equipment checkout

Run the [checkout checks](../README.md#sprint-3-checkout-verification). The native suites verify the real session routes, role changes during lock waits, duplicate requests and transaction rollback. The [React suite](../tests/react/EquipmentCheckout.vitest.jsx) exercises the shared API and CSRF client with mocked HTTP responses. The shared database suites verify borrower and staff visibility and native equipment history after returns with forwarding disabled.

#### Sprint 3 user account management

Run the [account checks](../README.md#sprint-3-account-verification). The normal Laravel suite exercises native account requests with forwarding disabled and enabled. The dedicated bridge suite verifies shared account state through checkout options. Express verifier tests still exercise direct requests to its own user routes. These tests do not put them back on the Laravel allowlist.

#### Sprint 3 equipment management

The [Story 2 results](../README.md#sprint-3-equipment-management-verification) include 30 Express and 109 Laravel bridge integration tests. Both staff roles exercised native equipment writes with forwarding disabled. Cross-backend cases covered checkout and all seven return outcomes.

#### Sprint 2 Story 6 local results

The [local regression summary](../README.md#sprint-2-local-verification) records 1,851 distinct tests and 14,089 PHPUnit assertions. Express bridge integration passed 28 tests. Laravel bridge integration passed 92 tests with 2,556 assertions. Both suites are included in the totals.

#### Historical Story 5 results

The Story 5 run included 87 authentication tests and 396 authorization tests within the 589 Laravel tests. PHPUnit reported 10,338 assertions.

| Test category               | Tests |
| --------------------------- | ----: |
| Laravel                     |   589 |
| Express                     |   114 |
| Existing standalone Node.js |     9 |
| Authentication provider     |    11 |
| Sanctum client              |    19 |
| Authentication service      |    40 |
| Total                       |   782 |

GitHub Actions is configured to execute the existing Express and Laravel
regression suites, standalone Node.js tests, frontend authentication
tests, ESLint, and both authentication provider build configurations.

## Browser Verification

#### Story 6 checks

Use DevTools **Network** with the log cleared before each action. Inspect the method and path of the submission separately from follow-up reads. Keep request cookies, tokens and credentials private.

1. As a guest, confirm `GET /api/session` returns 200 and `loggedIn: false`. An invalid login should return 401 with generic feedback.
2. Sign in with each role. Check CSRF initialization, login, refresh, navigation and a permitted read. Verify that a borrower cannot read staff resources and staff cannot use My Loans.
3. On disposable records, submit one checkout and return that loan. The development run returned 200 for both writes. Confirm the return timestamp and available inventory status in MySQL.
4. Log out in one tab and refresh a protected page in another. Confirm the redirect and a 401 on a protected JSON request. Test expiration separately by removing only the session cookie before a protected read.

#### Story 4 isolated checks

Laravel authentication was also verified through an isolated Docker
Compose development environment.

Browser verification included:

- Login and logout for all three application roles.
- Authentication state persistence.
- Invalid credential rejection.
- Inactive account rejection.
- Account reactivation.
- Session revocation following account deactivation.
- Login rate limiting and subsequent recovery.
- File-based session expiration.
- Invalid session cookie rejection.
- CSRF error response consistency.
- Isolation from unmigrated Express functionality.

The disposable verification environment was removed after testing.

Development database records and persistent application volumes were
preserved.

Automated database testing must continue to use the dedicated isolated
MySQL testing environment.

## Production Requirements

Before enabling Laravel authentication in production:

- Configure the production application URL.
- Disable application debugging.
- Preserve a valid and securely stored application key.
- Require HTTPS.
- Enable secure authentication cookies.
- Configure trusted Sanctum domains and CORS origins.
- Ensure session and cache storage are writable and protected.
- Verify production authentication and session behavior.
- Verify the policies on the migrated resource routes before replacing Express as the default authentication provider.

Local development proxy configuration must not be treated as a
production routing configuration.

Production authentication readiness must be verified as part of the
deployment process.

## Related Documentation

- [Project README](../README.md)
- [Application Architecture](architecture.md)
- [Database Migration](database-migration.md)
- [Role-Based Authorization](authorization.md)
