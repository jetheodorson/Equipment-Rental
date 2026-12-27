import { describe, test, before, after, afterEach } from "node:test";
import assert from "node:assert/strict";
import { createServer } from "vite";

const originalFetch = globalThis.fetch;
const originalWindow = globalThis.window;
const originalDocument = globalThis.document;

const testUser = {
  id: 1,
  name: "Authentication Test",
  email: "authentication@example.com",
  role: "borrower",
};

const credentials = {
  email: testUser.email,
  password: "TestPassword123!",
};

/**
 * Simulate browser requests and Laravel CSRF initialization.
 */
function mockRequests(responseData, status = 200) {
  const requests = [];

  globalThis.window = {
    location: {
      origin: "http://localhost:5173",
    },
  };

  globalThis.document = {
    cookie: "",
  };

  globalThis.fetch = async (url, options) => {
    requests.push({ url, options });

    if (url === "http://localhost:5173/sanctum/csrf-cookie") {
      globalThis.document.cookie = "XSRF-TOKEN=test%2Btoken%3D";

      return new Response(null, { status: 204 });
    }

    return Response.json(responseData, { status });
  };

  return requests;
}

/**
 * Restore browser globals after each test.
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

/**
 * Execute identical authentication contracts against both providers.
 */
for (const provider of ["express", "laravel"]) {
  describe(`${provider} authentication service`, () => {
    let server;
    let auth;
    let client;

    const isLaravel = provider === "laravel";

    const base = isLaravel ? "/api" : "http://localhost:3000";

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
          "import.meta.env.VITE_AUTH_PROVIDER": JSON.stringify(provider),
          "import.meta.env.VITE_API_URL": JSON.stringify(
            "http://localhost:3000",
          ),
          "import.meta.env.VITE_LARAVEL_API_URL": JSON.stringify("/api"),
        },
      });

      auth = await server.ssrLoadModule("/src/authService.mjs");
      client = await server.ssrLoadModule("/src/api.js");
    });

    after(async () => {
      await server?.close();
    });

    test("Login uses the configured authentication backend", async () => {
      const requests = mockRequests({
        message: "Login successful",
        user: testUser,
      });

      const result = await auth.login(credentials.email, credentials.password);

      assert.equal(requests.length, isLaravel ? 2 : 1);

      const request = requests.at(-1);

      assert.equal(request.url, `${base}/login`);
      assert.equal(request.options.method, "POST");
      assert.equal(request.options.credentials, "include");

      assert.deepEqual(JSON.parse(request.options.body), credentials);

      assert.deepEqual(result, {
        message: "Login successful",
        user: testUser,
      });
    });

    test("Login applies provider-specific CSRF behavior", async () => {
      const requests = mockRequests({
        message: "Login successful",
        user: testUser,
      });

      await auth.login(credentials.email, credentials.password);

      const request = requests.at(-1);

      if (isLaravel) {
        assert.equal(
          requests[0].url,
          "http://localhost:5173/sanctum/csrf-cookie",
        );

        assert.equal(request.options.headers["X-XSRF-TOKEN"], "test+token=");
      } else {
        assert.equal(requests.length, 1);

        assert.equal(request.options.headers["X-XSRF-TOKEN"], undefined);
      }
    });

    test("Login excludes unexpected sensitive attributes", async () => {
      mockRequests({
        message: "Login successful",
        user: {
          ...testUser,
          password_hash: "sensitive-hash",
          password: "sensitive-password",
          is_active: true,
          created_at: "2026-01-01",
        },
      });

      const result = await auth.login(credentials.email, credentials.password);

      assert.deepEqual(result.user, testUser);
    });

    test("Malformed login responses are rejected", async () => {
      mockRequests({
        message: "Login successful",
        user: null,
      });

      await assert.rejects(
        auth.login(credentials.email, credentials.password),
        /Invalid authentication response/,
      );
    });

    test("Invalid user identifiers are rejected", async () => {
      mockRequests({
        message: "Login successful",
        user: {
          ...testUser,
          id: 0,
        },
      });

      await assert.rejects(
        auth.login(credentials.email, credentials.password),
        /Invalid authentication response/,
      );
    });

    /**
     * Verify that both authentication providers accept all recognized
     * application roles during login and session restoration.
     */
    for (const role of ["borrower", "lab_staff", "department_lead"]) {
      test(`Login accepts the ${role} role`, async () => {
        const user = { ...testUser, role };

        mockRequests({
          message: "Login successful",
          user,
        });

        const result = await auth.login(
          credentials.email,
          credentials.password,
        );

        assert.deepEqual(result.user, user);
      });

      test(`Session restoration accepts the ${role} role`, async () => {
        const user = { ...testUser, role };

        mockRequests({
          loggedIn: true,
          user,
        });

        const result = await auth.getSession();

        assert.deepEqual(result, {
          loggedIn: true,
          user,
        });
      });
    }

    /**
     * Reject obsolete, unrecognized, and malformed authentication
     * roles before they can enter frontend authentication state.
     */
    const invalidRoles = [
      ["legacy administrator", "admin"],
      ["legacy staff", "staff"],
      ["unrecognized", "superuser"],
      ["incorrect capitalization", "BORROWER"],
      ["surrounding whitespace", " borrower "],
      ["empty string", ""],
      ["null", null],
      ["missing", undefined],
      ["numeric", 1],
      ["boolean", true],
      ["array", ["department_lead"]],
      ["object", { role: "department_lead" }],
    ];

    for (const [description, role] of invalidRoles) {
      test(`Login rejects ${description} roles`, async () => {
        mockRequests({
          message: "Login successful",
          user: { ...testUser, role },
        });

        await assert.rejects(
          auth.login(credentials.email, credentials.password),
          /Invalid authentication response/,
        );
      });

      test(`Session restoration rejects ${description} roles`, async () => {
        mockRequests({
          loggedIn: true,
          user: { ...testUser, role },
        });

        await assert.rejects(
          auth.getSession(),
          /Invalid authentication response/,
        );
      });
    }

    test("Authentication errors preserve HTTP status without fallback", async () => {
      const requests = mockRequests(
        { error: "Invalid email or password" },
        401,
      );

      await assert.rejects(
        auth.login(credentials.email, credentials.password),
        (error) => {
          assert.equal(error.status, 401);
          assert.equal(error.message, "Invalid email or password");

          return true;
        },
      );

      assert.equal(requests.length, isLaravel ? 2 : 1);
      assert.equal(requests.at(-1).url, `${base}/login`);
    });

    test("Rate limiting errors propagate to the frontend", async () => {
      mockRequests(
        {
          error: "Too many login attempts. Please try again later.",
        },
        429,
      );

      await assert.rejects(
        auth.login(credentials.email, credentials.password),
        (error) => {
          assert.equal(error.status, 429);

          assert.equal(
            error.message,
            "Too many login attempts. Please try again later.",
          );

          return true;
        },
      );
    });

    test("Logout uses the configured authentication backend", async () => {
      const requests = mockRequests({
        message: "Logged out successfully",
      });

      const result = await auth.logout();

      assert.equal(requests.length, isLaravel ? 2 : 1);

      const request = requests.at(-1);

      assert.equal(request.url, `${base}/logout`);
      assert.equal(request.options.method, "POST");
      assert.equal(request.options.credentials, "include");

      assert.deepEqual(result, {
        message: "Logged out successfully",
      });
    });

    test("Malformed logout responses are rejected", async () => {
      mockRequests({});

      await assert.rejects(auth.logout(), /Invalid logout response/);
    });

    test("Authenticated sessions return approved user attributes", async () => {
      const requests = mockRequests({
        loggedIn: true,
        user: {
          ...testUser,
          password_hash: "sensitive-hash",
        },
      });

      const result = await auth.getSession();

      assert.equal(requests.length, 1);
      assert.equal(requests[0].url, `${base}/session`);
      assert.equal(requests[0].options.method, "GET");
      assert.equal(requests[0].options.credentials, "include");

      assert.deepEqual(result, {
        loggedIn: true,
        user: testUser,
      });
    });

    test("Guest sessions return a null user", async () => {
      mockRequests({
        loggedIn: false,
        user: null,
      });

      const result = await auth.getSession();

      assert.deepEqual(result, {
        loggedIn: false,
        user: null,
      });
    });

    test("Guest sessions cannot retain unexpected user data", async () => {
      mockRequests({
        loggedIn: false,
        user: testUser,
      });

      const result = await auth.getSession();

      assert.deepEqual(result, {
        loggedIn: false,
        user: null,
      });
    });

    test("Malformed session responses are rejected", async () => {
      mockRequests({
        loggedIn: "true",
        user: testUser,
      });

      await assert.rejects(auth.getSession(), /Invalid session response/);
    });

    test("Authenticated sessions require valid user data", async () => {
      mockRequests({
        loggedIn: true,
        user: null,
      });

      await assert.rejects(
        auth.getSession(),
        /Invalid authentication response/,
      );
    });

    /**
     * Verify every transitional resource endpoint uses the
     * configured authentication provider.
     */
    const readOnlyResources = [
      "/equipment",
      "/equipment/42/history",
      "/users",
      "/loans",
      "/loans/my",
      "/loans/active",
      "/loans/overdue",
      "/loans/checkout-options",
      "/loans/borrower/42",
      "/loans/borrower/history/42",
    ];

    for (const resource of readOnlyResources) {
      test(`GET ${resource} uses the configured provider`, async () => {
        const requests = mockRequests([]);

        const result = await client.api(resource);

        assert.deepEqual(result, []);
        assert.equal(requests.length, 1);

        const request = requests[0];

        assert.equal(request.url, `${base}${resource}`);
        assert.equal(request.options.method, "GET");
        assert.equal(request.options.credentials, "include");

        assert.equal(request.options.headers["X-XSRF-TOKEN"], undefined);

        assert.equal(request.options.body, undefined);
      });
    }

    /**
     * Verify state-changing requests preserve the HTTP method,
     * request payload, credentials, and provider-specific CSRF
     * requirements.
     */
    const stateChangingResources = [
      ["POST", "/equipment"],
      ["PUT", "/equipment/42"],
      ["DELETE", "/equipment/42"],
      ["POST", "/users"],
      ["PUT", "/users/42"],
      ["DELETE", "/users/42"],
      ["POST", "/loans/checkout"],
      ["PATCH", "/loans/42/return"],
    ];

    for (const [method, resource] of stateChangingResources) {
      test(`${method} ${resource} uses the configured provider`, async () => {
        const requests = mockRequests({
          message: "Operation successful",
        });

        const options = {
          method,
          ...(method !== "DELETE" && {
            body: { name: "Test Resource" },
          }),
        };

        const result = await client.api(resource, options);

        assert.equal(result.message, "Operation successful");
        assert.equal(requests.length, isLaravel ? 2 : 1);

        const request = requests.at(-1);

        assert.equal(request.url, `${base}${resource}`);
        assert.equal(request.options.method, method);
        assert.equal(request.options.credentials, "include");

        if (options.body !== undefined) {
          assert.deepEqual(JSON.parse(request.options.body), options.body);

          assert.equal(
            request.options.headers["Content-Type"],
            "application/json",
          );
        } else {
          assert.equal(request.options.body, undefined);
        }

        if (isLaravel) {
          assert.equal(
            requests[0].url,
            "http://localhost:5173/sanctum/csrf-cookie",
          );

          assert.equal(request.options.headers["X-XSRF-TOKEN"], "test+token=");
        } else {
          assert.equal(request.options.headers["X-XSRF-TOKEN"], undefined);
        }
      });
    }

    /**
     * Resource failures must never trigger authentication
     * provider fallback or duplicate resource requests.
     */
    for (const status of [401, 403, 419, 500, 502, 503]) {
      test(`HTTP ${status} resource errors prevent provider fallback`, async () => {
        const requests = mockRequests(
          { error: "Resource request failed" },
          status,
        );

        await assert.rejects(client.api("/equipment"), (error) => {
          assert.equal(error.status, status);
          assert.equal(error.message, "Resource request failed");

          return true;
        });

        assert.equal(requests.length, 1);
        assert.equal(requests[0].url, `${base}/equipment`);
      });
    }

    /**
     * Verify protected resource failures notify the active
     * authentication context exactly once.
     */
    for (const status of [401, 419]) {
      test(`HTTP ${status} triggers session verification`, async () => {
        const requests = mockRequests({ error: "Session failure" }, status);
        const notifications = [];

        const unregister = client.registerSessionFailureHandler((value) => {
          notifications.push(value);
        });

        try {
          await assert.rejects(client.api("/equipment"), {
            status,
            message: "Session failure",
          });

          assert.deepEqual(notifications, [status]);
          assert.equal(requests.length, 1);
        } finally {
          unregister();
        }
      });
    }

    /**
     * Permission, validation, rate limiting, and server failures
     * must not invalidate authentication.
     */
    for (const status of [400, 403, 404, 409, 422, 429, 500, 502, 503, 504]) {
      test(`HTTP ${status} does not trigger session verification`, async () => {
        mockRequests({ error: "Request failed" }, status);
        const notifications = [];

        const unregister = client.registerSessionFailureHandler((value) => {
          notifications.push(value);
        });

        try {
          await assert.rejects(client.api("/equipment"), { status });

          assert.deepEqual(notifications, []);
        } finally {
          unregister();
        }
      });
    }

    /**
     * Prevent recursive session verification and interference
     * with authentication-specific error handling.
     */
    for (const path of ["/login", "/logout", "/session", "/health"]) {
      for (const status of [401, 419]) {
        test(`${path} HTTP ${status} skips session verification`, async () => {
          mockRequests({ error: "Authentication failure" }, status);
          const notifications = [];

          const unregister = client.registerSessionFailureHandler((value) => {
            notifications.push(value);
          });

          try {
            const method = ["/login", "/logout"].includes(path)
              ? "POST"
              : "GET";

            await assert.rejects(client.api(path, { method }), { status });

            assert.deepEqual(notifications, []);
          } finally {
            unregister();
          }
        });
      }
    }

    test("Successful requests do not trigger session verification", async () => {
      mockRequests([]);
      const notifications = [];

      const unregister = client.registerSessionFailureHandler((value) => {
        notifications.push(value);
      });

      try {
        await client.api("/equipment");

        assert.deepEqual(notifications, []);
      } finally {
        unregister();
      }
    });

    test("Unregistered handlers receive no notifications", async () => {
      mockRequests({ error: "Authentication required" }, 401);
      const notifications = [];

      const unregister = client.registerSessionFailureHandler((value) => {
        notifications.push(value);
      });

      unregister();

      await assert.rejects(client.api("/equipment"), { status: 401 });

      assert.deepEqual(notifications, []);
    });

    test("Previous handler cleanup preserves the active handler", async () => {
      mockRequests({ error: "Authentication required" }, 401);

      const previous = [];
      const current = [];

      const unregisterPrevious = client.registerSessionFailureHandler((value) =>
        previous.push(value),
      );

      const unregisterCurrent = client.registerSessionFailureHandler((value) =>
        current.push(value),
      );

      try {
        unregisterPrevious();

        await assert.rejects(client.api("/equipment"), { status: 401 });

        assert.deepEqual(previous, []);
        assert.deepEqual(current, [401]);
      } finally {
        unregisterCurrent();
      }
    });

    test("Stale requests cannot affect a new authentication context", async () => {
      mockRequests({ error: "Authentication required" }, 401);

      const previous = [];
      const current = [];

      const unregisterPrevious = client.registerSessionFailureHandler((value) =>
        previous.push(value),
      );

      const pendingRequest = client.api("/equipment");

      unregisterPrevious();

      const unregisterCurrent = client.registerSessionFailureHandler((value) =>
        current.push(value),
      );

      try {
        await assert.rejects(pendingRequest, { status: 401 });

        assert.deepEqual(previous, []);
        assert.deepEqual(current, []);
      } finally {
        unregisterCurrent();
      }
    });

    test("Laravel health checks remain available under either provider", async () => {
      const requests = mockRequests({
        app: "Equipment Rental",
        backend: "Laravel",
        status: "up",
      });

      const result = await client.laravelApi("/health");

      assert.equal(requests.length, 1);
      assert.equal(requests[0].url, "/api/health");
      assert.equal(requests[0].options.method, "GET");
      assert.equal(result.backend, "Laravel");
      assert.equal(result.status, "up");
    });

    test("Backend failures do not trigger provider fallback", async () => {
      const requests = mockRequests({ error: "Internal server error" }, 500);

      await assert.rejects(auth.getSession(), (error) => {
        assert.equal(error.status, 500);

        return true;
      });

      assert.equal(requests.length, 1);
      assert.equal(requests[0].url, `${base}/session`);
    });
  });
}
