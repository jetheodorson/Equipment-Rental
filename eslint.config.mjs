import js from "@eslint/js";
import globals from "globals";
import { defineConfig } from "eslint/config";
import jestPlugin from "eslint-plugin-jest";

export default defineConfig([
  // Ignore generated files and third-party dependencies.
  {
    ignores: [
      "dist/**",
      "backend/vendor/**",
      "backend/node_modules/**",
      "backend/public/build/**",
      "backend/storage/**",
      "backend/bootstrap/cache/**",
    ],
  },

  // Node.js and general JavaScript files.
  {
    files: ["**/*.{js,mjs,cjs}"],
    plugins: { js },
    extends: ["js/recommended"],
    languageOptions: { globals: globals.node },
  },

  // Browser-side JavaScript.
  {
    files: ["src/**/*.{js,mjs}", "backend/resources/js/**/*.js"],
    languageOptions: { globals: globals.browser },
  },

  // React JSX support.
  {
    files: ["src/**/*.jsx"],
    languageOptions: {
      globals: globals.browser,
      parserOptions: {
        ecmaFeatures: {
          jsx: true,
        },
      },
    },
  },

  // Jest test files.
  {
    files: ["**/*.test.js", "**/*.spec.js", "**/makeMockRes.js"],
    languageOptions: { globals: jestPlugin.environments.globals.globals },
  },
]);
