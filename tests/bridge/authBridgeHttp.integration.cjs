const { test, before, after } = require("node:test");
const assert = require("node:assert/strict");
const { randomBytes, createHash, createHmac } = require("node:crypto");
const process = require("node:process");
const request = require("supertest");
const bcrypt = require("bcrypt");

// Generate disposable credentials for this test process only.
const bridgeSecret = randomBytes(32).toString("hex");

process.env.AUTH_BRIDGE_ENABLED = "true";
process.env.AUTH_BRIDGE_SECRET = bridgeSecret;

const pool = require("../../db");
const app = require("../../app");

const createdUsers = new Set();
const createdNonces = new Set();
const createdEquipmentIds = new Set();

let isolationVerified = false;
let borrower;
let staff;
let lead;

before(async () => {
  assert.equal(process.env.NODE_ENV, "test");
  assert.equal(process.env.DB_HOST, "db_bridge_test");
  assert.equal(process.env.DB_PORT, "3306");
  assert.equal(process.env.DB_USER, "bridge_test");
  assert.equal(process.env.DB_NAME, "equipment_bridge_test");

  const [rows] = await pool.execute(
    `SELECT
       DATABASE() AS database_name,
       SUBSTRING_INDEX(CURRENT_USER(), '@', 1) AS database_user,
       @@port AS database_port`,
  );

  assert.equal(rows[0].database_name, "equipment_bridge_test");
  assert.equal(rows[0].database_user, "bridge_test");
  assert.equal(Number(rows[0].database_port), 3306);

  isolationVerified = true;

  borrower = await createUser("borrower");
  staff = await createUser("lab_staff");
  lead = await createUser("department_lead");
});

after(async () => {
  try {
    if (isolationVerified) {
      for (const nonce of createdNonces) {
        await pool.execute("DELETE FROM auth_bridge_nonces WHERE nonce = ?", [
          nonce,
        ]);
      }

      for (const id of createdEquipmentIds) {
        await pool.execute("DELETE FROM equipment WHERE id = ?", [id]);
      }

      for (const id of createdUsers) {
        await pool.execute("DELETE FROM users WHERE id = ?", [id]);
      }
    }
  } finally {
    await pool.end();
  }
});

/**
 * Create an isolated test account.
 */
async function createUser(role) {
  const email = `bridge-${randomBytes(12).toString("hex")}@example.com`;
  const password = randomBytes(24).toString("hex");

  const hash = await bcrypt.hash(password, 4);

  const [result] = await pool.execute(
    `INSERT INTO users (name, email, password_hash, role)
     VALUES (?, ?, ?, ?)`,
    ["Bridge Integration Test", email, hash, role],
  );

  createdUsers.add(result.insertId);

  return {
    id: result.insertId,
    email,
    password,
    role,
  };
}

/**
 * Create an isolated equipment record for direct Express
 * equipment management integration testing.
 */
async function createEquipment() {
  assert.equal(isolationVerified, true);

  const assetTag = `EXPRESS-${randomBytes(12).toString("hex")}`;

  const [result] = await pool.execute(
    `INSERT INTO equipment
       (name, asset_tag, description, location, status, equipment_condition)
     VALUES (?, ?, ?, ?, ?, ?)`,
    [
      "Express Integration Camera",
      assetTag,
      "Original equipment description",
      "Room 101",
      "available",
      "good",
    ],
  );

  createdEquipmentIds.add(result.insertId);

  return {
    id: result.insertId,
    assetTag,
  };
}

/**
 * Generate a signed request matching Laravel's bridge protocol.
 */
function signedHeaders(userId, target, options = {}) {
  const method = options.method ?? "GET";
  const timestamp = options.timestamp ?? Math.floor(Date.now() / 1000);
  const nonce = randomBytes(16).toString("hex");
  const body = options.body ?? "";

  createdNonces.add(nonce);

  const payload = [
    "equipment-rental-bridge-v1",
    method,
    target,
    String(userId),
    String(timestamp),
    nonce,
    createHash("sha256").update(body).digest("hex"),
  ].join("\n");

  const signature = createHmac("sha256", Buffer.from(bridgeSecret, "hex"))
    .update(payload)
    .digest("hex");

  return {
    "X-Bridge-Version": "v1",
    "X-Bridge-User-Id": String(userId),
    "X-Bridge-Timestamp": String(timestamp),
    "X-Bridge-Nonce": nonce,
    "X-Bridge-Signature": signature,
  };
}

