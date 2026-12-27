require("dotenv").config();

const app = require("./app");

const {
  startBridgeCleanup,
  stopBridgeCleanup,
} = require("./middleware/authBridgeCleanup");

const PORT = process.env.WEB_SERVER_PORT || 3000;

// Validate bridge configuration and schedule expired nonce cleanup.
const cleanupTimer = startBridgeCleanup();

const server = app.listen(PORT, () => {
  console.log(`Server running on port ${PORT}`);
});

// Release the cleanup timer when the HTTP server closes.
server.on("close", () => {
  stopBridgeCleanup(cleanupTimer);
});
