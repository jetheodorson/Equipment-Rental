import { beforeEach, afterEach, describe, expect, test, vi } from "vitest";
import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";

import App from "../../src/App";
import { UserProvider } from "../../src/context/UserContext";
import { getSession } from "../../src/authService.mjs";

/**
 * Isolate authentication from external HTTP services.
 */
vi.mock("../../src/authService.mjs", () => ({
  login: vi.fn(),
  logout: vi.fn(),
  getSession: vi.fn(),
}));

/**
 * Isolate application routing from individual page behavior,
 * resource requests, and development connectivity checks.
 */
vi.mock("../../src/components/LaravelHealthCheck", () => ({
  default: () => null,
}));

vi.mock("../../src/Header", () => ({
  default: () => null,
}));

vi.mock("../../src/Footer", () => ({
  default: () => null,
}));

vi.mock("../../src/Home", () => ({
  default: () => <h1>Home</h1>,
}));

vi.mock("../../src/Login", () => ({
  default: () => <h1>Login</h1>,
}));

vi.mock("../../src/Logout", () => ({
  default: () => <h1>Logout</h1>,
}));

vi.mock("../../src/About", () => ({
  default: () => <h1>About</h1>,
}));

vi.mock("../../src/Equipment", () => ({
  default: () => <h1>Equipment</h1>,
}));

vi.mock("../../src/MyLoans", () => ({
  default: () => <h1>My Loans</h1>,
}));

vi.mock("../../src/Users", () => ({
  default: () => <h1>Users</h1>,
}));

vi.mock("../../src/AddUser", () => ({
  default: () => <h1>Add User</h1>,
}));

vi.mock("../../src/ViewUsers", () => ({
  default: () => <h1>View Users</h1>,
}));

vi.mock("../../src/UserHistory", () => ({
  default: () => <h1>User History</h1>,
}));

vi.mock("../../src/ActiveUserLoans", () => ({
  default: () => <h1>Active User Loans</h1>,
}));

vi.mock("../../src/Loans", () => ({
  default: () => <h1>Loans</h1>,
}));

vi.mock("../../src/Checkout", () => ({
  default: () => <h1>Checkout</h1>,
}));

const testUser = {
  id: 1,
  name: "Authentication Test",
  email: "authentication@example.com",
  role: "borrower",
};

const guestSession = {
  loggedIn: false,
  user: null,
};

const authenticatedRoles = ["borrower", "lab_staff", "department_lead"];

const staffRoles = ["lab_staff", "department_lead"];

const publicRoutes = [
  ["/", "Home"],
  ["/login", "Login"],
  ["/about", "About"],
];

const authenticatedRoutes = [
  ["/logout", "Logout"],
  ["/equipment", "Equipment"],
  ["/equipment/1", "Equipment"],
];

const staffRoutes = [
  ["/users", "Users"],
  ["/users/1", "Users"],
  ["/add-user", "Add User"],
  ["/view-users", "View Users"],
  ["/user-history", "User History"],
  ["/active-user-loans", "Active User Loans"],
  ["/view-loans", "Loans"],
  ["/checkout-equipment", "Checkout"],
];

const borrowerRoutes = [["/my-loans", "My Loans"]];

const protectedRoutes = [
  ...authenticatedRoutes,
  ...staffRoutes,
  ...borrowerRoutes,
  ["/view-equipment", "Equipment"],
];

/**
 * Establish an authenticated session using a supported role.
 */
function authenticateAs(role) {
  getSession.mockResolvedValue({
    loggedIn: true,
    user: { ...testUser, role },
  });
}

/**
 * Render the application using its real BrowserRouter,
 * authentication context, and protected route implementation.
 */
function renderApplication(path) {
  window.history.replaceState({}, "", path);

  return render(
    <UserProvider>
      <App />
    </UserProvider>,
  );
}

