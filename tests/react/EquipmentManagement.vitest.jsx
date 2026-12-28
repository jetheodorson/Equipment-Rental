import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { MemoryRouter, Routes, Route } from "react-router-dom";

import Equipment from "../../src/Equipment";
import { useUser } from "../../src/context/UserContext";

// Exercise the real Laravel API client and Sanctum initialization.
vi.mock("../../src/authProvider.mjs", () => ({
  usesLaravelAuth: true,
}));

// Isolate management workflows from authentication initialization.
vi.mock("../../src/context/UserContext", () => ({
  useUser: vi.fn(),
}));

const inventory = [
  {
    id: 2,
    name: "Digital Camera",
    asset_tag: "CAM-002",
    description: "Photography equipment",
    location: "Room 204",
    status: "available",
    equipment_condition: "excellent",
    created_at: "2026-01-10 08:30:00",
    updated_at: "2026-01-12 09:15:00",
  },
  {
    id: 1,
    name: "Laptop",
    asset_tag: "LAP-001",
    description: "Development workstation",
    location: "Computer Lab",
    status: "checked_out",
    equipment_condition: "good",
    created_at: "2026-01-09 08:30:00",
    updated_at: "2026-01-11 09:15:00",
  },
];

const laravelBase = import.meta.env.VITE_LARAVEL_API_URL ?? "/api";

const csrfUrl = new URL(
  "/sanctum/csrf-cookie",
  new URL(laravelBase, window.location.origin),
).href;

const csrfToken = "equipment-management+csrf/token=";

/**
 * Construct a JSON response matching the production API client.
 */
function jsonResponse(data, status = 200) {
  return {
    ok: status >= 200 && status < 300,
    status,
    json: async () => data,
  };
}

/**
 * Simulate Sanctum issuing an encoded browser XSRF cookie.
 */
function issueCsrfCookie() {
  document.cookie = `XSRF-TOKEN=${encodeURIComponent(csrfToken)}; Path=/`;

  return Promise.resolve(jsonResponse(null, 204));
}

/**
 * Render equipment management using an authenticated account.
 */
function renderEquipment(role = "lab_staff", path = "/equipment") {
  useUser.mockReturnValue({
    user: {
      id: 42,
      name: "Equipment Management Test",
      email: "management@example.com",
      role,
    },
  });

  return render(
    <MemoryRouter initialEntries={[path]}>
      <Routes>
        <Route path="/equipment" element={<Equipment />} />
        <Route path="/equipment/:equipmentId" element={<Equipment />} />
      </Routes>
    </MemoryRouter>,
  );
}

/**
 * Retrieve an equipment table row by equipment name.
 */
function equipmentRow(name) {
  return screen.getByText(name).closest("tr");
}

/**
 * Open the equipment creation form.
 */
async function openAddForm(user) {
  await user.click(
    await screen.findByRole("button", {
      name: /\+ add equipment/i,
    }),
  );

  await screen.findByRole("heading", {
    name: "Add Equipment",
  });
}

/**
 * Open an existing equipment editing form.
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
 * Open the equipment deletion confirmation dialog.
 */
async function openDeleteDialog(user, name) {
  await screen.findByText(name);

  const dialog = document.querySelector("dialog");

  // Provide native dialog behavior when unavailable in JSDOM.
  if (typeof dialog.showModal !== "function") {
    dialog.showModal = function () {
      this.setAttribute("open", "");
    };
  }

  if (typeof dialog.close !== "function") {
    dialog.close = function () {
      this.removeAttribute("open");
    };
  }

  await user.click(
    within(equipmentRow(name)).getByRole("button", {
      name: "Delete",
    }),
  );

  return screen.findByRole("dialog", {
    name: "Delete Equipment",
  });
}

/**
 * Populate required equipment creation fields.
 */
async function fillRequiredFields(
  user,
  name = "Projector",
  assetTag = "PRO-003",
) {
  await user.type(screen.getByLabelText(/equipment name/i), name);
  await user.type(screen.getByLabelText(/asset tag/i), assetTag);
}

