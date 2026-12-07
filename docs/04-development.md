# 4. Development

## 4.1 How the coursework requirements are met in code

The rubric lists specific PHP and MySQL techniques. This table points at the
exact file and line of work for each one, so it can be checked quickly.

### Front end

| Requirement | Where it is met |
| --- | --- |
| HTML and CSS, responsive | 12 PHP pages sharing `assets/css/styles.css`; three breakpoints (980 / 820 / 600 px), CSS Grid and Flexbox, fluid `clamp()` type |
| Navigation structure and multiple pages | `includes/layout.php` builds one role-aware navigation; 11 pages are linked |
| Forms with client-side validation | `assets/js/app.js` — `data-rule` attributes (`person-name`, `email`, `phone`, `password`, `money`, `date`, `time`) plus password confirmation |

### Back end (PHP)

| Requirement | Where it is met |
| --- | --- |
| PHP for dynamic processing | Every page is a PHP script; data is read from MySQL on render |
| **Arrays** | `$navigation`, `$doctors`, `$filters`, `$errors`, `$totals`, `$reports`, `config()` tree, `[$row, $error]` tuple returns |
| **Control structures** | `if/elseif/else`, `foreach` over result sets, `switch` in `export.php`, `match`-style `status_badge()` map, `while` in CSV output |
| **Functions** | ~70 named functions: `validate_*`, `appointment_*`, `bill_*`, `report_*`, `render_*`, `money()`, `bar_chart()`, `csrf_*`, `require_admin()` … |
| Handle forms and server-side validation | Every `POST` goes through `require_csrf()` then `validate_*()`; errors are re-displayed with the user's input preserved (`error_summary()`, `field_error()`) |
| **Cookies** | `setcookie()` for the session cookie and the signed "keep me signed in" cookie (`selector:validator`, rotated on every use, never the password) |
| **Sessions** | `session_start()` with `use_strict_mode`, `use_only_cookies`, `HttpOnly`, `SameSite=Lax`, `Secure` under HTTPS, `session_regenerate_id()` on login, 30-minute idle timeout |
| Modular code with external files | `bootstrap.php` + seven files in `includes/`; no page contains SQL of its own |

### Database (MySQL)

| Requirement | Where it is met |
| --- | --- |
| Connect using PHP | PDO with `ERRMODE_EXCEPTION` and `EMULATE_PREPARES = false` (`includes/db.php`) |
| **Create** | `appointment_create()`, `bill_create()`, `register_patient()`, `doctor_create()` |
| **Read** | `appointments_search()`, `appointment_find()`, `bills_search()`, `patients_summary()`, `patient_history()`, `users_list()`, `dashboard_stats()` |
| **Update** | `appointment_update()`, `appointment_set_status()`, `bill_set_status()`, `doctor_set_active()`, `user_set_active()`, `user_update_profile()`, `update_password()` |
| **Delete** | `appointment_delete()`, `bill_delete()`, remember-token deletion |
| **At least 3 reports** | `reports.php`: (1) appointments per specialist, (2) revenue per month, (3) appointment status mix + bookings per weekday — each as a table, summary totals and a CSS bar chart, plus CSV export |

## 4.2 Security implementation

| Control | Implementation |
| --- | --- |
| Password hashing | `password_hash($password, PASSWORD_DEFAULT)` (bcrypt), verified with `password_verify()`. Never stored, never logged. |
| SQL injection | Every statement is prepared and bound: `db()->prepare('… WHERE id = ?')->execute([$id])`. No string concatenation of user data anywhere. |
| Cross-site scripting | All output escapes through `e()` → `htmlspecialchars($v, ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8')`. Verified by a test that injects `<script>` and asserts it is entity-encoded. |
| CSRF | A 64-hex token in `$_SESSION`, printed as `_token` in every form and compared with `hash_equals()`; failure returns HTTP 419 and writes nothing. |
| Session fixation | `session_regenerate_id(true)` on login, and a fresh CSRF token after every privilege change. |
| Session hijacking | `HttpOnly`, `SameSite=Lax`, `Secure` under HTTPS, 30-minute idle timeout that clears the session. |
| Authorisation | `require_login()` / `require_admin()` are called at the top of every protected page — enforced on the server, not by hiding links. Patients' queries are scoped with `created_by_user_id = ?`. |
| Brute force | `rate_limit()`: 8 sign-in attempts per 15 minutes and 5 registrations per hour, per HMAC-hashed client IP, with a `Retry-After` header. |
| Privacy | The client IP is never stored — only `hash_hmac('sha256', $ip, $secret)`. |
| Accounting integrity | The invoice total is computed in PHP from the two fee fields; the browser cannot post its own total. |
| Error handling | Exceptions are logged with `error_log()` and the user receives a generic message — no stack trace, no SQL, no file paths. |
| Transport | `ELITECARE_REQUIRE_HTTPS=1` refuses plain HTTP (426) and `ELITECARE_ENABLE_HSTS=1` adds HSTS. |
| Browser hardening | `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin`, `Permissions-Policy` denying camera/microphone/geolocation. |

