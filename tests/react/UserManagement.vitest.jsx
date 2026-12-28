import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { MemoryRouter, Route, Routes } from "react-router-dom";

import Users from "../../src/Users";
import ViewUsers from "../../src/ViewUsers";
import AddUser from "../../src/AddUser";
import { useUser } from "../../src/context/UserContext";

vi.mock("../../src/authProvider.mjs", () => ({ usesLaravelAuth: true }));
vi.mock("../../src/context/UserContext", () => ({ useUser: vi.fn() }));

const base = import.meta.env.VITE_LARAVEL_API_URL ?? "/api";
const csrf = new URL(
  "/sanctum/csrf-cookie",
  new URL(base, window.location.origin),
).href;
const borrower = {
  id: 2,
  name: "Jamie Doe",
  email: "jamie@example.com",
  role: "borrower",
  is_active: 1,
};
const lead = {
  id: 1,
  name: "Dee Lee",
  email: "dee@example.com",
  role: "department_lead",
  is_active: 1,
};
const list = [borrower, lead];

function response(data, status = 200) {
  return { ok: status < 400, status, json: async () => data };
}

function open(role = "lab_staff", path = "/users", rows = list) {
  const setUser = vi.fn();
  useUser.mockReturnValue({
    user: { ...lead, role, id: role === "department_lead" ? 1 : 3 },
    setUser,
  });
  if (path !== "/add-user") fetch.mockResolvedValueOnce(response(rows));
  render(
    <MemoryRouter initialEntries={[path]}>
      <Routes>
        <Route path="/users" element={<Users />} />
        <Route path="/users/:userId" element={<Users />} />
        <Route path="/view-users" element={<ViewUsers />} />
        <Route path="/add-user" element={<AddUser />} />
      </Routes>
    </MemoryRouter>,
  );
  return setUser;
}

function queueWrite(data, status = 200) {
  fetch
    .mockImplementationOnce(async () => {
      document.cookie = "XSRF-TOKEN=user%2Btoken; Path=/";
      return response(null, 204);
    })
    .mockResolvedValueOnce(response(data, status));
}

function checkWrite(method, path, index = 1) {
  expect(fetch.mock.calls[index][0]).toBe(csrf);
  const [url, options] = fetch.mock.calls[index + 1];
  expect(url).toBe(base + path);
  expect(options.method).toBe(method);
  expect(options.credentials).toBe("include");
  expect(options.headers["X-XSRF-TOKEN"]).toBe("user+token");
  return options.body;
}

async function row(name) {
  return within((await screen.findByText(name)).closest("tr"));
}

