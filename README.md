# Helpdesk

A small vanilla PHP and MySQL helpdesk app with user accounts, roles, and tickets.

## Requirements

- PHP 8.1+ with PDO MySQL enabled
- MySQL 8+ (or a compatible MariaDB release)

## Configure

Copy `.env.example` to `.env` and set the connection values. The required keys are `dbname`, `dbhost`, `dbport`, and `dbpwd`. `dbuser` is optional and defaults to `root`.

## Set up the database

Create the database named by `dbname` in MySQL, then run:

```sh
php scripts/migrate.php
php scripts/seed.php
```

The migration creates the roles, users, and tickets tables. The seed script creates the Admin, User, and Read-only roles and this administrator:

- Email: `brian.ademba@gmail.com`
- Password: `122333344@1111`

The password is stored with PHP bcrypt. The seed script is safe to rerun; it resets the seeded administrator's password and role.

## Start the app

From the project directory:

```sh
php -S 127.0.0.1:8000
```

Then open <http://127.0.0.1:8000>.

## Access rules

- Signup always assigns the User role; signup never accepts a role from the browser.
- Admins can view and manage users and roles. Admins can update other users and remove users.
- Users can view and update their own account. Admins can update any account.
- Signed-in users can create tickets. Users can view tickets they created or are assigned to; admins can view every ticket.
- Ticket owners and admins can update or delete tickets. Read-only users can view their accessible tickets and cannot change account details or tickets.
- Ticket numbers are generated as unique six-digit values.

## Security basics

The app uses PDO prepared statements, bcrypt password hashing, session ID rotation at login, HTTP-only SameSite session cookies, output escaping, and CSRF tokens on forms that change data. Keep `.env` out of version control and serve the app over HTTPS outside local development.
