/**
 * Validate the transitional Laravel-to-Express authentication
 * bridge configuration independently of Express sessions.
 *
 * The bridge remains disabled unless explicitly enabled.
 */
function getAuthBridgeConfig(environment = process.env) {
  const enabled = environment.AUTH_BRIDGE_ENABLED ?? "false";

  // Reject unsupported configuration values.
  if (enabled !== "true" && enabled !== "false") {
    throw new Error("Invalid authentication bridge enablement configuration.");
  }

  // Preserve existing Express behavior when the bridge is disabled.
  if (enabled === "false") {
    return Object.freeze({
      enabled: false,
      secret: null,
    });
  }

  const secret = environment.AUTH_BRIDGE_SECRET;

  // Require a dedicated 256-bit hexadecimal secret.
  if (
    typeof secret !== "string" ||
    secret.length !== 64 ||
    !/^[a-fA-F0-9]{64}$/.test(secret)
  ) {
    throw new Error("Invalid authentication bridge secret.");
  }

  // Prevent reuse of the existing Express session secret.
  if (secret === environment.SESSION_SECRET) {
    throw new Error(
      "Authentication bridge secret must differ from the session secret.",
    );
  }

  return Object.freeze({
    enabled: true,
    secret,
  });
}

module.exports = { getAuthBridgeConfig };
