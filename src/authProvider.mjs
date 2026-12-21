/**
 * Authentication provider configuration for the transitional
 * Express-to-Laravel backend migration.
 */

export const AUTH_PROVIDERS = Object.freeze({
  EXPRESS: "express",
  LARAVEL: "laravel",
});

/**
 * Validate the configured authentication provider.
 */
export function resolveAuthProvider(value) {
  const provider = (value ?? AUTH_PROVIDERS.EXPRESS).trim().toLowerCase();

  if (!Object.values(AUTH_PROVIDERS).includes(provider)) {
    throw new Error(
      "Invalid VITE_AUTH_PROVIDER. Expected 'express' or 'laravel'.",
    );
  }

  return provider;
}

/**
 * Active authentication provider selected through Vite configuration.
 */
export const AUTH_PROVIDER = resolveAuthProvider(
  import.meta.env?.VITE_AUTH_PROVIDER,
);

/**
 * Determine whether Laravel authentication is enabled.
 */
export const usesLaravelAuth = AUTH_PROVIDER === AUTH_PROVIDERS.LARAVEL;
