jest.mock("../db", () => ({
  query: jest.fn().mockResolvedValue([[], []]),
  execute: jest.fn(),
  end: jest.fn(),
}));

jest.mock("connect-sqlite3", () => (session) => session.MemoryStore);

jest.mock("bcrypt", () => ({
  compare: jest.fn().mockResolvedValue(true),
}));

const request = require("supertest");
const { createHash, createHmac, randomBytes } = require("node:crypto");

const app = require("../app");
const pool = require("../db");

const originalBridgeEnabled = process.env.AUTH_BRIDGE_ENABLED;
const originalBridgeSecret = process.env.AUTH_BRIDGE_SECRET;

const bridgeSecret = randomBytes(32).toString("hex");

let currentUser;
let consumedNonces;

/**
 * Construct signed authentication headers matching the Laravel
 * authentication bridge request protocol.
 */
function signedHeaders({
  method = "GET",
  target = "/loans/my",
  userId = 42,
  timestamp = Math.floor(Date.now() / 1000),
  nonce = randomBytes(16).toString("hex"),
  body = "",
  secret = bridgeSecret,
} = {}) {
  const bodyHash = createHash("sha256").update(body, "utf8").digest("hex");

  const payload = [
    "equipment-rental-bridge-v1",
    method,
    target,
    String(userId),
    String(timestamp),
    nonce,
    bodyHash,
  ].join("\n");

  const signature = createHmac("sha256", Buffer.from(secret, "hex"))
    .update(payload, "utf8")
    .digest("hex");

  return {
    "X-Bridge-Version": "v1",
    "X-Bridge-User-Id": String(userId),
    "X-Bridge-Timestamp": String(timestamp),
    "X-Bridge-Nonce": nonce,
    "X-Bridge-Signature": signature,
  };
}

/**
 * Restore environment configuration after automated verification.
 */
function restoreEnvironment(name, value) {
  if (value === undefined) {
    delete process.env[name];
  } else {
    process.env[name] = value;
  }
}

beforeEach(() => {
  jest.clearAllMocks();

  process.env.AUTH_BRIDGE_ENABLED = "true";
  process.env.AUTH_BRIDGE_SECRET = bridgeSecret;

  consumedNonces = new Set();

  currentUser = {
    id: 42,
    name: "Bridge Test User",
    email: "bridge@example.com",
    password_hash: "test-hash",
    role: "borrower",
    is_active: 1,
  };

  pool.query.mockResolvedValue([[], []]);

  pool.execute.mockImplementation(async (sql, parameters) => {
    // Simulate atomic nonce consumption and duplicate rejection.
    if (sql.includes("INSERT INTO auth_bridge_nonces")) {
      const nonce = parameters[0];

      if (consumedNonces.has(nonce)) {
        throw Object.assign(new Error("Duplicate entry"), {
          code: "ER_DUP_ENTRY",
          errno: 1062,
        });
      }

      consumedNonces.add(nonce);

      return [{ affectedRows: 1 }, []];
    }

    // Support existing Express login verification.
    if (sql.includes("WHERE email = ?")) {
      return [currentUser ? [currentUser] : [], []];
    }

    // Verify the authenticated account using its database identifier.
    if (sql === "SELECT role, is_active FROM users WHERE id = ?") {
      const matches = currentUser && currentUser.id === parameters[0];

      return [matches ? [currentUser] : [], []];
    }

    return [[], []];
  });
});

afterAll(() => {
  restoreEnvironment("AUTH_BRIDGE_ENABLED", originalBridgeEnabled);
  restoreEnvironment("AUTH_BRIDGE_SECRET", originalBridgeSecret);
});

