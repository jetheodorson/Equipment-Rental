import test from "node:test";
import assert from "node:assert/strict";

import {
  AUTH_PROVIDERS,
  AUTH_PROVIDER,
  resolveAuthProvider,
  usesLaravelAuth,
} from "../src/authProvider.mjs";

test("Express is selected when the provider is undefined", () => {
  assert.equal(resolveAuthProvider(undefined), AUTH_PROVIDERS.EXPRESS);
});

test("Express is selected when the provider is null", () => {
  assert.equal(resolveAuthProvider(null), AUTH_PROVIDERS.EXPRESS);
});

test("Express authentication can be selected explicitly", () => {
  assert.equal(resolveAuthProvider("express"), AUTH_PROVIDERS.EXPRESS);
});

test("Laravel authentication can be selected explicitly", () => {
  assert.equal(resolveAuthProvider("laravel"), AUTH_PROVIDERS.LARAVEL);
});

test("Provider selection ignores capitalization", () => {
  assert.equal(resolveAuthProvider("LARAVEL"), AUTH_PROVIDERS.LARAVEL);
  assert.equal(resolveAuthProvider("EXPRESS"), AUTH_PROVIDERS.EXPRESS);
});

test("Provider selection removes surrounding whitespace", () => {
  assert.equal(resolveAuthProvider("  laravel  "), AUTH_PROVIDERS.LARAVEL);
  assert.equal(resolveAuthProvider("  express  "), AUTH_PROVIDERS.EXPRESS);
});

test("Unsupported authentication providers are rejected", () => {
  assert.throws(
    () => resolveAuthProvider("unsupported"),
    /Invalid VITE_AUTH_PROVIDER/,
  );
});

test("Empty authentication provider values are rejected", () => {
  assert.throws(() => resolveAuthProvider(""), /Invalid VITE_AUTH_PROVIDER/);
});

test("Whitespace-only authentication providers are rejected", () => {
  assert.throws(() => resolveAuthProvider("   "), /Invalid VITE_AUTH_PROVIDER/);
});

test("Authentication provider constants are immutable", () => {
  assert.equal(Object.isFrozen(AUTH_PROVIDERS), true);

  assert.throws(() => {
    AUTH_PROVIDERS.EXPRESS = "modified";
  }, TypeError);
});

test("Laravel authentication flag matches the active provider", () => {
  assert.equal(usesLaravelAuth, AUTH_PROVIDER === AUTH_PROVIDERS.LARAVEL);
});
