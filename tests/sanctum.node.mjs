import test, { before, after, afterEach } from "node:test";
import assert from "node:assert/strict";
import { createServer } from "vite";

import { requiresCsrf, readCookie, resolveCsrfUrl } from "../src/sanctum.mjs";

const originalFetch = globalThis.fetch;
const originalWindow = globalThis.window;
const originalDocument = globalThis.document;

let server;
let api;
let laravelApi;

/**
 * Load the actual frontend API client through Vite.
 */
before(async () => {
  server = await createServer({
    configFile: false,
    envDir: false,
    server: {
      middlewareMode: true,
      hmr: false,
      watch: null,
    },
    appType: "custom",
    define: {
      "import.meta.env.VITE_API_URL": JSON.stringify("http://localhost:3000"),
      "import.meta.env.VITE_LARAVEL_API_URL": JSON.stringify("/api"),
    },
  });

  const client = await server.ssrLoadModule("/src/api.js");

  api = client.api;
  laravelApi = client.laravelApi;
});

/**
 * Restore browser mocks after each test.
 */
afterEach(() => {
  globalThis.fetch = originalFetch;

  if (originalWindow === undefined) {
    delete globalThis.window;
  } else {
    globalThis.window = originalWindow;
  }

  if (originalDocument === undefined) {
    delete globalThis.document;
  } else {
    globalThis.document = originalDocument;
  }
});

after(async () => {
  await server?.close();
});

/**
 * Provide a simulated browser environment without network requests.
 */
function mockBrowser(cookie = "") {
  globalThis.window = {
    location: {
      origin: "http://localhost:5173",
    },
  };

  globalThis.document = {
    cookie,
  };
}

test("GET requests do not require CSRF initialization", () => {
  assert.equal(requiresCsrf("GET"), false);
});

test("HEAD and OPTIONS requests do not require CSRF initialization", () => {
  assert.equal(requiresCsrf("HEAD"), false);
  assert.equal(requiresCsrf("OPTIONS"), false);
});

test("State-changing HTTP methods require CSRF protection", () => {
  for (const method of ["POST", "PUT", "PATCH", "DELETE"]) {
    assert.equal(requiresCsrf(method), true);
  }
});

test("HTTP method detection ignores capitalization", () => {
  assert.equal(requiresCsrf("post"), true);
  assert.equal(requiresCsrf("get"), false);
});

test("Missing HTTP method defaults to GET", () => {
  assert.equal(requiresCsrf(), false);
});

test("Cookie reader retrieves the exact cookie name", () => {
  const cookies = "OTHER=123; XSRF-TOKEN=example; SESSION=456";

  assert.equal(readCookie("XSRF-TOKEN", cookies), "example");
});

test("Cookie reader decodes URL-encoded token values", () => {
  const cookies = "XSRF-TOKEN=abc%2B123%2Fxyz%3D%3D";

  assert.equal(readCookie("XSRF-TOKEN", cookies), "abc+123/xyz==");
});

test("Cookie reader preserves embedded equals signs", () => {
  assert.equal(readCookie("XSRF-TOKEN", "XSRF-TOKEN=abc=="), "abc==");
});

test("Missing cookies return null", () => {
  assert.equal(readCookie("XSRF-TOKEN", "OTHER=123"), null);
});

test("Malformed cookie encoding returns null", () => {
  assert.equal(readCookie("XSRF-TOKEN", "XSRF-TOKEN=%ZZ"), null);
});

test("Similar cookie names cannot substitute for the XSRF cookie", () => {
  assert.equal(readCookie("XSRF-TOKEN", "XSRF-TOKEN-OTHER=example"), null);
});

test("Relative Laravel API URLs resolve through the frontend origin", () => {
  assert.equal(
    resolveCsrfUrl("/api", "http://localhost:5173"),
    "http://localhost:5173/sanctum/csrf-cookie",
  );
});

