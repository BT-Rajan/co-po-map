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
| **Course PDFs** | Faculty (and admins) upload PDFs per course: view, download, delete. PDF only, 20 MB max, random stored names, access checked on every download |
| **AI settings (admin)** | Admin saves the DeepSeek API key and model in the app. The key is encrypted at rest; test the connection or load the model list from the page |
| **AI engine** | DeepSeek when a key is set (environment variable or AI settings); otherwise an offline keyword/concept engine |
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

# 3. Start the app (router.php blocks direct URL access to internal folders;
#    the upload limit flags allow PDFs up to 20 MB)
php -d upload_max_filesize=20M -d post_max_size=21M -S 127.0.0.1:8080 router.php
```

On XAMPP, set `upload_max_filesize = 20M` and `post_max_size = 21M` in `php.ini` instead of passing flags.

Open http://127.0.0.1:8080 and sign in:

| Role | Email | Password |
|---|---|---|
| Admin | admin@obe.local | Admin@123 |
| Faculty | faculty@obe.local | Faculty@123 |

Database connection defaults to `root` with no password on `127.0.0.1:3306`, database `obe_app`.
Override with environment variables `OBE_DB_HOST`, `OBE_DB_PORT`, `OBE_DB_NAME`, `OBE_DB_USER`, `OBE_DB_PASS`.

If your XAMPP MySQL root has a password, set `OBE_DB_PASS` before running the installer.

## Enabling DeepSeek for the AI mapping

Two options. Either one works.

1. **In the app (admin):** sign in as admin, open **Administration → AI settings**, paste the
   DeepSeek API key, and click **Save settings**. Use **Test connection** to check the key and
   model, or **Load model list** to see the model names your key can use. The key is encrypted
   with AES-256-CBC before it is stored in the database. The encryption secret is in
   `storage/app.key` (or `OBE_STORAGE_DIR`), not in the database. Back that file up with the database.
2. **Environment variable:** `$env:DEEPSEEK_API_KEY = "sk-..."` before starting the server.
   This overrides the saved key.

Model names change over time. The default is `deepseek-v4-flash`. Override it with
`OBE_AI_MODEL`, or pick a name in AI settings. `DEEPSEEK_BASE_URL` defaults to `https://api.deepseek.com`.

On the CO-PO mapping screen the engine label shows which engine is active. If a DeepSeek call
fails (bad key, no network, unknown model), the app falls back to the offline engine and shows the reason.

## Storage for uploaded PDFs and the key file

Uploaded PDFs and `app.key` are written to `storage/` inside the project by default. Set
`OBE_STORAGE_DIR` to put them somewhere else, which is recommended outside the web root:

```powershell
$env:OBE_STORAGE_DIR = "C:\obe-storage"
```

If the DeepSeek call fails with an SSL/certificate error on Windows, set `curl.cainfo` in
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
├── admin_settings.php     AI settings: API key and model (admin)
├── download_file.php      serves course PDFs after an access check
├── router.php             dev-server router that blocks internal folders
├── includes/common.php    DB, auth, CSRF, flash messages, layout
├── includes/ai.php        AI mapping (DeepSeek + offline engine)
├── includes/settings.php  app_settings, AI key encryption, storage paths
├── config/config.php      settings (env-overridable)
├── sql/schema.sql         database schema
├── scripts/install.php    CLI installer and demo seed
└── assets/style.css
```

## Notes

- Demo passwords are for local testing only. Change them (or delete the demo users) before any real deployment.
- Run the app over HTTPS in any shared or production setting, and set `session.cookie_secure`.
- The installer only seeds demo data into an empty database. To start again, drop `obe_app` and re-run it.
- Re-running `php scripts/install.php` on an existing database adds any new tables (such as `course_files` and `app_settings`) and leaves the data alone.
- Deleting a course also deletes its PDF files from storage.
