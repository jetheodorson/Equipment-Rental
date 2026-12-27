jest.mock("../middleware/authBridgeNonceStore", () => ({
  cleanupExpiredBridgeNonces: jest.fn(),
}));

const {
  cleanupExpiredBridgeNonces,
} = require("../middleware/authBridgeNonceStore");

const {
  CLEANUP_INTERVAL_MS,
  startBridgeCleanup,
  stopBridgeCleanup,
} = require("../middleware/authBridgeCleanup");

describe("Authentication bridge automatic nonce cleanup", () => {
  const environment = {
    AUTH_BRIDGE_ENABLED: "true",
    AUTH_BRIDGE_SECRET: "ab".repeat(32),
    SESSION_SECRET: "integration-test-session-secret",
  };

  beforeEach(() => {
    jest.useFakeTimers();

    cleanupExpiredBridgeNonces.mockReset();
    cleanupExpiredBridgeNonces.mockResolvedValue(0);
  });

  afterEach(() => {
    jest.clearAllTimers();
    jest.useRealTimers();
    jest.restoreAllMocks();
  });

  test("Uses a 60-second cleanup interval", () => {
    expect(CLEANUP_INTERVAL_MS).toBe(60000);
  });

  test("Disabled bridge does not schedule cleanup", () => {
    const timer = startBridgeCleanup({
      AUTH_BRIDGE_ENABLED: "false",
    });

    expect(timer).toBeNull();
    expect(jest.getTimerCount()).toBe(0);
  });

  test("Missing configuration does not schedule cleanup", () => {
    const timer = startBridgeCleanup({});

    expect(timer).toBeNull();
    expect(jest.getTimerCount()).toBe(0);
  });

  test("Invalid credentials prevent cleanup scheduling", () => {
    expect(() =>
      startBridgeCleanup({
        AUTH_BRIDGE_ENABLED: "true",
        AUTH_BRIDGE_SECRET: "invalid",
      }),
    ).toThrow("Invalid authentication bridge secret.");

    expect(jest.getTimerCount()).toBe(0);
  });

  test("Enabled bridge schedules one cleanup timer", () => {
    const timer = startBridgeCleanup(environment);

    expect(timer).not.toBeNull();
    expect(jest.getTimerCount()).toBe(1);
  });

  test("Cleanup timer does not keep Node.js running", () => {
    const timer = startBridgeCleanup(environment);

    expect(timer.hasRef()).toBe(false);
  });

  test("Cleanup does not execute immediately", () => {
    startBridgeCleanup(environment);

    expect(cleanupExpiredBridgeNonces).not.toHaveBeenCalled();
  });

  test("Cleanup waits for the complete interval", async () => {
    startBridgeCleanup(environment);

    await jest.advanceTimersByTimeAsync(CLEANUP_INTERVAL_MS - 1);

    expect(cleanupExpiredBridgeNonces).not.toHaveBeenCalled();
  });

  test("Cleanup executes after one interval", async () => {
    startBridgeCleanup(environment);

    await jest.advanceTimersByTimeAsync(CLEANUP_INTERVAL_MS);

    expect(cleanupExpiredBridgeNonces).toHaveBeenCalledTimes(1);
  });

  test("Cleanup repeats at the configured interval", async () => {
    startBridgeCleanup(environment);

    await jest.advanceTimersByTimeAsync(CLEANUP_INTERVAL_MS * 5);

    expect(cleanupExpiredBridgeNonces).toHaveBeenCalledTimes(5);
  });

  test("Cleanup prevents overlapping database operations", async () => {
    let resolveCleanup;

    cleanupExpiredBridgeNonces.mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          resolveCleanup = resolve;
        }),
    );

    startBridgeCleanup(environment);

    await jest.advanceTimersByTimeAsync(CLEANUP_INTERVAL_MS * 3);

    expect(cleanupExpiredBridgeNonces).toHaveBeenCalledTimes(1);

    resolveCleanup(1);

    await jest.advanceTimersByTimeAsync(CLEANUP_INTERVAL_MS);

    expect(cleanupExpiredBridgeNonces).toHaveBeenCalledTimes(2);
  });

  test("Cleanup failures do not terminate scheduling", async () => {
    const errorLog = jest.spyOn(console, "error").mockImplementation(() => {});

    cleanupExpiredBridgeNonces.mockRejectedValueOnce(
      new Error("Database unavailable"),
    );

    startBridgeCleanup(environment);

    await jest.advanceTimersByTimeAsync(CLEANUP_INTERVAL_MS);

    expect(errorLog).toHaveBeenCalledWith(
      "Authentication bridge nonce cleanup failed.",
    );

    await jest.advanceTimersByTimeAsync(CLEANUP_INTERVAL_MS);

    expect(cleanupExpiredBridgeNonces).toHaveBeenCalledTimes(2);
    expect(jest.getTimerCount()).toBe(1);
  });

  test("Cleanup failures do not expose sensitive information", async () => {
    const errorLog = jest.spyOn(console, "error").mockImplementation(() => {});

    cleanupExpiredBridgeNonces.mockRejectedValueOnce(
      new Error(`Sensitive database error ${environment.AUTH_BRIDGE_SECRET}`),
    );

    startBridgeCleanup(environment);

    await jest.advanceTimersByTimeAsync(CLEANUP_INTERVAL_MS);

    expect(errorLog).toHaveBeenCalledTimes(1);

    expect(JSON.stringify(errorLog.mock.calls)).not.toContain(
      environment.AUTH_BRIDGE_SECRET,
    );

    expect(JSON.stringify(errorLog.mock.calls)).not.toContain(
      "Sensitive database error",
    );
  });

  test("Stopping cleanup removes the scheduled timer", () => {
    const timer = startBridgeCleanup(environment);

    stopBridgeCleanup(timer);

    expect(jest.getTimerCount()).toBe(0);
  });

  test("Stopped cleanup does not perform additional operations", async () => {
    const timer = startBridgeCleanup(environment);

    await jest.advanceTimersByTimeAsync(CLEANUP_INTERVAL_MS);

    stopBridgeCleanup(timer);

    await jest.advanceTimersByTimeAsync(CLEANUP_INTERVAL_MS * 3);

    expect(cleanupExpiredBridgeNonces).toHaveBeenCalledTimes(1);
  });

  test("Stopping a disabled cleanup timer is safe", () => {
    expect(() => stopBridgeCleanup(null)).not.toThrow();

    expect(jest.getTimerCount()).toBe(0);
  });

  test("Repeated cleanup shutdown is safe", () => {
    const timer = startBridgeCleanup(environment);

    stopBridgeCleanup(timer);
    stopBridgeCleanup(timer);

    expect(jest.getTimerCount()).toBe(0);
  });
});
