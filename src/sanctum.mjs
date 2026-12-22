/**
 * HTTP methods that do not require CSRF initialization.
 */
const SAFE_METHODS = new Set(["GET", "HEAD", "OPTIONS"]);

/**
 * Determine whether a request requires CSRF protection.
 */
export function requiresCsrf(method = "GET") {
  return !SAFE_METHODS.has(method.toUpperCase());
}

/**
 * Retrieve and decode a browser cookie by its exact name.
 */
export function readCookie(name, cookies = document.cookie) {
  const prefix = `${name}=`;

  const cookie = cookies
    .split(";")
    .map((entry) => entry.trim())
    .find((entry) => entry.startsWith(prefix));

  if (!cookie) {
    return null;
  }

  try {
    return decodeURIComponent(cookie.slice(prefix.length));
  } catch {
    return null;
  }
}

/**
 * Resolve Sanctum's CSRF endpoint from the Laravel API origin.
 */
export function resolveCsrfUrl(apiBase, origin = window.location.origin) {
  const apiUrl = new URL(apiBase, origin);

  return new URL("/sanctum/csrf-cookie", apiUrl).href;
}

/**
 * Initialize Laravel's CSRF cookie and return the encrypted
 * token required by subsequent state-changing requests.
 */
export async function initializeCsrf(apiBase) {
  const response = await fetch(resolveCsrfUrl(apiBase), {
    method: "GET",
    credentials: "include",
    headers: {
      Accept: "application/json",
    },
    cache: "no-store",
  });

  if (!response.ok) {
    throw new Error("Unable to initialize CSRF protection.");
  }

  const token = readCookie("XSRF-TOKEN");

  if (!token) {
    throw new Error("Laravel CSRF token is unavailable.");
  }

  return token;
}
