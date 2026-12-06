# Helpdesk

A small vanilla PHP and MySQL helpdesk app with user accounts, roles, and tickets.

## Requirements

- PHP 8.6+ with PDO MySQL enabled
- MySQL 8+ (or a compatible MariaDB release)

## Configure

Copy `.env.example` to `.env` and set the connection values. Configure `dbname`, `dbhost`, `dbport`, `dbuser`, and `dbpwd` using the database credentials provided by your host. Use a dedicated database account with only the permissions this application needs; do not use the MySQL `root` account. Set `seedadminpwd` to the initial administrator password supplied for this task before running the seed script. `.env` is ignored by Git.

## Set up the database

Create the database named by `dbname` in MySQL, then run:

```sh
php scripts/migrate.php
php scripts/seed.php
```

The migration creates the roles, users, and tickets tables. The seed script creates the Admin, User, and Read-only roles and the administrator account:

- Email: `brian.ademba@gmail.com`

The password is read from `seedadminpwd` in `.env` and stored with PHP bcrypt. The seed script is safe to rerun; it does not reset an existing administrator password. Both setup scripts only run from the command line.

## Start the app

From the project directory:

```sh
php -S 127.0.0.1:8000 -t public
```

Then open <http://127.0.0.1:8000>. Configure production web servers with `public/` as the document root so `.env`, source files, and setup scripts cannot be served directly.

## Run with Docker

The multi-stage Docker build installs the MySQL PDO extension in its build stage and packages PHP-FPM with Nginx in the runtime stage. Compose reads the database settings from the local `.env`, listens on port `25601` inside the container, and publishes it on host port `9111`.

```sh
docker compose up --build -d
docker compose exec app php scripts/migrate.php
docker compose exec app php scripts/seed.php
```

Open <http://127.0.0.1:9111>. Nginx access logs include ISO 8601 timestamps; Docker's JSON log driver timestamps container log records. To view logs, run `docker compose logs -f app`.

## Access rules

- Signup always assigns the User role; signup never accepts a role from the browser.
- Admins can view and manage users and roles. Admins can update other users and remove users.
- Users can view and update their own account. Admins can update any account.
- Signed-in users can create tickets. Users can view tickets they created or are assigned to; admins can view every ticket.
- Ticket owners and admins can update or delete tickets. Read-only users can view their accessible tickets and cannot change account details or tickets.
- Ticket numbers are generated as unique six-digit values.

## Security basics

The app uses PDO prepared statements, bcrypt password hashing, strict PHP sessions, session ID rotation at login, HTTP-only SameSite session cookies, idle and absolute session expiry, output escaping, CSRF tokens on forms that change data, and browser security headers. Keep `.env` out of version control and serve the app over HTTPS outside local development.

PHP's October 2026 security advisory reported critical unauthenticated remote code execution vulnerabilities (CVE-2026-109618 and CVE-2026-109619) in PHP itself. Keep the PHP runtime on a supported, fully patched release. The advisory also recommends disabling session upload progress in server-level PHP configuration and restricting request sizes at the web server or proxy layer; application code cannot fix runtime vulnerabilities.