/**
 * Verify Sanctum initialization uses the selected Laravel origin
 * and includes browser credentials.
 */
function expectCsrfInitialization(callNumber = 2) {
  expect(fetch).toHaveBeenNthCalledWith(callNumber, csrfUrl, {
    method: "GET",
    credentials: "include",
    headers: {
      Accept: "application/json",
    },
    cache: "no-store",
  });
}

/**
 * Verify credentialed Laravel management request headers.
 */
function expectManagementRequest(method, path, callNumber = 3) {
  const [url, options] = fetch.mock.calls[callNumber - 1];

  expect(url).toBe(`${laravelBase}${path}`);
  expect(options.method).toBe(method);
  expect(options.credentials).toBe("include");

  expect(options.headers).toEqual(
    expect.objectContaining({
      Accept: "application/json",
      "X-XSRF-TOKEN": csrfToken,
    }),
  );

  if (method !== "DELETE") {
    expect(options.headers["Content-Type"]).toBe("application/json");
  }

  return options;
}

/**
 * Verify inventory is retrieved through the Laravel provider.
 */
function expectInventoryRequest(callNumber) {
  expect(fetch).toHaveBeenNthCalledWith(
    callNumber,
    `${laravelBase}/equipment`,
    expect.objectContaining({
      method: "GET",
      credentials: "include",
    }),
  );
}

