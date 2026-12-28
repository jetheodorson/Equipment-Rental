import { beforeEach, describe, expect, test, vi } from "vitest";
import {
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { MemoryRouter, Routes, Route } from "react-router-dom";

import Equipment from "../../src/Equipment";
import { useUser } from "../../src/context/UserContext";
import { api } from "../../src/api";

// Isolate equipment interactions from external API requests.
vi.mock("../../src/api", () => ({
  api: vi.fn(),
}));

vi.mock("../../src/context/UserContext", () => ({
  useUser: vi.fn(),
}));

const inventory = [
  {
    id: 4,
    name: "Digital Camera",
    asset_tag: "CAM-004",
    description: "Photography equipment",
    location: "Room 204",
    status: "available",
    equipment_condition: "excellent",
    created_at: "2026-01-10 08:30:00",
    updated_at: "2026-01-12 09:15:00",
  },
  {
    id: 3,
    name: "Laptop",
    asset_tag: "LAP-003",
    description: "Development workstation",
    location: "Computer Lab",
    status: "checked_out",
    equipment_condition: "good",
    created_at: "2026-01-09 08:30:00",
    updated_at: "2026-01-11 09:15:00",
  },
  {
    id: 2,
    name: "Projector",
    asset_tag: "PRO-002",
    description: "Presentation equipment",
    location: "Room 105",
    status: "maintenance",
    equipment_condition: "damaged",
    created_at: "2026-01-08 08:30:00",
    updated_at: "2026-01-10 09:15:00",
  },
  {
    id: 1,
    name: "Tripod",
    asset_tag: "TRI-001",
    description: null,
    location: null,
    status: "retired",
    equipment_condition: "poor",
    created_at: "2026-01-07 08:30:00",
    updated_at: "2026-01-09 09:15:00",
  },
];

/**
 * Render the existing equipment page with a recognized account.
 */
function renderEquipment(role = "borrower") {
  useUser.mockReturnValue({
    user: {
      id: 42,
      name: "Equipment Interaction Test",
      email: "interactions@example.com",
      role,
    },
  });

  return render(
    <MemoryRouter initialEntries={["/equipment"]}>
      <Routes>
        <Route path="/equipment" element={<Equipment />} />
        <Route path="/equipment/:equipmentId" element={<Equipment />} />
      </Routes>
    </MemoryRouter>,
  );
}

/**
 * Retrieve an inventory table row by equipment name.
 */
function equipmentRow(name) {
  return screen.getByText(name).closest("tr");
}

/**
 * Open the existing equipment editing form.
 */
async function openEditForm(user, name) {
  await screen.findByText(name);

  await user.click(
    within(equipmentRow(name)).getByRole("button", {
      name: "Edit",
    }),
  );

  await screen.findByRole("heading", {
    name: "Edit Equipment",
  });
}

/**
 * Submit the existing equipment editing form.
 */
async function saveEquipment(user) {
  await user.click(
    screen.getByRole("button", {
      name: /save changes|update equipment/i,
    }),
  );
}

describe("Equipment inventory searching and filtering", () => {
  beforeEach(() => {
    vi.resetAllMocks();

    api.mockResolvedValue(inventory);
  });

  test.each([
    ["equipment name", "camera", "Digital Camera"],
    ["asset tag", "LAP-003", "Laptop"],
    ["description", "presentation", "Projector"],
    ["location", "Room 204", "Digital Camera"],
    ["case-insensitive search", "lApToP", "Laptop"],
    ["surrounding whitespace", "  tripod  ", "Tripod"],
  ])("Search supports %s", async (_description, query, expectedName) => {
    const user = userEvent.setup();

    renderEquipment();

    const search = await screen.findByLabelText("Search Equipment");

    await user.type(search, query);

    expect(screen.getByText(expectedName)).toBeInTheDocument();

    expect(
      screen.getByText("Showing 1 of 4 equipment items"),
    ).toBeInTheDocument();

    expect(screen.getAllByRole("row")).toHaveLength(2);

    expect(api).toHaveBeenCalledTimes(1);
    expect(api).toHaveBeenCalledWith("/equipment");
  });

  test("Search handles nullable descriptions and locations", async () => {
    const user = userEvent.setup();

    renderEquipment();

    const search = await screen.findByLabelText("Search Equipment");

    await user.type(search, "Tripod");

    expect(screen.getByText("Tripod")).toBeInTheDocument();

    expect(
      screen.getByText("Showing 1 of 4 equipment items"),
    ).toBeInTheDocument();

    expect(api).toHaveBeenCalledTimes(1);
  });

  test("Unmatched searches display an empty result", async () => {
    const user = userEvent.setup();

    renderEquipment();

    const search = await screen.findByLabelText("Search Equipment");

    await user.type(search, "Nonexistent Equipment");

    expect(screen.getByText("No equipment found.")).toBeInTheDocument();

    expect(
      screen.getByText("Showing 0 of 4 equipment items"),
    ).toBeInTheDocument();

    expect(screen.queryByRole("table")).not.toBeInTheDocument();

    expect(api).toHaveBeenCalledTimes(1);
  });

  test.each([
    ["available", "Digital Camera"],
    ["checked_out", "Laptop"],
    ["maintenance", "Projector"],
    ["retired", "Tripod"],
  ])("Status filtering supports %s", async (status, expectedName) => {
    const user = userEvent.setup();

    renderEquipment();

    const filter = await screen.findByLabelText("Status");

    await user.selectOptions(filter, status);

    expect(screen.getByText(expectedName)).toBeInTheDocument();

    expect(
      screen.getByText("Showing 1 of 4 equipment items"),
    ).toBeInTheDocument();

    expect(screen.getAllByRole("row")).toHaveLength(2);

    expect(api).toHaveBeenCalledTimes(1);
  });

  test.each([
    ["excellent", "Digital Camera"],
    ["good", "Laptop"],
    ["damaged", "Projector"],
    ["poor", "Tripod"],
  ])("Condition filtering supports %s", async (condition, expectedName) => {
    const user = userEvent.setup();

    renderEquipment();

    const filter = await screen.findByLabelText("Condition");

    await user.selectOptions(filter, condition);

    expect(screen.getByText(expectedName)).toBeInTheDocument();

    expect(
      screen.getByText("Showing 1 of 4 equipment items"),
    ).toBeInTheDocument();

    expect(api).toHaveBeenCalledTimes(1);
  });

  test("Search, status, and condition filters work together", async () => {
    const user = userEvent.setup();

    renderEquipment();

    const search = await screen.findByLabelText("Search Equipment");

    await user.type(search, "equipment");

    await user.selectOptions(screen.getByLabelText("Status"), "maintenance");

    await user.selectOptions(screen.getByLabelText("Condition"), "damaged");

    expect(screen.getByText("Projector")).toBeInTheDocument();

    expect(screen.queryByText("Digital Camera")).not.toBeInTheDocument();

    expect(
      screen.getByText("Showing 1 of 4 equipment items"),
    ).toBeInTheDocument();

    expect(api).toHaveBeenCalledTimes(1);
  });

  test("Incompatible filters return an empty inventory result", async () => {
    const user = userEvent.setup();

    renderEquipment();

    await user.selectOptions(
      await screen.findByLabelText("Status"),
      "available",
    );

    await user.selectOptions(screen.getByLabelText("Condition"), "damaged");

    expect(screen.getByText("No equipment found.")).toBeInTheDocument();

    expect(api).toHaveBeenCalledTimes(1);
  });

  test("Clearing filters restores the complete inventory", async () => {
    const user = userEvent.setup();

    renderEquipment();

    const search = await screen.findByLabelText("Search Equipment");
    const status = screen.getByLabelText("Status");
    const condition = screen.getByLabelText("Condition");

    await user.type(search, "Laptop");
    await user.selectOptions(status, "checked_out");
    await user.selectOptions(condition, "good");

    expect(screen.getAllByRole("row")).toHaveLength(2);

    await user.click(screen.getByRole("button", { name: "Clear Filters" }));

    expect(search).toHaveValue("");
    expect(status).toHaveValue("all");
    expect(condition).toHaveValue("all");

    expect(screen.getAllByRole("row")).toHaveLength(5);

    expect(
      screen.getByText("Showing 4 of 4 equipment items"),
    ).toBeInTheDocument();

    expect(api).toHaveBeenCalledTimes(1);
  });

  test("Filtering preserves original inventory statistics", async () => {
    const user = userEvent.setup();

    renderEquipment();

    await user.selectOptions(
      await screen.findByLabelText("Status"),
      "checked_out",
    );

    const total = screen
      .getByText("Total Equipment")
      .closest(".dashboard-stat");

    expect(within(total).getByText("4")).toBeInTheDocument();

    expect(
      screen.getByText("Showing 1 of 4 equipment items"),
    ).toBeInTheDocument();

    expect(api).toHaveBeenCalledTimes(1);
  });
});

describe("Equipment editing and calculated availability", () => {
  beforeEach(() => {
    vi.resetAllMocks();

    api.mockImplementation(async (_path, options = {}) => {
      if (options.method === "PUT") {
        return {
          message: "Equipment updated successfully",
        };
      }

      return inventory;
    });
  });

  for (const role of ["lab_staff", "department_lead"]) {
    test(`${role} preserves calculated status during unrelated edits`, async () => {
      const user = userEvent.setup();

      renderEquipment(role);

      await openEditForm(user, "Laptop");

      const location = screen.getByLabelText(/location/i);

      await user.clear(location);
      await user.type(location, "Updated Computer Lab");

      await saveEquipment(user);

      await waitFor(() => {
        expect(api).toHaveBeenCalledWith("/equipment/3", {
          method: "PUT",
          body: expect.objectContaining({
            name: "Laptop",
            location: "Updated Computer Lab",
            status: "checked_out",
            equipment_condition: "good",
            preserve_status: true,
            preserve_condition: true,
          }),
        });
      });

      expect(api).toHaveBeenCalledTimes(3);

      expect(api).toHaveBeenLastCalledWith("/equipment");
    });
  }

  test("Intentional status changes do not preserve the old status", async () => {
    const user = userEvent.setup();

    renderEquipment("lab_staff");

    await openEditForm(user, "Digital Camera");

    const status = screen.getByLabelText(/^status/i);

    await user.selectOptions(status, "maintenance");

    await saveEquipment(user);

    await waitFor(() => {
      expect(api).toHaveBeenCalledTimes(3);
    });

    const update = api.mock.calls.find(
      ([, options]) => options?.method === "PUT",
    );

    expect(update[0]).toBe("/equipment/4");
    expect(update[1].body.status).toBe("maintenance");

    expect(update[1].body).not.toHaveProperty("preserve_status");
    expect(update[1].body.equipment_condition).toBe("excellent");
    expect(update[1].body.preserve_condition).toBe(true);

    expect(api).toHaveBeenLastCalledWith("/equipment");
  });

  test("Returning to the original status preserves stored status", async () => {
    const user = userEvent.setup();

    renderEquipment("lab_staff");

    await openEditForm(user, "Laptop");

    const status = screen.getByLabelText(/^status/i);

    await user.selectOptions(status, "maintenance");
    await user.selectOptions(status, "checked_out");

    await saveEquipment(user);

    await waitFor(() => {
      expect(api).toHaveBeenCalledWith("/equipment/3", {
        method: "PUT",
        body: expect.objectContaining({
          status: "checked_out",
          equipment_condition: "good",
          preserve_status: true,
          preserve_condition: true,
        }),
      });
    });
  });

  test("Intentional condition changes preserve the existing status", async () => {
    const user = userEvent.setup();

    renderEquipment("lab_staff");

    await openEditForm(user, "Digital Camera");

    const condition = screen.getByLabelText(/^condition/i);

    await user.selectOptions(condition, "damaged");

    await saveEquipment(user);

    await waitFor(() => {
      expect(api).toHaveBeenCalledTimes(3);
    });

    const update = api.mock.calls.find(
      ([, options]) => options?.method === "PUT",
    );

    expect(update[0]).toBe("/equipment/4");
    expect(update[1].body.status).toBe("available");
    expect(update[1].body.equipment_condition).toBe("damaged");
    expect(update[1].body.preserve_status).toBe(true);

    expect(update[1].body).not.toHaveProperty("preserve_condition");

    expect(api).toHaveBeenLastCalledWith("/equipment");
  });

  test("Returning to the original condition preserves stored condition", async () => {
    const user = userEvent.setup();

    renderEquipment("department_lead");

    await openEditForm(user, "Laptop");

    const condition = screen.getByLabelText(/^condition/i);

    await user.selectOptions(condition, "damaged");
    await user.selectOptions(condition, "good");

    await saveEquipment(user);

    await waitFor(() => {
      expect(api).toHaveBeenCalledWith("/equipment/3", {
        method: "PUT",
        body: expect.objectContaining({
          status: "checked_out",
          equipment_condition: "good",
          preserve_status: true,
          preserve_condition: true,
        }),
      });
    });

    expect(api).toHaveBeenLastCalledWith("/equipment");
  });

  test("Intentional status and condition changes omit both preservation flags", async () => {
    const user = userEvent.setup();

    renderEquipment("department_lead");

    await openEditForm(user, "Digital Camera");

    const status = screen.getByLabelText(/^status/i);
    const condition = screen.getByLabelText(/^condition/i);

    await user.selectOptions(status, "maintenance");
    await user.selectOptions(condition, "damaged");

    await saveEquipment(user);

    await waitFor(() => {
      expect(api).toHaveBeenCalledTimes(3);
    });

    const update = api.mock.calls.find(
      ([, options]) => options?.method === "PUT",
    );

    expect(update[0]).toBe("/equipment/4");
    expect(update[1].body.status).toBe("maintenance");
    expect(update[1].body.equipment_condition).toBe("damaged");

    expect(update[1].body).not.toHaveProperty("preserve_status");
    expect(update[1].body).not.toHaveProperty("preserve_condition");

    expect(api).toHaveBeenLastCalledWith("/equipment");
  });

  test("Reverting both selections preserves stored status and condition", async () => {
    const user = userEvent.setup();

    renderEquipment("lab_staff");

    await openEditForm(user, "Digital Camera");

    const status = screen.getByLabelText(/^status/i);
    const condition = screen.getByLabelText(/^condition/i);

    await user.selectOptions(status, "maintenance");
    await user.selectOptions(condition, "damaged");

    await user.selectOptions(status, "available");
    await user.selectOptions(condition, "excellent");

    await saveEquipment(user);

    await waitFor(() => {
      expect(api).toHaveBeenCalledWith("/equipment/4", {
        method: "PUT",
        body: expect.objectContaining({
          status: "available",
          equipment_condition: "excellent",
          preserve_status: true,
          preserve_condition: true,
        }),
      });
    });

    expect(api).toHaveBeenLastCalledWith("/equipment");
  });

  test("Equipment location input enforces the database length restriction", async () => {
    const user = userEvent.setup();

    renderEquipment("lab_staff");

    await openEditForm(user, "Digital Camera");

    const location = screen.getByLabelText(/location/i);

    expect(location).toHaveAttribute("maxlength", "150");

    expect(api).toHaveBeenCalledTimes(1);
  });

  test("Equipment editing accepts exactly 150 location characters", async () => {
    const user = userEvent.setup();

    renderEquipment("department_lead");

    await openEditForm(user, "Digital Camera");

    const location = screen.getByLabelText(/location/i);
    const maximumLocation = "A".repeat(150);

    await user.clear(location);
    await user.click(location);
    await user.paste(maximumLocation);

    expect(location).toHaveValue(maximumLocation);

    await saveEquipment(user);

    await waitFor(() => {
      expect(api).toHaveBeenCalledWith("/equipment/4", {
        method: "PUT",
        body: expect.objectContaining({
          location: maximumLocation,
          preserve_status: true,
          preserve_condition: true,
        }),
      });
    });

    expect(api).toHaveBeenLastCalledWith("/equipment");
  });

  test("Equipment location input prevents entry beyond 150 characters", async () => {
    const user = userEvent.setup();

    renderEquipment("lab_staff");

    await openEditForm(user, "Digital Camera");

    const location = screen.getByLabelText(/location/i);

    await user.clear(location);
    await user.click(location);
    await user.paste("A".repeat(151));

    expect(location).toHaveValue("A".repeat(150));

    expect(api).toHaveBeenCalledTimes(1);
  });

  test("React rejects oversized locations when input restrictions are bypassed", async () => {
    const user = userEvent.setup();

    renderEquipment("lab_staff");

    await openEditForm(user, "Digital Camera");

    const location = screen.getByLabelText(/location/i);

    // Bypass native maxlength enforcement to exercise React validation.
    fireEvent.change(location, {
      target: {
        value: "A".repeat(151),
      },
    });

    expect(location).toHaveValue("A".repeat(151));

    await saveEquipment(user);

    expect(
      await screen.findByText("Location cannot exceed 150 characters."),
    ).toBeInTheDocument();

    expect(location).toHaveAttribute("aria-invalid", "true");

    // Invalid submissions must never reach the API.
    expect(api).toHaveBeenCalledTimes(1);
    expect(api).toHaveBeenCalledWith("/equipment");
  });

  test("Equipment location whitespace is trimmed before submission", async () => {
    const user = userEvent.setup();

    renderEquipment("department_lead");

    await openEditForm(user, "Digital Camera");

    const location = screen.getByLabelText(/location/i);

    await user.clear(location);
    await user.type(location, "   Room 305   ");

    await saveEquipment(user);

    await waitFor(() => {
      expect(api).toHaveBeenCalledWith("/equipment/4", {
        method: "PUT",
        body: expect.objectContaining({
          location: "Room 305",
          preserve_status: true,
          preserve_condition: true,
        }),
      });
    });
  });

  test("Cancelling equipment editing does not modify inventory", async () => {
    const user = userEvent.setup();

    renderEquipment("lab_staff");

    await openEditForm(user, "Laptop");

    const location = screen.getByLabelText(/location/i);

    await user.clear(location);
    await user.type(location, "Cancelled Location");

    await user.click(screen.getByRole("button", { name: "Cancel" }));

    expect(await screen.findByText("Computer Lab")).toBeInTheDocument();

    expect(api).toHaveBeenCalledTimes(1);
    expect(api).toHaveBeenCalledWith("/equipment");
  });

  test("Successful edits refresh inventory from the API", async () => {
    const user = userEvent.setup();

    const refreshedInventory = inventory.map((item) =>
      item.id === 4
        ? {
            ...item,
            location: "Updated Room 500",
          }
        : item,
    );

    api
      .mockResolvedValueOnce(inventory)
      .mockResolvedValueOnce({
        message: "Equipment updated successfully",
      })
      .mockResolvedValueOnce(refreshedInventory);

    renderEquipment("department_lead");

    await openEditForm(user, "Digital Camera");

    const location = screen.getByLabelText(/location/i);

    await user.clear(location);
    await user.type(location, "Updated Room 500");

    await saveEquipment(user);

    expect(await screen.findByText("Updated Room 500")).toBeInTheDocument();

    expect(api).toHaveBeenCalledTimes(3);

    expect(api).toHaveBeenLastCalledWith("/equipment");
  });

  test("Inventory refresh failures preserve successful save feedback", async () => {
    const user = userEvent.setup();

    api
      .mockResolvedValueOnce(inventory)
      .mockResolvedValueOnce({
        message: "Equipment updated successfully",
      })
      .mockRejectedValueOnce(new Error("Inventory unavailable"));

    renderEquipment("lab_staff");

    await openEditForm(user, "Digital Camera");

    await saveEquipment(user);

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Equipment was saved, but the inventory could not be refreshed. Please reload the page.",
    );

    expect(api).toHaveBeenCalledTimes(3);
  });
});