describe("Laravel user management", () => {
  beforeEach(() => {
    vi.stubGlobal("fetch", vi.fn());
  });

  afterEach(() => {
    document.cookie = "XSRF-TOKEN=; Max-Age=0; Path=/";
  });

  test("borrowers cannot load the directory", async () => {
    open("borrower");
    expect(
      await screen.findByText(/do not have permission/i),
    ).toBeInTheDocument();
    expect(fetch).not.toHaveBeenCalled();
  });

  test("staff can view a lead but can edit only a borrower", async () => {
    open();
    expect(
      (await row(lead.name)).queryByRole("button", { name: "Edit" }),
    ).toBeNull();
    expect(
      (await row(borrower.name)).getByRole("button", { name: "Edit" }),
    ).toBeEnabled();
    expect(fetch.mock.calls[0][0]).toBe(base + "/users");
  });

  test("create preserves password spaces, excludes protected data and refreshes", async () => {
    const user = userEvent.setup();
    open("lab_staff", "/users", []);
    await user.click(await screen.findByRole("button", { name: /add user/i }));
    expect(
      within(screen.getByLabelText(/role/i)).getAllByRole("option"),
    ).toHaveLength(1);
    await user.type(screen.getByLabelText(/full name/i), "  Jamie Doe ");
    await user.type(screen.getByLabelText(/email address/i), borrower.email);
    await user.type(screen.getByLabelText(/password/i), " secret ");
    queueWrite({ message: "User created successfully", userId: 2 }, 201);
    fetch.mockResolvedValueOnce(response([borrower]));
    await user.click(screen.getByRole("button", { name: "Create User" }));
    expect(await screen.findByText(borrower.name)).toBeInTheDocument();
    expect(JSON.parse(checkWrite("POST", "/users"))).toEqual({
      name: borrower.name,
      email: borrower.email,
      role: "borrower",
      password: " secret ",
    });
    expect(fetch.mock.calls[3][0]).toBe(base + "/users");
  });

  test("duplicate and byte limits are checked before sending", async () => {
    const user = userEvent.setup();
    open();
    await user.click(await screen.findByRole("button", { name: /add user/i }));
    await user.type(
      screen.getByLabelText(/email address/i),
      borrower.email.toUpperCase(),
    );
    await user.type(screen.getByLabelText(/password/i), "é".repeat(37));
    await user.click(screen.getByRole("button", { name: "Create User" }));
    expect(
      screen.getByText("This email is already in use."),
    ).toBeInTheDocument();
    expect(screen.getByText(/cannot exceed 72 bytes/i)).toBeInTheDocument();
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  test("lead can change role and status without sending credentials", async () => {
    const user = userEvent.setup();
    open("department_lead");
    expect(
      (await row(lead.name)).getByRole("button", { name: "Delete" }),
    ).toBeDisabled();
    await user.click(
      (await row(borrower.name)).getByRole("button", { name: "Edit" }),
    );
    expect(screen.queryByLabelText(/password/i)).toBeNull();
    await user.selectOptions(screen.getByLabelText(/role/i), "lab_staff");
    await user.selectOptions(screen.getByLabelText(/account status/i), "0");
    queueWrite({ message: "User updated successfully" });
    fetch.mockResolvedValueOnce(
      response([{ ...borrower, role: "lab_staff", is_active: 0 }, lead]),
    );
    await user.click(screen.getByRole("button", { name: "Save Changes" }));
    expect(
      (await row(borrower.name)).getByText(/inactive/i),
    ).toBeInTheDocument();
    expect(JSON.parse(checkWrite("PUT", "/users/2"))).toEqual({
      name: borrower.name,
      email: borrower.email,
      role: "lab_staff",
      is_active: false,
    });
  });

  test("self-deactivation clears the current identity", async () => {
    const user = userEvent.setup();
    const setUser = open("department_lead");
    await user.click(
      (await row(lead.name)).getByRole("button", { name: "Edit" }),
    );
    await user.selectOptions(screen.getByLabelText(/account status/i), "0");
    queueWrite({ message: "User updated successfully" });
    await user.click(screen.getByRole("button", { name: "Save Changes" }));
    expect(setUser).toHaveBeenCalledWith(null);
    expect(fetch).toHaveBeenCalledTimes(3);
  });

  test.each([403, 409])(
    "HTTP %i preserves the edit form and server feedback",
    async (status) => {
      const user = userEvent.setup();
      open();
      await user.click(
        (await row(borrower.name)).getByRole("button", { name: "Edit" }),
      );
      const error =
        status === 409
          ? "Email already exists"
          : "Only department leads can manage staff accounts";
      queueWrite({ error }, status);
      await user.click(screen.getByRole("button", { name: "Save Changes" }));
      expect(await screen.findByText(error)).toBeInTheDocument();
      expect(screen.getByLabelText(/full name/i)).toHaveValue(borrower.name);
      expect(fetch).toHaveBeenCalledTimes(3);
    },
  );

  test.each([200, 409])(
    "confirmed deletion with HTTP %i respects loan history",
    async (status) => {
      const user = userEvent.setup();
      open();
      const actions = await row(borrower.name);
      const dialog = document.querySelector("dialog");
      dialog.showModal = () => dialog.setAttribute("open", "");
      dialog.close = () => dialog.removeAttribute("open");
      await user.click(actions.getByRole("button", { name: "Delete" }));
      await user.click(within(dialog).getByRole("button", { name: "Cancel" }));
      expect(fetch).toHaveBeenCalledTimes(1);
      await user.click(actions.getByRole("button", { name: "Delete" }));
      const error = "User has loan history and cannot be deleted";
      queueWrite(
        status === 200 ? { message: "User deleted successfully" } : { error },
        status,
      );
      await user.click(
        within(dialog).getByRole("button", { name: "Delete User" }),
      );
      expect(
        await screen.findByText(
          status === 200 ? "User deleted successfully!" : error,
        ),
      ).toBeInTheDocument();
      expect(Boolean(screen.queryByText(borrower.name))).toBe(status === 409);
      expect(checkWrite("DELETE", "/users/2")).toBeUndefined();
    },
  );

  test("details use the list, borrower history and inventory", async () => {
    open("lab_staff", "/users/2");
    fetch
      .mockResolvedValueOnce(response([]))
      .mockResolvedValueOnce(response([]));
    expect(
      await screen.findByText("User does not have any loan history."),
    ).toBeInTheDocument();
    expect(fetch.mock.calls.map(([url]) => url)).toEqual([
      base + "/users",
      base + "/loans/borrower/history/2",
      base + "/equipment",
    ]);
  });

  test("legacy creation uses the same API", async () => {
    const user = userEvent.setup();
    open("lab_staff", "/add-user");
    for (const [name, text] of [
      ["name", borrower.name],
      ["email", borrower.email],
      ["password", "Example"],
    ]) {
      await user.type(
        document.querySelector('input[name="' + name + '"]'),
        text,
      );
    }
    queueWrite({ userId: 2 }, 201);
    await user.click(screen.getByRole("button", { name: "Create User" }));
    expect(
      await screen.findByText("User created successfully!"),
    ).toBeInTheDocument();
    expect(JSON.parse(checkWrite("POST", "/users", 0)).role).toBe("borrower");
  });

  test("legacy deletion does not require opening the edit form", async () => {
    const user = userEvent.setup();
    vi.spyOn(window, "confirm").mockReturnValue(true);
    open("lab_staff", "/view-users");
    queueWrite({ message: "User deleted successfully" });
    await user.click(
      (await row(borrower.name)).getByRole("button", { name: "Delete" }),
    );
    expect(checkWrite("DELETE", "/users/2")).toBeUndefined();
    expect(screen.queryByText(borrower.name)).toBeNull();
  });

  test("legacy editing accepts numeric active flags", async () => {
    const user = userEvent.setup();
    open("lab_staff", "/view-users");
    await user.click(
      (await row(borrower.name)).getByRole("button", { name: "Edit" }),
    );
    await user.click(screen.getByRole("checkbox"));
    queueWrite({ message: "User updated successfully" });
    await user.click(screen.getByRole("button", { name: "Save" }));
    expect(await screen.findByText("No")).toBeInTheDocument();
    expect(JSON.parse(checkWrite("PUT", "/users/2")).is_active).toBe(false);
  });
});
