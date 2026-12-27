// Mock the database before importing app.js
jest.mock("../db", () => ({
  execute: jest.fn(),
  query: jest.fn(),
  end: jest.fn(),
}));

const request = require("supertest");
const bcrypt = require("bcrypt");
const app = require("../app");
const pool = require("../db");

describe("Equipment Management CRUD Tests", () => {
  let equipmentId;
  let nextId = 1;

  // Simulated equipment database
  let mockEquipment = [];

  // Simulated users database
  let mockUsers = [];

  // Maintain authenticated session
  const agent = request.agent(app);

  const assetTag = "JEST-EQUIP-001";

  beforeAll(async () => {
    // Create mock admin account
    const passwordHash = await bcrypt.hash("password", 10);

    mockUsers = [
      {
        id: 1,
        name: "Test Admin",
        email: "admin@example.com",
        password_hash: passwordHash,
        role: "department_lead",
        is_active: 1,
      },
    ];

    // Simulate MySQL database operations
    pool.execute.mockImplementation(async (sql, params = []) => {
      const normalized = sql.replace(/\s+/g, " ").trim().toUpperCase();

      // SELECT user for login
      if (
        normalized.startsWith("SELECT") &&
        normalized.includes("FROM USERS") &&
        normalized.includes("WHERE EMAIL = ?")
      ) {
        const user = mockUsers.find((u) => u.email === params[0]);

        return [user ? [{ ...user }] : [], []];
      }

      if (normalized === "SELECT ROLE, IS_ACTIVE FROM USERS WHERE ID = ?") {
        const user = mockUsers.find((u) => u.id === Number(params[0]));
        return [user ? [{ ...user }] : [], []];
      }

      // INSERT equipment
      if (normalized.startsWith("INSERT INTO EQUIPMENT")) {
        // Match the equipment API's INSERT parameter order.
        const [
          name,
          asset_tag,
          description,
          location,
          status,
          equipment_condition,
        ] = params;

        // Check duplicate asset tag
        if (mockEquipment.some((item) => item.asset_tag === asset_tag)) {
          const error = new Error("Duplicate entry");
          error.code = "ER_DUP_ENTRY";
          throw error;
        }

        const newEquipment = {
          id: nextId++,
          name,
          asset_tag,
          description,
          location,
          status,
          equipment_condition,
        };

        mockEquipment.push(newEquipment);

        return [
          {
            insertId: newEquipment.id,
            affectedRows: 1,
          },
          [],
        ];
      }

      // SELECT equipment by asset tag
      if (
        normalized.startsWith("SELECT") &&
        normalized.includes("FROM EQUIPMENT") &&
        normalized.includes("WHERE ASSET_TAG = ?")
      ) {
        const equipment = mockEquipment.find(
          (item) => item.asset_tag === params[0],
        );

        return [equipment ? [{ ...equipment }] : [], []];
      }

      // SELECT equipment by ID
      if (
        normalized.startsWith("SELECT") &&
        normalized.includes("FROM EQUIPMENT") &&
        normalized.includes("WHERE ID = ?")
      ) {
        const equipment = mockEquipment.find(
          (item) => item.id === Number(params[0]),
        );

        return [equipment ? [{ ...equipment }] : [], []];
      }

      // SELECT all equipment
      if (
        normalized.startsWith("SELECT") &&
        normalized.includes("FROM EQUIPMENT") &&
        !normalized.includes("WHERE")
      ) {
        return [mockEquipment.map((item) => ({ ...item })), []];
      }

      // UPDATE equipment
      if (normalized.startsWith("UPDATE EQUIPMENT")) {
        const id = Number(params[params.length - 1]);

        const equipment = mockEquipment.find((item) => item.id === id);

        if (!equipment) {
          return [{ affectedRows: 0 }, []];
        }

        // Match the equipment API's UPDATE parameter order.
        equipment.name = params[0];
        equipment.asset_tag = params[1];
        equipment.description = params[2];
        equipment.location = params[3];
        // Match SQL COALESCE behavior for independently preserved
        // equipment status and physical condition.
        equipment.status = params[4] ?? equipment.status;
        equipment.equipment_condition =
          params[5] ?? equipment.equipment_condition;

        return [{ affectedRows: 1 }, []];
      }

      // DELETE equipment
      if (normalized.startsWith("DELETE FROM EQUIPMENT")) {
        const id = Number(params[0]);

        const index = mockEquipment.findIndex((item) => item.id === id);

        if (index === -1) {
          return [{ affectedRows: 0 }, []];
        }

        mockEquipment.splice(index, 1);

        return [{ affectedRows: 1 }, []];
      }

      throw new Error(`Unhandled mock SQL: ${sql}`);
    });

    // Support pool.query() if the application uses it
    pool.query.mockImplementation((sql, params) => pool.execute(sql, params));

    // Log in with mock admin
    const response = await agent.post("/login").send({
      email: "admin@example.com",
      password: "password",
    });

    expect(response.statusCode).toBe(200);
    expect(response.body.user.role).toMatch(/^(lab_staff|department_lead)$/);
  });

  afterAll(() => {
    jest.clearAllMocks();
  });

  test("POST /equipment - Create equipment", async () => {
    const response = await agent.post("/equipment").send({
      name: "Test Laptop",
      asset_tag: assetTag,
      description: "Laptop for automated testing",
      status: "available",
      equipment_condition: "good",
    });

    expect(response.statusCode).toBe(201);

    const [rows] = await pool.execute(
      "SELECT * FROM equipment WHERE asset_tag = ?",
      [assetTag],
    );

    expect(rows).toHaveLength(1);
    expect(rows[0].name).toBe("Test Laptop");
    expect(rows[0].status).toBe("available");

    equipmentId = rows[0].id;
  });

  test("GET /equipment - List equipment", async () => {
    const response = await agent.get("/equipment");

    expect(response.statusCode).toBe(200);
    expect(Array.isArray(response.body)).toBe(true);

    const equipment = response.body.find((item) => item.id === equipmentId);

    expect(equipment).toBeDefined();
    expect(equipment.name).toBe("Test Laptop");
    expect(equipment.asset_tag).toBe(assetTag);
  });

  test("POST /equipment - Reject duplicate asset tag", async () => {
    // Suppress the expected duplicate-entry database error.
    const errorSpy = jest.spyOn(console, "error").mockImplementation(() => {});

    try {
      const response = await agent.post("/equipment").send({
        name: "Duplicate Laptop",
        asset_tag: assetTag,
        description: "Duplicate equipment",
        status: "available",
        equipment_condition: "good",
      });

      expect(response.statusCode).toBe(409);
    } finally {
      // Restore normal error logging even if the test fails.
      errorSpy.mockRestore();
    }
  });

  test("POST /equipment - Reject missing required fields", async () => {
    const response = await agent.post("/equipment").send({
      description: "Missing name and asset tag",
    });

    expect(response.statusCode).toBe(400);
  });

  test("PUT /equipment/:id - Update equipment", async () => {
    const response = await agent.put(`/equipment/${equipmentId}`).send({
      name: "Updated Test Laptop",
      asset_tag: assetTag,
      description: "Updated description",
      status: "maintenance",
      equipment_condition: "fair",
    });

    expect(response.statusCode).toBe(200);

    const [rows] = await pool.execute("SELECT * FROM equipment WHERE id = ?", [
      equipmentId,
    ]);

    expect(rows[0].name).toBe("Updated Test Laptop");
    expect(rows[0].status).toBe("maintenance");
    expect(rows[0].equipment_condition).toBe("fair");
  });

  test("PUT /equipment/:id - Preserve existing equipment status", async () => {
    const response = await agent.put(`/equipment/${equipmentId}`).send({
      name: "Updated Test Laptop",
      asset_tag: assetTag,
      description: "Updated inventory description",
      location: "Room 205",
      status: "checked_out",
      equipment_condition: "fair",
      preserve_status: true,
    });

    expect(response.statusCode).toBe(200);

    expect(response.body).toEqual({
      message: "Equipment updated successfully",
    });

    const [rows] = await pool.execute("SELECT * FROM equipment WHERE id = ?", [
      equipmentId,
    ]);

    expect(rows[0].location).toBe("Room 205");
    expect(rows[0].description).toBe("Updated inventory description");

    // The preceding update established the stored maintenance status.
    expect(rows[0].status).toBe("maintenance");
  });

  test("PUT /equipment/:id - Allow intentional status changes", async () => {
    const response = await agent.put(`/equipment/${equipmentId}`).send({
      name: "Updated Test Laptop",
      asset_tag: assetTag,
      description: "Intentional status update",
      location: "Room 205",
      status: "available",
      equipment_condition: "good",
      preserve_status: false,
    });

    expect(response.statusCode).toBe(200);

    const [rows] = await pool.execute("SELECT * FROM equipment WHERE id = ?", [
      equipmentId,
    ]);

    expect(rows[0].status).toBe("available");
  });

  test.each([
    ["string true", "true"],
    ["string false", "false"],
    ["number", 1],
    ["null", null],
    ["object", {}],
    ["array", []],
  ])(
    "PUT /equipment/:id - Reject invalid preserve_status value: %s",
    async (_description, value) => {
      const response = await agent.put(`/equipment/${equipmentId}`).send({
        name: "Invalid Status Preservation",
        asset_tag: assetTag,
        description: "Invalid preservation flag",
        location: "Room 999",
        status: "retired",
        equipment_condition: "good",
        preserve_status: value,
      });

      expect(response.statusCode).toBe(400);

      expect(response.body).toEqual({
        error: "Invalid equipment data",
      });
    },
  );

  test("PUT /equipment/:id - Preserve status still requires a valid status", async () => {
    const response = await agent.put(`/equipment/${equipmentId}`).send({
      name: "Invalid Equipment Status",
      asset_tag: assetTag,
      description: "Invalid equipment status",
      status: "invalid_status",
      equipment_condition: "good",
      preserve_status: true,
    });

    expect(response.statusCode).toBe(400);

    expect(response.body).toEqual({
      error: "Invalid equipment data",
    });
  });

  describe("Equipment condition preservation", () => {
    let conditionEquipmentId;

    beforeEach(() => {
      conditionEquipmentId = nextId++;

      mockEquipment.push({
        id: conditionEquipmentId,
        name: "Condition Test Camera",
        asset_tag: "CONDITION-001",
        description: "Original description",
        location: "Room 101",
        status: "maintenance",
        equipment_condition: "damaged",
      });
    });

    afterEach(() => {
      mockEquipment = mockEquipment.filter(
        (item) => item.id !== conditionEquipmentId,
      );
    });

    test.each([
      ["preserve both", true, true, "maintenance", "damaged"],
      ["preserve status only", true, false, "maintenance", "excellent"],
      ["preserve condition only", false, true, "available", "damaged"],
      ["modify both", false, false, "available", "excellent"],
    ])(
      "PUT /equipment/:id - Independently %s",
      async (
        _description,
        preserveStatus,
        preserveCondition,
        expectedStatus,
        expectedCondition,
      ) => {
        const response = await agent
          .put(`/equipment/${conditionEquipmentId}`)
          .send({
            name: "Updated Camera",
            asset_tag: "CONDITION-001",
            description: "Updated description",
            location: "Room 305",
            status: "available",
            equipment_condition: "excellent",
            preserve_status: preserveStatus,
            preserve_condition: preserveCondition,
          });

        expect(response.statusCode).toBe(200);

        expect(response.body).toEqual({
          message: "Equipment updated successfully",
        });

        const [rows] = await pool.execute(
          "SELECT * FROM equipment WHERE id = ?",
          [conditionEquipmentId],
        );

        expect(rows[0].name).toBe("Updated Camera");
        expect(rows[0].location).toBe("Room 305");
        expect(rows[0].status).toBe(expectedStatus);
        expect(rows[0].equipment_condition).toBe(expectedCondition);
      },
    );

    test("PUT /equipment/:id - Omitted preservation flags retain legacy behavior", async () => {
      const response = await agent
        .put(`/equipment/${conditionEquipmentId}`)
        .send({
          name: "Updated Camera",
          asset_tag: "CONDITION-001",
          location: "Room 305",
          status: "available",
          equipment_condition: "excellent",
        });

      expect(response.statusCode).toBe(200);

      const [rows] = await pool.execute(
        "SELECT * FROM equipment WHERE id = ?",
        [conditionEquipmentId],
      );

      expect(rows[0].status).toBe("available");
      expect(rows[0].equipment_condition).toBe("excellent");
    });

    test.each([
      ["string true", "true"],
      ["string false", "false"],
      ["string one", "1"],
      ["string zero", "0"],
      ["integer one", 1],
      ["integer zero", 0],
      ["null", null],
      ["empty string", ""],
      ["object", {}],
      ["array", []],
    ])(
      "PUT /equipment/:id - Reject invalid preserve_condition value: %s",
      async (_description, value) => {
        const original = {
          ...mockEquipment.find((item) => item.id === conditionEquipmentId),
        };

        const response = await agent
          .put(`/equipment/${conditionEquipmentId}`)
          .send({
            name: "Invalid Condition Preservation",
            asset_tag: "CONDITION-001",
            location: "Room 999",
            status: "available",
            equipment_condition: "good",
            preserve_condition: value,
          });

        expect(response.statusCode).toBe(400);

        expect(response.body).toEqual({
          error: "Invalid equipment data",
        });

        const equipment = mockEquipment.find(
          (item) => item.id === conditionEquipmentId,
        );

        expect(equipment).toEqual(original);
      },
    );

    test("PUT /equipment/:id - Condition preservation still requires a valid condition", async () => {
      const response = await agent
        .put(`/equipment/${conditionEquipmentId}`)
        .send({
          name: "Condition Test Camera",
          asset_tag: "CONDITION-001",
          status: "maintenance",
          equipment_condition: "invalid_condition",
          preserve_condition: true,
        });

      expect(response.statusCode).toBe(400);

      expect(response.body).toEqual({
        error: "Invalid equipment data",
      });

      const [rows] = await pool.execute(
        "SELECT * FROM equipment WHERE id = ?",
        [conditionEquipmentId],
      );

      expect(rows[0].equipment_condition).toBe("damaged");
    });
  });

  test("PUT /equipment/:id - Equipment not found", async () => {
    const response = await agent.put("/equipment/999999999").send({
      name: "Missing Laptop",
      asset_tag: "MISSING-EQUIP-999",
      description: "Not found",
      status: "available",
      equipment_condition: "good",
    });

    expect(response.statusCode).toBe(404);
  });

  test("DELETE /equipment/:id - Delete equipment", async () => {
    const response = await agent.delete(`/equipment/${equipmentId}`);

    expect(response.statusCode).toBe(200);

    const [rows] = await pool.execute("SELECT id FROM equipment WHERE id = ?", [
      equipmentId,
    ]);

    expect(rows).toHaveLength(0);
  });

  test("DELETE /equipment/:id - Equipment not found", async () => {
    const response = await agent.delete(`/equipment/${equipmentId}`);

    expect(response.statusCode).toBe(404);
  });
});