test("Absolute Laravel API URLs resolve through the backend origin", () => {
  assert.equal(
    resolveCsrfUrl("http://localhost:8000/api", "http://localhost:5173"),
    "http://localhost:8000/sanctum/csrf-cookie",
  );
});

test("Laravel GET requests skip CSRF initialization", async () => {
  mockBrowser();

  const requests = [];

  globalThis.fetch = async (url, options) => {
    requests.push({ url, options });

    return Response.json({
      loggedIn: false,
      user: null,
    });
  };

  const result = await laravelApi("/session");

  assert.equal(requests.length, 1);
  assert.equal(requests[0].url, "/api/session");
  assert.equal(requests[0].options.method, "GET");
  assert.equal(requests[0].options.credentials, "include");

  assert.equal(requests[0].options.headers["X-XSRF-TOKEN"], undefined);

  assert.deepEqual(result, {
    loggedIn: false,
    user: null,
  });
});

test("Laravel POST requests initialize CSRF and include decoded tokens", async () => {
  mockBrowser();

  const requests = [];

  globalThis.fetch = async (url, options) => {
    requests.push({ url, options });

    if (requests.length === 1) {
      globalThis.document.cookie = "XSRF-TOKEN=abc%2B123%3D";

      return new Response(null, { status: 204 });
    }

    return Response.json({ message: "Login successful" });
  };

  const credentials = {
    email: "test@example.com",
    password: "TestPassword123!",
  };

  const result = await laravelApi("/login", {
    method: "POST",
    body: credentials,
  });

  assert.equal(requests.length, 2);

  assert.equal(requests[0].url, "http://localhost:5173/sanctum/csrf-cookie");

  assert.equal(requests[0].options.credentials, "include");
  assert.equal(requests[0].options.cache, "no-store");

  assert.equal(requests[1].url, "/api/login");
  assert.equal(requests[1].options.method, "POST");
  assert.equal(requests[1].options.credentials, "include");

  assert.equal(requests[1].options.headers["X-XSRF-TOKEN"], "abc+123=");

  assert.equal(requests[1].options.headers["Content-Type"], "application/json");

  assert.deepEqual(JSON.parse(requests[1].options.body), credentials);

  assert.equal(result.message, "Login successful");
});

test("Failed CSRF initialization prevents credential submission", async () => {
  mockBrowser();

  let requestCount = 0;

  globalThis.fetch = async () => {
    requestCount++;

    return new Response(null, { status: 500 });
  };

  await assert.rejects(
    laravelApi("/login", {
      method: "POST",
      body: { email: "test@example.com", password: "example" },
    }),
    /Unable to initialize CSRF protection/,
  );

  assert.equal(requestCount, 1);
});

test("Missing XSRF cookie prevents state-changing requests", async () => {
  mockBrowser();

  let requestCount = 0;

  globalThis.fetch = async () => {
    requestCount++;

    return new Response(null, { status: 204 });
  };

  await assert.rejects(
    laravelApi("/logout", { method: "POST" }),
    /Laravel CSRF token is unavailable/,
  );

  assert.equal(requestCount, 1);
});

test("Express POST requests remain independent of Laravel CSRF", async () => {
  mockBrowser("XSRF-TOKEN=example");

  const requests = [];

  globalThis.fetch = async (url, options) => {
    requests.push({ url, options });

    return Response.json({ message: "Login successful" });
  };

  await api("/login", {
    method: "POST",
    body: { email: "test@example.com", password: "example" },
  });

  assert.equal(requests.length, 1);
  assert.equal(requests[0].url, "http://localhost:3000/login");

  assert.equal(requests[0].options.headers["X-XSRF-TOKEN"], undefined);
});

test("API errors preserve HTTP status and error messages", async () => {
  mockBrowser();

  globalThis.fetch = async () =>
    Response.json({ error: "Authentication required" }, { status: 401 });

  await assert.rejects(laravelApi("/session"), (error) => {
    assert.equal(error.status, 401);
    assert.equal(error.message, "Authentication required");

    return true;
  });
});
