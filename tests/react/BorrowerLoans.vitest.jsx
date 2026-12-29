import { beforeEach, describe, expect, test, vi } from "vitest";
import { act, fireEvent, render, screen, within } from "@testing-library/react";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import { registerSessionFailureHandler } from "../../src/api";
import * as provider from "../../src/authProvider.mjs";
import { useUser } from "../../src/context/UserContext";
import Home from "../../src/Home";
import MyLoans from "../../src/MyLoans";

vi.mock("../../src/authProvider.mjs", () => ({ usesLaravelAuth: true }));
vi.mock("../../src/context/UserContext", () => ({ useUser: vi.fn() }));

const base = import.meta.env.VITE_LARAVEL_API_URL ?? "/api";
const empty = { message: "You currently have no active loans.", loans: [] };
const loans = [
  {
    item_name: "Camera",
    checkout_date: "2032-02-28 23:59:59",
    due_date: "2032-02-29",
    status: "overdue",
  },
  {
    item_name: "Tripod",
    checkout_date: "2032-03-01 00:00:00",
    due_date: "2032-03-01",
    status: "active",
  },
  {
    item_name: "Microphone",
    checkout_date: "2032-03-01 00:00:00",
    due_date: "2032-03-02",
    status: "active",
  },
];

function response(data, status = 200) {
  return { ok: status < 400, status, json: async () => data };
}

function borrower(id) {
  useUser.mockReturnValue({
    user: { id, name: "Sam", role: "borrower" },
    loading: false,
  });
}

function renderHome() {
  return render(
    <MemoryRouter>
      <Routes>
        <Route path="/" element={<Home />} />
        <Route path="/my-loans" element={<MyLoans />} />
      </Routes>
    </MemoryRouter>,
  );
}

describe("Personal loans through the selected provider", () => {
  beforeEach(() => {
    borrower(12);
    vi.stubGlobal("fetch", vi.fn());
  });

  test("requests the credentialed collection without identifiers, body or CSRF and preserves date order", async () => {
    fetch.mockResolvedValueOnce(response({ loans }));
    render(<MyLoans />);
    expect(screen.getByRole("status")).toHaveTextContent("Loading your loans");
    const rows = within(await screen.findByRole("table")).getAllByRole("row");
    expect(rows).toHaveLength(4);
    expect(
      within(rows[1])
        .getAllByRole("cell")
        .map((cell) => cell.textContent),
    ).toEqual(["Camera", "Feb 28, 2032", "Feb 29, 2032", "Overdue"]);
    expect(within(rows[1]).getByText("Overdue")).toHaveClass("status-overdue");
    expect(rows[2]).toHaveTextContent("Tripod");
    expect(rows[3]).toHaveTextContent("Microphone");
    expect(screen.getAllByText("Active")).toHaveLength(2);
    expect(fetch).toHaveBeenCalledTimes(1);
    expect(fetch).toHaveBeenCalledWith(base + "/loans/my", {
      method: "GET",
      credentials: "include",
      headers: { Accept: "application/json" },
      body: undefined,
    });
  });

  test.each([
    [empty, 0, 0],
    [{ loans }, 3, 1],
    [{ loans: loans.slice(1) }, 2, 0],
    [{ loans: [loans[0], loans[0]] }, 2, 2],
  ])(
    "home counts outstanding and overdue items from one personal response %#",
    async (data, total, overdue) => {
      fetch.mockResolvedValueOnce(response(data));
      renderHome();
      const summary = await screen.findByRole("region", {
        name: "My loan summary",
      });
      expect(summary).toHaveTextContent(
        `Outstanding loans${total}Overdue loans${overdue}`,
      );
      expect(fetch.mock.calls.map(([url]) => url)).toEqual([
        base + "/loans/my",
      ]);
    },
  );

  test("opening My Loans after a return fetches the current list", async () => {
    fetch
      .mockResolvedValueOnce(response({ loans: [loans[0]] }))
      .mockResolvedValueOnce(response(empty));
    renderHome();
    await screen.findByRole("region", { name: "My loan summary" });
    fireEvent.click(screen.getByRole("link", { name: "View My Loans" }));
    expect(await screen.findByText(empty.message)).toBeInTheDocument();
    expect(screen.queryByRole("table")).toBeNull();
    expect(fetch).toHaveBeenCalledTimes(2);
  });

  test("account changes hide old rows and ignore late responses", async () => {
    const pending = Promise.withResolvers();
    fetch
      .mockResolvedValueOnce(response({ loans: [loans[0]] }))
      .mockReturnValueOnce(pending.promise)
      .mockResolvedValueOnce(response(empty));
    const view = render(<MyLoans />);
    await screen.findByText("Camera");
    borrower(13);
    view.rerender(<MyLoans />);
    expect(screen.queryByText("Camera")).toBeNull();
    borrower(14);
    view.rerender(<MyLoans />);
    await screen.findByText(empty.message);
    await act(async () => pending.resolve(response({ loans })));
    expect(screen.getByText(empty.message)).toBeInTheDocument();
    expect(screen.queryByRole("table")).toBeNull();
  });

  test.each([
    [400, { error: "Unsupported resource request." }],
    [401, { error: "Authentication required" }],
    [403, { message: "This action is unauthorized." }],
    [500, { error: "Failed to fetch loans" }],
    [200, {}],
  ])(
    "HTTP %i or malformed data never becomes an empty list or an Express retry",
    async (status, body) => {
      const check = vi.fn();
      const unregister = registerSessionFailureHandler(check);
      try {
        fetch.mockResolvedValueOnce(response(body, status));
        render(<MyLoans />);
        expect(await screen.findByRole("alert")).toHaveTextContent(
          body.error ?? body.message ?? "Failed to fetch loans",
        );
        expect(screen.queryByText(empty.message)).toBeNull();
        expect(check.mock.calls).toEqual(status === 401 ? [[401]] : []);
        expect(fetch).toHaveBeenCalledTimes(1);
      } finally {
        unregister();
      }
    },
  );

  test("home never reports zero outstanding items after a failed load", async () => {
    fetch.mockRejectedValueOnce(new Error("Network unavailable"));
    renderHome();
    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Network unavailable",
    );
    expect(
      screen.queryByRole("region", { name: "My loan summary" }),
    ).toBeNull();
  });

  test("guest home does not load personal records", () => {
    useUser.mockReturnValue({ user: null, loading: false });
    renderHome();
    expect(fetch).not.toHaveBeenCalled();
  });

  test.each(["lab_staff", "department_lead"])(
    "%s keeps the operational dashboard",
    async (role) => {
      useUser.mockReturnValue({
        user: { id: 4, name: "Alex", role },
        loading: false,
      });
      fetch.mockResolvedValue(response([]));
      renderHome();
      await screen.findByRole("region", { name: "Equipment and loan summary" });
      expect(fetch.mock.calls.map(([url]) => url)).toEqual([
        base + "/equipment",
        base + "/loans/active",
      ]);
    },
  );

  test("direct Express mode retains its own endpoint", async () => {
    vi.spyOn(provider, "usesLaravelAuth", "get").mockReturnValue(false);
    fetch.mockResolvedValueOnce(response(empty));
    render(<MyLoans />);
    await screen.findByText(empty.message);
    expect(fetch.mock.calls.map(([url]) => url)).toEqual([
      (import.meta.env.VITE_API_URL ?? "http://localhost:3000") + "/loans/my",
    ]);
  });
});
