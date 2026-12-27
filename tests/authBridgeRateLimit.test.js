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
const REQUEST_LIMIT = 120;

let consumedNonces;

/**
 * Generate independently signed bridge requests with fresh nonces.
 */
function signedHeaders({
  target = "/loans/my",
  userId = 42,
  secret = bridgeSecret,
} = {}) {
  const timestamp = Math.floor(Date.now() / 1000);
  const nonce = randomBytes(16).toString("hex");
  const bodyHash = createHash("sha256").update("").digest("hex");

  const payload = [
    "equipment-rental-bridge-v1",
    "GET",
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
 * Restore environment configuration following verification.
 */
function restoreEnvironment(name, value) {
  if (value === undefined) {
    delete process.env[name];
  } else {
    process.env[name] = value;
  }
}

/**
 * Consume a verified user's request allowance using fresh signatures.
 */
async function consumeAllowance(userId, count = REQUEST_LIMIT) {
  for (let index = 0; index < count; index++) {
    const response = await request(app)
      .get("/loans/my")
      .set(signedHeaders({ userId }));

    expect(response.statusCode).toBe(200);
  }
}

beforeEach(() => {
  jest.clearAllMocks();

  process.env.AUTH_BRIDGE_ENABLED = "true";
  process.env.AUTH_BRIDGE_SECRET = bridgeSecret;

  consumedNonces = new Set();

  pool.query.mockResolvedValue([[], []]);

  pool.execute.mockImplementation(async (sql, parameters) => {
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

    if (sql === "SELECT role, is_active FROM users WHERE id = ?") {
      return [
        [
          {
            id: parameters[0],
            role: "borrower",
            is_active: 1,
          },
        ],
        [],
      ];
    }

    if (sql.includes("WHERE email = ?")) {
      return [
        [
          {
            id: 500,
            name: "Session Test User",
            email: "session@example.com",
            password_hash: "test-hash",
            role: "borrower",
            is_active: 1,
          },
        ],
        [],
      ];
    }

    if (sql.includes("FROM users") && sql.includes("WHERE id = ?")) {
      return [
        [
          {
            id: parameters[0],
            name: "Session Test User",
            email: "session@example.com",
            role: "borrower",
            is_active: 1,
          },
        ],
        [],
      ];
    }

    return [[], []];
  });
});

afterAll(() => {
  restoreEnvironment("AUTH_BRIDGE_ENABLED", originalBridgeEnabled);
  restoreEnvironment("AUTH_BRIDGE_SECRET", originalBridgeSecret);
});

describe("Authentication bridge rate limiting", () => {
  // Use distinct verified identities to isolate in-memory rate counters.

  test("Allows valid requests below the configured limit", async () => {
    const response = await request(app)
      .get("/loans/my")
      .set(signedHeaders({ userId: 101 }));

    expect(response.statusCode).toBe(200);
    expect(response.headers["set-cookie"]).toBeUndefined();
  });

  test("Returns standard rate-limit headers", async () => {
    const response = await request(app)
      .get("/loans/my")
      .set(signedHeaders({ userId: 102 }));

    expect(response.statusCode).toBe(200);
    expect(response.headers.ratelimit).toBeDefined();
    expect(response.headers["ratelimit-policy"]).toBeDefined();
    expect(response.headers["x-ratelimit-limit"]).toBeUndefined();
  });

  test("Allows exactly 120 requests and rejects request 121", async () => {
    await consumeAllowance(103);

    const response = await request(app)
      .get("/loans/my")
      .set(signedHeaders({ userId: 103 }));

    expect(response.statusCode).toBe(429);
    expect(response.body).toEqual({
      error: "Too many requests. Please try again later.",
    });
    expect(response.headers["retry-after"]).toBeDefined();
  }, 30000);

  test("Rejects excessive requests before database access", async () => {
    await consumeAllowance(104);

    pool.execute.mockClear();
    pool.query.mockClear();

    const nonceCount = consumedNonces.size;

    const response = await request(app)
      .get("/loans/my")
      .set(signedHeaders({ userId: 104 }));

    expect(response.statusCode).toBe(429);
    expect(pool.execute).not.toHaveBeenCalled();
    expect(pool.query).not.toHaveBeenCalled();
    expect(consumedNonces.size).toBe(nonceCount);
  }, 30000);

  test("Maintains independent limits for users sharing an IP", async () => {
    await consumeAllowance(105);

    const blocked = await request(app)
      .get("/loans/my")
      .set(signedHeaders({ userId: 105 }));

    const allowed = await request(app)
      .get("/loans/my")
      .set(signedHeaders({ userId: 106 }));

    expect(blocked.statusCode).toBe(429);
    expect(allowed.statusCode).toBe(200);
  }, 30000);

  test("Shares the verified user limit across all resource routers", async () => {
    await consumeAllowance(107);

    pool.execute.mockClear();
    pool.query.mockClear();

    for (const target of ["/equipment", "/users", "/loans/my"]) {
      const response = await request(app)
        .get(target)
        .set(signedHeaders({ target, userId: 107 }));

      expect(response.statusCode).toBe(429);
    }

    expect(pool.execute).not.toHaveBeenCalled();
    expect(pool.query).not.toHaveBeenCalled();
  }, 30000);

  test("Limits invalid signatures by IP without consuming verified user quotas", async () => {
    const invalidSecret = randomBytes(32).toString("hex");

    for (let index = 0; index < REQUEST_LIMIT; index++) {
      const response = await request(app)
        .get("/loans/my")
        .set(
          signedHeaders({
            userId: index % 2 === 0 ? 108 : 109,
            secret: invalidSecret,
          }),
        );

      expect(response.statusCode).toBe(401);
    }

    const blocked = await request(app)
      .get("/loans/my")
      .set(
        signedHeaders({
          userId: 110,
          secret: invalidSecret,
        }),
      );

    expect(blocked.statusCode).toBe(429);
    expect(pool.execute).not.toHaveBeenCalled();
    expect(pool.query).not.toHaveBeenCalled();
    expect(consumedNonces.size).toBe(0);

    // Forged requests must not reduce the legitimate user's allowance.
    await consumeAllowance(108);
  }, 30000);

  test("Preserves ordinary Express session authentication", async () => {
    await consumeAllowance(500);

    const agent = request.agent(app);

    const login = await agent.post("/login").send({
      email: "session@example.com",
      password: "test-password",
    });

    expect(login.statusCode).toBe(200);

    const response = await agent.get("/loans/my");

    expect(response.statusCode).toBe(200);
  }, 30000);
});
