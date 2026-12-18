# OBE Mapper — Course & CO-PO Mapping (PHP + MySQL)

An Outcome-Based Education (OBE) web app for faculty and admins. It manages faculty accounts,
courses, Course Outcomes (COs), Program Outcomes (POs), and CO-PO mapping. An AI engine
suggests the mapping, and faculty can review and edit it. Each faculty member also gets a
to-do list.

## Features

| Area | What it does |
|---|---|
| **Admin: Faculty & users** | Create faculty/admin accounts, activate/deactivate, reset passwords |
| **Admin: Program Outcomes** | Add/edit/delete POs (PO1…PO12 seeded with NBA-style wording) |
| **Courses** | Admin creates courses and assigns a faculty; faculty create their own |
| **Course Outcomes** | Add/edit/delete COs per course with Bloom level |
| **CO-PO mapping** | "Run AI mapping" fills a CO × PO matrix (L/M/H). Manual edits are kept on re-runs. Average per PO shown. |
| **AI engine** | Claude (`claude-haiku-5-5` by default) when `ANTHROPIC_API_KEY` is set; otherwise an offline keyword/concept engine |
| **Faculty to-do list** | Personal tasks with due dates and optional course link; overdue flags |
| **Dashboard** | Counts plus action items (add COs, run mapping, overdue tasks) |

Security basics: bcrypt password hashing, PDO prepared statements, CSRF tokens on every form,
session-based login, role checks (faculty can only see their own courses).

## Requirements

- PHP 8.1+ with `pdo_mysql` and `curl` (XAMPP's PHP 8.2 works)
- MySQL 5.7+ or MariaDB 10.4+

## Setup (local)

```powershell
# 1. Start MySQL (XAMPP: start MySQL in the control panel)
# 2. From the obe-app folder, create the database, tables and demo data:
php scripts/install.php

# 3. Start the app
php -S 127.0.0.1:8080 -t .
```

Open http://127.0.0.1:8080 and sign in:

| Role | Email | Password |
|---|---|---|
| Admin | admin@obe.local | Admin@123 |
| Faculty | faculty@obe.local | Faculty@123 |

Database connection defaults to `root` with no password on `127.0.0.1:3306`, database `obe_app`.
Override with environment variables `OBE_DB_HOST`, `OBE_DB_PORT`, `OBE_DB_NAME`, `OBE_DB_USER`, `OBE_DB_PASS`.

If your XAMPP MySQL root has a password, set `OBE_DB_PASS` before running the installer.

## Enabling Claude for the AI mapping

```powershell
$env:ANTHROPIC_API_KEY = "sk-ant-..."
$env:OBE_AI_MODEL = "claude-haiku-5-5"   # optional, this is the default
php -S 127.0.0.1:8080 -t .
```

On the CO-PO mapping screen the engine label shows which engine is active. If a Claude call
fails (bad key, no network), the app falls back to the offline engine and shows the reason.

If the Claude call fails with an SSL/certificate error on Windows, set `curl.cainfo` in
`php.ini` to a CA bundle file.

## Project layout

```
obe-app/
├── index.php, login.php, logout.php, dashboard.php
├── courses.php            course list / create / delete
├── course_view.php        course outcomes (CRUD)
├── course_mapping.php     CO-PO matrix, AI run, manual save
├── todo.php               faculty to-do list
├── admin_users.php        faculty & user management (admin)
├── admin_po.php           program outcomes (admin)
├── includes/common.php    DB, auth, CSRF, flash messages, layout
├── includes/ai.php        AI mapping (Claude + offline engine)
├── config/config.php      settings (env-overridable)
├── sql/schema.sql         database schema
├── scripts/install.php    CLI installer and demo seed
└── assets/style.css
```

## Notes

- Demo passwords are for local testing only. Change them (or delete the demo users) before any real deployment.
- Run the app over HTTPS in any shared or production setting, and set `session.cookie_secure`.
- The installer only seeds demo data into an empty database. To start again, drop `obe_app` and re-run it.
