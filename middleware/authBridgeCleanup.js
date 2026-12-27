const { getAuthBridgeConfig } = require("./authBridgeConfig");
const { cleanupExpiredBridgeNonces } = require("./authBridgeNonceStore");

const CLEANUP_INTERVAL_MS = 60_000;

/**
 * Schedule bounded cleanup of expired authentication bridge nonces.
 *
 * Prevent overlapping cleanup operations and preserve application
 * availability when temporary database failures occur.
 */
function startBridgeCleanup(environment = process.env) {
  const configuration = getAuthBridgeConfig(environment);

  if (!configuration.enabled) {
    return null;
  }

  let running = false;

  const timer = setInterval(async () => {
    if (running) {
      return;
    }

    running = true;

    try {
      await cleanupExpiredBridgeNonces();
    } catch {
      console.error("Authentication bridge nonce cleanup failed.");
    } finally {
      running = false;
    }
  }, CLEANUP_INTERVAL_MS);

  // Allow Node.js to exit when no other active work remains.
  timer.unref();

  return timer;
}

/**
 * Stop scheduled cleanup when the HTTP server closes.
 */
function stopBridgeCleanup(timer) {
  if (timer) {
    clearInterval(timer);
  }
}

module.exports = {
  CLEANUP_INTERVAL_MS,
  startBridgeCleanup,
  stopBridgeCleanup,
};
