const { randomBytes } = require("node:crypto");
const { getAuthBridgeConfig } = require("../middleware/authBridgeConfig");

describe("Express authentication bridge configuration", () => {
  /**
   * Generate isolated testing credentials without accessing
   * actual application environment variables.
   */
  function validEnvironment() {
    return {
      AUTH_BRIDGE_ENABLED: "true",
      AUTH_BRIDGE_SECRET: randomBytes(32).toString("hex"),
      SESSION_SECRET: randomBytes(32).toString("hex"),
    };
  }

  test("Bridge is disabled when configuration is missing", () => {
    const config = getAuthBridgeConfig({});

    expect(config).toEqual({
      enabled: false,
      secret: null,
    });
  });

  test("Bridge is disabled when explicitly configured as false", () => {
    const config = getAuthBridgeConfig({
      AUTH_BRIDGE_ENABLED: "false",
    });

    expect(config).toEqual({
      enabled: false,
      secret: null,
    });
  });

  test("Disabled bridge does not expose configured credentials", () => {
    const environment = validEnvironment();

    environment.AUTH_BRIDGE_ENABLED = "false";

    const config = getAuthBridgeConfig(environment);

    expect(config.enabled).toBe(false);
    expect(config.secret).toBeNull();
  });

  test("Valid configuration enables the bridge", () => {
    const environment = validEnvironment();

    const config = getAuthBridgeConfig(environment);

    expect(config.enabled).toBe(true);
    expect(config.secret).toBe(environment.AUTH_BRIDGE_SECRET);
  });

  test("Uppercase hexadecimal secrets are accepted", () => {
    const environment = validEnvironment();

    environment.AUTH_BRIDGE_SECRET =
      environment.AUTH_BRIDGE_SECRET.toUpperCase();

    const config = getAuthBridgeConfig(environment);

    expect(config.enabled).toBe(true);
    expect(config.secret).toBe(environment.AUTH_BRIDGE_SECRET);
  });

  test("Enabled configuration is immutable", () => {
    const config = getAuthBridgeConfig(validEnvironment());

    expect(Object.isFrozen(config)).toBe(true);
  });

  test("Disabled configuration is immutable", () => {
    const config = getAuthBridgeConfig({});

    expect(Object.isFrozen(config)).toBe(true);
  });

  test.each([
    ["empty string", ""],
    ["uppercase true", "TRUE"],
    ["uppercase false", "FALSE"],
    ["mixed capitalization", "True"],
    ["numeric string", "1"],
    ["zero string", "0"],
    ["unsupported value", "yes"],
    ["surrounding whitespace", " true "],
    ["boolean true", true],
    ["boolean false", false],
    ["integer", 1],
    ["array", []],
    ["object", {}],
  ])("Rejects %s enablement configuration", (_, enabled) => {
    const environment = validEnvironment();

    environment.AUTH_BRIDGE_ENABLED = enabled;

    expect(() => getAuthBridgeConfig(environment)).toThrow(
      "Invalid authentication bridge enablement configuration.",
    );
  });

  test.each([
    ["missing", undefined],
    ["null", null],
    ["empty", ""],
    ["whitespace only", " ".repeat(64)],
    ["short", "a".repeat(63)],
    ["long", "a".repeat(65)],
    ["non-hexadecimal", "z".repeat(64)],
    ["leading whitespace", ` ${"a".repeat(64)}`],
    ["trailing whitespace", `${"a".repeat(64)} `],
    ["trailing newline", `${"a".repeat(64)}\n`],
    ["integer", 12345],
    ["boolean", true],
    ["array", ["a".repeat(64)]],
    ["object", { secret: "a".repeat(64) }],
  ])("Rejects %s authentication bridge secrets", (_, secret) => {
    const environment = validEnvironment();

    environment.AUTH_BRIDGE_SECRET = secret;

    expect(() => getAuthBridgeConfig(environment)).toThrow(
      "Invalid authentication bridge secret.",
    );
  });

  test("Rejects reuse of the Express session secret", () => {
    const environment = validEnvironment();

    environment.AUTH_BRIDGE_SECRET = environment.SESSION_SECRET;

    expect(() => getAuthBridgeConfig(environment)).toThrow(
      "Authentication bridge secret must differ from the session secret.",
    );
  });

  test("Validation errors do not expose invalid credentials", () => {
    const environment = validEnvironment();

    environment.AUTH_BRIDGE_SECRET = "confidential-invalid-test-secret";

    expect(() => getAuthBridgeConfig(environment)).toThrow(
      "Invalid authentication bridge secret.",
    );

    expect(() => getAuthBridgeConfig(environment)).not.toThrow(
      environment.AUTH_BRIDGE_SECRET,
    );
  });

  test("Validation does not modify supplied environment values", () => {
    const environment = validEnvironment();
    const original = { ...environment };

    getAuthBridgeConfig(environment);

    expect(environment).toEqual(original);
  });
});
