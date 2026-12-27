ADR - Testing Framework

Decision:
We chose Jest as the testing framework for our Equipment Checkout application.

Options Considered:
Jest
Mocha

Why We Chose It:
Jest is easy to set up and works well with Node.js and Express. It allows us to write automated tests to verify that our application is working correctly. Jest can also be integrated with GitHub Actions to automatically run tests when code is pushed or a pull request is created.

What We Are Giving Up:
By choosing Jest, we are giving up some of the flexibility offered by other testing frameworks like Mocha. Jest also includes features that we may not need for our project.

---

## Follow-up — December 22, 2026

Jest continues to check the Express behavior used as the permission baseline. The Story 5 run also includes 396 PHPUnit authorization tests. The [test inventory](../authorization.md#13-authorization-verification) identifies which tests exercise real MySQL data and which exercise policy decisions.

See [ADR 0012 — Laravel Role-Based Authorization](0012-laravel-role-based-authorization.md).

## Follow-up — December 27, 2026

Vitest and React Testing Library exercise session state, login, logout and routes in jsdom. Jest continues to cover Express. The Node.js runner covers provider behavior, API contracts and error handling. Live requests remain a separate check.

See [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](0013-react-laravel-authentication-integration.md).