test("Signed borrower requests authenticate through MySQL", async () => {
  const response = await request(app)
    .get("/loans/my")
    .set(signedHeaders(borrower.id, "/loans/my"));

  assert.equal(response.statusCode, 200);
  assert.deepEqual(response.body, {
    message: "You currently have no active loans.",
    loans: [],
  });
  assert.equal(response.headers["set-cookie"], undefined);
});

test("Borrowers can browse equipment", async () => {
  const response = await request(app)
    .get("/equipment")
    .set(signedHeaders(borrower.id, "/equipment"));

  assert.equal(response.statusCode, 200);
});

test("Borrowers cannot access user management", async () => {
  const response = await request(app)
    .get("/users")
    .set(signedHeaders(borrower.id, "/users"));

  assert.equal(response.statusCode, 403);
});

test("Lab Staff can access user management", async () => {
  const response = await request(app)
    .get("/users")
    .set(signedHeaders(staff.id, "/users"));

  assert.equal(response.statusCode, 200);
});

test("Department Leads can access user management", async () => {
  const response = await request(app)
    .get("/users")
    .set(signedHeaders(lead.id, "/users"));

  assert.equal(response.statusCode, 200);
});

test("Lab Staff cannot access borrower-exclusive loans", async () => {
  const response = await request(app)
    .get("/loans/my")
    .set(signedHeaders(staff.id, "/loans/my"));

  assert.equal(response.statusCode, 403);
});

test("Department Leads cannot access borrower-exclusive loans", async () => {
  const response = await request(app)
    .get("/loans/my")
    .set(signedHeaders(lead.id, "/loans/my"));

  assert.equal(response.statusCode, 403);
});

test("Invalid signatures are rejected", async () => {
  const headers = signedHeaders(borrower.id, "/loans/my");

  headers["X-Bridge-Signature"] = "0".repeat(64);

  const response = await request(app).get("/loans/my").set(headers);

  assert.equal(response.statusCode, 401);
});

test("Expired HTTP signatures are rejected", async () => {
  const headers = signedHeaders(borrower.id, "/loans/my", {
    timestamp: Math.floor(Date.now() / 1000) - 60,
  });

  const response = await request(app).get("/loans/my").set(headers);

  assert.equal(response.statusCode, 401);
});

test("Replayed HTTP requests are rejected by MySQL", async () => {
  const headers = signedHeaders(borrower.id, "/loans/my");

  const first = await request(app).get("/loans/my").set(headers);
  const second = await request(app).get("/loans/my").set(headers);

  assert.equal(first.statusCode, 200);
  assert.equal(second.statusCode, 401);

  const [rows] = await pool.execute(
    "SELECT nonce FROM auth_bridge_nonces WHERE nonce = ?",
    [headers["X-Bridge-Nonce"]],
  );

  assert.equal(rows.length, 1);
});

test("Concurrent HTTP replay permits exactly one request", async () => {
  const headers = signedHeaders(borrower.id, "/loans/my");

  const responses = await Promise.all(
    Array.from({ length: 20 }, () =>
      request(app).get("/loans/my").set(headers),
    ),
  );

  const accepted = responses.filter((response) => response.statusCode === 200);

  const rejected = responses.filter((response) => response.statusCode === 401);

  assert.equal(accepted.length, 1);
  assert.equal(rejected.length, 19);
});

test("Inactive accounts immediately lose access", async () => {
  const user = await createUser("borrower");

  await pool.execute("UPDATE users SET is_active = 0 WHERE id = ?", [user.id]);

  const response = await request(app)
    .get("/loans/my")
    .set(signedHeaders(user.id, "/loans/my"));

  assert.equal(response.statusCode, 401);
});

test("Deleted accounts immediately lose access", async () => {
  const user = await createUser("borrower");

  await pool.execute("DELETE FROM users WHERE id = ?", [user.id]);

  createdUsers.delete(user.id);

  const response = await request(app)
    .get("/loans/my")
    .set(signedHeaders(user.id, "/loans/my"));

  assert.equal(response.statusCode, 401);
});

