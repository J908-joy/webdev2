# EliteCare Medical Hospital Management Portal

A complete, responsive, database-driven web application for a small hospital:
patient accounts, specialist appointment booking, clinical records, billing and
three reports — built with **HTML, CSS, JavaScript, PHP 8 and MySQL**, with no
frameworks, no build step and no external dependencies.

Built for **SPI 2301 — Web Application Development II**, Kirinyaga University.

| | |
| --- | --- |
| **Live demo** | *(add your URL here after deploying — see [the deployment guide](../docs/07-deployment-guide.md))* |
| **Documentation** | [docs/README.md](../docs/README.md) — proposal, analysis, UML, ERD, flowcharts, testing, user manual, deployment |
| **Local URL on XAMPP** | <http://localhost/elitecare-php-backend/> |
| **PHP version** | 8.0+ (developed and tested on 8.3) |
| **Database** | MySQL 8 / MariaDB (SQLite fallback for development only) |

---

## What it does

**Patients** register, sign in, book a specialist between 09:00 and 17:00, view
only their own appointments, edit or cancel them, and manage their profile.

**Administrators** additionally see the whole hospital: a dashboard with live
statistics, the full appointment register (book for any patient, complete,
delete), billing with server-calculated invoices and paid/unpaid tracking, a
patient register with full clinical history, the specialist register, portal
account management, three printable reports with charts and CSV export.

The rules that matter are enforced **on the server**: no double bookings, no past
dates or out-of-hours appointments, no patient access to billing or reports, no
state-changing request without a CSRF token, and no credentials or IP addresses
stored in recoverable form.

---

## Get the code

```bash
git clone https://github.com/J908-joy/webdev2.git
cd webdev2/elitecare-php-backend
```

Requires **PHP 8.0+** (8.3 recommended) and **MySQL 8 / MariaDB** — both ship with
XAMPP. No Composer, no npm, no build step.

## Quick start on XAMPP (Windows)

```text
1. Install XAMPP and start Apache + MySQL.
2. Copy elitecare-php-backend/ into  C:\xampp\htdocs\
3. cp config.example.php config.local.php     (fill in your MySQL password)
4. cd into the folder and run:  php tools/setup.php --demo
5. Open http://localhost/elitecare-php-backend/
```

Prefer XAMPP's PHP? Run step 4 as
`C:\xampp\php\php.exe tools\setup.php --demo`. If your version of XAMPP has no
`php.exe` on the PATH, that full path is the safest form.

**No MySQL yet?** The database is created for you: on the first request the portal
issues `CREATE DATABASE IF NOT EXISTS elitecare` and builds its tables, so you can
skip phpMyAdmin entirely. `database/schema.sql` is still provided for anyone who
prefers importing the SQL by hand.

`tools/setup.php` creates the `elitecare` database and its tables, seeds the five
specialists, creates the administrator from your configuration, and (with
`--demo`) adds six months of realistic demo data so the dashboard and reports are
populated. Use `php tools/setup.php --status` at any time to see what is
configured and how many rows each table holds.

Step 3 is the only manual edit. Copy `config.example.php` (the committed
template) to `config.local.php` — which is git-ignored — and set the database
password and the administrator account:

```php
<?php
return [
    'db' => [
        'host' => '127.0.0.1', 'name' => 'elitecare',
        'user' => 'root',      'password' => '',      // XAMPP default is empty
    ],
    'admin' => [
        'email'    => 'admin@elitecare.test',
        'name'     => 'Hospital Administrator',
        'password' => 'AdminPassword123',             // hashed on first use
    ],
    'security' => [
        'key' => 'change-me-to-a-32-character-random-string',
    ],
];
```

If MySQL is not running, the pages still open on an automatic SQLite fallback file
and show a banner saying so — useful for a first look, but the final submission
should run on MySQL (start it in the XAMPP Control Panel).

