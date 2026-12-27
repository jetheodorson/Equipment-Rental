const { createHash, createHmac, timingSafeEqual } = require("node:crypto");

const { getAuthBridgeConfig } = require("./authBridgeConfig");

const BRIDGE_VERSION = "v1";
const BRIDGE_PROTOCOL = "equipment-rental-bridge-v1";
const MAX_REQUEST_AGE_SECONDS = 30;

const ALLOWED_METHODS = new Set(["GET", "POST", "PUT", "PATCH", "DELETE"]);

/**
 * Validate a positive integer represented as a canonical string.
 */
function isPositiveInteger(value) {
  return (
    typeof value === "string" &&
    /^[1-9][0-9]*$/.test(value) &&
    Number.isSafeInteger(Number(value))
  );
}

/**
 * Validate the original request target before signature verification.
 */
function isValidTarget(target) {
  if (
    typeof target !== "string" ||
    !target.startsWith("/") ||
    target.startsWith("//") ||
    target.includes("\\") ||
    target.includes("#")
  ) {
    return false;
  }

  // Reject ASCII control characters, spaces, and DEL.
  for (const character of target) {
    const code = character.charCodeAt(0);

    if (code <= 32 || code === 127) {
      return false;
    }
  }

  return true;
}

/**
 * Verify a Laravel authentication bridge request.
 *
 * Returns verified identity metadata only after successful
 * configuration, request, timestamp, and signature validation.
 *
 * Nonce consumption and database account verification are
 * performed separately before granting resource access.
 */
function verifyBridgeRequest(request, environment = process.env) {
  const config = getAuthBridgeConfig(environment);

  if (!config.enabled) {
    return null;
  }

  const { method, originalUrl, headers, rawBody } = request;

  if (
    !ALLOWED_METHODS.has(method) ||
    !isValidTarget(originalUrl) ||
    !headers ||
    !Buffer.isBuffer(rawBody)
  ) {
    return null;
  }

  const version = headers["x-bridge-version"];
  const userId = headers["x-bridge-user-id"];
  const timestamp = headers["x-bridge-timestamp"];
  const nonce = headers["x-bridge-nonce"];
  const signature = headers["x-bridge-signature"];

  // Require the supported protocol version.
  if (version !== BRIDGE_VERSION) {
    return null;
  }

  // Reject invalid or noncanonical identity and timestamp values.
  if (!isPositiveInteger(userId) || !isPositiveInteger(timestamp)) {
    return null;
  }

  // Require a lowercase, 128-bit hexadecimal nonce.
  if (
    typeof nonce !== "string" ||
    nonce.length !== 32 ||
    !/^[a-f0-9]{32}$/.test(nonce)
  ) {
    return null;
  }

  // Require an exact HMAC-SHA256 hexadecimal signature.
  if (
    typeof signature !== "string" ||
    signature.length !== 64 ||
    !/^[a-f0-9]{64}$/.test(signature)
  ) {
    return null;
  }

  const currentTimestamp = Math.floor(Date.now() / 1000);
  const requestAge = currentTimestamp - Number(timestamp);

  // Reject expired requests and timestamps from the future.
  if (requestAge < 0 || requestAge > MAX_REQUEST_AGE_SECONDS) {
    return null;
  }

  // Hash the exact request bytes received from Laravel.
  const bodyHash = createHash("sha256").update(rawBody).digest("hex");

  // Match Laravel's canonical signing representation exactly.
  const payload = [
    BRIDGE_PROTOCOL,
    method,
    originalUrl,
    userId,
    timestamp,
    nonce,
    bodyHash,
  ].join("\n");

  const expectedSignature = createHmac(
    "sha256",
    Buffer.from(config.secret, "hex"),
  )
    .update(payload, "utf8")
    .digest();

  const receivedSignature = Buffer.from(signature, "hex");

  // Compare equal-length binary signatures in constant time.
  if (
    receivedSignature.length !== expectedSignature.length ||
    !timingSafeEqual(receivedSignature, expectedSignature)
  ) {
    return null;
  }

  return Object.freeze({
    userId: Number(userId),
    timestamp: Number(timestamp),
    nonce,
  });
}

module.exports = {
  verifyBridgeRequest,
  MAX_REQUEST_AGE_SECONDS,
};
