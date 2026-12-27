const pool = require("../db");

const { ROLES } = require("./auth");
const { verifyBridgeRequest } = require("./authBridgeVerifier");
const { consumeBridgeNonce } = require("./authBridgeNonceStore");

const VALID_ROLES = Object.values(ROLES);

/**
 * Authenticate requests forwarded by the Laravel backend.
 *
 * Signature verification, replay prevention, and database-backed
 * account verification must all succeed before granting access.
 */
async function authenticateBridge(req, res, next) {
  try {
    // Reject requests without verified raw request body handling.
    if (!req.isBridgeRequest || !Buffer.isBuffer(req.rawBody)) {
      return res.status(401).json({
        error: "Authentication required",
      });
    }

    // Reject compressed bridge requests.
    const encoding = req.headers["content-encoding"];

    if (encoding !== undefined && encoding !== "identity") {
      return res.status(415).json({
        error: "Unsupported content encoding",
      });
    }

    // Require JSON for requests containing a body.
    if (req.rawBody.length > 0 && !req.is("application/json")) {
      return res.status(415).json({
        error: "Unsupported content type",
      });
    }

    // Verify signature, request integrity, and timestamp.
    const identity = verifyBridgeRequest(req);

    if (!identity) {
      return res.status(401).json({
        error: "Authentication required",
      });
    }

    // Atomically reject previously consumed authentication requests.
    const consumed = await consumeBridgeNonce(identity);

    if (!consumed) {
      return res.status(401).json({
        error: "Authentication required",
      });
    }

    // Retrieve current account status and role directly from MySQL.
    const [rows] = await pool.execute(
      "SELECT role, is_active FROM users WHERE id = ?",
      [identity.userId],
    );

    const user = rows[0];

    // Reject deleted and inactive accounts.
    if (!user || !user.is_active) {
      return res.status(401).json({
        error: "Authentication required",
      });
    }

    // Reject unsupported database roles.
    if (!VALID_ROLES.includes(user.role)) {
      return res.status(403).json({
        error: "Unrecognized role",
      });
    }

    // Preserve the existing Express authorization contract.
    req.user = {
      id: identity.userId,
      role: user.role,
    };
  } catch {
    // Never expose credentials, signatures, or database errors.
    console.error("Authentication bridge verification failed.");

    return res.status(503).json({
      error: "Authentication service unavailable",
    });
  }

  return next();
}

module.exports = { authenticateBridge };
