const pool = require("../db");

const { MAX_REQUEST_AGE_SECONDS } = require("./authBridgeVerifier");

/**
 * Atomically consume a verified authentication bridge nonce.
 *
 * MySQL primary key uniqueness prevents concurrent requests
 * from successfully consuming the same nonce more than once.
 *
 * Only invoke this function after signature verification.
 */
async function consumeBridgeNonce(identity, database = pool) {
  const { nonce, timestamp } = identity;

  if (
    typeof nonce !== "string" ||
    nonce.length !== 32 ||
    !/^[a-f0-9]{32}$/.test(nonce)
  ) {
    throw new Error("Invalid authentication bridge nonce.");
  }

  if (
    !Number.isSafeInteger(timestamp) ||
    timestamp <= 0 ||
    !Number.isSafeInteger(timestamp + MAX_REQUEST_AGE_SECONDS)
  ) {
    throw new Error("Invalid authentication bridge timestamp.");
  }

  const expiresAt = timestamp + MAX_REQUEST_AGE_SECONDS;

  try {
    // Recheck request freshness using the database clock.
    // A single insertion avoids separate existence checks.
    const [result] = await database.execute(
      `INSERT INTO auth_bridge_nonces (nonce, expires_at)
       SELECT ?, ?
       FROM DUAL
       WHERE UNIX_TIMESTAMP() BETWEEN ? AND ?`,
      [nonce, expiresAt, timestamp, expiresAt],
    );

    return result.affectedRows === 1;
  } catch (error) {
    // A duplicate primary key indicates a previously consumed nonce.
    if (error.code === "ER_DUP_ENTRY" && error.errno === 1062) {
      return false;
    }

    // Propagate unexpected database failures to the authentication
    // middleware so resource access can be denied safely.
    throw error;
  }
}

/**
 * Remove expired authentication bridge nonces in bounded batches.
 *
 * Preserve records throughout the entire signature validity window,
 * including the final permitted second.
 */
async function cleanupExpiredBridgeNonces(database = pool) {
  const [result] = await database.execute(
    `DELETE FROM auth_bridge_nonces
     WHERE expires_at < UNIX_TIMESTAMP()
     ORDER BY expires_at ASC
     LIMIT 1000`,
  );

  return result.affectedRows;
}

module.exports = {
  consumeBridgeNonce,
  cleanupExpiredBridgeNonces,
};
