import { beforeEach, describe, expect, test, vi } from "vitest";
import { act, render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { MemoryRouter, Navigate, Routes, Route } from "react-router-dom";

import Equipment from "../../src/Equipment";
import { useUser } from "../../src/context/UserContext";

// Exercise the Laravel API provider through the real API client.
vi.mock("../../src/authProvider.mjs", () => ({
  usesLaravelAuth: true,
}));

// Isolate inventory behavior from session initialization.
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

const laravelBase = import.meta.env.VITE_LARAVEL_API_URL ?? "/api";

/**
 * Provide a JSON response matching the application API client.
 */
function jsonResponse(data, status = 200) {
  return {
    ok: status >= 200 && status < 300,
    status,
    json: async () => data,
  };
}

/**
 * Render inventory using a selected application role and route.
 */
function renderEquipment(role = "borrower", path = "/equipment") {
  useUser.mockReturnValue({
    user: {
      id: 42,
      name: "Inventory Test User",
      email: "inventory@example.com",
      role,
    },
  });

  return render(
    <MemoryRouter initialEntries={[path]}>
      <Routes>
        <Route
          path="/view-equipment"
          element={<Navigate to="/equipment" replace />}
        />
        <Route path="/equipment" element={<Equipment />} />
        <Route path="/equipment/:equipmentId" element={<Equipment />} />
      </Routes>
    </MemoryRouter>,
  );
}

/**
 * Retrieve a specific inventory row using its equipment name.
 */
function equipmentRow(name) {
  return screen.getByText(name).closest("tr");
}

describe("Native Laravel equipment inventory", () => {
  beforeEach(() => {
    vi.resetAllMocks();

    vi.stubGlobal("fetch", vi.fn().mockResolvedValue(jsonResponse(inventory)));
  });

  test("Inventory uses the credentialed Laravel API endpoint", async () => {
    renderEquipment();

    await screen.findByText("Digital Camera");

    expect(fetch).toHaveBeenCalledTimes(1);

    expect(fetch).toHaveBeenCalledWith(
      `${laravelBase}/equipment`,
      expect.objectContaining({
        method: "GET",
        credentials: "include",
        headers: expect.objectContaining({
          Accept: "application/json",
        }),
      }),
    );
  });

  test("Inventory displays a loading state during retrieval", () => {
    fetch.mockImplementation(() => new Promise(() => {}));

    renderEquipment();

    expect(screen.getByText("Loading equipment...")).toBeInTheDocument();
    expect(screen.queryByRole("table")).not.toBeInTheDocument();
  });

  test("Borrowers receive the equipment inventory page", async () => {
    renderEquipment();

    expect(await screen.findByText("Equipment Inventory")).toBeInTheDocument();

    expect(screen.getByText("Digital Camera")).toBeInTheDocument();
    expect(screen.getByText("Laptop")).toBeInTheDocument();
    expect(screen.getByText("Projector")).toBeInTheDocument();
    expect(screen.getByText("Tripod")).toBeInTheDocument();
  });

  test("Borrowers cannot access equipment management controls", async () => {
    renderEquipment();

    await screen.findByText("Digital Camera");

    expect(
      screen.queryByRole("button", { name: /add equipment/i }),
    ).not.toBeInTheDocument();

    expect(
      screen.queryByRole("button", { name: "Edit" }),
    ).not.toBeInTheDocument();

    expect(
      screen.queryByRole("button", { name: "Delete" }),
    ).not.toBeInTheDocument();

    expect(screen.getAllByRole("button", { name: "View" })).toHaveLength(4);
  });

  for (const role of ["lab_staff", "department_lead"]) {
    test(`${role} retains equipment management controls`, async () => {
      renderEquipment(role);

      expect(
        await screen.findByText("Equipment Management"),
      ).toBeInTheDocument();

      expect(
        screen.getByRole("button", { name: /add equipment/i }),
      ).toBeEnabled();

      expect(screen.getAllByRole("button", { name: "Edit" })).toHaveLength(4);

      expect(screen.getAllByRole("button", { name: "Delete" })).toHaveLength(4);

      expect(screen.getAllByRole("button", { name: "View" })).toHaveLength(4);
    });
  }

  test("Unrecognized roles cannot retrieve inventory", async () => {
    renderEquipment("admin");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "You do not have permission to view equipment.",
    );

    expect(fetch).not.toHaveBeenCalled();
    expect(screen.queryByRole("table")).not.toBeInTheDocument();
  });

  test("Inventory preserves descending backend ordering", async () => {
    renderEquipment();

    const table = await screen.findByRole("table");

    const rows = within(table).getAllByRole("row").slice(1);

    expect(rows).toHaveLength(4);

    expect(rows[0]).toHaveTextContent("Digital Camera");
    expect(rows[1]).toHaveTextContent("Laptop");
    expect(rows[2]).toHaveTextContent("Projector");
    expect(rows[3]).toHaveTextContent("Tripod");
  });

  test("Inventory displays equipment information correctly", async () => {
    renderEquipment();

    await screen.findByText("Digital Camera");

    const row = equipmentRow("Digital Camera");

    expect(row).toHaveTextContent("CAM-004");
    expect(row).toHaveTextContent("Room 204");
    expect(row).toHaveTextContent("Available");
    expect(row).toHaveTextContent("Excellent");
  });

  test("Inventory displays every supported equipment status", async () => {
    renderEquipment();

    await screen.findByText("Digital Camera");

    expect(equipmentRow("Digital Camera")).toHaveTextContent("Available");
    expect(equipmentRow("Laptop")).toHaveTextContent("Checked out");
    expect(equipmentRow("Projector")).toHaveTextContent("Maintenance");
    expect(equipmentRow("Tripod")).toHaveTextContent("Retired");
  });

  test("Inventory statistics reflect returned equipment statuses", async () => {
    renderEquipment();

    await screen.findByText("Digital Camera");

    const statistics = [
      ["Total Equipment", "4"],
      ["Available", "1"],
      ["Checked Out", "1"],
      ["Maintenance", "1"],
      ["Retired", "1"],
    ];

    for (const [label, count] of statistics) {
      const stat = screen
        .getByText(label, { selector: ".dashboard-stat span" })
        .closest(".dashboard-stat");

      expect(within(stat).getByText(count)).toBeInTheDocument();
    }
  });

  test("Nullable inventory information renders safely", async () => {
    renderEquipment();

    await screen.findByText("Tripod");

    const row = equipmentRow("Tripod");

    expect(row).toHaveTextContent("TRI-001");
    expect(row).not.toHaveTextContent("null");
    expect(row).not.toHaveTextContent("undefined");
  });

  test("Empty inventory displays an appropriate message", async () => {
    fetch.mockResolvedValue(jsonResponse([]));

    renderEquipment();

    expect(await screen.findByText("No equipment found.")).toBeInTheDocument();

    expect(screen.queryByRole("table")).not.toBeInTheDocument();

    expect(
      screen.getByText("Showing 0 of 0 equipment items"),
    ).toBeInTheDocument();
  });

  test("Inventory database errors display the server message", async () => {
    fetch.mockResolvedValue(
      jsonResponse({ error: "Failed to retrieve equipment" }, 500),
    );

    renderEquipment();

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Failed to retrieve equipment",
    );

    expect(screen.queryByRole("table")).not.toBeInTheDocument();
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  test("Inventory network failures display an error", async () => {
    fetch.mockRejectedValue(new Error("Network unavailable"));

    renderEquipment();

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Network unavailable",
    );

    expect(screen.queryByRole("table")).not.toBeInTheDocument();
  });

  test("Inventory does not fall back to Express after Laravel failure", async () => {
    fetch.mockResolvedValue(
      jsonResponse({ error: "Resource unavailable" }, 503),
    );

    renderEquipment();

    await screen.findByRole("alert");

    expect(fetch).toHaveBeenCalledTimes(1);

    expect(fetch.mock.calls[0][0]).toBe(`${laravelBase}/equipment`);
  });

  test("Borrowers can view individual equipment details", async () => {
    const user = userEvent.setup();

    renderEquipment();

    await screen.findByText("Digital Camera");

    await user.click(
      within(equipmentRow("Digital Camera")).getByRole("button", {
        name: "View",
      }),
    );

    expect(await screen.findByText("Equipment Details")).toBeInTheDocument();

    expect(screen.getByText("CAM-004")).toBeInTheDocument();
    expect(screen.getByText("Room 204")).toBeInTheDocument();

    expect(
      screen.queryByRole("button", { name: "Edit Equipment" }),
    ).not.toBeInTheDocument();

    expect(
      screen.queryByRole("button", { name: "Delete Equipment" }),
    ).not.toBeInTheDocument();

    expect(fetch.mock.calls.some(([url]) => url.includes("/history"))).toBe(
      false,
    );
  });

  test("Nonexistent equipment displays the existing missing record message", async () => {
    renderEquipment("borrower", "/equipment/999999");

    expect(await screen.findByText("Equipment not found.")).toBeInTheDocument();

    expect(
      screen.getByRole("button", { name: "Back to Equipment" }),
    ).toBeEnabled();

    expect(fetch).toHaveBeenCalledTimes(1);
  });
});

