# Equipment Checkout – Deployment Guide

## 1. Production Environment

The application is hosted on an OVHcloud VPS using:

- Ubuntu Linux
- Node.js 24
- Express
- MySQL 8.0
- React production build
- Forever process manager

Docker is used separately for local development and testing.

## 2. Initial Server Setup

Update Ubuntu and install curl:

```bash
sudo apt update
sudo apt install -y curl
```

Install Node.js:

```bash
curl -fsSL https://deb.nodesource.com/setup_24.x | sudo -E bash -
sudo apt install -y nodejs
```

Install and start MySQL:

```bash
sudo apt install mysql-server -y
sudo systemctl enable mysql
sudo systemctl start mysql
```

Install Forever:

```bash
sudo npm install -g forever
```

## 3. Database Configuration

For a new installation, open the MySQL console:

```bash
sudo mysql
```

Create the database and application user:

```sql
CREATE DATABASE equipment_checkout;

CREATE USER 'YOUR_DB_USER'@'localhost'
IDENTIFIED BY 'YOUR_SECURE_PASSWORD';

GRANT ALL PRIVILEGES
ON equipment_checkout.*
TO 'YOUR_DB_USER'@'localhost';

FLUSH PRIVILEGES;
```

Replace the placeholders with appropriate production credentials.

Do not recreate an existing production database.

## 4. Application Installation

Clone the repository:

```bash
git clone https://github.com/PixelatedCodingAdventures/CIS-272.git
cd CIS-272
git checkout main
npm ci
```

Configure the production environment using `.env.example` as a reference.

| Variable        | Purpose                   |
| --------------- | ------------------------- |
| WEB_SERVER_PORT | Express server port       |
| DB_HOST         | Database hostname         |
| DB_PORT         | Database port             |
| DB_USER         | Database username         |
| DB_PASSWORD     | Database password         |
| DB_NAME         | Database name             |
| SESSION_SECRET  | Session signing secret    |
| SECURE_COOKIES  | Set to true in production |
| NODE_ENV        | Set to production         |
| VITE_API_URL    | Production API base URL   |

Use a strong, unique session secret. Never commit production credentials or the `.env` file.

Generate a strong, unique session secret using:

​`bash
openssl rand -hex 32
​`

Store the generated value in SESSION_SECRET within the production
.env file. Never commit or publicly share this value.

### Secure Session Cookies

Set SECURE_COOKIES=true in the production .env file.

The application enables secure session cookies and configures
Express to trust one reverse proxy when this setting is enabled.

The reverse proxy must forward the X-Forwarded-Proto header,
and the Express application port must not be directly accessible
from the public internet.

Keep SECURE_COOKIES=false for local HTTP development.

Apply database migrations:

```bash
npm run migrate
```

### Administrator Provisioning

Database migrations no longer create a default administrator account.

For new production installations, securely provision an administrator
with the department_lead role and a unique bcrypt-hashed password.

For existing installations, rotate any known default administrator
password and invalidate existing administrator sessions.

Never use development seed data to provision production accounts.

Build the frontend:

```bash
npm run build
```

Configure the production web server to serve the generated React build, support client-side routing, and preserve Express API endpoints.

## 5. Process Management

Start the application:

```bash
forever start server.js
```

View running processes:

```bash
forever list
```

Restart the application:

```bash
forever restart server.js
```

Stop the application:

```bash
forever stop server.js
```

Additional server configuration is required to automatically start the application after a server reboot.

## 6. Production Updates

Before deploying an update:

- Verify that CI checks and peer reviews have passed.
- Confirm that changes have been merged into main.
- Verify the production environment configuration.
- Back up the database before applying schema changes.

Update the application:

```bash
git checkout main
git pull --ff-only origin main
npm ci
npm run migrate
npm run build
forever restart server.js
```

Never run development database seeding or reset procedures against production.

## 7. Deployment Verification

Verify the live application:

https://www.equipmentcheckout.online

Verify application and database health:

https://www.equipmentcheckout.online/health

Expected health response:

```json
{
  "app": "up",
  "database": "up"
}
```

Verify the following application workflows:

- Authentication and logout.
- Role-based authorization.
- Equipment and user management.
- Equipment checkout and check-in.
- Loan history and overdue loans.
- Borrower My Loans.

## 8. Additional Documentation

- [Project README](../../../README.md)
- [Application Architecture](../../architecture.md)
- [User Guide](../../user-guide.md)
- [Release Notes](release-notes.md)

---

Equipment Checkout Application

CIS 272 – Agile Software Development

Spokane Community College – Fall 2026
