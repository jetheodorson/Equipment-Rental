import { beforeEach, describe, expect, test, vi } from "vitest";
import { render, screen, waitFor, fireEvent } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { MemoryRouter, Routes, Route } from "react-router-dom";

import Logout from "../../src/Logout";
import Header from "../../src/Header";
import { UserProvider, useUser } from "../../src/context/UserContext";
import { logout, getSession } from "../../src/authService.mjs";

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

/**
 * Expose authentication state for verification.
 */
function AuthenticationState() {
  const { user, authMessage } = useUser();

  return (
    <>
      <p data-testid="identity">{user?.email ?? "Guest"}</p>
      {authMessage && <div role="alert">{authMessage}</div>}
    </>
  );
}

/**
 * Render the real logout component and authentication context.
 */
function renderLogout(includeHeader = false) {
  return render(
    <MemoryRouter initialEntries={["/logout"]}>
      <UserProvider>
        <AuthenticationState />
        {includeHeader && <Header />}

        <Routes>
          <Route path="/logout" element={<Logout />} />
          <Route path="/login" element={<h1>Login</h1>} />
        </Routes>
      </UserProvider>
    </MemoryRouter>,
  );
}

async function waitForAuthentication() {
  await waitFor(() => {
    expect(screen.getByTestId("identity")).toHaveTextContent(testUser.email);
  });
}

function authenticationError(status) {
  return Object.assign(new Error("Internal authentication details"), {
    status,
  });
}

