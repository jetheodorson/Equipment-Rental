const { createHash, createHmac } = require("node:crypto");

const {
  verifyBridgeRequest,
  MAX_REQUEST_AGE_SECONDS,
} = require("../middleware/authBridgeVerifier");

describe("Express authentication bridge signature verification", () => {
  const timestamp = 1800000000;

  const environment = {
    AUTH_BRIDGE_ENABLED: "true",
    AUTH_BRIDGE_SECRET: "ab".repeat(32),
    SESSION_SECRET: "ef".repeat(32),
  };

  /**
   * Freeze time to match the shared Laravel signing fixture.
   */
  beforeEach(() => {
    jest.spyOn(Date, "now").mockReturnValue(timestamp * 1000);
  });

  afterEach(() => {
    jest.restoreAllMocks();
  });

  /**
   * Shared signing fixture independently verified using PHP and Node.js.
   */
  function validRequest() {
    return {
      method: "GET",
      originalUrl: "/equipment",
      rawBody: Buffer.alloc(0),
      headers: {
        "x-bridge-version": "v1",
        "x-bridge-user-id": "42",
        "x-bridge-timestamp": String(timestamp),
        "x-bridge-nonce": "cd".repeat(16),
        "x-bridge-signature":
          "9150df4e5fd1fbd2c8064792da4d30bd650823395a50698f390c53e9dc71b2a5",
      },
    };
  }

  /**
   * Generate signatures for additional valid request scenarios.
   */
  function signRequest(request) {
    const bodyHash = createHash("sha256").update(request.rawBody).digest("hex");

    const payload = [
      "equipment-rental-bridge-v1",
      request.method,
      request.originalUrl,
      request.headers["x-bridge-user-id"],
      request.headers["x-bridge-timestamp"],
      request.headers["x-bridge-nonce"],
      bodyHash,
    ].join("\n");

    request.headers["x-bridge-signature"] = createHmac(
      "sha256",
      Buffer.from(environment.AUTH_BRIDGE_SECRET, "hex"),
    )
      .update(payload, "utf8")
      .digest("hex");

    return request;
  }

  // Shared Laravel signing compatibility.

  test("Accepts the independently verified Laravel signature", () => {
    const result = verifyBridgeRequest(validRequest(), environment);

    expect(result).toEqual({
      userId: 42,
      timestamp,
      nonce: "cd".repeat(16),
    });
  });

  test("Returns immutable verified identity metadata", () => {
    const result = verifyBridgeRequest(validRequest(), environment);

    expect(Object.isFrozen(result)).toBe(true);
  });

  test("Returns only approved identity metadata", () => {
    const result = verifyBridgeRequest(validRequest(), environment);

    expect(Object.keys(result).sort()).toEqual([
      "nonce",
      "timestamp",
      "userId",
    ]);

    expect(result).not.toHaveProperty("role");
    expect(result).not.toHaveProperty("secret");
    expect(result).not.toHaveProperty("signature");
  });

  test("Ignores untrusted role headers", () => {
    const request = validRequest();

    request.headers["x-bridge-role"] = "department_lead";

    const result = verifyBridgeRequest(request, environment);

    expect(result.userId).toBe(42);
    expect(result).not.toHaveProperty("role");
  });

  // Configuration enforcement.

  test("Rejects requests when the bridge is disabled", () => {
    const result = verifyBridgeRequest(validRequest(), {
      AUTH_BRIDGE_ENABLED: "false",
    });

    expect(result).toBeNull();
  });

  test("Rejects requests when bridge configuration is missing", () => {
    expect(verifyBridgeRequest(validRequest(), {})).toBeNull();
  });

  test("Rejects invalid bridge configuration", () => {
    expect(() =>
      verifyBridgeRequest(validRequest(), {
        ...environment,
        AUTH_BRIDGE_SECRET: "invalid",
      }),
    ).toThrow("Invalid authentication bridge secret.");
  });

  test("Rejects signatures generated with a different secret", () => {
    const result = verifyBridgeRequest(validRequest(), {
      ...environment,
      AUTH_BRIDGE_SECRET: "12".repeat(32),
    });

    expect(result).toBeNull();
  });

  // Required authentication headers.

  test.each([
    "x-bridge-version",
    "x-bridge-user-id",
    "x-bridge-timestamp",
    "x-bridge-nonce",
    "x-bridge-signature",
  ])("Rejects missing %s header", (header) => {
    const request = validRequest();

    delete request.headers[header];

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  test("Rejects missing request headers", () => {
    const request = validRequest();

    delete request.headers;

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  test.each(["v2", "V1", "1", "", " v1 ", null])(
    "Rejects unsupported protocol version %p",
    (version) => {
      const request = validRequest();

      request.headers["x-bridge-version"] = version;

      expect(verifyBridgeRequest(request, environment)).toBeNull();
    },
  );

  // Supported HTTP methods.

  test.each(["GET", "POST", "PUT", "PATCH", "DELETE"])(
    "Accepts correctly signed %s requests",
    (method) => {
      const request = validRequest();

      request.method = method;

      signRequest(request);

      expect(verifyBridgeRequest(request, environment)).toEqual({
        userId: 42,
        timestamp,
        nonce: "cd".repeat(16),
      });
    },
  );

  test.each([
    "HEAD",
    "OPTIONS",
    "TRACE",
    "CONNECT",
    "get",
    "Post",
    "",
    " GET ",
  ])("Rejects unsupported HTTP method %p", (method) => {
    const request = validRequest();

    request.method = method;

    signRequest(request);

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  // Request target validation.

  test.each([
    ["empty", ""],
    ["missing leading slash", "equipment"],
    ["absolute URL", "https://example.com/equipment"],
    ["protocol-relative URL", "//example.com/equipment"],
    ["backslash", "/equipment\\history"],
    ["fragment", "/equipment#history"],
    ["space", "/equipment history"],
    ["newline", "/equipment\n"],
    ["carriage return", "/equipment\r"],
    ["tab", "/equipment\t"],
    ["null byte", "/equipment\0"],
    ["delete character", "/equipment\x7f"],
  ])("Rejects %s request targets", (_, target) => {
    const request = validRequest();

    request.originalUrl = target;

    signRequest(request);

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  // User identity validation.

  test.each([
    ["zero", "0"],
    ["negative", "-1"],
    ["decimal", "42.5"],
    ["leading zeros", "042"],
    ["empty", ""],
    ["whitespace", " 42 "],
    ["non-numeric", "borrower"],
    ["integer", 42],
    ["null", null],
    ["unsafe integer", "9007199254740992"],
    ["array", ["42"]],
  ])("Rejects %s user identifiers", (_, userId) => {
    const request = validRequest();

    request.headers["x-bridge-user-id"] = userId;

    signRequest(request);

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  // Timestamp expiration and validation.

  test("Enforces the configured 30-second request lifetime", () => {
    expect(MAX_REQUEST_AGE_SECONDS).toBe(30);
  });

  test.each([0, 1, 15, 29, 30])(
    "Accepts requests that are %i seconds old",
    (age) => {
      Date.now.mockReturnValue((timestamp + age) * 1000);

      const result = verifyBridgeRequest(validRequest(), environment);

      expect(result).not.toBeNull();
    },
  );

  test.each([31, 60, 300, 3600])(
    "Rejects requests that are %i seconds old",
    (age) => {
      Date.now.mockReturnValue((timestamp + age) * 1000);

      expect(verifyBridgeRequest(validRequest(), environment)).toBeNull();
    },
  );

  test.each([1, 30, 300])(
    "Rejects requests dated %i seconds in the future",
    (offset) => {
      Date.now.mockReturnValue((timestamp - offset) * 1000);

      expect(verifyBridgeRequest(validRequest(), environment)).toBeNull();
    },
  );

  test.each([
    ["zero", "0"],
    ["negative", "-1"],
    ["decimal", "1800000000.5"],
    ["leading zero", "01800000000"],
    ["non-numeric", "invalid"],
    ["empty", ""],
    ["integer", 1800000000],
    ["unsafe integer", "9007199254740992"],
    ["null", null],
  ])("Rejects %s timestamps", (_, value) => {
    const request = validRequest();

    request.headers["x-bridge-timestamp"] = value;

    signRequest(request);

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  // Nonce validation.

  test.each([
    ["empty", ""],
    ["short", "a".repeat(31)],
    ["long", "a".repeat(33)],
    ["uppercase", "A".repeat(32)],
    ["non-hexadecimal", "z".repeat(32)],
    ["whitespace", " ".repeat(32)],
    ["trailing newline", `${"a".repeat(32)}\n`],
    ["integer", 123],
    ["null", null],
    ["array", ["a".repeat(32)]],
  ])("Rejects %s nonces", (_, nonce) => {
    const request = validRequest();

    request.headers["x-bridge-nonce"] = nonce;

    signRequest(request);

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  // Signature validation.

  test.each([
    ["empty", ""],
    ["short", "a".repeat(63)],
    ["long", "a".repeat(65)],
    ["uppercase", "A".repeat(64)],
    ["non-hexadecimal", "z".repeat(64)],
    ["whitespace", " ".repeat(64)],
    ["trailing newline", `${"a".repeat(64)}\n`],
    ["incorrect hexadecimal", "0".repeat(64)],
    ["integer", 123],
    ["null", null],
    ["array", ["a".repeat(64)]],
  ])("Rejects %s signatures", (_, signature) => {
    const request = validRequest();

    request.headers["x-bridge-signature"] = signature;

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  // Request integrity verification.

  test("Rejects modified HTTP methods", () => {
    const request = validRequest();

    request.method = "DELETE";

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  test("Rejects modified resource paths", () => {
    const request = validRequest();

    request.originalUrl = "/users";

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  test("Rejects modified query strings", () => {
    const request = validRequest();

    request.originalUrl = "/equipment?page=2";

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  test("Rejects modified authenticated user identifiers", () => {
    const request = validRequest();

    request.headers["x-bridge-user-id"] = "43";

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  test("Rejects modified timestamps within the permitted lifetime", () => {
    const request = validRequest();

    request.headers["x-bridge-timestamp"] = String(timestamp - 1);

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  test("Rejects modified nonces", () => {
    const request = validRequest();

    request.headers["x-bridge-nonce"] = "ef".repeat(16);

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  test("Rejects modified request bodies", () => {
    const request = validRequest();

    request.rawBody = Buffer.from('{"name":"Camera"}');

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  // Raw request body handling.

  test("Accepts correctly signed JSON request bodies", () => {
    const request = validRequest();

    request.method = "POST";
    request.rawBody = Buffer.from('{"name":"Camera"}');

    signRequest(request);

    expect(verifyBridgeRequest(request, environment)).not.toBeNull();
  });

  test("Rejects changes to JSON whitespace after signing", () => {
    const request = validRequest();

    request.method = "POST";
    request.rawBody = Buffer.from('{"name":"Camera"}');

    signRequest(request);

    request.rawBody = Buffer.from('{"name": "Camera"}');

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });

  test("Accepts correctly signed UTF-8 request bodies", () => {
    const request = validRequest();

    request.method = "POST";
    request.rawBody = Buffer.from('{"name":"Caméra numérique"}', "utf8");

    signRequest(request);

    expect(verifyBridgeRequest(request, environment)).not.toBeNull();
  });

  test.each([
    ["missing", undefined],
    ["null", null],
    ["string", ""],
    ["object", {}],
    ["array", []],
    ["integer", 123],
  ])("Rejects %s raw request bodies", (_, body) => {
    const request = validRequest();

    request.rawBody = body;

    expect(verifyBridgeRequest(request, environment)).toBeNull();
  });
});
