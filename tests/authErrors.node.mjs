import test from "node:test";
import assert from "node:assert/strict";

import {
  requiresSessionCheck,
  getAuthErrorMessage,
} from "../src/authErrors.mjs";

// Protected resource session handling.

for (const resource of ["/equipment", "/users", "/loans/my"]) {
  for (const status of [401, 419]) {
    test(`HTTP ${status} requires session handling for ${resource}`, () => {
      assert.equal(requiresSessionCheck(status, resource), true);
    });
  }
}

// Authentication endpoints manage their own response state.

for (const endpoint of ["/login", "/logout", "/session", "/health"]) {
  for (const status of [401, 419]) {
    test(`HTTP ${status} avoids session recursion for ${endpoint}`, () => {
      assert.equal(requiresSessionCheck(status, endpoint), false);
    });
  }
}

// Unrelated responses must preserve authentication state.

for (const status of [
  200, 201, 204, 400, 403, 404, 409, 422, 429, 500, 502, 503, 504,
]) {
  test(`HTTP ${status} does not trigger session handling`, () => {
    assert.equal(requiresSessionCheck(status, "/equipment"), false);
  });
}

// Authentication error messages.

test("Invalid credentials display a generic login error", () => {
  assert.equal(getAuthErrorMessage(401, "login"), "Invalid email or password.");
});

test("Expired sessions request authentication again", () => {
  assert.equal(
    getAuthErrorMessage(401),
    "Your session has expired. Please log in again.",
  );
});

test("Insufficient permissions display access denial", () => {
  assert.equal(
    getAuthErrorMessage(403),
    "You do not have permission to perform this action.",
  );
});

test("Expired CSRF tokens display retry instructions", () => {
  assert.equal(
    getAuthErrorMessage(419),
    "Your security token has expired. Please try again.",
  );
});

test("Rate limiting displays retry guidance", () => {
  assert.equal(
    getAuthErrorMessage(429),
    "Too many attempts. Please wait before trying again.",
  );
});

for (const status of [400, 422]) {
  test(`HTTP ${status} displays login validation feedback`, () => {
    assert.equal(
      getAuthErrorMessage(status, "login"),
      "Please enter a valid email address and password.",
    );
  });

  test(`HTTP ${status} displays general validation feedback`, () => {
    assert.equal(
      getAuthErrorMessage(status),
      "Please check the information you entered.",
    );
  });
}

for (const status of [500, 502, 503, 504]) {
  test(`HTTP ${status} displays a safe service error`, () => {
    assert.equal(
      getAuthErrorMessage(status),
      "The service is temporarily unavailable. Please try again later.",
    );
  });
}

for (const status of [undefined, null, 999]) {
  test(`Unexpected status ${status} displays fallback feedback`, () => {
    assert.equal(
      getAuthErrorMessage(status),
      "Unable to complete your request. Please try again.",
    );
  });
}
