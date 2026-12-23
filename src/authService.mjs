import { api, laravelApi } from "./api.js";
import { usesLaravelAuth } from "./authProvider.mjs";

/**
 * Recognized application roles shared by Express and Laravel.
 */
const VALID_ROLES = Object.freeze(["borrower", "lab_staff", "department_lead"]);

/**
 * Select the authentication client configured for the application.
 */
const authClient = usesLaravelAuth ? laravelApi : api;

/**
 * Verify that an authentication response contains the required
 * user attributes before updating application state.
 */
function validateUser(user) {
  if (
    !user ||
    !Number.isInteger(user.id) ||
    user.id <= 0 ||
    typeof user.name !== "string" ||
    typeof user.email !== "string" ||
    !VALID_ROLES.includes(user.role)
  ) {
    throw new Error("Invalid authentication response.");
  }

  // Retain only approved authentication attributes.
  return {
    id: user.id,
    name: user.name,
    email: user.email,
    role: user.role,
  };
}

/**
 * Authenticate through the configured backend.
 */
export async function login(email, password) {
  const data = await authClient("/login", {
    method: "POST",
    body: {
      email,
      password,
    },
  });

  return {
    message: data?.message,
    user: validateUser(data?.user),
  };
}

/**
 * Terminate the configured backend's authenticated session.
 */
export async function logout() {
  const data = await authClient("/logout", {
    method: "POST",
  });

  if (typeof data?.message !== "string") {
    throw new Error("Invalid logout response.");
  }

  return {
    message: data.message,
  };
}

/**
 * Retrieve the current authenticated session.
 */
export async function getSession() {
  const data = await authClient("/session");

  if (typeof data?.loggedIn !== "boolean") {
    throw new Error("Invalid session response.");
  }

  if (!data.loggedIn) {
    return {
      loggedIn: false,
      user: null,
    };
  }

  return {
    loggedIn: true,
    user: validateUser(data.user),
  };
}
