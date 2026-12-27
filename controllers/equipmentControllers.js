const pool = require("../db");

// Valid equipment statuses and conditions.
const validStatuses = ["available", "checked_out", "maintenance", "retired"];
const validConditions = ["excellent", "good", "fair", "poor", "damaged"];

// Retrieve all equipment, including assigned locations.
async function getEquipment(req, res) {
  try {
    const [rows] = await pool.execute(
      `SELECT
          id,
          name,
          asset_tag,
          description,
          location,
          status,
          equipment_condition,
          created_at,
          updated_at
       FROM equipment
       ORDER BY id DESC`,
    );

    res.json(rows);
  } catch (error) {
    console.error(error);

    res.status(500).json({
      error: "Failed to retrieve equipment",
    });
  }
}

// Add equipment with an optional location.
async function createEquipment(req, res) {
  try {
    const {
      name,
      asset_tag,
      description,
      location,
      status = "available",
      equipment_condition = "good",
    } = req.body;

    // Validate required equipment fields.
    if (
      typeof name !== "string" ||
      !name.trim() ||
      name.length > 150 ||
      typeof asset_tag !== "string" ||
      !asset_tag.trim() ||
      asset_tag.length > 100
    ) {
      return res.status(400).json({
        error: "Valid equipment name and asset tag are required",
      });
    }

    if (!validStatuses.includes(status)) {
      return res.status(400).json({
        error: "Invalid equipment status",
      });
    }

    if (!validConditions.includes(equipment_condition)) {
      return res.status(400).json({
        error: "Invalid equipment condition",
      });
    }

    if (description != null && typeof description !== "string") {
      return res.status(400).json({
        error: "Description must be text",
      });
    }

    // Location is optional but must fit the database column.
    if (
      location != null &&
      (typeof location !== "string" || location.trim().length > 150)
    ) {
      return res.status(400).json({
        error: "Location must be text and no longer than 150 characters",
      });
    }

    const [result] = await pool.execute(
      `INSERT INTO equipment
       (name, asset_tag, description, location, status, equipment_condition)
       VALUES (?, ?, ?, ?, ?, ?)`,
      [
        name.trim(),
        asset_tag.trim(),
        description || null,
        location?.trim() || null,
        status,
        equipment_condition,
      ],
    );

    res.status(201).json({
      message: "Equipment added successfully",
      equipmentId: result.insertId,
    });
  } catch (error) {
    console.error("Database error:", error);

    if (error.code === "ER_DUP_ENTRY") {
      return res.status(409).json({
        error: "Asset tag already exists",
      });
    }

    res.status(500).json({
      error: "Failed to add equipment",
    });
  }
}

// Validate and update an existing equipment record.
async function updateEquipment(req, res) {
  try {
    const { id } = req.params;

    const {
      name,
      asset_tag,
      description,
      location,
      status,
      equipment_condition,
      preserve_status = false,
      preserve_condition = false,
    } = req.body;

    // Validate submitted equipment information.
    if (
      typeof name !== "string" ||
      !name.trim() ||
      name.length > 150 ||
      typeof asset_tag !== "string" ||
      !asset_tag.trim() ||
      asset_tag.length > 100 ||
      (description != null && typeof description !== "string") ||
      (location != null &&
        (typeof location !== "string" || location.trim().length > 150)) ||
      !validStatuses.includes(status) ||
      !validConditions.includes(equipment_condition) ||
      typeof preserve_status !== "boolean" ||
      typeof preserve_condition !== "boolean"
    ) {
      return res.status(400).json({
        error: "Invalid equipment data",
      });
    }

    const [result] = await pool.execute(
      `UPDATE equipment
       SET name = ?,
           asset_tag = ?,
           description = ?,
           location = ?,
           status = COALESCE(?, status),
           equipment_condition = COALESCE(?, equipment_condition)
       WHERE id = ?`,
      [
        name.trim(),
        asset_tag.trim(),
        description || null,
        location?.trim() || null,
        preserve_status ? null : status,
        preserve_condition ? null : equipment_condition,
        id,
      ],
    );

    if (result.affectedRows === 0) {
      return res.status(404).json({
        error: "Equipment not found",
      });
    }

    res.json({
      message: "Equipment updated successfully",
    });
  } catch (error) {
    console.error(error);

    if (error.code === "ER_DUP_ENTRY") {
      return res.status(409).json({
        error: "Asset tag already exists",
      });
    }

    res.status(500).json({
      error: "Failed to update equipment",
    });
  }
}

// Delete equipment that has no related records.
async function deleteEquipment(req, res) {
  try {
    const { id } = req.params;

    const [result] = await pool.execute("DELETE FROM equipment WHERE id = ?", [
      id,
    ]);

    if (result.affectedRows === 0) {
      return res.status(404).json({
        error: "Equipment not found",
      });
    }

    res.json({
      message: "Equipment deleted successfully",
    });
  } catch (error) {
    console.error(error);

    if (error.code === "ER_ROW_IS_REFERENCED_2") {
      return res.status(409).json({
        error: "Equipment has related records and cannot be deleted",
      });
    }

    res.status(500).json({
      error: "Failed to delete equipment",
    });
  }
}

// Export controller functions for the equipment router.
module.exports = {
  getEquipment,
  createEquipment,
  updateEquipment,
  deleteEquipment,
};
