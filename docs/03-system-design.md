# 3. System Design

## 3.1 Architecture

The portal is a classic three-tier web application. There is no framework and no
build step, which keeps it easy to read, easy to mark and easy to deploy on free
hosting.

```
┌──────────────────────────────────────────────────────────────┐
│ Tier 1 — Presentation (browser)                              │
│ HTML5 pages · CSS3 (custom properties, Grid, Flexbox)        │
│ assets/js/app.js — progressive enhancement only              │
└───────────────────────────┬──────────────────────────────────┘
                            │ HTTP / HTTPS
┌───────────────────────────▼──────────────────────────────────┐
│ Tier 2 — Application (PHP 8 on Apache)                       │
│ bootstrap.php → config → session → PDO → helpers → layout    │
│ Page controllers: index, appointments, billing, reports,     │
│ patients, doctors, profile, login, register, logout, export  │
│ Function libraries: auth, validation, models, helpers        │
└───────────────────────────┬──────────────────────────────────┘
                            │ PDO prepared statements
┌───────────────────────────▼──────────────────────────────────┐
│ Tier 3 — Data (MySQL 8 / MariaDB)                            │
│ users · doctors · appointments · bills · auth_events ·       │
│ remember_tokens                                              │
└──────────────────────────────────────────────────────────────┘
```

### File map

```
elitecare-php-backend/
├── index.php              dashboard (public landing + signed-in home)
├── appointments.php       book / edit / cancel / complete / delete
├── billing.php            raise invoices, toggle payment, delete
├── reports.php            the three reports + print
├── patients.php           patient register and clinical history
├── doctors.php            specialist register + portal accounts
├── profile.php            own profile and password
├── login.php              sign in (+ remember me)
├── register.php           create a patient account
├── logout.php             POST-only sign out
├── export.php             CSV export (administrators)
├── bootstrap.php          session + includes (single entry point)
├── includes/
│   ├── config.php         configuration + config() accessor
│   ├── db.php             PDO connection, schema installer, seeding
│   ├── auth.php           sessions, remember-me, rate limiting
│   ├── validation.php     every server-side rule
│   ├── models.php         all SQL / CRUD, statistics and reports
│   ├── helpers.php        escaping, CSRF, formatting, charts, CSV
│   └── layout.php         shared header / footer / error helpers
├── assets/
│   ├── css/styles.css     one stylesheet, design-token driven
│   ├── js/app.js          menu toggle, client validation, print
│   └── img/icon.svg       brand mark (inline SVG, no icon font)
├── database/
│   ├── schema.sql         MySQL schema + index + seed of the specialists
│   ├── seed.sql           optional sample rows for the report pages
│   └── user.sql           optional least-privilege MySQL account
└── tests/run-tests.php    30+ automated assertions
```

## 3.2 Flowcharts

Four process flowcharts are provided on one sheet:

![System flowcharts for registration, booking, billing, reporting and the shared request gate](diagrams/flowcharts.svg)

The important branches are:

1. **Registration** — CSRF → field rules → duplicate email → insert.
2. **Booking** — CSRF → date/time rules → *slot already taken?* → insert.
3. **Billing** — admin role → fee rules → server-side total → insert.
4. **Reports** — validated date range → three grouped queries → chart + table → CSV.
5. **Shared gate** — idle timeout → database → sign-in required → admin required.

## 3.3 Database design

### Entity relationship diagram

![ER diagram of the elitecare MySQL database](diagrams/erd.svg)

### Schema summary

| Table | Purpose | Key constraints |
| --- | --- | --- |
| `users` | Portal accounts | PK `id`; `email` UNIQUE; `role` ENUM(admin, patient) |
| `doctors` | Specialists and departments | PK `id`; UNIQUE(`full_name`,`specialty`) |
| `appointments` | One row per visit | PK `id`; FK → `doctors`, FK → `users` (ON DELETE SET NULL); composite index on (`doctor_id`,`appointment_date`,`appointment_time`) |
| `bills` | Invoices | PK `id`; `DECIMAL(12,2)` money; ENUM payment method and status |
| `auth_events` | Rate limiting | index (`ip_hash`,`event_type`,`occurred_at`) |
| `remember_tokens` | "Keep me signed in" | `selector` UNIQUE; FK → `users` ON DELETE CASCADE |

