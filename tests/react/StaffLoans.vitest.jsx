import { beforeEach, expect, test, vi } from "vitest";
import {
  act,
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import { MemoryRouter, Routes, Route } from "react-router-dom";
import Dashboard from "../../src/Dashboard";
import Header from "../../src/Header";
import Loans from "../../src/Loans";
import OverdueEquipment from "../../src/OverdueEquipment";
import ActiveUserLoans from "../../src/ActiveUserLoans";
import UserHistory from "../../src/UserHistory";
import Users from "../../src/Users";

vi.mock("../../src/authProvider.mjs", () => ({ usesLaravelAuth: true }));
vi.mock("../../src/context/UserContext", () => ({
  useUser: () => ({ user: { id: 9, role: "lab_staff", name: "Lee" } }),
}));

const base = import.meta.env.VITE_LARAVEL_API_URL ?? "/api";
const staff = { id: 9, role: "department_lead", name: "Lee" };
const late = {
  id: 1,
  equipment_id: 7,
  equipment_name: "Camera",
  asset_tag: "CA7",
  borrower_id: 3,
  borrower_name: "Sam",
  borrower_email: "sam@example.com",
  checkout_date: "2032-02-20 23:59:59",
  due_date: "2032-02-29",
  return_date: null,
  status: "overdue",
  is_overdue: 1,
  due_this_week: 0,
};
const current = {
  ...late,
  id: 2,
  equipment_id: 8,
  equipment_name: "Tripod",
  asset_tag: "TR8",
  checkout_date: "2032-02-25 01:00:00",
  due_date: "2032-03-01",
  status: "active",
  is_overdue: 0,
  due_this_week: 1,
};
const closed = {
  ...late,
  id: 3,
  equipment_name: "Lens",
  return_date: "2032-03-02 00:00:01",
  status: "returned",
  is_overdue: 0,
  return_condition: "good",
};
const equipment = [late, current].map((row) => ({
  id: row.equipment_id,
  name: row.equipment_name,
  asset_tag: row.asset_tag,
  status: "checked_out",
}));

function response(data, status = 200) {
  return { ok: status < 400, status, json: async () => data };
}

function checkRequests(...paths) {
  expect(fetch.mock.calls.map(([url]) => url)).toEqual(
    paths.map((path) => base + path),
  );
  for (const [, options] of fetch.mock.calls) {
    expect(options).toMatchObject({
      method: "GET",
      credentials: "include",
      body: undefined,
    });
  }
}

beforeEach(() => vi.stubGlobal("fetch", vi.fn()));

test("staff dashboard uses numeric flags and counts overdue items as outstanding", async () => {
  fetch
    .mockResolvedValueOnce(response(equipment))
    .mockResolvedValueOnce(response([current, late]));
  render(
    <MemoryRouter>
      <Dashboard user={staff} />
    </MemoryRouter>,
  );
  const stats = await screen.findByLabelText("Equipment and loan summary");
  expect(
    within(stats).getByText("Active loans").parentElement,
  ).toHaveTextContent("Active loans2");
  expect(
    within(stats).getByText("Overdue loans").parentElement,
  ).toHaveTextContent("Overdue loans1");
  expect(
    screen.getByRole("region", { name: "Overdue loans" }),
  ).toHaveTextContent("Camera");
  expect(
    screen.getByRole("region", { name: "Due this week" }),
  ).toHaveTextContent("Tripod");
  expect(screen.getByText("Feb 29, 2032")).toBeInTheDocument();
  expect(
    screen.getAllByRole("link", { name: late.borrower_email })[0],
  ).toHaveAttribute("href", "mailto:sam@example.com");
  checkRequests("/equipment", "/loans/active");
});

test("dashboard failure is distinct from a zero count and never falls back", async () => {
  fetch
    .mockResolvedValueOnce(response(equipment))
    .mockResolvedValueOnce(response({ error: "Read failed" }, 500));
  render(
    <MemoryRouter>
      <Dashboard user={staff} />
    </MemoryRouter>,
  );
  await screen.findByText(/Unable to load the dashboard: Read failed/);
  expect(screen.queryByText("Active loans")).not.toBeInTheDocument();
  checkRequests("/equipment", "/loans/active");
});

test("active, overdue and all filters preserve completed rows without more requests", async () => {
  fetch.mockResolvedValueOnce(response([late, current, closed]));
  render(
    <MemoryRouter>
      <Loans />
    </MemoryRouter>,
  );
  await screen.findByText("Camera");
  expect(screen.getByText("Tripod")).toBeInTheDocument();
  expect(screen.queryByText("Lens")).not.toBeInTheDocument();
  fireEvent.click(screen.getByRole("button", { name: "Overdue" }));
  expect(screen.queryByText("Tripod")).not.toBeInTheDocument();
  expect(screen.getByText("Camera")).toBeInTheDocument();
  fireEvent.click(screen.getByRole("button", { name: "All" }));
  expect(screen.getByText("Lens").closest("tr")).toHaveTextContent("Returned");
  expect(screen.getAllByRole("button", { name: "Check In" })).toHaveLength(2);
  checkRequests("/loans");
});

test("overdue view sorts by days late in either direction", async () => {
  fetch.mockResolvedValueOnce(
    response([
      { ...late, days_overdue: 5 },
      { ...current, days_overdue: 2 },
    ]),
  );
  render(<OverdueEquipment />);
  await screen.findByText("Total overdue loans: 2");
  expect(screen.getAllByRole("row")[1]).toHaveTextContent("Camera");
  fireEvent.change(screen.getByRole("combobox"), { target: { value: "asc" } });
  expect(screen.getAllByRole("row")[1]).toHaveTextContent("Tripod");
  checkRequests("/loans/overdue");
});

function lookup(id) {
  fireEvent.change(screen.getByLabelText("User ID"), { target: { value: id } });
  fireEvent.click(screen.getByRole("button", { name: "Check" }));
}

for (const [View, path, empty] of [
  [ActiveUserLoans, "/loans/borrower/", "User does not have any active loans."],
  [
    UserHistory,
    "/loans/borrower/history/",
    "User does not have any loan history.",
  ],
]) {
  test(
    path + " displays newest first and joins numeric equipment IDs",
    async () => {
      const history = View === UserHistory;
      fetch
        .mockResolvedValueOnce(response([history ? closed : late, current]))
        .mockResolvedValueOnce(response(equipment));
      render(<View />);
      lookup("3");
      await screen.findByText("Camera");
      expect(screen.getAllByRole("row")[1]).toHaveTextContent("Tripod");
      expect(screen.getByText("CA7")).toBeInTheDocument();
      if (history) {
        expect(screen.getByText("Mar 2, 2032")).toBeInTheDocument();
        expect(screen.getByText("good")).toBeInTheDocument();
      }
      checkRequests(path + "3", "/equipment");
    },
  );

  test(
    path + " rejects invalid IDs and separates missing from empty",
    async () => {
      fetch
        .mockResolvedValueOnce(response({ error: "User not found." }, 404))
        .mockResolvedValueOnce(response([]));
      render(<View />);
      lookup("0");
      await screen.findByText("Enter a positive user ID.");
      lookup("89");
      await screen.findByText("User not found.");
      lookup("3");
      await screen.findByText(empty);
      checkRequests(path + "89", path + "3");
    },
  );

  test(
    path + " ignores an older lookup after the selected account changes",
    async () => {
      const old = Promise.withResolvers();
      fetch
        .mockReturnValueOnce(old.promise)
        .mockResolvedValueOnce(response([]));
      render(<View />);
      lookup("3");
      lookup("4");
      await screen.findByText(empty);
      await act(async () => old.resolve(response([late])));
      expect(screen.getByText(empty)).toBeInTheDocument();
      checkRequests(path + "3", path + "4");
    },
  );
}

test("a successful check-in clears the overdue badge without navigating away", async () => {
  let returned = false;
  fetch.mockImplementation(async (url, options) => {
    if (url.endsWith("/sanctum/csrf-cookie")) {
      document.cookie = "XSRF-TOKEN=test; Path=/";
      return response(null, 204);
    }
    if (options.method === "PATCH") {
      returned = true;
      return response({ message: "Returned" });
    }
    if (url === base + "/loans/overdue")
      return response(returned ? [] : [late]);
    if (url === base + "/loans") return response(returned ? [closed] : [late]);
    throw new Error("Unexpected request " + url);
  });
  render(
    <MemoryRouter>
      <Header />
      <Loans />
    </MemoryRouter>,
  );
  await screen.findByLabelText("1 overdue");
  fireEvent.click(await screen.findByRole("button", { name: "Check In" }));
  fireEvent.change(screen.getByLabelText(/^Return condition/), {
    target: { value: "working" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Confirm Check-In" }));
  await screen.findByText("Equipment checked in successfully.");
  await waitFor(() =>
    expect(screen.queryByLabelText("1 overdue")).not.toBeInTheDocument(),
  );
  expect(
    fetch.mock.calls.filter(([url]) => url === base + "/loans/overdue"),
  ).toHaveLength(2);
  document.cookie = "XSRF-TOKEN=; Max-Age=0; Path=/";
});

test("staff search and filter the directory before opening one user's loan history", async () => {
  const borrower = {
    id: 3,
    role: "borrower",
    name: "Sam",
    email: "sam@example.com",
    is_active: 1,
  };
  const directory = [
    borrower,
    { ...staff, email: "lee@example.com", is_active: 1 },
  ];
  fetch.mockImplementation(async (url) => {
    if (url === base + "/users") return response(directory);
    if (url === base + "/loans/borrower/history/3")
      return response([closed, current]);
    if (url === base + "/equipment") return response(equipment);
    throw new Error("Unexpected path " + url);
  });
  render(
    <MemoryRouter initialEntries={["/users"]}>
      <Routes>
        <Route path="/users" element={<Users />} />
        <Route path="/users/:userId" element={<Users />} />
      </Routes>
    </MemoryRouter>,
  );
  const search = await screen.findByRole("searchbox");
  fireEvent.change(search, { target: { value: "SAM@" } });
  expect(screen.getByText("Showing 1 of 2 users")).toBeInTheDocument();
  fireEvent.change(screen.getByLabelText("Role"), {
    target: { value: "department_lead" },
  });
  expect(screen.getByText("Showing 0 of 2 users")).toBeInTheDocument();
  fireEvent.change(screen.getByLabelText("Role"), {
    target: { value: "borrower" },
  });
  checkRequests("/users");
  fireEvent.click(screen.getByRole("button", { name: "View" }));
  await screen.findByText("Total Loans");
  expect(screen.getByText("Total Loans").parentElement).toHaveTextContent(
    "Total Loans2",
  );
  expect(screen.getByText("Active Loans").parentElement).toHaveTextContent(
    "Active Loans1",
  );
  expect(screen.getByText("Camera").closest("tr")).toHaveTextContent(
    "Returned",
  );
  expect(screen.getByText("Tripod").closest("tr")).toHaveTextContent(
    "Not returned",
  );
  expect(
    fetch.mock.calls.filter(([url]) => url.includes("/loans/")),
  ).toHaveLength(1);
});