test("Database role changes immediately restrict access", async () => {
  const user = await createUser("lab_staff");

  const first = await request(app)
    .get("/users")
    .set(signedHeaders(user.id, "/users"));

  assert.equal(first.statusCode, 200);

  await pool.execute("UPDATE users SET role = 'borrower' WHERE id = ?", [
    user.id,
  ]);

  const second = await request(app)
    .get("/users")
    .set(signedHeaders(user.id, "/users"));

  assert.equal(second.statusCode, 403);
});

test("Forged role headers cannot elevate privileges", async () => {
  const response = await request(app)
    .get("/users")
    .set(signedHeaders(borrower.id, "/users"))
    .set("X-Bridge-Role", "department_lead");

  assert.equal(response.statusCode, 403);
});

test("Invalid bridge requests cannot reuse Express sessions", async () => {
  const agent = request.agent(app);

  const login = await agent.post("/login").send({
    email: staff.email,
    password: staff.password,
  });

  assert.equal(login.statusCode, 200);

  const legacy = await agent.get("/users");

  assert.equal(legacy.statusCode, 200);

  const headers = signedHeaders(staff.id, "/users");

  headers["X-Bridge-Signature"] = "0".repeat(64);

  const rejected = await agent.get("/users").set(headers);

  assert.equal(rejected.statusCode, 401);

  const preserved = await agent.get("/users");

  assert.equal(preserved.statusCode, 200);

  await agent.post("/logout").expect(200);
});

/**
 * Verify direct Express equipment management preserves independently
 * committed equipment status and condition changes for both staff roles.
 */
for (const role of ["lab_staff", "department_lead"]) {
  test(`${role} equipment updates preserve independently committed changes`, async () => {
    const user = role === "lab_staff" ? staff : lead;
    const agent = request.agent(app);

    const login = await agent.post("/login").send({
      email: user.email,
      password: user.password,
    });

    assert.equal(login.statusCode, 200);

    try {
      const equipment = await createEquipment();

      const scenarios = [
        {
          description: "Preserve both attributes",
          flags: {
            preserve_status: true,
            preserve_condition: true,
          },
          expectedStatus: "maintenance",
          expectedCondition: "damaged",
        },
        {
          description: "Preserve status only",
          flags: {
            preserve_status: true,
            preserve_condition: false,
          },
          expectedStatus: "maintenance",
          expectedCondition: "good",
        },
        {
          description: "Preserve condition only",
          flags: {
            preserve_status: false,
            preserve_condition: true,
          },
          expectedStatus: "available",
          expectedCondition: "damaged",
        },
        {
          description: "Explicitly modify both attributes",
          flags: {
            preserve_status: false,
            preserve_condition: false,
          },
          expectedStatus: "available",
          expectedCondition: "good",
        },
        {
          description: "Preserve legacy behavior with omitted flags",
          flags: {},
          expectedStatus: "available",
          expectedCondition: "good",
        },
      ];

      for (const scenario of scenarios) {
        // Simulate equipment values captured when the edit form opened.
        const payload = {
          name: "Updated Express Integration Camera",
          asset_tag: equipment.assetTag,
          description: scenario.description,
          location: "Room 305",
          status: "available",
          equipment_condition: "good",
          ...scenario.flags,
        };

        // Simulate an equipment return committed after the form opened.
        await pool.execute(
          `UPDATE equipment
           SET status = ?, equipment_condition = ?, location = ?
           WHERE id = ?`,
          ["maintenance", "damaged", "Room 101", equipment.id],
        );

        const response = await agent
          .put(`/equipment/${equipment.id}`)
          .send(payload);

        assert.equal(response.statusCode, 200, scenario.description);

        assert.deepEqual(response.body, {
          message: "Equipment updated successfully",
        });

        // Verify the actual MySQL record after the Express update.
        const [rows] = await pool.execute(
          `SELECT id, name, asset_tag, description, location,
                  status, equipment_condition
           FROM equipment
           WHERE id = ?`,
          [equipment.id],
        );

        assert.equal(rows.length, 1);

        assert.equal(rows[0].id, equipment.id);
        assert.equal(rows[0].asset_tag, equipment.assetTag);
        assert.equal(rows[0].name, payload.name);
        assert.equal(rows[0].description, scenario.description);
        assert.equal(rows[0].location, "Room 305");

        assert.equal(
          rows[0].status,
          scenario.expectedStatus,
          scenario.description,
        );

        assert.equal(
          rows[0].equipment_condition,
          scenario.expectedCondition,
          scenario.description,
        );
      }
    } finally {
      await agent.post("/logout").expect(200);
    }
  });
}
