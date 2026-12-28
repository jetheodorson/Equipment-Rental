const express = require("express");
const pool = require("./db");

const cors = require("cors");
const bcrypt = require("bcrypt");

const session = require("express-session");
const SQLiteStore = require("connect-sqlite3")(session);

const sessionSecret = process.env.SESSION_SECRET;

if (!sessionSecret?.trim()) {
  throw new Error("SESSION_SECRET environment variable must be set");
}

const app = express();

const secureCookies = process.env.SECURE_COOKIES === "true";

if (secureCookies) {
  app.set("trust proxy", 1);
}

// Allow requests from your React frontend
app.use(
  cors({
    origin: "http://localhost:5173",
    credentials: true,
    methods: ["GET", "POST", "PUT", "DELETE", "PATCH", "OPTIONS"],
    allowedHeaders: ["Content-Type", "Authorization"],
  }),
);

/**
 * Identify authentication bridge requests before body parsing
 * and Express session initialization.
 */
app.use((req, res, next) => {
  req.isBridgeRequest = Object.keys(req.headers).some((header) =>
    header.startsWith("x-bridge-"),
  );

  if (!req.isBridgeRequest) {
    return next();
  }

  // Reject compressed request bodies before automatic decompression.
  const encoding = req.headers["content-encoding"];

  if (encoding !== undefined && encoding !== "identity") {
    return res.status(415).json({
      error: "Unsupported content encoding",
    });
  }

  const hasBody =
    req.headers["transfer-encoding"] !== undefined ||
    (req.headers["content-length"] !== undefined &&
      req.headers["content-length"] !== "0");

  // Only accept JSON payloads for authenticated bridge requests.
  if (hasBody && !req.is("application/json")) {
    return res.status(415).json({
      error: "Unsupported content type",
    });
  }

  // Bodyless requests use the empty payload signature.
  if (!hasBody) {
    req.rawBody = Buffer.alloc(0);
  }

  return next();
});

/**
 * Preserve the exact JSON request bytes for authentication bridge
 * signature verification before Express parses the request body.
 */
app.use(
  express.json({
    verify(req, res, buffer) {
      if (req.isBridgeRequest) {
        req.rawBody = Buffer.from(buffer);
      }
    },
  }),
);

// Middleware to parse form data
app.use(express.urlencoded({ extended: true }));

const { authenticateBridge } = require("./middleware/authBridge");
const { verifyBridgeRequest } = require("./middleware/authBridgeVerifier");
const { rateLimit, ipKeyGenerator } = require("express-rate-limit");

const equipmentRouter = require("./routes/equipment");
const loansRouter = require("./routes/loans");
const usersRouter = require("./routes/users");

/**
 * Dedicated workspace for Laravel-authenticated resource requests.
 *
 * Reuse existing resource routers and authorization requirements
 * without creating or restoring an Express session.
 */
const bridgeRouter = express.Router();

/**
 * Limit bridge requests before nonce consumption and database access.
 *
 * Verified requests are limited independently by signed user identity
 * because Laravel forwards requests through a shared network address.
 * Unverified requests are limited by their connecting IP address.
 */
const bridgeRateLimiter = rateLimit({
  windowMs: 60 * 1000,
  limit: 120,
  standardHeaders: "draft-8",
  legacyHeaders: false,
  passOnStoreError: false,

  keyGenerator: (req) => {
    try {
      const identity = verifyBridgeRequest(req);

      if (identity) {
        return `bridge-user:${identity.userId}`;
      }
    } catch {
      // Authentication middleware handles configuration failures.
    }

    return `bridge-ip:${ipKeyGenerator(req.socket.remoteAddress)}`;
  },

  message: {
    error: "Too many requests. Please try again later.",
  },
});

bridgeRouter.use(
  "/equipment",
  bridgeRateLimiter,
  authenticateBridge,
  equipmentRouter,
);

bridgeRouter.use("/users", bridgeRateLimiter, authenticateBridge, usersRouter);

bridgeRouter.use("/loans", bridgeRateLimiter, authenticateBridge, loansRouter);

/**
 * Prevent bridge requests from reaching unrelated endpoints
 * or falling through to legacy Express session authentication.
 */
