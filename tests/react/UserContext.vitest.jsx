import { beforeEach, describe, expect, test, vi } from "vitest";
import { act, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import { UserProvider, useUser } from "../../src/context/UserContext";
import { getSession } from "../../src/authService.mjs";
import { api } from "../../src/api.js";

vi.mock("../../src/authService.mjs", () => ({
  login: vi.fn(),
  logout: vi.fn(),
  getSession: vi.fn(),
}));

const testUser = {
  id: 1,
  name: "Authentication Test",
  email: "authentication@example.com",
  role: "borrower",
};

const authenticatedSession = {
  loggedIn: true,
  user: testUser,
};

const guestSession = {
  loggedIn: false,
  user: null,
};

/**
 * Expose authentication context state for verification.
 */
function AuthenticationState() {
  const { user, loading, authMessage, setUser, setAuthMessage } = useUser();

  if (loading) {
    return <p>Checking session...</p>;
  }

  return (
    <>
      <p data-testid="identity">{user?.email ?? "Guest"}</p>
      <p data-testid="role">{user?.role ?? "None"}</p>
      <p data-testid="name">{user?.name ?? "Unknown"}</p>

      {authMessage && <div role="alert">{authMessage}</div>}

      <button type="button" onClick={() => setUser(null)}>
        Clear session
      </button>

      <button
        type="button"
        onClick={() =>
          setUser({
            ...testUser,
            id: 2,
            email: "replacement@example.com",
          })
        }
      >
        Replace session
      </button>

      <button type="button" onClick={() => setAuthMessage("")}>
        Dismiss
      </button>
    </>
  );
}

function renderContext() {
  return render(
    <UserProvider>
      <AuthenticationState />
    </UserProvider>,
  );
}

/**
 * Simulate an unsuccessful protected resource request
 * through the real API client.
 */
function mockResourceFailure(status) {
  vi.stubGlobal(
    "fetch",
    vi.fn(async () =>
      Response.json({ error: "Resource request failed" }, { status }),
    ),
  );
}

async function triggerResourceFailure(status) {
  mockResourceFailure(status);

  await act(async () => {
    await expect(api("/equipment")).rejects.toMatchObject({ status });
  });
}

async function waitForAuthentication() {
  await waitFor(() => {
    expect(screen.getByTestId("identity")).toHaveTextContent(testUser.email);
  });
}

describe("React authentication context", () => {
  beforeEach(() => {
    vi.resetAllMocks();
    getSession.mockResolvedValue(authenticatedSession);
  });

  test("Session restoration displays a loading state", () => {
    getSession.mockImplementation(() => new Promise(() => {}));

    renderContext();

    expect(screen.getByText("Checking session...")).toBeInTheDocument();
    expect(screen.queryByTestId("identity")).not.toBeInTheDocument();
  });

  test("Guest sessions restore without authentication errors", async () => {
    getSession.mockResolvedValue(guestSession);

    renderContext();

    expect(await screen.findByTestId("identity")).toHaveTextContent("Guest");

    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });

  for (const role of ["borrower", "lab_staff", "department_lead"]) {
    test(`${role} authentication survives a page refresh`, async () => {
      getSession.mockResolvedValue({
        loggedIn: true,
        user: { ...testUser, role },
      });

      const firstRender = renderContext();

      await waitForAuthentication();

      expect(screen.getByTestId("role")).toHaveTextContent(role);

      firstRender.unmount();

      renderContext();

      await waitForAuthentication();

      expect(screen.getByTestId("role")).toHaveTextContent(role);
      expect(getSession).toHaveBeenCalledTimes(2);
    });
  }

  test("Failed initial restoration displays safe feedback", async () => {
    getSession.mockRejectedValue(
      Object.assign(new Error("Internal server details"), {
        status: 503,
      }),
    );

    renderContext();

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "The service is temporarily unavailable. Please try again later.",
    );

    expect(screen.getByTestId("identity")).toHaveTextContent("Guest");

    expect(
      screen.queryByText("Internal server details"),
    ).not.toBeInTheDocument();
  });

  for (const status of [401, 419]) {
    test(`HTTP ${status} clears confirmed expired sessions`, async () => {
      getSession
        .mockResolvedValueOnce(authenticatedSession)
        .mockResolvedValueOnce(guestSession);

      renderContext();

      await waitForAuthentication();
      await triggerResourceFailure(status);

      expect(screen.getByTestId("identity")).toHaveTextContent("Guest");

      expect(screen.getByRole("alert")).toHaveTextContent(
        "Your session has expired. Please log in again.",
      );

      expect(getSession).toHaveBeenCalledTimes(2);
    });
  }

  test("HTTP 401 preserves a verified active session", async () => {
    renderContext();

    await waitForAuthentication();
    await triggerResourceFailure(401);

    expect(screen.getByTestId("identity")).toHaveTextContent(testUser.email);

    expect(getSession).toHaveBeenCalledTimes(2);
  });

  test("HTTP 419 preserves authentication and displays CSRF feedback", async () => {
    renderContext();

    await waitForAuthentication();
    await triggerResourceFailure(419);

    expect(screen.getByTestId("identity")).toHaveTextContent(testUser.email);

    expect(screen.getByRole("alert")).toHaveTextContent(
      "Your security token has expired. Please try again.",
    );
  });

  for (const status of [403, 404, 409, 422, 429, 500, 502, 503, 504]) {
    test(`HTTP ${status} does not invalidate authentication`, async () => {
      renderContext();

      await waitForAuthentication();
      await triggerResourceFailure(status);

      expect(screen.getByTestId("identity")).toHaveTextContent(testUser.email);

      expect(getSession).toHaveBeenCalledTimes(1);
    });
  }

  test("Session verification applies updated account roles", async () => {
    getSession
      .mockResolvedValueOnce(authenticatedSession)
      .mockResolvedValueOnce({
        loggedIn: true,
        user: { ...testUser, role: "lab_staff" },
      });

    renderContext();

    await waitForAuthentication();
    await triggerResourceFailure(401);

    expect(screen.getByTestId("role")).toHaveTextContent("lab_staff");
  });

  test("Session verification applies updated account details", async () => {
    getSession
      .mockResolvedValueOnce(authenticatedSession)
      .mockResolvedValueOnce({
        loggedIn: true,
        user: {
          ...testUser,
          name: "Updated Account",
          email: "updated@example.com",
        },
      });

    renderContext();

    await waitForAuthentication();
    await triggerResourceFailure(401);

    expect(screen.getByTestId("name")).toHaveTextContent("Updated Account");

    expect(screen.getByTestId("identity")).toHaveTextContent(
      "updated@example.com",
    );
  });

  test("Unexpected account changes invalidate the previous identity", async () => {
    getSession
      .mockResolvedValueOnce(authenticatedSession)
      .mockResolvedValueOnce({
        loggedIn: true,
        user: { ...testUser, id: 99 },
      });

    renderContext();

    await waitForAuthentication();
    await triggerResourceFailure(401);

    expect(screen.getByTestId("identity")).toHaveTextContent("Guest");

    expect(screen.getByRole("alert")).toHaveTextContent(
      "Your session has expired. Please log in again.",
    );
  });

  test("Unauthorized session verification clears authentication", async () => {
    getSession
      .mockResolvedValueOnce(authenticatedSession)
      .mockRejectedValueOnce(
        Object.assign(new Error("Unauthorized"), { status: 401 }),
      );

    renderContext();

    await waitForAuthentication();
    await triggerResourceFailure(401);

    expect(screen.getByTestId("identity")).toHaveTextContent("Guest");
  });

  test("Temporary verification failures preserve authentication", async () => {
    getSession
      .mockResolvedValueOnce(authenticatedSession)
      .mockRejectedValueOnce(
        Object.assign(new Error("Service unavailable"), { status: 503 }),
      );

    renderContext();

    await waitForAuthentication();
    await triggerResourceFailure(401);

    expect(screen.getByTestId("identity")).toHaveTextContent(testUser.email);

    expect(screen.getByRole("alert")).toHaveTextContent(
      "The service is temporarily unavailable. Please try again later.",
    );
  });

  test("Concurrent failures initiate only one session verification", async () => {
    getSession
      .mockResolvedValueOnce(authenticatedSession)
      .mockImplementationOnce(() => new Promise(() => {}));

    renderContext();

    await waitForAuthentication();

    mockResourceFailure(401);

    await act(async () => {
      const results = await Promise.allSettled([
        api("/equipment"),
        api("/users"),
        api("/loans"),
      ]);

      expect(results.every((result) => result.status === "rejected")).toBe(
        true,
      );
    });

    // One initial restoration and one shared verification.
    expect(getSession).toHaveBeenCalledTimes(2);
  });

  test("Delayed verification cannot overwrite a new identity", async () => {
    const user = userEvent.setup();

    let resolveVerification;

    getSession
      .mockResolvedValueOnce(authenticatedSession)
      .mockImplementationOnce(
        () =>
          new Promise((resolve) => {
            resolveVerification = resolve;
          }),
      );

    renderContext();

    await waitForAuthentication();
    await triggerResourceFailure(401);

    await user.click(screen.getByRole("button", { name: "Replace session" }));

    await act(async () => {
      resolveVerification(guestSession);
    });

    expect(screen.getByTestId("identity")).toHaveTextContent(
      "replacement@example.com",
    );

    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });

  test("Delayed verification cannot restore a cleared session", async () => {
    const user = userEvent.setup();

    let resolveVerification;

    getSession
      .mockResolvedValueOnce(authenticatedSession)
      .mockImplementationOnce(
        () =>
          new Promise((resolve) => {
            resolveVerification = resolve;
          }),
      );

    renderContext();

    await waitForAuthentication();
    await triggerResourceFailure(401);

    await user.click(screen.getByRole("button", { name: "Clear session" }));

    await act(async () => {
      resolveVerification(authenticatedSession);
    });

    expect(screen.getByTestId("identity")).toHaveTextContent("Guest");
  });

  test("Authentication feedback can be dismissed", async () => {
    const user = userEvent.setup();

    renderContext();

    await waitForAuthentication();
    await triggerResourceFailure(419);

    expect(screen.getByRole("alert")).toBeInTheDocument();

    await user.click(screen.getByRole("button", { name: "Dismiss" }));

    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });
});
