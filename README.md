# EliteCare Medical Hospital Management Portal

A complete, responsive, database-driven web application for a small hospital:
patient accounts, specialist appointment booking, clinical records, billing and
three reports.

**Built for SPI 2301 — Web Application Development II, Kirinyaga University.**

| | |
| --- | --- |
| **Application** | [`elitecare-php-backend/`](elitecare-php-backend/) — PHP 8 + MySQL, no frameworks, no build step |
| **Documentation** | [`docs/`](docs/README.md) — proposal, analysis, UML/ERD/flowcharts, testing, user manual, deployment guide |
| **Local URL** | <http://localhost/elitecare-php-backend/> (XAMPP) or <http://localhost:8000/> (`php -S`) |
| **Live demo** | *add your URL after deploying — see [the deployment guide](docs/07-deployment-guide.md)* |

---

## Run it locally in four commands

```bash
git clone https://github.com/J908-joy/webdev2.git
cd webdev2/elitecare-php-backend
cp config.example.php config.local.php     # set your MySQL password + admin login
php tools/setup.php --demo                 # creates the database, tables, admin and demo data
php -S 127.0.0.1:8000                      # or copy the folder into C:\xampp\htdocs\
```

Then open <http://127.0.0.1:8000/> and sign in:

| Role | Email | Password |
| --- | --- | --- |
| Administrator | `admin@elitecare.test` | `AdminPassword123` |
| Patient | `patient@elitecare.test` | `PatientPassword123` |

Requirements: **PHP 8.0+** with `pdo_mysql` (8.3 recommended) and **MySQL 8 /
MariaDB** — both are included in XAMPP. Nothing else to install; there is no
Composer or npm step.

Under XAMPP, step 4 is `C:\xampp\php\php.exe tools\setup.php --demo`. The database
is created automatically on first run, so phpMyAdmin is optional.

No MySQL running? The portal still opens on an automatic SQLite fallback file and
shows a banner saying so, so you can look around before configuring anything.

---

## What the application does

**Patients** register, sign in, book a specialist between 09:00 and 17:00, see only
their own appointments, edit or cancel them, and manage their profile.

**Administrators** additionally see the whole hospital: a live dashboard, the full
appointment register (book for any patient, complete, delete), billing with
server-calculated invoices and paid/unpaid tracking, a patient register with
clinical history, the specialist register, portal-account management, and three
reports with charts and CSV export.

The rules that matter are enforced **on the server**: no double bookings, no past
or out-of-hours appointments, no patient access to billing or reports, no
state-changing request without a CSRF token, and no credentials or IP addresses
stored in recoverable form.

---

## Repository layout

```
webdev2/
├── elitecare-php-backend/          the application
│   ├── *.php                       twelve pages (public + protected)
│   ├── includes/                   config, database, auth, validation, models, layout
│   ├── assets/                     stylesheet, JavaScript, icon
│   ├── database/                   schema.sql, seed.sql, user.sql
│   ├── tools/                      setup.php, demo data generators
│   └── tests/run-tests.php         22 automated assertions
├── docs/                           full written submission (10 documents + 7 SVG diagrams)
└── tools/preview/                  optional Node preview server (no PHP needed)
```

---

## Verify it works

```bash
cd elitecare-php-backend
php tests/run-tests.php
```

22 assertions covering the schema, the seed data, registration and password
hashing, every validation rule, full CRUD, double-booking refusal, billing maths,
the three reports, CSRF handling, output escaping and CSV safety. The expected
output is in [docs/05-testing.md](docs/05-testing.md).

---

## Documentation

| Document | Contents |
| --- | --- |
| [docs/README.md](docs/README.md) | Index + submission checklist |
| [00 — Title page](docs/00-title-page.md) | Project title, course, members |
| [01 — Project proposal](docs/01-project-proposal.md) | Problem statement, justification, objectives, methodology |
| [02 — System analysis](docs/02-analysis.md) | Functional and non-functional requirements, use cases, UML |
| [03 — System design](docs/03-system-design.md) | Flowcharts, ERD and schema, wireframes |
| [04 — Development](docs/04-development.md) | Front-end, back-end, database, rubric mapping |
| [05 — Testing](docs/05-testing.md) | Automated suite and documented test cases |
| [06 — User manual](docs/06-user-manual.md) | How to use every screen |
| [07 — Deployment guide](docs/07-deployment-guide.md) | Clone, XAMPP, free hosting, live URL |
| [08 — Screenshots](docs/08-screenshots-and-captions.md) | Capture list and report captions |
