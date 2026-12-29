import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import Loans from "../../src/Loans";
import { registerSessionFailureHandler } from "../../src/api";

vi.mock("../../src/authProvider.mjs", () => ({ usesLaravelAuth: true }));

const base = import.meta.env.VITE_LARAVEL_API_URL ?? "/api";
const csrfUrl = new URL(
  "/sanctum/csrf-cookie",
  new URL(base, window.location.origin),
).href;
const loan = {
  id: 47,
  equipment_id: 9,
  equipment_name: "Camera",
  asset_tag: "CA-09",
  borrower_name: "Sam",
  borrower_email: "sam@example.com",
  checkout_date: "2032-01-04",
  due_date: "2032-01-18",
  return_date: null,
  status: "overdue",
};
const success = { message: "Equipment returned successfully!" };

function response(data, status = 200) {
  return { ok: status < 400, status, json: async () => data };
}

async function selectLoan() {
  fetch.mockResolvedValueOnce(response([loan]));
  render(
    <MemoryRouter initialEntries={["/view-loans"]}>
      <Loans />
    </MemoryRouter>,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Overdue" }));
  fireEvent.click(screen.getByRole("button", { name: "Check In" }));
  const condition = screen.getByLabelText(/^Return condition/);
  const notes = screen.getByLabelText(/^Condition notes/);
  fireEvent.change(condition, { target: { value: "missing_parts" } });
  fireEvent.change(notes, { target: { value: "Missing cap" } });
  fetch.mockImplementationOnce(() => {
    document.cookie = "XSRF-TOKEN=return%2Btoken; Path=/";
    return response(null, 204);
  });
  return {
    button: screen.getByRole("button", { name: "Confirm Check-In" }),
    condition,
    notes,
  };
}

describe("Loans check-in through the Laravel client", () => {
  beforeEach(() => {
    vi.stubGlobal("fetch", vi.fn());
  });

  afterEach(() => {
    document.cookie = "XSRF-TOKEN=; Max-Age=0; Path=/";
  });

  test("submits once by loan ID and retains the returned row only in All", async () => {
    const { button, condition, notes } = await selectLoan();
    const pending = Promise.withResolvers();
    fetch
      .mockReturnValueOnce(pending.promise)
      .mockResolvedValueOnce(
        response([{ ...loan, status: "returned", return_date: "2032-02-01" }]),
      );
    fireEvent.click(button);
    fireEvent.click(button);
    await waitFor(() => expect(fetch).toHaveBeenCalledTimes(3));
    expect(button).toBeDisabled();
    expect(condition).toBeDisabled();
    expect(notes).toBeDisabled();
    const request = fetch.mock.calls[2][1];
    expect(request.method).toBe("PATCH");
    expect(request.credentials).toBe("include");
    expect(request.headers["X-XSRF-TOKEN"]).toBe("return+token");
    expect(request.headers["Content-Type"]).toBe("application/json");
    expect(JSON.parse(request.body)).toEqual({
      condition: "missing_parts",
      conditionNotes: "Missing cap",
    });
    pending.resolve(response(success));
    await screen.findByText("No overdue loans found.");
    expect(fetch.mock.calls.map(([url]) => url)).toEqual([
      base + "/loans",
      csrfUrl,
      base + "/loans/47/return",
      base + "/loans",
    ]);
    fireEvent.click(screen.getByRole("button", { name: "Active" }));
    expect(screen.getByText("No active loans found.")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "All" }));
    expect(screen.getByText("Camera")).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Check In" })).toBeNull();
  });

  test.each([
    [400, "Invalid return condition."],
    [401, "Authentication required"],
    [403, "This action is unauthorized."],
    [404, "No active loans with the id provided."],
    [409, "Return date cannot precede checkout date."],
    [419, "CSRF token mismatch."],
    [500, "An internal server error occurred."],
  ])(
    "shows HTTP %i without retrying or losing notes",
    async (status, message) => {
      const { button, notes } = await selectLoan();
      const check = vi.fn();
      const unregister = registerSessionFailureHandler(check);
      try {
        const body = status === 403 ? { message } : { error: message };
        fetch.mockResolvedValueOnce(response(body, status));
        fireEvent.click(button);
        expect(await screen.findByRole("alert")).toHaveTextContent(message);
        expect(notes).toHaveValue("Missing cap");
        expect(button).toBeEnabled();
        expect(fetch).toHaveBeenCalledTimes(3);
        expect(check.mock.calls).toEqual(
          [401, 419].includes(status) ? [[status]] : [],
        );
      } finally {
        unregister();
      }
    },
  );

  test("distinguishes a committed return from a failed bridge refresh", async () => {
    const { button } = await selectLoan();
    fetch
      .mockResolvedValueOnce(response(success))
      .mockResolvedValueOnce(response({ error: "Service unavailable" }, 503));
    fireEvent.click(button);
    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Check-in succeeded, but loans could not be refreshed",
    );
    expect(
      screen.getByText("Equipment checked in successfully."),
    ).toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Check In" })).toBeNull();
    expect(fetch).toHaveBeenCalledTimes(4);
  });
});
