jest.mock("../db", () => ({
  execute: jest.fn(),
}));

const {
  consumeBridgeNonce,
  cleanupExpiredBridgeNonces,
} = require("../middleware/authBridgeNonceStore");

const { MAX_REQUEST_AGE_SECONDS } = require("../middleware/authBridgeVerifier");

describe("Authentication bridge nonce storage", () => {
  let database;

  beforeEach(() => {
    database = {
      execute: jest.fn(),
    };
  });

  /**
   * Generate deterministic verified identity metadata.
   */
  function validIdentity() {
    return {
      userId: 42,
      timestamp: 1800000000,
      nonce: "ab".repeat(16),
    };
  }

  // Successful nonce consumption.

  test("Accepts successful nonce consumption", async () => {
    database.execute.mockResolvedValue([{ affectedRows: 1 }]);

    const result = await consumeBridgeNonce(validIdentity(), database);

    expect(result).toBe(true);
    expect(database.execute).toHaveBeenCalledTimes(1);
  });

  test("Uses a single atomic insertion statement", async () => {
    database.execute.mockResolvedValue([{ affectedRows: 1 }]);

    await consumeBridgeNonce(validIdentity(), database);

    const [sql] = database.execute.mock.calls[0];

    expect(sql).toContain("INSERT INTO auth_bridge_nonces");
    expect(sql).toContain("UNIX_TIMESTAMP()");
    expect(sql).toContain("BETWEEN");
    expect(database.execute).toHaveBeenCalledTimes(1);
  });

  test("Uses parameterized nonce and expiration values", async () => {
    database.execute.mockResolvedValue([{ affectedRows: 1 }]);

    const identity = validIdentity();

    await consumeBridgeNonce(identity, database);

    const [sql, parameters] = database.execute.mock.calls[0];

    const expiresAt = identity.timestamp + MAX_REQUEST_AGE_SECONDS;

    expect(parameters).toEqual([
      identity.nonce,
      expiresAt,
      identity.timestamp,
      expiresAt,
    ]);

    expect(sql).not.toContain(identity.nonce);
    expect(sql).not.toContain(String(identity.timestamp));
  });

  test("Uses the shared signature expiration window", async () => {
    database.execute.mockResolvedValue([{ affectedRows: 1 }]);

    await consumeBridgeNonce(validIdentity(), database);

    const [, parameters] = database.execute.mock.calls[0];

    expect(parameters[1]).toBe(1800000030);
    expect(parameters[3]).toBe(1800000030);
  });

  test("Preserves supplied identity metadata", async () => {
    database.execute.mockResolvedValue([{ affectedRows: 1 }]);

    const identity = Object.freeze(validIdentity());
    const original = { ...identity };

    await consumeBridgeNonce(identity, database);

    expect(identity).toEqual(original);
  });

  // Replay rejection and database failures.

  test("Rejects duplicate nonce consumption", async () => {
    database.execute.mockRejectedValue(
      Object.assign(new Error("Duplicate entry"), {
        code: "ER_DUP_ENTRY",
        errno: 1062,
      }),
    );

    const result = await consumeBridgeNonce(validIdentity(), database);

    expect(result).toBe(false);
    expect(database.execute).toHaveBeenCalledTimes(1);
  });

  test("Rejects requests outside the database validity window", async () => {
    database.execute.mockResolvedValue([{ affectedRows: 0 }]);

    const result = await consumeBridgeNonce(validIdentity(), database);

    expect(result).toBe(false);
  });

  test("Rejects unexpected affected row counts", async () => {
    database.execute.mockResolvedValue([{ affectedRows: 2 }]);

    const result = await consumeBridgeNonce(validIdentity(), database);

    expect(result).toBe(false);
  });

  test("Propagates unexpected database failures", async () => {
    const failure = new Error("Database unavailable");

    database.execute.mockRejectedValue(failure);

    await expect(consumeBridgeNonce(validIdentity(), database)).rejects.toBe(
      failure,
    );

    expect(database.execute).toHaveBeenCalledTimes(1);
  });

  test("Does not suppress unrelated MySQL errors", async () => {
    const failure = Object.assign(new Error("Table unavailable"), {
      code: "ER_NO_SUCH_TABLE",
      errno: 1146,
    });

    database.execute.mockRejectedValue(failure);

    await expect(consumeBridgeNonce(validIdentity(), database)).rejects.toBe(
      failure,
    );
  });

  test("Requires matching duplicate error code and number", async () => {
    const failure = Object.assign(new Error("Unexpected failure"), {
      code: "ER_DUP_ENTRY",
      errno: 9999,
    });

    database.execute.mockRejectedValue(failure);

    await expect(consumeBridgeNonce(validIdentity(), database)).rejects.toBe(
      failure,
    );
  });

  // Nonce validation.

  test.each([
    ["missing", undefined],
    ["null", null],
    ["empty", ""],
    ["short", "a".repeat(31)],
    ["long", "a".repeat(33)],
    ["uppercase", "A".repeat(32)],
    ["non-hexadecimal", "z".repeat(32)],
    ["whitespace", " ".repeat(32)],
    ["trailing newline", `${"a".repeat(32)}\n`],
    ["integer", 123],
    ["boolean", true],
    ["array", ["a".repeat(32)]],
    ["object", {}],
  ])("Rejects %s nonces before database access", async (_, nonce) => {
    const identity = {
      ...validIdentity(),
      nonce,
    };

    await expect(consumeBridgeNonce(identity, database)).rejects.toThrow(
      "Invalid authentication bridge nonce.",
    );

    expect(database.execute).not.toHaveBeenCalled();
  });

  // Timestamp validation.

  test.each([
    ["missing", undefined],
    ["null", null],
    ["zero", 0],
    ["negative", -1],
    ["decimal", 1800000000.5],
    ["numeric string", "1800000000"],
    ["boolean", true],
    ["NaN", NaN],
    ["infinity", Infinity],
    ["unsafe integer", Number.MAX_SAFE_INTEGER + 1],
    ["expiration overflow", Number.MAX_SAFE_INTEGER],
    ["array", []],
    ["object", {}],
  ])("Rejects %s timestamps before database access", async (_, timestamp) => {
    const identity = {
      ...validIdentity(),
      timestamp,
    };

    await expect(consumeBridgeNonce(identity, database)).rejects.toThrow(
      "Invalid authentication bridge timestamp.",
    );

    expect(database.execute).not.toHaveBeenCalled();
  });

  // Expired nonce cleanup.

  test("Returns the number of expired records removed", async () => {
    database.execute.mockResolvedValue([{ affectedRows: 25 }]);

    const result = await cleanupExpiredBridgeNonces(database);

    expect(result).toBe(25);
    expect(database.execute).toHaveBeenCalledTimes(1);
  });

  test("Handles cleanup when no expired records exist", async () => {
    database.execute.mockResolvedValue([{ affectedRows: 0 }]);

    const result = await cleanupExpiredBridgeNonces(database);

    expect(result).toBe(0);
  });

  test("Preserves the final permitted signature validity second", async () => {
    database.execute.mockResolvedValue([{ affectedRows: 0 }]);

    await cleanupExpiredBridgeNonces(database);

    const [sql] = database.execute.mock.calls[0];

    expect(sql).toContain("expires_at < UNIX_TIMESTAMP()");
    expect(sql).not.toContain("expires_at <= UNIX_TIMESTAMP()");
  });

  test("Limits cleanup to bounded expiration batches", async () => {
    database.execute.mockResolvedValue([{ affectedRows: 1000 }]);

    await cleanupExpiredBridgeNonces(database);

    const [sql] = database.execute.mock.calls[0];

    expect(sql).toContain("DELETE FROM auth_bridge_nonces");
    expect(sql).toContain("ORDER BY expires_at ASC");
    expect(sql).toContain("LIMIT 1000");
  });

  test("Propagates cleanup database failures", async () => {
    const failure = new Error("Cleanup failed");

    database.execute.mockRejectedValue(failure);

    await expect(cleanupExpiredBridgeNonces(database)).rejects.toBe(failure);
  });
});
