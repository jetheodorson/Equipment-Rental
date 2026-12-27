import { initializeCsrf, requiresCsrf } from "./sanctum.mjs";

import { usesLaravelAuth } from "./authProvider.mjs";

const BASE = import.meta.env.VITE_API_URL ?? "http://localhost:3000";
const LARAVEL_BASE = import.meta.env.VITE_LARAVEL_API_URL ?? "/api";

/**
 * Execute a credentialed JSON request against the selected backend.
 */
async function request(
  base,
  path,
  { method = "GET", body } = {},
  csrfToken = null,
) {
  const res = await fetch(base + path, {
    method,
    credentials: "include",
    headers: {
      Accept: "application/json",
      ...(body !== undefined && {
        "Content-Type": "application/json",
      }),
      ...(csrfToken && {
        "X-XSRF-TOKEN": csrfToken,
      }),
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });

  const data = await res.json().catch(() => ({}));

  if (!res.ok) {
    const error = new Error(data.error ?? data.message ?? "Request failed");

    error.status = res.status;

    throw error;
  }

  return data;
}

/**
 * Route application resource requests through the configured
 * authentication provider during the backend migration.
 *
 * Laravel handles authenticated resource forwarding to Express.
 * Never fall back to an independent Express session on failure.
 */
export async function api(path, options = {}) {
  if (usesLaravelAuth) {
    return laravelApi(path, options);
  }

  return request(BASE, path, options);
}

/**
 * Laravel API with Sanctum CSRF protection for state-changing requests.
 */
export async function laravelApi(path, options = {}) {
  const method = options.method ?? "GET";

  let csrfToken = null;

  if (requiresCsrf(method)) {
    csrfToken = await initializeCsrf(LARAVEL_BASE);
  }

  return request(LARAVEL_BASE, path, options, csrfToken);
}