### Normalisation

- **1NF** — every column holds a single atomic value; there are no repeating
  groups (the old `doctor` text column was replaced by `doctor_id`).
- **2NF** — every non-key attribute depends on the whole primary key; all tables
  use a single surrogate key, so partial dependency cannot occur.
- **3NF** — no transitive dependency: a specialist's department lives only in
  `doctors`, the invoice total is derived from the two fees on write (and stored
  as a decimal for reporting), and the patient's identity lives in `users` rather
  than being repeated in every appointment.

### Integrity rules

| Rule | Enforced by |
| --- | --- |
| An appointment must reference a real specialist | `FOREIGN KEY … REFERENCES doctors(id)` |
| A specialist cannot be double-booked | unique application check + composite index |
| Money cannot be negative | application validation + `DECIMAL` |
| A patient account can never become admin through the UI | server always writes `role = 'patient'` on registration |
| Deleting an account keeps the appointment history | `ON DELETE SET NULL` |
| Deleting an account removes its remember-me tokens | `ON DELETE CASCADE` |

## 3.4 Interface design — layouts and wireframes

![Wireframes of the main pages, including the mobile layout](diagrams/wireframes.svg)

### Design language

| Token | Value | Use |
| --- | --- | --- |
| Primary blue | `#0f4c81` | Header, primary buttons, headings |
| Deep blue | `#0a2f52` | Hero gradient, footer |
| Teal accent | `#0f766e` | Secondary actions, completed state |
| Canvas | `#f4f7fb` | Page background |
| Surface | `#ffffff` | Cards |
| Line | `#d8e2ed` | Borders and dividers |
| Success | `#dcfce7` / `#15803d` | Paid, completed |
| Warning | `#fef3c7` / `#92400e` | Unpaid |
| Danger | `#fee4e2` / `#b42318` | Cancelled, errors |

- **Type scale** — one sans-serif stack, fluid `clamp()` headings, 1.6 line height.
- **Spacing** — a 4 px-based scale exposed as `--space-1 … --space-7`.
- **Cards** — every page is a grid of `.card` panels with a 16 px radius and a
  soft shadow; this is the single biggest visual fix over the original pages,
  where `.card` had no style rule at all.
- **States** — the same colour vocabulary everywhere; a badge always carries a
  text label so colour is never the only signal.
- **Responsive** — three breakpoints: 980 px (two-column → one), 820 px (menu
  collapses behind a toggle), 600 px (compact spacing, full-width buttons).
- **Print** — navigation, buttons and filters are hidden so a report prints as a
  clean A4 document.

## 3.5 Validation design

Validation exists twice, on purpose:

| Rule | Client (`app.js`) | Server (`validation.php`) |
| --- | --- | --- |
| Name 3–120 characters | `person-name` rule | `validate_person_name()` |
| Valid email | `email` rule (regex) | `FILTER_VALIDATE_EMAIL` |
| Phone format | `phone` rule | `validate_phone()` |
| Password ≥ 12 characters | `password` rule | `validate_password()` |
| Date today or later, real date | `date` rule | `validate_appointment_date()` |
| Time 09:00–17:00 | `time` rule | `validate_appointment_time()` |
| Fees numeric, 0–999 999 999 | `money` rule | `validate_money()` |
| Payment method / status in list | `<select>` | `validate_choice()` |
| CSRF token | — | `require_csrf()` (`hash_equals`) |

The client copy exists only to give instant feedback. **The server copy is the
one that protects the data**, and `tests/run-tests.php` proves the server rejects
everything the client would reject.
