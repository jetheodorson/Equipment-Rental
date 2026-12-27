import { beforeEach, describe, expect, test, vi } from "vitest";
import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { MemoryRouter, Routes, Route } from "react-router-dom";

import Login from "../../src/Login";
import { UserProvider } from "../../src/context/UserContext";
import { login, getSession } from "../../src/authService.mjs";

/**
 * Isolate React authentication behavior from external HTTP services.
 */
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

const credentials = {
  email: testUser.email,
  password: "TestPassword123!",
};

/**
 * Render the login page with the real authentication context.
 */
function renderLogin() {
  return render(
    <MemoryRouter initialEntries={["/login"]}>
      <UserProvider>
        <Routes>
          <Route path="/login" element={<Login />} />
          <Route path="/" element={<h1>Home</h1>} />
        </Routes>
      </UserProvider>
    </MemoryRouter>,
  );
}

/**
 * Populate login credentials through normal user interactions.
 */
async function enterCredentials(user) {
  await user.type(await screen.findByLabelText("Email"), credentials.email);

  await user.type(screen.getByLabelText("Password"), credentials.password);
}

describe("React login authentication", () => {
  beforeEach(() => {
    vi.resetAllMocks();

    getSession.mockResolvedValue({
      loggedIn: false,
      user: null,
    });
  });

  test("Unauthenticated users receive the login form", async () => {
    renderLogin();

    expect(await screen.findByLabelText("Email")).toBeInTheDocument();
    expect(screen.getByLabelText("Password")).toBeInTheDocument();

    expect(screen.getByRole("button", { name: "Login" })).toBeEnabled();
  });

  test("Login credentials are required", async () => {
    const user = userEvent.setup();

    renderLogin();

    const email = await screen.findByLabelText("Email");
    const password = screen.getByLabelText("Password");

    expect(email).toBeRequired();
    expect(password).toBeRequired();

    await user.click(screen.getByRole("button", { name: "Login" }));

    expect(login).not.toHaveBeenCalled();
  });

  test("Password input masks credentials", async () => {
    renderLogin();

    expect(await screen.findByLabelText("Password")).toHaveAttribute(
      "type",
      "password",
    );
  });

  test("Login supports browser credential managers", async () => {
    renderLogin();

    expect(await screen.findByLabelText("Email")).toHaveAttribute(
      "autocomplete",
      "username",
    );

    expect(screen.getByLabelText("Password")).toHaveAttribute(
      "autocomplete",
      "current-password",
    );
  });

  test("Session restoration prevents premature login", async () => {
    getSession.mockImplementation(() => new Promise(() => {}));

    renderLogin();

    expect(screen.getByText("Checking session...")).toBeInTheDocument();
    expect(screen.queryByLabelText("Email")).not.toBeInTheDocument();
    expect(login).not.toHaveBeenCalled();
  });

  test("Authenticated users are redirected to the home page", async () => {
    getSession.mockResolvedValue({
      loggedIn: true,
      user: testUser,
    });

    renderLogin();

    expect(
      await screen.findByRole("heading", { name: "Home" }),
    ).toBeInTheDocument();

    expect(login).not.toHaveBeenCalled();
  });

  for (const role of ["borrower", "lab_staff", "department_lead"]) {
    test(`${role} can successfully authenticate`, async () => {
      const user = userEvent.setup();

      login.mockResolvedValue({
        message: "Login successful",
        user: { ...testUser, role },
      });

      renderLogin();

      await enterCredentials(user);

      await user.click(screen.getByRole("button", { name: "Login" }));

      expect(login).toHaveBeenCalledExactlyOnceWith(
        credentials.email,
        credentials.password,
      );

      expect(
        await screen.findByRole("heading", { name: "Home" }),
      ).toBeInTheDocument();
    });
  }

  const authenticationErrors = [
    [400, "Please enter a valid email address and password."],
    [401, "Invalid email or password."],
    [403, "You do not have permission to perform this action."],
    [419, "Your security token has expired. Please try again."],
    [422, "Please enter a valid email address and password."],
    [429, "Too many attempts. Please wait before trying again."],
    [500, "The service is temporarily unavailable. Please try again later."],
    [502, "The service is temporarily unavailable. Please try again later."],
    [503, "The service is temporarily unavailable. Please try again later."],
    [504, "The service is temporarily unavailable. Please try again later."],
  ];

  for (const [status, message] of authenticationErrors) {
    test(`HTTP ${status} displays appropriate login feedback`, async () => {
      const user = userEvent.setup();

      login.mockRejectedValue(
        Object.assign(new Error("Internal authentication details"), {
          status,
        }),
      );

      renderLogin();

      await enterCredentials(user);

      await user.click(screen.getByRole("button", { name: "Login" }));

      expect(await screen.findByRole("alert")).toHaveTextContent(message);

      expect(
        screen.queryByText("Internal authentication details"),
      ).not.toBeInTheDocument();

      expect(screen.getByLabelText("Password")).toHaveValue("");
      expect(screen.getByLabelText("Email")).toHaveValue(credentials.email);

      expect(screen.getByRole("button", { name: "Login" })).toBeEnabled();
    });
  }

  test("Network failures display safe authentication feedback", async () => {
    const user = userEvent.setup();

    login.mockRejectedValue(new TypeError("Failed to fetch"));

    renderLogin();

    await enterCredentials(user);

    await user.click(screen.getByRole("button", { name: "Login" }));

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Unable to complete your request. Please try again.",
    );

    expect(screen.queryByText("Failed to fetch")).not.toBeInTheDocument();
  });

  test("Pending login requests prevent duplicate submissions", async () => {
    const user = userEvent.setup();

    login.mockImplementation(() => new Promise(() => {}));

    renderLogin();

    await enterCredentials(user);

    const button = screen.getByRole("button", { name: "Login" });

    await user.dblClick(button);

    await waitFor(() => {
      expect(login).toHaveBeenCalledTimes(1);
    });

    expect(screen.getByLabelText("Email")).toBeDisabled();
    expect(screen.getByLabelText("Password")).toBeDisabled();

    expect(
      screen.getByRole("button", { name: "Logging in..." }),
    ).toBeDisabled();
  });

  test("Users can retry after invalid credentials", async () => {
    const user = userEvent.setup();

    login
      .mockRejectedValueOnce(
        Object.assign(new Error("Invalid credentials"), {
          status: 401,
        }),
      )
      .mockResolvedValueOnce({
        message: "Login successful",
        user: testUser,
      });

    renderLogin();

    await enterCredentials(user);

    await user.click(screen.getByRole("button", { name: "Login" }));

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Invalid email or password.",
    );

    await user.type(screen.getByLabelText("Password"), credentials.password);

    await user.click(screen.getByRole("button", { name: "Login" }));

    expect(login).toHaveBeenCalledTimes(2);

    expect(
      await screen.findByRole("heading", { name: "Home" }),
    ).toBeInTheDocument();
  });
});
