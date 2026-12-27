ADR - Web Framework

Decision:
We chose JavaScript with Node.js and Express for the backend and React for the frontend of our Equipment Checkout application.

Options Considered:
Node.js with Express and React
PHP with Laravel

Why We Chose It:
Our team has experience with JavaScript, Node.js, and React. These technologies allow us to build the frontend and backend using JavaScript. Express is lightweight and works well for creating APIs, while React allows us to build an interactive user interface.

What We Are Giving Up:
By choosing Express, we are giving up some built-in features offered by larger frameworks like Laravel. We will need to configure certain features and tools ourselves.

Team Competency:
Several team members already have experience with JavaScript, Node.js, and React, allowing the team to begin development quickly without a significant learning curve.

---

## Follow-up — December 22, 2026

The independent application continues to use React and Express for the existing rental workflows. [ADR 0005](0005-laravel-backend-migration.md) records the move to Laravel. The Laravel policies now cover the original Express permission rules while the application routes remain in Express.

See [ADR 0012 — Laravel Role-Based Authorization](0012-laravel-role-based-authorization.md).

## Follow-up — December 27, 2026

React now uses a shared route tree for both providers. Laravel can authenticate the browser while existing Express controllers continue to process authorized rental requests.

See [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](0013-react-laravel-authentication-integration.md).
