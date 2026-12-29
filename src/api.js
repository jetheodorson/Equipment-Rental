import { initializeCsrf, requiresCsrf } from "./sanctum.mjs";

import { usesLaravelAuth } from "./authProvider.mjs";

import { requiresSessionCheck } from "./authErrors.mjs";

const BASE = import.meta.env.VITE_API_URL ?? "http://localhost:3000";
const LARAVEL_BASE = import.meta.env.VITE_LARAVEL_API_URL ?? "/api";

/**
 * Notify the active authentication context when protected resource
 * requests require session verification.
 */
let sessionFailureHandler = null;

export function registerSessionFailureHandler(handler) {
  sessionFailureHandler = handler;

  return () => {
    if (sessionFailureHandler === handler) {
      sessionFailureHandler = null;
    }
  };
}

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
 * Laravel handles all rental resources through its own session.
 * Never fall back to an independent Express session on failure.
 */
export async function api(path, options = {}) {
  // Capture the authentication context that initiated the request.
  const handler = sessionFailureHandler;

  try {
    if (usesLaravelAuth) {
      return await laravelApi(path, options);
    }

    return await request(BASE, path, options);
  } catch (error) {
    // Ignore responses belonging to a previous authentication context.
    if (
      handler &&
      handler === sessionFailureHandler &&
      requiresSessionCheck(error.status, path)
    ) {
      handler(error.status);
    }

    // Preserve the original resource error for the calling component.
    throw error;
  }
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
