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

  // General JavaScript and JSX recommended rules.
  {
    files: ["**/*.{js,mjs,cjs,jsx}"],
    plugins: { js },
    extends: ["js/recommended"],
  },

  // Node.js JavaScript files.
  {
    files: ["**/*.{js,mjs,cjs}"],
    languageOptions: { globals: globals.node },
  },

  // Browser-side JavaScript and React application components.
  {
    files: ["src/**/*.{js,mjs,jsx}", "backend/resources/js/**/*.{js,jsx}"],
    languageOptions: {
      globals: globals.browser,
      parserOptions: {
        ecmaFeatures: {
          jsx: true,
        },
      },
    },
  },

  // React component tests and Vitest browser environment.
  {
    files: ["tests/react/**/*.{js,mjs,jsx}"],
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