bridgeRouter.use((req, res) => {
  return res.status(404).json({
    error: "Resource not found",
  });
});

/**
 * Dispatch bridge requests independently of Express sessions.
 * Preserve existing authentication behavior for ordinary requests.
 */
app.use((req, res, next) => {
  if (req.isBridgeRequest) {
    return bridgeRouter(req, res, next);
  }

  return next();
});

// lightweight local file based database to store sessions
// The browser stores only the session ID in its cookie,
// not the user's password. Express uses that ID to retrieve session
//  information from SQLite.
app.use(
  session({
    store: new SQLiteStore({
      db: "sessions.sqlite",
      dir: "./",
    }),

    name: "equipment.sid",

    secret: sessionSecret,

    resave: false,

    saveUninitialized: false,

    cookie: {
      httpOnly: true,
      secure: secureCookies, // true with HTTPS in production
      sameSite: "lax",
      maxAge: 1000 * 60 * 60 * 24,
    },
  }),
);

const { authenticate } = require("./middleware/auth");

// Register authenticated resource routers.
app.use("/equipment", authenticate, equipmentRouter);
app.use("/users", authenticate, usersRouter);
app.use("/loans", authenticate, loansRouter);

app.get("/", (req, res) => {
  res.send("Equipment Checkout API");
});

app.get("/health", async (req, res) => {
  try {
    await pool.query("SELECT 1");
    // Are you there and able to execute a query? (SELECT 1)

    res.status(200).json({
      app: "up",
      database: "up",
    });
  } catch (error) {
    console.error(error);

    res.status(500).json({
      app: "up",
      database: "down",
    });
  }
});
app.post("/login", async (req, res, next) => {
  try {
    const { email, password } = req.body;

    if (
      typeof email !== "string" ||
      typeof password !== "string" ||
      !email ||
      !password
    ) {
      return res.status(400).json({
        error: "Email and password are required",
      });
    }

    const [rows] = await pool.execute(
      `SELECT id, name, email, password_hash,
                    role, is_active
             FROM users
             WHERE email = ?`,
      [email],
    );

    const user = rows[0];

    if (!user || !user.is_active) {
      return res.status(401).json({
        error: "Invalid email or password",
      });
    }

    // Node bcrypt expects the equivalent 2b prefix for PHP bcrypt hashes.
    // Normalize only the comparison input. Never rewrite stored credentials.
    const hash = user.password_hash.startsWith("$2y$")
      ? "$2b$" + user.password_hash.slice(4)
      : user.password_hash;
    const validPassword = await bcrypt.compare(password, hash);

    if (!validPassword) {
      return res.status(401).json({
        error: "Invalid email or password",
      });
    }

    // Generate a fresh session ID after login
    req.session.regenerate((err) => {
      if (err) return next(err);

      req.session.userId = user.id;
      req.session.role = user.role;

      req.session.save((err) => {
        if (err) return next(err);

        res.json({
          message: "Login successful",
          user: {
            id: user.id,
            name: user.name,
            email: user.email,
            role: user.role,
          },
        });
      });
    });
  } catch (error) {
    next(error);
  }
});

app.post("/logout", (req, res, next) => {
  req.session.destroy((err) => {
    if (err) return next(err);

    res.clearCookie("equipment.sid", {
      path: "/",
    });

    res.json({
      message: "Logged out successfully",
    });
  });
});

app.get("/session", async (req, res) => {
  try {
    if (!req.session.userId) {
      return res.json({
        loggedIn: false,
        user: null,
      });
    }

    const [rows] = await pool.execute(
      `SELECT id, name, email, role
             FROM users
             WHERE id = ? AND is_active = 1`,
      [req.session.userId],
    );

    if (rows.length === 0) {
      return req.session.destroy((error) => {
        if (error) {
          console.error("Failed to revoke session:", error);
          return res.status(500).json({ error: "Failed to revoke session" });
        }
        res.clearCookie("equipment.sid", { path: "/" });
        return res.json({ loggedIn: false, user: null });
      });
    }

    res.json({
      loggedIn: true,
      user: rows[0],
    });
  } catch (error) {
    console.error(error);

    res.status(500).json({
      error: "Failed to check session",
    });
  }
});

module.exports = app;
