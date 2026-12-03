# Roster Pro: User & Access Management Platform

A full-stack role-based access control (RBAC) platform built with **PHP 8**, **MySQL** and **vanilla JavaScript**, with no frameworks and no build step. It includes a searchable user directory, live analytics, bulk operations, CSV export, a complete audit trail and a documented JSON REST API.

<img width="2752" height="1536" alt="Gemini_Generated_Image_rvh8u2rvh8u2rvh8" src="https://github.com/user-attachments/assets/d96056b3-b17e-4a8c-8055-3f1cd18a0570" />

🌐 **Website Link:** (http://localhost/RosterPro/)

> **Reviewing this project?** Open `http://localhost/RosterPro/`, click **Try Live Demo**, and sign in as Admin, Manager or Member with one click. See [What to try](#what-to-try-2-minutes).

## What to try (2 minutes)

1. Open the landing page and click **Try Live Demo**.
2. Sign in as **Admin** and open *Users Directory*. Filter, sort, edit a user, select several rows and use a bulk action.
3. Open *Audit Logs* and see every action you just performed, with actor, IP and time.
4. Sign out, sign in as **Member**, and notice that admin controls, audit logs and export are gone. The API enforces this too, not only the UI.
5. Enter a wrong password a few times, then check the audit log as Admin: the failure reason is recorded.

## Features

- **Role-based access control**: Admin, Manager and User roles enforced on the server for every endpoint.
- **User directory**: server-side search, role / status / department filters, column sorting and pagination.
- **Bulk operations**: activate, deactivate or delete many users at once (self-protection included).
- **Analytics**: KPI cards, 7-day registration chart, department breakdown and role distribution donut, all drawn with plain DOM and SVG.
- **Audit trail**: sign-ins, failed attempts, sign-ups, edits, deletions, bulk actions, password changes and exports, searchable and filterable.
- **CSV export**: respects current filters, protects against spreadsheet formula injection and opens correctly in Excel.
- **Self-service profile**: edit your details and change your password with current-password verification.
- **One-click demo mode**: evaluation sessions for each role without sharing passwords.
- **Responsive UI**: light and dark themes, mobile sidebar, accessible focus states and reduced-motion support.
- **Self-installing database**: tables, indexes and schema upgrades are created automatically on first request.

## Tech stack

| Layer | Technology |
|-------|------------|
| Backend | PHP 8 (procedural, modular JSON endpoints) |
| Database | MySQL / MariaDB, InnoDB, indexed schema |
| Frontend | Vanilla ES6+ JavaScript, Fetch API |
| Styling | Custom CSS design system with CSS variables |
| Server | Apache (XAMPP) |

## Architecture

```text
Browser (HTML + vanilla JS)
   |  fetch() + session cookie + X-CSRF header
   v
api/config.php  -> session, DB connection, auto-migration, CSRF, role checks, audit helper
   |
   v
api/<endpoint>.php  -> validate input -> prepared query -> audit log -> JSON { error, message, ... }
```

Every endpoint returns the same JSON shape (`error` and `message`), which keeps the UI simple and predictable.

## Security

| Area | Implementation |
|------|----------------|
| SQL injection | All user input is bound through prepared statements (`q()` helper). Sort columns are whitelisted. |
| Authentication | `password_hash()` / `password_verify()`, session ID regeneration on sign-in, `HttpOnly` + `SameSite=Lax` cookies. |
| Password policy | 8+ characters with at least one letter and one number. Legacy plain-text rows are upgraded on first sign-in and never compared once hashed. |
| Brute force | Failed sign-ins are logged; 8 failures per IP in 15 minutes returns HTTP 429. |
| Sessions | 30-minute idle timeout. |
| CSRF | Per-session token required in the `X-CSRF` header on state-changing requests. |
| XSS | User data is rendered with `textContent`, never concatenated into HTML. |
| CSV injection | Cells starting with `=`, `+`, `-`, `@`, tab or CR are neutralised (real phone numbers are kept). |
| Authorization | Role checks run on the server. Admins cannot delete, demote or deactivate themselves. |
| Hardening | Security headers, directory listing disabled, internal error details hidden when `APP_DEBUG` is `false`. |
| Privacy | Standard members see the directory without phone numbers. |

## API overview

Full reference with examples: open `docs.html` in the running app.

| Method | Endpoint | Access | Purpose |
|--------|----------|--------|---------|
| GET | `/api/auth.php?action=me` | Public | Current user, CSRF token, setup and demo flags |
| POST | `/api/auth.php?action=setup \| signup \| login \| demo \| logout` | Public | Authentication |
| GET | `/api/users.php` | Signed in | Directory, KPIs, trend and department data |
| POST | `/api/save.php` | Admin | Create or update a user |
| POST | `/api/delete.php` | Admin | Delete a user, bulk delete, bulk status |
| POST | `/api/profile.php` | Signed in | Update own profile or password |
| GET | `/api/audit.php` | Admin, Manager | Paginated audit log |
| GET | `/api/export.php` | Admin, Manager | Filtered CSV download |
| POST | `/api/seed.php` | Admin | Load 12 demo employees |

## Local setup (XAMPP, 3 steps)

1. Copy the `roster-pro` folder to `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open **http://localhost/roster-pro/**. Use the demo buttons, or create your own administrator account on the sign-in page.

If your MySQL root user has a password, set it in `api/config.php` (`DB_PASS`). The `userdata` database and its tables are created automatically. `database.sql` is provided only as a schema reference.

## Configuration (`api/config.php`)

| Constant | Default | Meaning |
|----------|---------|---------|
| `DEMO_MODE` | `true` | Enables one-click demo accounts. Set to `false` in production. |
| `ALLOW_ROLE_CHOICE_ON_SIGNUP` | `false` | When `false`, public sign-ups are always plain users. |
| `APP_DEBUG` | `true` | Shows internal error messages. Set to `false` in production. |
| `SESSION_IDLE_SECONDS` | `1800` | Idle timeout. |
| `MAX_FAILED_LOGINS` | `8` | Failed sign-ins per IP per 15 minutes before lockout. |

## Project structure

```text
roster-pro/
├── index.html        # Public landing page
├── login.html        # Sign in, sign up, first-run setup and demo access
├── app.html          # Dashboard: overview, users, roles, audit logs, settings
├── docs.html         # Public REST API reference
├── database.sql      # Schema reference (auto-installed at runtime)
├── .htaccess         # Apache hardening
├── assets/
│   └── style.css     # Shared design system (light / dark, responsive)
└── api/
    ├── config.php    # DB, auto-migration, session, CSRF, roles, audit helpers
    ├── auth.php      # Session state, setup, signup, login, demo, logout
    ├── users.php     # Directory, filters, KPIs and chart data
    ├── save.php      # Create or update user (admin)
    ├── delete.php    # Delete and bulk actions (admin)
    ├── profile.php   # Own profile and password
    ├── audit.php     # Audit log (admin, manager)
    ├── export.php    # CSV export (admin, manager)
    └── seed.php      # Demo data loader (admin)
```

## Design decisions

- **No framework on purpose**: the goal was to show a clear understanding of sessions, CSRF, SQL safety and REST design, not framework conventions.
- **Server-side everything that matters**: filtering, pagination, sorting and permissions never rely on the browser.
- **Audit by default**: every sensitive action writes to `audit_logs`, including failures, so the log is useful for investigation.
- **Auto-migrating schema**: the app upgrades older table versions itself, so setup is a single page load.

## Known limitations and next steps

- Password reset by email is not included (admins can reset a user's password from the edit dialog).
- Automated tests (PHPUnit for the API, Playwright for the UI) are the natural next step.
- For production, serve over HTTPS, set `DEMO_MODE` and `APP_DEBUG` to `false`, and use a dedicated MySQL user instead of `root`.

## Author

Built by **Yash Rana** as an end-to-end portfolio project.