describe("React application route protection", () => {
  beforeEach(() => {
    vi.resetAllMocks();

    getSession.mockResolvedValue(guestSession);
  });

  afterEach(() => {
    window.history.replaceState({}, "", "/");
    document.title = "";
  });

  /**
   * Public routes remain accessible to unauthenticated users.
   */
  for (const [path, heading] of publicRoutes) {
    test(`Guests can access ${path}`, async () => {
      renderApplication(path);

      expect(
        await screen.findByRole("heading", { name: heading }),
      ).toBeInTheDocument();

      expect(window.location.pathname).toBe(path);
    });
  }

  /**
   * Protected content must remain unavailable while the
   * authentication session is being restored.
   */
  for (const [path, heading] of protectedRoutes) {
    test(`${path} waits for session restoration`, () => {
      getSession.mockImplementation(() => new Promise(() => {}));

      renderApplication(path);

      expect(screen.getByText("Checking session...")).toBeInTheDocument();

      expect(
        screen.queryByRole("heading", { name: heading }),
      ).not.toBeInTheDocument();

      expect(
        screen.queryByRole("heading", { name: "Login" }),
      ).not.toBeInTheDocument();

      expect(window.location.pathname).toBe(path);
    });
  }

  /**
   * Unauthenticated users cannot access protected routes
   * through direct browser navigation.
   */
  for (const [path, heading] of protectedRoutes) {
    test(`Guests accessing ${path} are redirected to login`, async () => {
      renderApplication(path);

      expect(
        await screen.findByRole("heading", { name: "Login" }),
      ).toBeInTheDocument();

      expect(window.location.pathname).toBe("/login");

      expect(
        screen.queryByRole("heading", { name: heading }),
      ).not.toBeInTheDocument();
    });
  }

  /**
   * All supported authenticated roles can access shared routes.
   */
  for (const role of authenticatedRoles) {
    for (const [path, heading] of authenticatedRoutes) {
      test(`${role} can access ${path}`, async () => {
        authenticateAs(role);

        renderApplication(path);

        expect(
          await screen.findByRole("heading", { name: heading }),
        ).toBeInTheDocument();

        expect(window.location.pathname).toBe(path);

        expect(
          screen.queryByRole("heading", { name: "Access denied" }),
        ).not.toBeInTheDocument();
      });
    }
  }

  /**
   * Staff functionality is accessible to Lab Staff
   * and Department Leads.
   */
  for (const role of staffRoles) {
    for (const [path, heading] of staffRoutes) {
      test(`${role} can access ${path}`, async () => {
        authenticateAs(role);

        renderApplication(path);

        expect(
          await screen.findByRole("heading", { name: heading }),
        ).toBeInTheDocument();

        expect(window.location.pathname).toBe(path);
      });
    }
  }

  /**
   * Borrowers cannot access administrative functionality.
   */
  for (const [path, heading] of staffRoutes) {
    test(`Borrowers are denied access to ${path}`, async () => {
      authenticateAs("borrower");

      renderApplication(path);

      expect(
        await screen.findByRole("heading", { name: "Access denied" }),
      ).toBeInTheDocument();

      expect(
        screen.getByText("You do not have permission to access this page."),
      ).toBeInTheDocument();

      expect(
        screen.queryByRole("heading", { name: heading }),
      ).not.toBeInTheDocument();

      expect(window.location.pathname).toBe(path);
    });
  }

  /**
   * Borrowers can access their personal loan functionality.
   */
  for (const [path, heading] of borrowerRoutes) {
    test(`Borrowers can access ${path}`, async () => {
      authenticateAs("borrower");

      renderApplication(path);

      expect(
        await screen.findByRole("heading", { name: heading }),
      ).toBeInTheDocument();

      expect(window.location.pathname).toBe(path);
    });
  }

  /**
   * Staff accounts cannot access borrower-exclusive functionality.
   */
  for (const role of staffRoles) {
    for (const [path, heading] of borrowerRoutes) {
      test(`${role} is denied access to ${path}`, async () => {
        authenticateAs(role);

        renderApplication(path);

        expect(
          await screen.findByRole("heading", { name: "Access denied" }),
        ).toBeInTheDocument();

        expect(
          screen.queryByRole("heading", { name: heading }),
        ).not.toBeInTheDocument();

        expect(window.location.pathname).toBe(path);
      });
    }
  }

  /**
   * Preserve existing equipment navigation compatibility.
   */
  for (const role of authenticatedRoles) {
    test(`${role} is redirected from /view-equipment to /equipment`, async () => {
      authenticateAs(role);

      renderApplication("/view-equipment");

      expect(
        await screen.findByRole("heading", { name: "Equipment" }),
      ).toBeInTheDocument();

      expect(window.location.pathname).toBe("/equipment");
    });
  }

  /**
   * Authentication failures must prevent protected content
   * from rendering and display safe application feedback.
   */
  test("Failed session restoration prevents protected access", async () => {
    getSession.mockRejectedValue(
      Object.assign(new Error("Internal server details"), {
        status: 503,
      }),
    );

    renderApplication("/users");

    expect(
      await screen.findByRole("heading", { name: "Login" }),
    ).toBeInTheDocument();

    expect(window.location.pathname).toBe("/login");

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "The service is temporarily unavailable. Please try again later.",
    );

    expect(
      screen.queryByRole("heading", { name: "Users" }),
    ).not.toBeInTheDocument();

    expect(
      screen.queryByText("Internal server details"),
    ).not.toBeInTheDocument();
  });

  test("Application authentication feedback can be dismissed", async () => {
    const user = userEvent.setup();

    getSession.mockRejectedValue(
      Object.assign(new Error("Internal server details"), {
        status: 503,
      }),
    );

    renderApplication("/equipment");

    expect(
      await screen.findByRole("heading", { name: "Login" }),
    ).toBeInTheDocument();

    expect(await screen.findByRole("alert")).toBeInTheDocument();

    await user.click(
      screen.getByRole("button", {
        name: "Dismiss authentication message",
      }),
    );

    expect(screen.queryByRole("alert")).not.toBeInTheDocument();

    expect(window.location.pathname).toBe("/login");
  });
});