describe("React logout authentication", () => {
  beforeEach(() => {
    vi.resetAllMocks();

    getSession.mockResolvedValue(authenticatedSession);

    logout.mockResolvedValue({
      message: "Logged out successfully",
    });
  });

  test("Authenticated users receive an enabled logout button", async () => {
    renderLogout();

    await waitForAuthentication();

    expect(screen.getByRole("button", { name: "Log out" })).toBeEnabled();
  });

  for (const role of ["borrower", "lab_staff", "department_lead"]) {
    test(`${role} can successfully log out`, async () => {
      const user = userEvent.setup();

      getSession.mockResolvedValue({
        loggedIn: true,
        user: { ...testUser, role },
      });

      renderLogout();

      await waitForAuthentication();

      await user.click(screen.getByRole("button", { name: "Log out" }));

      expect(logout).toHaveBeenCalledTimes(1);

      expect(
        await screen.findByRole("heading", { name: "Login" }),
      ).toBeInTheDocument();

      expect(screen.getByTestId("identity")).toHaveTextContent("Guest");
      expect(screen.queryByRole("alert")).not.toBeInTheDocument();
    });
  }

  test("Pending logout prevents duplicate submissions", async () => {
    const user = userEvent.setup();

    logout.mockImplementation(() => new Promise(() => {}));

    renderLogout();

    await waitForAuthentication();

    await user.dblClick(screen.getByRole("button", { name: "Log out" }));

    expect(logout).toHaveBeenCalledTimes(1);

    expect(
      screen.getByRole("button", { name: "Logging out..." }),
    ).toBeDisabled();
  });

  test("Header and logout page share the same submission lock", async () => {
    const user = userEvent.setup();

    logout.mockImplementation(() => new Promise(() => {}));

    renderLogout(true);

    await waitForAuthentication();

    await user.click(
      screen.getByText(testUser.name, {
        selector: "summary",
      }),
    );

    const headerButton = screen.getByRole("menuitem", {
      name: "Log out",
    });

    const pageButton = screen.getByRole("button", {
      name: "Log out",
    });

    await user.click(pageButton);

    expect(headerButton).toBeDisabled();
    expect(pageButton).toBeDisabled();

    // Attempt submission directly while logout remains pending.
    fireEvent.submit(headerButton.closest("form"));

    expect(logout).toHaveBeenCalledTimes(1);
  });

  for (const status of [401, 419]) {
    test(`HTTP ${status} clears a confirmed expired session`, async () => {
      const user = userEvent.setup();

      getSession
        .mockResolvedValueOnce(authenticatedSession)
        .mockResolvedValueOnce({
          loggedIn: false,
          user: null,
        });

      logout.mockRejectedValue(authenticationError(status));

      renderLogout();

      await waitForAuthentication();

      await user.click(screen.getByRole("button", { name: "Log out" }));

      expect(
        await screen.findByRole("heading", { name: "Login" }),
      ).toBeInTheDocument();

      expect(getSession).toHaveBeenCalledTimes(2);
      expect(screen.getByTestId("identity")).toHaveTextContent("Guest");
    });

    test(`HTTP ${status} preserves a confirmed active session`, async () => {
      const user = userEvent.setup();

      logout.mockRejectedValue(authenticationError(status));

      renderLogout();

      await waitForAuthentication();

      await user.click(screen.getByRole("button", { name: "Log out" }));

      expect(await screen.findByRole("alert")).toHaveTextContent(
        status === 419
          ? "Your security token has expired. Please try again."
          : "Unable to log out. Please try again.",
      );

      expect(getSession).toHaveBeenCalledTimes(2);

      expect(screen.getByTestId("identity")).toHaveTextContent(testUser.email);

      expect(screen.getByRole("button", { name: "Log out" })).toBeEnabled();
    });
  }

  for (const status of [500, 502, 503, 504]) {
    test(`HTTP ${status} preserves authentication during service failures`, async () => {
      const user = userEvent.setup();

      logout.mockRejectedValue(authenticationError(status));

      renderLogout();

      await waitForAuthentication();

      await user.click(screen.getByRole("button", { name: "Log out" }));

      expect(await screen.findByRole("alert")).toHaveTextContent(
        "The service is temporarily unavailable. Please try again later.",
      );

      expect(screen.getByTestId("identity")).toHaveTextContent(testUser.email);

      expect(
        screen.queryByText("Internal authentication details"),
      ).not.toBeInTheDocument();

      expect(getSession).toHaveBeenCalledTimes(1);
    });
  }

  test("Network failures preserve authentication", async () => {
    const user = userEvent.setup();

    logout.mockRejectedValue(new TypeError("Failed to fetch"));

    renderLogout();

    await waitForAuthentication();

    await user.click(screen.getByRole("button", { name: "Log out" }));

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Unable to complete your request. Please try again.",
    );

    expect(screen.getByTestId("identity")).toHaveTextContent(testUser.email);
  });

  test("Failed session verification preserves authentication", async () => {
    const user = userEvent.setup();

    getSession
      .mockResolvedValueOnce(authenticatedSession)
      .mockRejectedValueOnce(authenticationError(503));

    logout.mockRejectedValue(authenticationError(419));

    renderLogout();

    await waitForAuthentication();

    await user.click(screen.getByRole("button", { name: "Log out" }));

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "The service is temporarily unavailable. Please try again later.",
    );

    expect(screen.getByTestId("identity")).toHaveTextContent(testUser.email);
  });

  test("Users can retry after a failed logout", async () => {
    const user = userEvent.setup();

    logout
      .mockRejectedValueOnce(authenticationError(503))
      .mockResolvedValueOnce({
        message: "Logged out successfully",
      });

    renderLogout();

    await waitForAuthentication();

    await user.click(screen.getByRole("button", { name: "Log out" }));

    expect(await screen.findByRole("alert")).toBeInTheDocument();

    await user.click(screen.getByRole("button", { name: "Log out" }));

    expect(logout).toHaveBeenCalledTimes(2);

    expect(
      await screen.findByRole("heading", { name: "Login" }),
    ).toBeInTheDocument();

    expect(screen.getByTestId("identity")).toHaveTextContent("Guest");
    expect(screen.queryByRole("alert")).not.toBeInTheDocument();
  });
});