describe("Authentication bridge HTTP verification", () => {
  test("Valid signed requests reach protected borrower resources", async () => {
    const response = await request(app).get("/loans/my").set(signedHeaders());

    expect(response.statusCode).toBe(200);
    expect(response.headers["set-cookie"]).toBeUndefined();
  });

  test("Signed requests use the verified borrower identifier", async () => {
    const response = await request(app).get("/loans/my").set(signedHeaders());

    expect(response.statusCode).toBe(200);

    const [sql, parameters] = pool.execute.mock.calls.at(-1);

    expect(sql).toContain("l.borrower_id = ?");
    expect(sql).toContain("l.return_date IS NULL");
    expect(parameters).toEqual([42]);
  });

  test("Missing authentication receives HTTP 401", async () => {
    const response = await request(app).get("/loans/my");

    expect(response.statusCode).toBe(401);
  });

  test("Partial bridge headers cannot authenticate requests", async () => {
    const response = await request(app)
      .get("/loans/my")
      .set("X-Bridge-User-Id", "42");

    expect(response.statusCode).toBe(401);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  test("Invalid signatures are rejected before database access", async () => {
    const headers = signedHeaders();

    headers["X-Bridge-Signature"] = "0".repeat(64);

    const response = await request(app).get("/loans/my").set(headers);

    expect(response.statusCode).toBe(401);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  test("Expired signatures are rejected before database access", async () => {
    const headers = signedHeaders({
      timestamp: Math.floor(Date.now() / 1000) - 60,
    });

    const response = await request(app).get("/loans/my").set(headers);

    expect(response.statusCode).toBe(401);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  test("Future signatures are rejected before database access", async () => {
    const headers = signedHeaders({
      timestamp: Math.floor(Date.now() / 1000) + 60,
    });

    const response = await request(app).get("/loans/my").set(headers);

    expect(response.statusCode).toBe(401);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  test("Requests signed with another secret are rejected", async () => {
    const headers = signedHeaders({
      secret: randomBytes(32).toString("hex"),
    });

    const response = await request(app).get("/loans/my").set(headers);

    expect(response.statusCode).toBe(401);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  test("Replayed HTTP requests are rejected", async () => {
    const headers = signedHeaders();

    const first = await request(app).get("/loans/my").set(headers);

    const second = await request(app).get("/loans/my").set(headers);

    expect(first.statusCode).toBe(200);
    expect(second.statusCode).toBe(401);
    expect(consumedNonces.size).toBe(1);
  });

  test("Disabled bridge rejects otherwise valid requests", async () => {
    process.env.AUTH_BRIDGE_ENABLED = "false";

    const response = await request(app).get("/loans/my").set(signedHeaders());

    expect(response.statusCode).toBe(401);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  test("Modified resource paths invalidate signatures", async () => {
    const response = await request(app).get("/users").set(signedHeaders());

    expect(response.statusCode).toBe(401);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  test("Modified query strings invalidate signatures", async () => {
    const response = await request(app)
      .get("/loans/my?page=2")
      .set(signedHeaders());

    expect(response.statusCode).toBe(401);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  test("Modified authenticated identifiers invalidate signatures", async () => {
    const headers = signedHeaders();

    headers["X-Bridge-User-Id"] = "99";

    const response = await request(app).get("/loans/my").set(headers);

    expect(response.statusCode).toBe(401);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  test("Modified JSON payloads invalidate signatures", async () => {
    const headers = signedHeaders({
      method: "POST",
      target: "/equipment",
      body: '{"name":"Camera"}',
    });

    const response = await request(app)
      .post("/equipment")
      .set(headers)
      .set("Content-Type", "application/json")
      .send('{"name":"Modified Camera"}');

    expect(response.statusCode).toBe(401);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  test("Correctly signed JSON reaches role authorization", async () => {
    const body = '{"name":"Camera"}';

    const headers = signedHeaders({
      method: "POST",
      target: "/equipment",
      body,
    });

    const response = await request(app)
      .post("/equipment")
      .set(headers)
      .set("Content-Type", "application/json")
      .send(body);

    // Authenticated borrowers cannot create equipment.
    expect(response.statusCode).toBe(403);
    expect(consumedNonces.size).toBe(1);
  });

  test("Unsupported bridge content types are rejected", async () => {
    const response = await request(app)
      .post("/equipment")
      .set(
        signedHeaders({
          method: "POST",
          target: "/equipment",
          body: "name=Camera",
        }),
      )
      .set("Content-Type", "application/x-www-form-urlencoded")
      .send("name=Camera");

    expect(response.statusCode).toBe(415);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  test("Compressed bridge requests are rejected before parsing", async () => {
    const response = await request(app)
      .post("/equipment")
      .set(
        signedHeaders({
          method: "POST",
          target: "/equipment",
          body: "{}",
        }),
      )
      .set("Content-Type", "application/json")
      .set("Content-Encoding", "gzip")
      .send("{}");

    expect(response.statusCode).toBe(415);
    expect(pool.execute).not.toHaveBeenCalled();
  });

  describe("Authentication bridge account authorization", () => {
    test("Rejects inactive accounts immediately", async () => {
      currentUser.is_active = 0;

      const response = await request(app).get("/loans/my").set(signedHeaders());

      expect(response.statusCode).toBe(401);
      expect(response.body.error).toBe("Authentication required");
    });

    test("Rejects deleted accounts immediately", async () => {
      currentUser = null;

      const response = await request(app).get("/loans/my").set(signedHeaders());

      expect(response.statusCode).toBe(401);
    });

    test("Rejects nonexistent authenticated user identifiers", async () => {
      const response = await request(app)
        .get("/loans/my")
        .set(signedHeaders({ userId: 999 }));

      expect(response.statusCode).toBe(401);
    });

    test("Rejects unrecognized database roles", async () => {
      currentUser.role = "admin";

      const response = await request(app).get("/loans/my").set(signedHeaders());

      expect(response.statusCode).toBe(403);
      expect(response.body.error).toBe("Unrecognized role");
    });

    test.each(["borrower", "lab_staff", "department_lead"])(
      "%s can browse equipment",
      async (role) => {
        currentUser.role = role;

        const response = await request(app)
          .get("/equipment")
          .set(signedHeaders({ target: "/equipment" }));

        expect(response.statusCode).toBe(200);
      },
    );

    test.each(["lab_staff", "department_lead"])(
      "%s can access user management",
      async (role) => {
        currentUser.role = role;

        const response = await request(app)
          .get("/users")
          .set(signedHeaders({ target: "/users" }));

        expect(response.statusCode).toBe(200);
      },
    );

    test.each(["lab_staff", "department_lead"])(
      "%s can access active equipment loans",
      async (role) => {
        currentUser.role = role;

        const response = await request(app)
          .get("/loans/active")
          .set(signedHeaders({ target: "/loans/active" }));

        expect(response.statusCode).toBe(200);
      },
    );

    test.each(["lab_staff", "department_lead"])(
      "%s cannot access borrower-exclusive loans",
      async (role) => {
        currentUser.role = role;

        const response = await request(app)
          .get("/loans/my")
          .set(signedHeaders());

        expect(response.statusCode).toBe(403);
      },
    );

    test.each([
      "/users",
      "/loans",
      "/loans/active",
      "/loans/overdue",
      "/loans/checkout-options",
      "/loans/borrower/2",
      "/loans/borrower/history/2",
      "/equipment/1/history",
    ])("Borrowers cannot access %s", async (target) => {
      const response = await request(app)
        .get(target)
        .set(signedHeaders({ target }));

      expect(response.statusCode).toBe(403);
    });

    test("Database role changes take effect immediately", async () => {
      currentUser.role = "lab_staff";

      const first = await request(app)
        .get("/users")
        .set(signedHeaders({ target: "/users" }));

      expect(first.statusCode).toBe(200);

      currentUser.role = "borrower";

      const second = await request(app)
        .get("/users")
        .set(signedHeaders({ target: "/users" }));

      expect(second.statusCode).toBe(403);
    });

    test("Untrusted role headers cannot elevate privileges", async () => {
      const response = await request(app)
        .get("/users")
        .set(signedHeaders({ target: "/users" }))
        .set("X-Bridge-Role", "department_lead")
        .set("X-User-Role", "department_lead");

      expect(response.statusCode).toBe(403);
    });

    test("Reactivation does not make consumed requests reusable", async () => {
      const headers = signedHeaders();

      currentUser.is_active = 0;

      const first = await request(app).get("/loans/my").set(headers);

      expect(first.statusCode).toBe(401);

      currentUser.is_active = 1;

      const second = await request(app).get("/loans/my").set(headers);

      expect(second.statusCode).toBe(401);

      const fresh = await request(app).get("/loans/my").set(signedHeaders());

      expect(fresh.statusCode).toBe(200);
    });
  });

  describe("Authentication bridge session isolation", () => {
    /**
     * Establish an existing Express session independently
     * of Laravel bridge authentication.
     */
    async function createAuthenticatedAgent() {
      const agent = request.agent(app);

      const response = await agent.post("/login").send({
        email: currentUser.email,
        password: "password",
      });

      expect(response.statusCode).toBe(200);
      expect(response.headers["set-cookie"]).toBeDefined();

      return agent;
    }

    test("Legacy Express authentication remains functional", async () => {
      const agent = await createAuthenticatedAgent();

      const response = await agent.get("/loans/my");

      expect(response.statusCode).toBe(200);
      expect(consumedNonces.size).toBe(0);
    });

    test("Invalid signatures cannot fall back to Express sessions", async () => {
      const agent = await createAuthenticatedAgent();

      const headers = signedHeaders();

      headers["X-Bridge-Signature"] = "0".repeat(64);

      const response = await agent.get("/loans/my").set(headers);

      expect(response.statusCode).toBe(401);
      expect(consumedNonces.size).toBe(0);
    });

    test("Partial bridge headers cannot reuse Express sessions", async () => {
      const agent = await createAuthenticatedAgent();

      const response = await agent
        .get("/loans/my")
        .set("X-Bridge-User-Id", "42");

      expect(response.statusCode).toBe(401);
    });

    test("Expired bridge requests cannot reuse Express sessions", async () => {
      const agent = await createAuthenticatedAgent();

      const response = await agent.get("/loans/my").set(
        signedHeaders({
          timestamp: Math.floor(Date.now() / 1000) - 60,
        }),
      );

      expect(response.statusCode).toBe(401);
    });

    test("Replayed bridge requests cannot reuse Express sessions", async () => {
      const agent = await createAuthenticatedAgent();

      const headers = signedHeaders();

      const first = await agent.get("/loans/my").set(headers);
      const second = await agent.get("/loans/my").set(headers);

      expect(first.statusCode).toBe(200);
      expect(second.statusCode).toBe(401);
    });

    test("Disabled bridge cannot fall back to Express sessions", async () => {
      const agent = await createAuthenticatedAgent();

      process.env.AUTH_BRIDGE_ENABLED = "false";

      const response = await agent.get("/loans/my").set(signedHeaders());

      expect(response.statusCode).toBe(401);
    });

    test("Failed bridge authentication preserves existing Express sessions", async () => {
      const agent = await createAuthenticatedAgent();

      const failed = await agent.get("/loans/my").set("X-Bridge-Version", "v1");

      expect(failed.statusCode).toBe(401);

      const legacy = await agent.get("/loans/my");

      expect(legacy.statusCode).toBe(200);
    });

    test("Bridge identity takes precedence over Express session identity", async () => {
      const agent = await createAuthenticatedAgent();

      currentUser.id = 77;

      const response = await agent
        .get("/loans/my")
        .set(signedHeaders({ userId: 77 }));

      expect(response.statusCode).toBe(200);

      const [, parameters] = pool.execute.mock.calls.at(-1);

      expect(parameters).toEqual([77]);
    });

    test.each([
      ["get", "/"],
      ["get", "/health"],
      ["get", "/session"],
      ["post", "/login"],
      ["post", "/logout"],
    ])("Bridge requests cannot access %s %s", async (method, target) => {
      const client = request(app);

      const headers = signedHeaders({
        method: method.toUpperCase(),
        target,
      });

      const response = await client[method](target).set(headers);

      expect(response.statusCode).toBe(404);
      expect(response.headers["set-cookie"]).toBeUndefined();
    });
  });

  describe("Authentication bridge failure handling", () => {
    let errorLog;

    beforeEach(() => {
      errorLog = jest.spyOn(console, "error").mockImplementation(() => {});
    });

    afterEach(() => {
      errorLog.mockRestore();
    });

    test("Nonce storage failures deny resource access", async () => {
      pool.execute.mockRejectedValueOnce(
        new Error("Nonce storage unavailable"),
      );

      const response = await request(app).get("/loans/my").set(signedHeaders());

      expect(response.statusCode).toBe(503);
      expect(response.body.error).toBe("Authentication service unavailable");

      expect(pool.execute).toHaveBeenCalledTimes(1);
    });

    test("Account verification failures deny resource access", async () => {
      pool.execute
        .mockResolvedValueOnce([{ affectedRows: 1 }, []])
        .mockRejectedValueOnce(new Error("Account database unavailable"));

      const response = await request(app).get("/loans/my").set(signedHeaders());

      expect(response.statusCode).toBe(503);
      expect(pool.execute).toHaveBeenCalledTimes(2);
    });

    test("Missing bridge credentials deny resource access", async () => {
      delete process.env.AUTH_BRIDGE_SECRET;

      const response = await request(app).get("/loans/my").set(signedHeaders());

      expect(response.statusCode).toBe(503);
      expect(pool.execute).not.toHaveBeenCalled();
    });

    test("Malformed bridge credentials deny resource access", async () => {
      process.env.AUTH_BRIDGE_SECRET = "invalid";

      const response = await request(app).get("/loans/my").set(signedHeaders());

      expect(response.statusCode).toBe(503);
      expect(pool.execute).not.toHaveBeenCalled();
    });

    test("Internal failures do not expose sensitive information", async () => {
      const headers = signedHeaders();

      pool.execute.mockRejectedValueOnce(
        new Error(`Database failure ${bridgeSecret}`),
      );

      const response = await request(app).get("/loans/my").set(headers);

      expect(response.statusCode).toBe(503);

      expect(response.text).not.toContain(bridgeSecret);
      expect(response.text).not.toContain(headers["X-Bridge-Signature"]);
      expect(response.text).not.toContain("Database failure");

      expect(errorLog).toHaveBeenCalledWith(
        "Authentication bridge verification failed.",
      );

      expect(JSON.stringify(errorLog.mock.calls)).not.toContain(bridgeSecret);
    });
  });
});