## 4.3 Page-by-page development notes

**Dashboard (`index.php`)** — Visitors get the hero and the three feature cards.
A signed-in patient gets their own upcoming appointments. An administrator also
gets four statistic tiles (today's appointments, registered patients, collected
this month, outstanding), today's schedule and a merged activity feed built from
the latest appointments and invoices.

**Appointments (`appointments.php`)** — One page handles create, update, cancel,
complete and delete through an `action` field that is checked against a
whitelist. Patients have their name and email fields pre-filled and read-only;
administrators can book for anyone. The register on the right is filtered by
search term, specialist, status and a date range, all via `GET` so the URL can be
bookmarked.

**Billing (`billing.php`)** — Administrator only. Two fee inputs, a payment
method and a payment status; the total is calculated on the server and the
ledger shows consultation, medical and total separately. Each row can be toggled
between paid and unpaid, or deleted. A footer row totals what is currently shown.

**Reports (`reports.php`)** — A validated date range feeds three queries. Each
report prints a chart and a table with a total row. `report_revenue_by_month()`
builds six month buckets up front, so months with no revenue still appear (this
is the classic "missing month" bug in naive `GROUP BY` queries).

**Patients (`patients.php`)** — There is no separate patients table: the register
is derived with `GROUP BY patient_email, patient_phone`, giving visit counts and
first/latest visit dates. Selecting a patient loads their full clinical history.

**Specialists and accounts (`doctors.php`)** — Adds specialists, toggles their
availability (which immediately adds or removes them from the booking form) and
enables or disables portal accounts. An administrator cannot disable their own
account.

**Profile (`profile.php`)** — Updates name and email (checking for a duplicate
address) and changes the password after verifying the current one; changing the
password ends every remember-me session.

**Login / register / logout** — Login supports a 30-day remember-me cookie whose
validator is rotated on each use. Registration is patient-only and hashes the
password before storage. Logout is POST-only with a CSRF token.

**Export (`export.php`)** — Streams appointments, bills or patients as CSV using
`php://output` and `fputcsv()`. Values that start with `=`, `+`, `-` or `@` are
prefixed so a spreadsheet cannot execute them (CSV injection defence).

## 4.4 Debugging log

| Problem found | Cause | Fix |
| --- | --- | --- |
| Every panel rendered unstyled | `.card` had no CSS rule — only `.card h3` | Added the missing `.card` component and moved all panels onto it |
| `padding: 0.1.25rem` silently ignored | Invalid CSS (two decimal points) | Corrected to `var(--space-5)` |
| Hero heading was not styled | CSS targeted `.hero h1`, markup used `<h3>` | Markup and CSS now agree on `<h1>` |
| Unpaid invoices showed green | `.badge-paid` / `.badge-unpaid` existed but the JS only ever emitted `badge-confirmed` / `badge-pending` | Server-side `status_badge()` maps all five states to distinct classes |
| Mobile column rule did nothing | Media query targeted `.header`, but the element is `<header>` | Restructured the header with a real `.site-header` and a menu toggle |
| Booking form posted no CSRF token | The original `validation.js` called a JSON API that required the header | Rebuilt as standard PHP form posts, so the token travels in the body |
| Whole ledger fetched for every page view | No `LIMIT` on the list queries | Bounded lists (200 / 300 / 500 rows) plus search and filters |
| Reports skipped months with no revenue | Naive `GROUP BY DATE_FORMAT` | Month buckets pre-created in PHP before summing |
| Patient could open `billing.php` | Only the link was hidden | `require_admin()` at the top of every admin page, returning 403 |
| MySQL outage showed a blank page | Uncaught `PDOException` | Clear message plus an explicit development-only SQLite fallback |
| Two patients could book the same slot | No uniqueness rule | Composite index + `slot_is_free()` check with a friendly message |
| Fatal "cannot redeclare" when tests re-included `bootstrap.php` | Functions declared at file scope | Include guard (`ELITECARE_BOOTSTRAPPED`) and `require_once` everywhere |
| `dashboard_stats()` undefined on `index.php` | The model file was not required on that page | Added `require_once includes/models.php` |

## 4.5 Code conventions

- `declare(strict_types=1);` at the top of every PHP file.
- One responsibility per file; SQL only inside `models.php`.
- Function names are `snake_case`, variables `camelCase`, config keys dotted.
- All user data passes through a `post_*` / `query_*` accessor before use.
- Comments explain *why*, not *what*; every non-obvious block has one line of
  rationale.
- No external dependencies, no CDN, no build step — it runs on any PHP 8 host.