describe("Native Laravel equipment loan history", () => {
  const active = {
    id: 12,
    equipment_id: 3,
    borrower_id: 9,
    borrower_name: "Sam Rivera",
    checkout_date: "2024-03-01 00:01:02",
    due_date: "2024-03-08",
    return_date: null,
    return_condition: null,
    status: "active",
  };
  const returned = {
    ...active,
    id: 11,
    borrower_id: 8,
    borrower_name: "Lou Chen",
    checkout_date: "2024-02-27 08:30:00",
    due_date: "2024-03-01",
    return_date: "2024-02-29 23:59:59",
    return_condition: "missing_parts",
    status: "returned",
  };

  beforeEach(() => {
    vi.resetAllMocks();
    vi.stubGlobal(
      "fetch",
      vi.fn().mockResolvedValueOnce(jsonResponse(inventory)),
    );
  });

  for (const role of ["lab_staff", "department_lead"]) {
    test(`${role} sees only the selected item's history in API order`, async () => {
      fetch.mockResolvedValueOnce(jsonResponse([active, returned]));
      renderEquipment(role, "/equipment/3");

      await screen.findByText("Sam Rivera");
      expect(fetch).toHaveBeenCalledTimes(2);
      expect(fetch).toHaveBeenLastCalledWith(
        `${laravelBase}/equipment/3/history`,
        {
          method: "GET",
          credentials: "include",
          headers: { Accept: "application/json" },
          body: undefined,
        },
      );
      const [, current, previous] = within(
        screen.getByRole("columnheader", { name: "Borrower" }).closest("table"),
      ).getAllByRole("row");
      expect(current).toHaveTextContent("Sam Rivera");
      expect(current).toHaveTextContent("Mar 1, 2024, 00:01:02");
      expect(current).toHaveTextContent("Mar 8, 2024");
      expect(current).toHaveTextContent("Not returned");
      expect(current).toHaveTextContent("Active");
      expect(previous).toHaveTextContent("Lou Chen");
      expect(previous).toHaveTextContent("Feb 29, 2024, 23:59:59");
      expect(previous).toHaveTextContent("Missing parts");
      expect(previous).toHaveTextContent("Returned");
      expect(
        screen.getByText("Total Loans").nextElementSibling,
      ).toHaveTextContent("2");
      expect(
        screen.getByText("Active Loans").nextElementSibling,
      ).toHaveTextContent("1");
      expect(
        screen.getByText("Returned", {
          selector: ".dashboard-stat > span",
        }).nextElementSibling,
      ).toHaveTextContent("1");
    });
  }

  test("inventory details distinguish empty history from failed requests", async () => {
    fetch.mockResolvedValueOnce(jsonResponse([]));
    renderEquipment("department_lead", "/equipment/4");

    expect(
      await screen.findByText("No loan history found for this equipment."),
    ).toBeInTheDocument();
    expect(
      screen.getByText("Total Loans").nextElementSibling,
    ).toHaveTextContent("0");
  });

  test.each([
    [401, "Authentication required"],
    [403, "This action is unauthorized."],
    [404, "Equipment not found."],
    [500, "An internal server error occurred."],
  ])(
    "HTTP %i displays the error without falling back to Express",
    async (status, message) => {
      fetch.mockResolvedValueOnce(
        jsonResponse(status === 403 ? { message } : { error: message }, status),
      );
      renderEquipment("lab_staff", "/equipment/3");

      expect(await screen.findByText(message)).toBeInTheDocument();
      expect(screen.queryByText("Total Loans")).not.toBeInTheDocument();
      expect(fetch).toHaveBeenCalledTimes(2);
    },
  );

  test("a late response cannot replace the next item's history", async () => {
    const user = userEvent.setup();
    const first = Promise.withResolvers();
    fetch.mockImplementation((url) => {
      if (url === laravelBase + "/equipment/3/history") return first.promise;
      return Promise.resolve(
        jsonResponse(url.endsWith("/equipment") ? inventory : []),
      );
    });
    renderEquipment("lab_staff", "/equipment/3");
    await screen.findByText("Loading equipment loan history...");
    await user.click(screen.getByRole("button", { name: /Back to Equipment/ }));
    await screen.findByText("Digital Camera");
    await user.click(
      within(equipmentRow("Digital Camera")).getByRole("button", {
        name: "View",
      }),
    );
    const empty = await screen.findByText(
      "No loan history found for this equipment.",
    );
    await act(async () => first.resolve(jsonResponse([active])));
    expect(empty).toBeInTheDocument();
    expect(screen.queryByText("Sam Rivera")).not.toBeInTheDocument();
    expect(fetch.mock.calls.at(-1)[0]).toBe(
      `${laravelBase}/equipment/4/history`,
    );
  });
});
