# 1. Project Proposal

## 1.1 Project title

**EliteCare Medical Hospital Management Portal** — a web-based system for patient
appointment scheduling, clinical records, billing and hospital reporting.

| Item | Detail |
| --- | --- |
| Course | SPI 2301 — Web Application Development II |
| Institution | Kirinyaga University |
| Project type | Semester project — group work |
| Live URL | [`<https://your-deployed-site.example>`](deployment-guide.md#live-link) *(fill in after deploying)* |
| Source code | <https://github.com/J908-joy/webdev2> |
| Submission date | *(fill in)* |

## 1.2 Group members

| # | Full name | Registration number | Role in the project |
| --- | --- | --- | --- |
| 1 | **[Member 1 Full Name]** | **[REG/NO/001]** | Project lead, back-end (PHP), database design |
| 2 | **[Member 2 Full Name]** | **[REG/NO/002]** | Front-end (HTML/CSS), responsive design, UI |
| 3 | **[Member 3 Full Name]** | **[REG/NO/003]** | Reports, testing, documentation |
| 4 | **[Member 4 Full Name]** | **[REG/NO/004]** | Deployment, user manual, presentation |

> **Action before submission:** replace the placeholder names and registration
> numbers above with the active members of the group.

## 1.3 Problem statement

Hospitals and small clinics in Kenya still run a large part of their daily
operation on paper and on the phone. A patient who needs to see a specialist
has to travel to the hospital or phone the reception desk, where a records clerk
writes the booking into a master diary. The same clerk keeps a separate ledger
for invoices, another folder for patient details, and produces the monthly
summary by physically counting entries.

This manual process has four consequences that we observed while designing the
system:

1. **Double bookings.** A paper diary cannot detect that a specialist is already
   committed at 10:30, so two patients arrive for the same appointment slot.
2. **Lost or illegible records.** Patient histories are spread across exercise
   books, folders and filing cabinets. Finding a patient's previous visits, or
   even their contact details, takes minutes and records are easily lost.
3. **Billing errors.** Consultation and medication fees are added by hand.
   Arithmetic mistakes lead to under-charging (revenue loss) or over-charging
   (patient complaints), and nobody can tell how much money is outstanding.
4. **No reliable reporting.** Management cannot answer simple questions such as
   "how busy was cardiology last month?", "how much did we collect in March?" or
   "how many appointments are we cancelling?" without a long manual exercise.

Patients likewise have no way to see their own appointment history or to check
whether they have an outstanding balance, and they cannot book outside working
hours.

## 1.4 Problem justification

Building a central, database-backed web application solves all four problems at
once, and the portal is available on the phone that most patients already own:

| Problem | What the portal provides | Expected benefit |
| --- | --- | --- |
| Double bookings | A uniqueness rule on *(specialist, date, time)* enforced by the database, plus a friendly check in the application | No clashes; staff time saved; patients trust the schedule |
| Lost records | Every booking stored in one MySQL database, searchable by name, phone, email or specialist | Instant patient history; nothing lost; the record outlives the notebook |
| Billing errors | The server adds the fees, stores the total and tracks paid / unpaid | Accurate invoices, visible outstanding balance, no arithmetic errors |
| No reporting | Three reports computed live from the data, printable and exportable to CSV | Management decisions based on real numbers, not guesswork |
| Patients in the dark | Patient accounts that show only their own appointments, with booking and cancellation online | Convenience for patients, fewer phone calls for staff |

Secondary benefits: role-based access keeps billing and reports away from
patients, every attempt to sign in is rate-limited, and all form data is
validated on the server so bad data cannot enter the database.

## 1.5 Objectives

### General objective

To design, develop, test, deploy and document a secure, responsive, database-driven
web application that computerises patient appointment scheduling, clinical record
keeping, billing and reporting for EliteCare Medical Hospital.

### Specific objectives

1. **To design a normalised MySQL database** (ER model and schema) for users,
   specialists, appointments, invoices, authentication events and
   remember-me tokens, with the constraints that make invalid data impossible.
2. **To build a responsive front end** in HTML, CSS and JavaScript with a shared
   navigation structure, five functional pages, accessible forms and client-side
   validation that mirrors the server rules.
3. **To implement the back-end in PHP** using arrays, control structures,
   user-defined functions, external include files, sessions, cookies, prepared
   statements and server-side validation — and to demonstrate full CRUD
   (create, read, update, delete) over appointments and invoices.
4. **To implement role-based authentication and authorisation** with hashed
   passwords, CSRF protection, session timeouts, rate limiting and the
   principle that patients can only ever see their own records.
5. **To generate at least three reports** — appointments per specialist, revenue
   per month, and the appointment status mix — as sortable tables, summary
   totals, CSS bar charts and CSV exports.
6. **To deploy the finished application on free hosting** and verify it with
   documented test cases, a user manual and a deployment guide.

## 1.6 Methodology

### 1.6.1 System approach — incremental development

We followed an **incremental (iterative) waterfall** approach. Each iteration
produced a working slice of the system that we could demo:

| Iteration | Delivered | Verified by |
| --- | --- | --- |
| 1 | Static pages and stylesheet (look and feel) | Visual review |
| 2 | MySQL schema + PHP connection + specialist seeding | `SELECT` from phpMyAdmin |
| 3 | Appointment booking with validation and clash detection | Test cases TC-01 … TC-05 |
| 4 | Accounts, sessions, cookies and role checks | Test cases TC-06 … TC-08 |
| 5 | Billing CRUD and the three reports | Test cases TC-09 … TC-11 |
| 6 | Hardening, CSV export, documentation, deployment | Final checklist |

We chose this over a pure waterfall because the requirements were clear but the
UI needed several rounds of feedback, and over pure Agile because the assessment
is a fixed deadline with a fixed deliverable list.

### 1.6.2 Technologies

| Layer | Technology | Why it was chosen |
| --- | --- | --- |
| Mark-up | HTML5 | Semantic, accessible, works on every browser |
| Presentation | CSS3 — custom properties, Grid, Flexbox, media queries | Responsive without any framework or build step |
| Behaviour | Vanilla JavaScript (ES5-safe) | Progressive enhancement; the site works with JS disabled |
| Server | PHP 8.2+ | Required by the course; runs on XAMPP and free hosts |
| Database | **MySQL 8 / MariaDB** via PDO | Rubric requirement; available free on 000webhost, InfinityFree and Render |
| Server stack | XAMPP (Apache + PHP + MySQL) locally, Apache on hosting | Zero-cost, standard for the course |
| Version control | Git + GitHub | History, backup and collaboration |
| Hosting | 000webhost / InfinityFree (free PHP + MySQL) | Free, supports PHP and MySQL |

### 1.6.3 Database plan

A relational database in **third normal form** (`database/schema.sql`):

- `users` — portal accounts (admins and patients). No patient data is duplicated
  here that the appointment table already holds, except the account identity.
- `doctors` — the specialists and their departments, so a booking stores a
  foreign key instead of a repeated text label.
- `appointments` — one row per visit, referencing both `doctors` and (optionally)
  `users`.
- `bills` — invoices, with the total stored as a decimal.
- `auth_events` — hashed client IPs and timestamps for rate limiting.
- `remember_tokens` — the selector/validator pair behind "keep me signed in".

Deliberate design decisions:

- **Prices use `DECIMAL(12,2)`, not `FLOAT`**, so money never drifts by a cent.
- **The appointment clash rule is enforced twice**: a composite index in MySQL
  and an explicit application check that returns a friendly message.
- **The IP address is never stored**, only `HMAC-SHA256(ip, secret)`, so the rate
  limiter cannot be used to profile visitors.
- **The database account used by the app needs only `SELECT/INSERT/UPDATE/DELETE`**
  (`database/user.sql`), not `DROP`.

### 1.6.4 Client/server set-up

```
Browser (HTML + CSS + JS)
   │  HTTPS request: GET /appointments.php, POST /appointments.php
   ▼
Apache web server  (XAMPP locally · Apache on the free host)
   │  runs PHP 8 with the session started
   ▼
PHP application
   ├─ index.php, appointments.php, billing.php, reports.php, patients.php,
   │  doctors.php, profile.php, login.php, register.php, logout.php, export.php
   ├─ includes/  config.php · db.php · auth.php · validation.php · helpers.php
   │             layout.php · models.php
   └─ PDO (prepared statements)
   ▼
MySQL 8 / MariaDB  →  database "elitecare"
```

Every page follows the same request life-cycle: `bootstrap.php` loads the
configuration, starts a hardened session, opens the database, then the page
handles a POST (validating CSRF and input), runs the query through the model
functions and renders the HTML layout.
