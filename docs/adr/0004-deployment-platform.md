ADR - Deployment Platform

Decision:
We chose OVHcloud as the deployment platform for our Equipment Checkout application. We will use a Virtual Private Server (VPS) running Ubuntu Linux to host our Node.js and Express application with MySQL.

Options Considered:
OVHcloud
Amazon Web Services (AWS)
DigitalOcean

Why We Chose It:
OVHcloud provides affordable VPS hosting and gives us control over our server environment. We can install and configure Node.js, Express, MySQL, and Docker to deploy our application. It also allows us to make our application accessible through a public URL.

What We Are Giving Up:
By choosing OVHcloud VPS hosting, we are responsible for configuring, maintaining, and securing our own server. Other platforms offer more automated deployment and server management features.

---

## Follow-up — December 22, 2026

This record describes the original deployment. The independent project is evaluating DreamHost under [ADR 0010](0010-dreamhost-production-hosting.md). The local policy results do not establish production access control on either platform. See the [staging checks](../deployment.md#resource-authorization-verification-in-staging).

See [ADR 0012 — Laravel Role-Based Authorization](0012-laravel-role-based-authorization.md).

## Follow-up — December 27, 2026

The signed bridge depends on internal Docker routing in development. The original deployment does not establish support for this topology on DreamHost. The proposed production release still targets Laravel without Express.

See [ADR 0013 — React Authentication and the Laravel-to-Express Bridge](0013-react-laravel-authentication-integration.md).