describe("Native Laravel equipment management", () => {
  beforeEach(() => {
    vi.resetAllMocks();

    document.cookie = "XSRF-TOKEN=; Max-Age=0; Path=/";

    vi.stubGlobal("fetch", vi.fn());
  });

  afterEach(() => {
    document.cookie = "XSRF-TOKEN=; Max-Age=0; Path=/";

    vi.unstubAllGlobals();
  });

  for (const role of ["lab_staff", "department_lead"]) {
    test(`${role} receives the correct equipment creation defaults`, async () => {
      const user = userEvent.setup();

      fetch.mockResolvedValueOnce(jsonResponse(inventory));

      renderEquipment(role);

      await openAddForm(user);

      expect(screen.getByLabelText(/equipment name/i)).toHaveValue("");
      expect(screen.getByLabelText(/asset tag/i)).toHaveValue("");
      expect(screen.getByLabelText(/description/i)).toHaveValue("");
      expect(screen.getByLabelText(/location/i)).toHaveValue("");
      expect(screen.getByLabelText(/^status/i)).toHaveValue("available");
      expect(screen.getByLabelText(/^condition/i)).toHaveValue("good");

      expect(screen.getByLabelText(/equipment name/i)).toHaveAttribute(
        "maxlength",
        "150",
      );

      expect(screen.getByLabelText(/asset tag/i)).toHaveAttribute(
        "maxlength",
        "100",
      );

      expect(screen.getByLabelText(/location/i)).toHaveAttribute(
        "maxlength",
        "150",
      );

      expect(fetch).toHaveBeenCalledTimes(1);

      expectInventoryRequest(1);
    });

    test(`${role} creates equipment through the native Laravel API`, async () => {
      const user = userEvent.setup();

      const created = {
        id: 3,
        name: "Projector",
        asset_tag: "PRO-003",
        description: "Presentation equipment",
        location: "Room 305",
        status: "available",
        equipment_condition: "good",
        created_at: "2026-01-15 09:00:00",
        updated_at: "2026-01-15 09:00:00",
      };

      fetch
        .mockResolvedValueOnce(jsonResponse(inventory))
        .mockImplementationOnce(issueCsrfCookie)
        .mockResolvedValueOnce(
          jsonResponse(
            {
              message: "Equipment added successfully",
              equipmentId: 3,
            },
            201,
          ),
        )
        .mockResolvedValueOnce(jsonResponse([created, ...inventory]));

      renderEquipment(role);

      await openAddForm(user);

      await fillRequiredFields(user);

      await user.type(
        screen.getByLabelText(/description/i),
        "Presentation equipment",
      );

      await user.type(screen.getByLabelText(/location/i), "Room 305");

      await user.click(
        screen.getByRole("button", {
          name: "Add Equipment",
        }),
      );

      expect(await screen.findByText("Projector")).toBeInTheDocument();

      expect(
        screen.getByText("Equipment added successfully!"),
      ).toBeInTheDocument();

      expect(fetch).toHaveBeenCalledTimes(4);

      expectInventoryRequest(1);
      expectCsrfInitialization();

      const options = expectManagementRequest("POST", "/equipment");

      expect(JSON.parse(options.body)).toEqual({
        name: "Projector",
        asset_tag: "PRO-003",
        description: "Presentation equipment",
        location: "Room 305",
        status: "available",
        equipment_condition: "good",
      });

      expectInventoryRequest(4);

      expect(screen.getByText("PRO-003")).toBeInTheDocument();
      expect(screen.getByText("Room 305")).toBeInTheDocument();
    });

    test(`${role} updates equipment through the native Laravel API`, async () => {
      const user = userEvent.setup();

      const refreshedInventory = inventory.map((item) =>
        item.id === 2
          ? {
              ...item,
              location: "Updated Room 500",
            }
          : item,
      );

      fetch
        .mockResolvedValueOnce(jsonResponse(inventory))
        .mockImplementationOnce(issueCsrfCookie)
        .mockResolvedValueOnce(
          jsonResponse({
            message: "Equipment updated successfully",
          }),
        )
        .mockResolvedValueOnce(jsonResponse(refreshedInventory));

      renderEquipment(role);

      await openEditForm(user, "Digital Camera");

      const location = screen.getByLabelText(/location/i);

      await user.clear(location);
      await user.type(location, "Updated Room 500");

      await user.click(
        screen.getByRole("button", {
          name: "Save Changes",
        }),
      );

      expect(await screen.findByText("Updated Room 500")).toBeInTheDocument();

      expect(
        screen.getByText("Equipment updated successfully!"),
      ).toBeInTheDocument();

      expect(fetch).toHaveBeenCalledTimes(4);

      expectInventoryRequest(1);
      expectCsrfInitialization();

      const options = expectManagementRequest("PUT", "/equipment/2");

      expect(JSON.parse(options.body)).toEqual({
        name: "Digital Camera",
        asset_tag: "CAM-002",
        description: "Photography equipment",
        location: "Updated Room 500",
        status: "available",
        equipment_condition: "excellent",
        preserve_status: true,
        preserve_condition: true,
      });

      expectInventoryRequest(4);
    });
  }

  test("Equipment creation cancellation does not initialize CSRF or submit data", async () => {
    const user = userEvent.setup();

    fetch.mockResolvedValueOnce(jsonResponse(inventory));

    renderEquipment();

    await openAddForm(user);

    await fillRequiredFields(user);

    await user.click(screen.getByRole("button", { name: "Cancel" }));

    expect(await screen.findByText("Digital Camera")).toBeInTheDocument();

    expect(fetch).toHaveBeenCalledTimes(1);

    expectInventoryRequest(1);
  });

  test("Duplicate asset tags are rejected before CSRF initialization", async () => {
    const user = userEvent.setup();

    fetch.mockResolvedValueOnce(jsonResponse(inventory));

    renderEquipment();

    await openAddForm(user);

    await fillRequiredFields(user, "Duplicate Camera", "cam-002");

    await user.click(
      screen.getByRole("button", {
        name: "Add Equipment",
      }),
    );

    await waitFor(() => {
      expect(
        screen.getByText("This asset tag is already in use."),
      ).toBeInTheDocument();
    });

    expect(fetch).toHaveBeenCalledTimes(1);

    expectInventoryRequest(1);
  });

  for (const role of ["lab_staff", "department_lead"]) {
    test(`${role} must confirm equipment deletion before submission`, async () => {
      const user = userEvent.setup();

      fetch.mockResolvedValueOnce(jsonResponse(inventory));

      renderEquipment(role);

      const dialog = await openDeleteDialog(user, "Digital Camera");

      expect(
        within(dialog).getByText(
          "Are you sure you want to delete Digital Camera (CAM-002)?",
        ),
      ).toBeInTheDocument();

      expect(
        within(dialog).getByRole("button", { name: "Cancel" }),
      ).toBeInTheDocument();

      expect(
        within(dialog).getByRole("button", { name: /delete/i }),
      ).toBeInTheDocument();

      // Opening the dialog must not initiate a deletion.
      expect(fetch).toHaveBeenCalledTimes(1);

      expectInventoryRequest(1);
    });

    test(`${role} can cancel equipment deletion without API changes`, async () => {
      const user = userEvent.setup();

      fetch.mockResolvedValueOnce(jsonResponse(inventory));

      renderEquipment(role);

      const dialog = await openDeleteDialog(user, "Digital Camera");

      await user.click(
        within(dialog).getByRole("button", {
          name: "Cancel",
        }),
      );

      await waitFor(() => {
        expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
      });

      expect(screen.getByText("Digital Camera")).toBeInTheDocument();
      expect(screen.getByText("CAM-002")).toBeInTheDocument();
      expect(screen.getByText("Laptop")).toBeInTheDocument();

      expect(fetch).toHaveBeenCalledTimes(1);

      expectInventoryRequest(1);
    });

    test(`${role} deletes equipment through the native Laravel API`, async () => {
      const user = userEvent.setup();

      fetch
        .mockResolvedValueOnce(jsonResponse(inventory))
        .mockImplementationOnce(issueCsrfCookie)
        .mockResolvedValueOnce(
          jsonResponse({
            message: "Equipment deleted successfully",
          }),
        );

      renderEquipment(role);

      const dialog = await openDeleteDialog(user, "Digital Camera");

      await user.click(
        within(dialog).getByRole("button", {
          name: /delete/i,
        }),
      );

      expect(
        await screen.findByText("Equipment deleted successfully!"),
      ).toBeInTheDocument();

      expect(fetch).toHaveBeenCalledTimes(3);

      expectInventoryRequest(1);
      expectCsrfInitialization();

      const options = expectManagementRequest("DELETE", "/equipment/2");

      // React sends equipment deletion without a request body.
      expect(options.body).toBeUndefined();

      expect(options.headers).not.toHaveProperty("Content-Type");

      // Only the deleted equipment should disappear.
      expect(screen.queryByText("Digital Camera")).not.toBeInTheDocument();
      expect(screen.queryByText("CAM-002")).not.toBeInTheDocument();

      expect(screen.getByText("Laptop")).toBeInTheDocument();
      expect(screen.getByText("LAP-001")).toBeInTheDocument();

      expect(
        screen.getByText(/showing 1 of 1 equipment items/i),
      ).toBeInTheDocument();

      expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
    });

    test(`${role} receives historical loan deletion conflict feedback`, async () => {
      const user = userEvent.setup();

      const errorMessage =
        "Equipment has related records and cannot be deleted";

      fetch
        .mockResolvedValueOnce(jsonResponse(inventory))
        .mockImplementationOnce(issueCsrfCookie)
        .mockResolvedValueOnce(
          jsonResponse(
            {
              error: errorMessage,
            },
            409,
          ),
        );

      renderEquipment(role);

      const dialog = await openDeleteDialog(user, "Laptop");

      await user.click(
        within(dialog).getByRole("button", {
          name: /delete/i,
        }),
      );

      expect(await screen.findByRole("alert")).toHaveTextContent(errorMessage);

      expect(fetch).toHaveBeenCalledTimes(3);

      expectInventoryRequest(1);
      expectCsrfInitialization();

      expectManagementRequest("DELETE", "/equipment/1");

      // Failed deletion must preserve all existing inventory.
      expect(screen.getByText("Digital Camera")).toBeInTheDocument();
      expect(screen.getByText("Laptop")).toBeInTheDocument();
      expect(screen.getByText("LAP-001")).toBeInTheDocument();

      expect(
        screen.getByText(/showing 2 of 2 equipment items/i),
      ).toBeInTheDocument();

      expect(
        screen.queryByText("Equipment deleted successfully!"),
      ).not.toBeInTheDocument();
    });
  }

  test.each([
    [400, "Valid equipment name and asset tag are required"],
    [409, "Asset tag already exists"],
    [500, "Failed to add equipment"],
  ])(
    "Equipment creation handles HTTP %i without losing submitted data",
    async (status, errorMessage) => {
      const user = userEvent.setup();

      fetch
        .mockResolvedValueOnce(jsonResponse(inventory))
        .mockImplementationOnce(issueCsrfCookie)
        .mockResolvedValueOnce(jsonResponse({ error: errorMessage }, status));

      renderEquipment();

      await openAddForm(user);

      await fillRequiredFields(user);

      await user.click(
        screen.getByRole("button", {
          name: "Add Equipment",
        }),
      );

      expect(await screen.findByRole("alert")).toHaveTextContent(errorMessage);

      expect(fetch).toHaveBeenCalledTimes(3);

      expectInventoryRequest(1);
      expectCsrfInitialization();

      expectManagementRequest("POST", "/equipment");

      // Preserve submitted information for correction.
      expect(screen.getByLabelText(/equipment name/i)).toHaveValue("Projector");

      expect(screen.getByLabelText(/asset tag/i)).toHaveValue("PRO-003");

      expect(
        screen.getByRole("button", { name: "Add Equipment" }),
      ).toBeEnabled();

      expect(
        screen.queryByText("Equipment added successfully!"),
      ).not.toBeInTheDocument();
    },
  );

  test.each([
    [400, "Invalid equipment data"],
    [404, "Equipment not found"],
    [409, "Asset tag already exists"],
    [500, "Failed to update equipment"],
  ])(
    "Equipment modification handles HTTP %i without losing edits",
    async (status, errorMessage) => {
      const user = userEvent.setup();

      fetch
        .mockResolvedValueOnce(jsonResponse(inventory))
        .mockImplementationOnce(issueCsrfCookie)
        .mockResolvedValueOnce(jsonResponse({ error: errorMessage }, status));

      renderEquipment("department_lead");

      await openEditForm(user, "Digital Camera");

      const location = screen.getByLabelText(/location/i);

      await user.clear(location);
      await user.type(location, "Updated Room 500");

      await user.click(
        screen.getByRole("button", {
          name: "Save Changes",
        }),
      );

      expect(await screen.findByRole("alert")).toHaveTextContent(errorMessage);

      expect(fetch).toHaveBeenCalledTimes(3);

      expectInventoryRequest(1);
      expectCsrfInitialization();

      expectManagementRequest("PUT", "/equipment/2");

      expect(screen.getByLabelText(/location/i)).toHaveValue(
        "Updated Room 500",
      );

      expect(
        screen.getByRole("button", { name: "Save Changes" }),
      ).toBeEnabled();

      expect(
        screen.queryByText("Equipment updated successfully!"),
      ).not.toBeInTheDocument();
    },
  );

  test("Active loan status conflicts preserve the equipment edit form", async () => {
    const user = userEvent.setup();

    const errorMessage =
      "Equipment status cannot be changed while an active loan exists.";

    fetch
      .mockResolvedValueOnce(jsonResponse(inventory))
      .mockImplementationOnce(issueCsrfCookie)
      .mockResolvedValueOnce(jsonResponse({ error: errorMessage }, 409));

    renderEquipment();

    await openEditForm(user, "Laptop");

    const status = screen.getByLabelText(/^status/i);

    await user.selectOptions(status, "available");

    await user.click(
      screen.getByRole("button", {
        name: "Save Changes",
      }),
    );

    expect(await screen.findByRole("alert")).toHaveTextContent(errorMessage);

    expect(fetch).toHaveBeenCalledTimes(3);

    expectInventoryRequest(1);
    expectCsrfInitialization();

    const options = expectManagementRequest("PUT", "/equipment/1");

    const payload = JSON.parse(options.body);

    expect(payload.status).toBe("available");
    expect(payload.preserve_condition).toBe(true);
    expect(payload).not.toHaveProperty("preserve_status");

    expect(screen.getByLabelText(/^status/i)).toHaveValue("available");

    expect(screen.getByRole("button", { name: "Save Changes" })).toBeEnabled();
  });

  test("Failed CSRF initialization prevents equipment creation", async () => {
    const user = userEvent.setup();

    fetch
      .mockResolvedValueOnce(jsonResponse(inventory))
      .mockResolvedValueOnce(jsonResponse({}, 500));

    renderEquipment();

    await openAddForm(user);

    await fillRequiredFields(user);

    await user.click(
      screen.getByRole("button", {
        name: "Add Equipment",
      }),
    );

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Unable to initialize CSRF protection.",
    );

    expect(fetch).toHaveBeenCalledTimes(2);

    expectInventoryRequest(1);
    expectCsrfInitialization();

    // No equipment creation request should have been submitted.
    expect(
      fetch.mock.calls.some(([, options]) => options.method === "POST"),
    ).toBe(false);
  });

  test("Missing XSRF cookies prevent equipment modification", async () => {
    const user = userEvent.setup();

    fetch
      .mockResolvedValueOnce(jsonResponse(inventory))
      .mockResolvedValueOnce(jsonResponse(null, 204));

    renderEquipment();

    await openEditForm(user, "Digital Camera");

    await user.click(
      screen.getByRole("button", {
        name: "Save Changes",
      }),
    );

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Laravel CSRF token is unavailable.",
    );

    expect(fetch).toHaveBeenCalledTimes(2);

    expectInventoryRequest(1);
    expectCsrfInitialization();

    expect(
      fetch.mock.calls.some(([, options]) => options.method === "PUT"),
    ).toBe(false);
  });

  test("Equipment deletion network failures preserve inventory without retrying", async () => {
    const user = userEvent.setup();

    fetch
      .mockResolvedValueOnce(jsonResponse(inventory))
      .mockImplementationOnce(issueCsrfCookie)
      .mockRejectedValueOnce(new Error("Network connection failed"));

    renderEquipment();

    const dialog = await openDeleteDialog(user, "Digital Camera");

    await user.click(
      within(dialog).getByRole("button", {
        name: /delete/i,
      }),
    );

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Network connection failed",
    );

    expect(fetch).toHaveBeenCalledTimes(3);

    expectInventoryRequest(1);
    expectCsrfInitialization();

    expectManagementRequest("DELETE", "/equipment/2");

    expect(screen.getByText("Digital Camera")).toBeInTheDocument();
    expect(screen.getByText("CAM-002")).toBeInTheDocument();
    expect(screen.getByText("Laptop")).toBeInTheDocument();

    expect(
      screen.queryByText("Equipment deleted successfully!"),
    ).not.toBeInTheDocument();
  });

  for (const method of ["POST", "PUT", "DELETE"]) {
    test.each([
      [401, "Authentication required"],
      [403, "This action is unauthorized."],
      [419, "CSRF token mismatch."],
    ])(
      `${method} equipment requests handle HTTP %i without Express fallback`,
      async (status, errorMessage) => {
        const user = userEvent.setup();

        fetch
          .mockResolvedValueOnce(jsonResponse(inventory))
          .mockImplementationOnce(issueCsrfCookie)
          .mockResolvedValueOnce(
            jsonResponse(
              status === 403
                ? { message: errorMessage }
                : { error: errorMessage },
              status,
            ),
          );

        renderEquipment();

        if (method === "POST") {
          await openAddForm(user);

          await fillRequiredFields(user);

          await user.click(
            screen.getByRole("button", {
              name: "Add Equipment",
            }),
          );
        }

        if (method === "PUT") {
          await openEditForm(user, "Digital Camera");

          await user.click(
            screen.getByRole("button", {
              name: "Save Changes",
            }),
          );
        }

        if (method === "DELETE") {
          const dialog = await openDeleteDialog(user, "Digital Camera");

          await user.click(
            within(dialog).getByRole("button", {
              name: /delete/i,
            }),
          );
        }

        expect(await screen.findByRole("alert")).toHaveTextContent(
          errorMessage,
        );

        expect(fetch).toHaveBeenCalledTimes(3);

        expectInventoryRequest(1);
        expectCsrfInitialization();

        const path = method === "POST" ? "/equipment" : "/equipment/2";

        expectManagementRequest(method, path);

        // Verify every request used the configured Laravel endpoints.
        expect(fetch.mock.calls.map(([url]) => url)).toEqual([
          `${laravelBase}/equipment`,
          csrfUrl,
          `${laravelBase}${path}`,
        ]);

        // Never retry an unsuccessful state-changing operation.
        expect(
          fetch.mock.calls.filter(([, options]) => options.method === method),
        ).toHaveLength(1);

        expect(
          screen.queryByText(/equipment added successfully/i),
        ).not.toBeInTheDocument();

        expect(
          screen.queryByText(/equipment updated successfully/i),
        ).not.toBeInTheDocument();

        expect(
          screen.queryByText(/equipment deleted successfully/i),
        ).not.toBeInTheDocument();
      },
    );
  }

  test("Successful creation followed by refresh failure does not repeat creation", async () => {
    const user = userEvent.setup();

    fetch
      .mockResolvedValueOnce(jsonResponse(inventory))
      .mockImplementationOnce(issueCsrfCookie)
      .mockResolvedValueOnce(
        jsonResponse(
          {
            message: "Equipment added successfully",
            equipmentId: 3,
          },
          201,
        ),
      )
      .mockResolvedValueOnce(
        jsonResponse(
          {
            error: "Failed to retrieve equipment",
          },
          500,
        ),
      );

    renderEquipment();

    await openAddForm(user);

    await fillRequiredFields(user);

    await user.click(
      screen.getByRole("button", {
        name: "Add Equipment",
      }),
    );

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Equipment was saved, but the inventory could not be refreshed. Please reload the page.",
    );

    expect(fetch).toHaveBeenCalledTimes(4);

    expectInventoryRequest(1);
    expectCsrfInitialization();
    expectManagementRequest("POST", "/equipment");
    expectInventoryRequest(4);

    expect(
      fetch.mock.calls.filter(([, options]) => options.method === "POST"),
    ).toHaveLength(1);

    expect(
      screen.queryByRole("heading", { name: "Add Equipment" }),
    ).not.toBeInTheDocument();

    expect(
      screen.getByText("Equipment added successfully!"),
    ).toBeInTheDocument();
  });

  test("Successful modification followed by refresh failure does not repeat the update", async () => {
    const user = userEvent.setup();

    fetch
      .mockResolvedValueOnce(jsonResponse(inventory))
      .mockImplementationOnce(issueCsrfCookie)
      .mockResolvedValueOnce(
        jsonResponse({
          message: "Equipment updated successfully",
        }),
      )
      .mockRejectedValueOnce(new Error("Inventory unavailable"));

    renderEquipment("department_lead");

    await openEditForm(user, "Digital Camera");

    const location = screen.getByLabelText(/location/i);

    await user.clear(location);
    await user.type(location, "Updated Room 500");

    await user.click(
      screen.getByRole("button", {
        name: "Save Changes",
      }),
    );

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Equipment was saved, but the inventory could not be refreshed. Please reload the page.",
    );

    expect(fetch).toHaveBeenCalledTimes(4);

    expectInventoryRequest(1);
    expectCsrfInitialization();
    expectManagementRequest("PUT", "/equipment/2");
    expectInventoryRequest(4);

    expect(
      fetch.mock.calls.filter(([, options]) => options.method === "PUT"),
    ).toHaveLength(1);

    expect(
      screen.queryByRole("heading", { name: "Edit Equipment" }),
    ).not.toBeInTheDocument();

    expect(
      screen.getByText("Equipment updated successfully!"),
    ).toBeInTheDocument();
  });
});
