const BASE = import.meta.env.VITE_API_URL ?? "http://localhost:3000";
const LARAVEL_BASE = import.meta.env.VITE_LARAVEL_API_URL ?? "/api";

async function request(base, path, { method = "GET", body } = {}) {
  const res = await fetch(base + path, {
    method,
    credentials: "include",
    headers: {
      Accept: "application/json",
      ...(body !== undefined && {
        "Content-Type": "application/json",
      }),
    },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });

  const data = await res.json().catch(() => ({}));

  if (!res.ok) {
    throw new Error(data.error ?? data.message ?? "Request failed");
  }

  return data;
}

// Existing Node.js/Express API
export function api(path, options) {
  return request(BASE, path, options);
}

// Laravel API
export function laravelApi(path, options) {
  return request(LARAVEL_BASE, path, options);
}