`config.local.php` is git-ignored, so credentials never reach the repository.
Every setting can also be supplied as an environment variable — see
[the deployment guide](../docs/07-deployment-guide.md#administrator-account).

### Administrator vs patient

- **Patients** create their own accounts from the registration page.
- **The administrator** is provisioned from `config.local.php` or environment
  variables. Public registration can only ever create a patient — that is a
  deliberate security decision, not an omission.

---

## Project structure

```
elitecare-php-backend/
├── index.php            dashboard (public landing page + signed-in home)
├── appointments.php     book · edit · cancel · complete · delete
├── billing.php          invoices, paid/unpaid, deletion        (admin)
├── reports.php          three reports, charts, printing        (admin)
├── patients.php         patient register + clinical history    (admin)
├── doctors.php          specialists + portal accounts          (admin)
├── export.php           CSV export                             (admin)
├── profile.php          own profile and password
├── login.php · register.php · logout.php
├── bootstrap.php        session + shared includes
├── includes/
│   ├── config.php       configuration and config() accessor
│   ├── db.php           PDO connection, schema installer, seeding
│   ├── auth.php         sessions, remember-me cookies, rate limiting
│   ├── validation.php   every server-side rule
│   ├── models.php       all SQL, CRUD, statistics and reports
│   ├── helpers.php      escaping, CSRF, formatting, charts, CSV
│   └── layout.php       shared header, footer, error helpers
├── assets/              css/styles.css · js/app.js · img/icon.svg
├── database/            schema.sql · seed.sql · user.sql
└── tests/run-tests.php  22 automated assertions
```

---

## Running the tests

```bash
cd elitecare-php-backend
php tests/run-tests.php
```

The suite uses a throwaway SQLite database, so it never touches your MySQL data,
and exits with status 0 only when every assertion passes. It covers the schema,
seeding, administrator provisioning, registration and hashing, duplicate and weak
passwords, every validation rule, full CRUD on appointments and bills, clash
detection, report queries, CSRF comparison, output escaping, badge mapping and
CSV injection defence.

---

## Security summary

| Threat | Mitigation |
| --- | --- |
| Password theft | `password_hash()` (bcrypt) — passwords are never stored or logged |
| SQL injection | Every query is a prepared statement with bound parameters |
| XSS | All output escaped with `htmlspecialchars(ENT_QUOTES)` |
| CSRF | 64-hex token per session, `hash_equals()` on every POST, HTTP 419 on failure |
| Session fixation | `session_regenerate_id(true)` at login |
| Session theft | `HttpOnly`, `SameSite=Lax`, `Secure` under HTTPS, 30-minute idle timeout |
| Brute force | 8 logins / 15 min and 5 registrations / hour per HMAC-hashed IP |
| Privilege escalation | Roles are checked on the server (`require_admin()`), never by hiding links |
| Data leakage between patients | Every patient query is scoped to `created_by_user_id` |
| Invoice tampering | The total is computed in PHP, not posted by the browser |
| Spreadsheet injection | CSV cells starting with `= + - @` are prefixed |
| Information disclosure | Generic error messages; exceptions go to the error log only |

---

## Preview server for this repository

The repository also contains a development-only bridge
(`tools/preview/server.cjs`) that runs the real PHP application through a
WebAssembly PHP build, so the portal can be demonstrated on a machine without
PHP installed:

```bash
cd tools/preview
npm install
node server.cjs          # http://localhost:8000
```

Demo accounts created by the preview: administrator `admin@elitecare.test /
AdminPassword123`, patient `patient@elitecare.test / PatientPassword123`.
**This is a demonstration aid only** — on a real server you deploy the PHP files
directly and never use this bridge.

---

## Documentation

| Document | Contents |
| --- | --- |
| [docs/README.md](../docs/README.md) | Index of all documents |
| [01 — Project proposal](../docs/01-project-proposal.md) | Title, members, problem statement, justification, objectives, methodology |
| [02 — System analysis](../docs/02-analysis.md) | Functional and non-functional requirements, use cases, UML diagrams |
| [03 — System design](../docs/03-system-design.md) | Architecture, flowcharts, ERD and schema, wireframes, validation design |
| [04 — Development](../docs/04-development.md) | How each rubric requirement is met, security implementation, debugging log |
| [05 — Testing](../docs/05-testing.md) | Automated suite output and 12 documented test cases |
| [06 — User manual](../docs/06-user-manual.md) | Step-by-step instructions for patients and administrators |
| [07 — Deployment guide](../docs/07-deployment-guide.md) | XAMPP, 000webhost / InfinityFree, Render, post-deploy checklist |
| [08 — Screenshots](../docs/08-screenshots-and-captions.md) | Capture list and report captions |

## Licence and academic use

Coursework project. The code is provided for assessment and learning. This is a
demonstration system: **do not enter real patient data**, and do not run it in a
clinical setting without a security review, HTTPS, backups, monitoring and the
data-protection controls required by law.
