import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";

import Checkout from "../../src/Checkout";
import { registerSessionFailureHandler } from "../../src/api";

vi.mock("../../src/authProvider.mjs", () => ({ usesLaravelAuth: true }));

const base = import.meta.env.VITE_LARAVEL_API_URL ?? "/api";
const optionsUrl = base + "/loans/checkout-options";
const csrfUrl = new URL(
  "/sanctum/csrf-cookie",
  new URL(base, window.location.origin),
).href;
const options = {
  equipment: [{ id: 15, name: "Camera", asset_tag: "CAM-15" }],
  borrowers: [{ id: 9, name: "Sam", email: "sam@example.com" }],
  today: "2032-02-15",
  default_due_date: "2032-02-29",
};
const success = { message: "Equipment checked out successfully!" };

function response(data, status = 200) {
  return { ok: status < 400, status, json: async () => data };
}

function csrf() {
  document.cookie = "XSRF-TOKEN=checkout%2Btoken; Path=/";
  return response(null, 204);
}

function open() {
  render(
    <MemoryRouter initialEntries={["/checkout-equipment"]}>
      <Checkout />
    </MemoryRouter>,
  );
}

async function form() {
  fetch.mockResolvedValueOnce(response(options));
  open();
  const equipment = await screen.findByLabelText(/^Equipment/);
  const borrower = screen.getByLabelText(/^Borrower/);
  const date = screen.getByLabelText(/^Due date/);
  const button = screen.getByRole("button", { name: "Checkout" });
  fireEvent.change(equipment, { target: { value: "Camera (CAM-15)" } });
  fireEvent.change(borrower, { target: { value: "Sam (sam@example.com)" } });
  return { equipment, borrower, date, button };
}

describe("Laravel checkout through the real React client", () => {
  beforeEach(() => {
    vi.stubGlobal("fetch", vi.fn());
  });

  afterEach(() => {
    document.cookie = "XSRF-TOKEN=; Max-Age=0; Path=/";
  });

  test("uses calendar strings and numeric IDs, then clears and refreshes the form", async () => {
    const { equipment, borrower, date, button } = await form();
    expect(date).toHaveValue(options.default_due_date);
    expect(date).toHaveAttribute("min", options.today);
    fireEvent.change(date, { target: { value: options.today } });
    fetch
      .mockImplementationOnce(csrf)
      .mockResolvedValueOnce(response(success))
      .mockResolvedValueOnce(
        response({ ...options, equipment: [], default_due_date: "2032-03-01" }),
      );
    fireEvent.click(button);
    expect(await screen.findByDisplayValue("2032-03-01")).toBe(date);
    expect(equipment).toHaveValue("");
    expect(borrower).toHaveValue("");
    expect(document.querySelector("#equipment-options option")).toBeNull();
    expect(fetch.mock.calls.map(([url]) => url)).toEqual([
      optionsUrl,
      csrfUrl,
      base + "/loans/checkout",
      optionsUrl,
    ]);
    const request = fetch.mock.calls[2][1];
    expect(request.method).toBe("POST");
    expect(request.credentials).toBe("include");
    expect(request.headers["X-XSRF-TOKEN"]).toBe("checkout+token");
    expect(request.headers["Content-Type"]).toBe("application/json");
    expect(JSON.parse(request.body)).toEqual({
      equipment_id: 15,
      borrower_id: 9,
      due_date: options.today,
    });
  });

  test("invalid labels and a past date never leave the form", async () => {
    const { equipment, borrower, date, button } = await form();
    fireEvent.change(equipment, { target: { value: "Camera" } });
    fireEvent.change(borrower, { target: { value: "Sam" } });
    fireEvent.change(date, { target: { value: "2032-02-14" } });
    fireEvent.click(button);
    expect(screen.getAllByRole("alert")).toHaveLength(3);
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  test("disables resubmission until the write and refresh finish", async () => {
    const { button, equipment } = await form();
    const pending = Promise.withResolvers();
    fetch
      .mockImplementationOnce(csrf)
      .mockReturnValueOnce(pending.promise)
      .mockResolvedValueOnce(response({ ...options, equipment: [] }));
    fireEvent.click(button);
    expect(button).toBeDisabled();
    expect(equipment).toBeDisabled();
    fireEvent.click(button);
    pending.resolve(response(success));
    expect(await screen.findByText(/checked out successfully/i)).toBeVisible();
    expect(fetch).toHaveBeenCalledTimes(4);
    expect(button).toBeEnabled();
  });

  test("a failed refresh after commit prevents another submission", async () => {
    const { button } = await form();
    fetch
      .mockImplementationOnce(csrf)
      .mockResolvedValueOnce(response(success))
      .mockResolvedValueOnce(response({ error: "Service unavailable" }, 503));
    fireEvent.click(button);
    expect(await screen.findByText(/Checkout succeeded, but/)).toBeVisible();
    expect(screen.queryByLabelText(/^Equipment/)).toBeNull();
    expect(fetch).toHaveBeenCalledTimes(4);
  });

  test("a failed CSRF request prevents checkout", async () => {
    const { button } = await form();
    fetch.mockResolvedValueOnce(response({}, 500));
    fireEvent.click(button);
    expect(await screen.findByText(/Unable to initialize CSRF/)).toBeVisible();
    expect(fetch).toHaveBeenCalledTimes(2);
  });

  test("options denial hides the form", async () => {
    fetch.mockResolvedValueOnce(response({ message: "Access denied" }, 403));
    open();
    expect(await screen.findByText("Access denied")).toBeVisible();
    expect(screen.queryByLabelText(/^Borrower/)).toBeNull();
    expect(fetch).toHaveBeenCalledTimes(1);
  });

  test.each([
    [400, "Due date cannot be earlier than today's date."],
    [401, "Authentication required"],
    [403, "This action is unauthorized."],
    [404, "Borrower not found."],
    [409, "Equipment is not available."],
    [409, "Only active borrowers can receive equipment."],
    [419, "CSRF token mismatch."],
    [500, "An internal server error occurred."],
  ])(
    "preserves input after %i %s without forwarding or retrying",
    async (status, error) => {
      const { button, equipment, borrower, date } = await form();
      const sessionCheck = vi.fn();
      const unregister = registerSessionFailureHandler(sessionCheck);
      try {
        fetch
          .mockImplementationOnce(csrf)
          .mockResolvedValueOnce(response({ error }, status));
        fireEvent.click(button);
        expect(await screen.findByText(error)).toBeVisible();
        expect(equipment).toHaveValue("Camera (CAM-15)");
        expect(borrower).toHaveValue("Sam (sam@example.com)");
        expect(date).toHaveValue(options.default_due_date);
        expect(button).toBeEnabled();
        expect(fetch).toHaveBeenCalledTimes(3);
        expect(sessionCheck).toHaveBeenCalledTimes(
          [401, 419].includes(status) ? 1 : 0,
        );
      } finally {
        unregister();
      }
    },
  );
});
