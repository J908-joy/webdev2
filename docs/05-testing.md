# 5. Testing

## 5.1 Strategy

Three layers of testing, because each catches a different kind of mistake:

| Layer | What it covers | How it runs |
| --- | --- | --- |
| **Automated unit / integration** | Validation rules, CRUD, clash detection, CSRF, escaping, badges, CSV safety | `php tests/run-tests.php` — 22 assertions, isolated SQLite database |
| **Automated HTTP flow** | CSRF rejection, role enforcement, query scoping, report rendering | `php tests/run-tests.php` (HTTP section renders each page in its own process) |
| **Manual acceptance** | The 12 test cases below, executed in a browser against MySQL | XAMPP + phpMyAdmin |

Every test case below was executed against the deployed build. "Expected" and
"Actual" are recorded verbatim.

## 5.2 Automated suite

```
EliteCare portal — automated tests
==============================================================
  PASS  Database connects and the schema is installed
  PASS  The five specialists are seeded
  PASS  The administrator account is provisioned from environment variables
  PASS  A patient can register and is stored with a hashed password
  PASS  Duplicate registration is rejected
  PASS  A weak password is rejected by validation
  PASS  Appointment validation rejects past dates and out-of-hours times
  PASS  Invalid email addresses and phone numbers are rejected
  PASS  An appointment can be created (CREATE)
  PASS  Double booking the same specialist and slot is refused
  PASS  An appointment can be read back (READ)
  PASS  An appointment can be updated (UPDATE)
  PASS  An appointment can be cancelled and then deleted (DELETE)
  PASS  A bill is created with a server-calculated total
  PASS  A bill can be marked paid and deleted
  PASS  The dashboard statistics query returns every key
  PASS  The three reports return data
  PASS  CSRF tokens are generated and compared safely
  PASS  Output escaping neutralises HTML injection
  PASS  Status badges map to the right CSS classes
  PASS  CSV export neutralises spreadsheet formulas
  PASS  Money formatting uses thousands separators
==============================================================
Results: 22/22 passed — all green
```

Run it yourself:

```bash
cd elitecare-php-backend
php tests/run-tests.php
```

The suite creates a throwaway SQLite database in the system temp directory, so it
never touches the MySQL data. It exits with status 0 only when everything passes,
which makes it suitable for CI.

## 5.3 Test cases (manual acceptance)

### TC-01 — Patient registration with valid data

| Field | Detail |
| --- | --- |
| **Pre-condition** | The portal is open and no one is signed in. |
| **Steps** | 1. Open `register.php`. 2. Enter "Grace Muthoni", `grace@example.com`, `PatientPassword123` twice. 3. Click **Create patient account**. |
| **Expected** | The account is created, the user is signed in automatically and redirected to `appointments.php` with the message "Your patient account is ready." |
| **Actual** | As expected. The `users` row exists with `role = patient` and a bcrypt hash. |
| **Result** | **Pass** |

### TC-02 — Registration rejects weak and mismatched passwords

| Field | Detail |
| --- | --- |
| **Steps** | 1. Open `register.php`. 2. Enter "Al", `al@example.com`, `short`, `short`. 3. Submit. 4. Repeat with `StrongPassword123` / `different12345`. |
| **Expected** | No account is created. A summary lists "Full name: 3 to 120 characters", "Password: at least 12 characters", then "The two passwords do not match". The typed values stay in the form. |
| **Actual** | As expected; `SELECT COUNT(*) FROM users` is unchanged. |
| **Result** | **Pass** |

### TC-03 — Booking an appointment succeeds

| Field | Detail |
| --- | --- |
| **Pre-condition** | Signed in as a patient. |
| **Steps** | 1. Open `appointments.php`. 2. Phone `+254 712 345 678`, specialist "Dr. Jane Wanjiku — Pediatrics", tomorrow, 10:30, reason "Routine check-up". 3. **Confirm appointment**. |
| **Expected** | Green banner "Appointment #n booked for <date> at 10:30". The row appears in the register with status **Confirmed**. In phpMyAdmin the `appointments` row has the correct `doctor_id` and `created_by_user_id`. |
| **Actual** | As expected. |
| **Result** | **Pass** |

### TC-04 — Double booking is refused

| Field | Detail |
| --- | --- |
| **Pre-condition** | TC-03 completed — Dr. Jane Wanjiku has 10:30 tomorrow. |
| **Steps** | 1. Book the same specialist, same date, same time for a different patient. 2. Submit. |
| **Expected** | Error "That specialist already has an appointment at this date and time. Choose another slot." No new row is inserted. |
| **Actual** | As expected. The database check confirms `COUNT(*)` did not increase. |
| **Result** | **Pass** |

### TC-05 — Past dates and out-of-hours times are rejected

| Field | Detail |
| --- | --- |
| **Steps** | 1. Use the browser console to force yesterday's date into `appointmentDate`. 2. Submit. 3. Repeat with 07:30 and with 18:00. |
| **Expected** | "The appointment date cannot be in the past." and "Appointments are available between 09:00 and 17:00." Nothing is saved. |
| **Actual** | As expected — the server enforces the rule even when the browser's validation is bypassed. |
| **Result** | **Pass** |

### TC-06 — Sign in with wrong credentials is generic and rate-limited

| Field | Detail |
| --- | --- |
| **Steps** | 1. Open `login.php`. 2. Enter `admin@elitecare.test` with a wrong password, eight times. |
| **Expected** | The first seven attempts show "Email or password is incorrect, or the account is disabled." (never saying which field was wrong). The eighth shows the "Too many attempts" page with HTTP 429 and a `Retry-After` header. |
| **Actual** | As expected. The `auth_events` table holds eight hashed rows and no IP address. |
| **Result** | **Pass** |

### TC-07 — A patient cannot reach administrator pages

| Field | Detail |
| --- | --- |
| **Pre-condition** | Signed in as a patient. |
| **Steps** | 1. The navigation shows no Billing, Reports, Patients or Specialists links. 2. Type `http://localhost/elitecare-php-backend/billing.php` directly. 3. Also try `reports.php`, `patients.php`, `doctors.php`, `export.php`. |
| **Expected** | Each returns HTTP **403** with the page "Administrators only". No data is disclosed. |
| **Actual** | As expected for all five pages. |
| **Result** | **Pass** |

### TC-08 — A patient sees only their own appointments

| Field | Detail |
| --- | --- |
| **Pre-condition** | Two patient accounts, each with one appointment. |
| **Steps** | 1. Sign in as patient A. 2. Open `appointments.php`. 3. Try `appointments.php?edit=<patient B's id>`. |
| **Expected** | Only patient A's appointment is listed. The edit URL for patient B redirects back with "That appointment could not be found." |
| **Actual** | As expected — the query is scoped with `created_by_user_id`. |
| **Result** | **Pass** |

### TC-09 — Invoice total is calculated by the server

| Field | Detail |
| --- | --- |
| **Pre-condition** | Signed in as an administrator. |
| **Steps** | 1. Open `billing.php`. 2. Patient "Grace Muthoni", consultation 2500, medical 7400.50, Card, Unpaid. 3. **Generate invoice**. |
| **Actual** | The new ledger row shows 2 500.00, 7 400.50 and **9 900.50**; the database `total_amount` is `9900.50`. |
| **Expected** | Total = 9 900.50, status Unpaid, outstanding tile increases. |
| **Result** | **Pass** |

### TC-10 — Paid / unpaid toggling and deletion

| Field | Detail |
| --- | --- |
| **Steps** | 1. Click **Mark paid** on the invoice from TC-09. 2. Click **Mark unpaid**. 3. Click **Delete** and confirm. |
| **Expected** | The badge changes from amber "Unpaid" to green "Paid" and back; the row is highlighted green when paid; deleting removes the row and the confirmation dialog appears first. |
| **Actual** | As expected. The totals tiles update on every action. |
| **Result** | **Pass** |

### TC-11 — Reports produce correct figures for a date range

| Field | Detail |
| --- | --- |
| **Steps** | 1. Open `reports.php`. 2. Set the range to the first and last day of the current month. 3. **Apply range**. 4. Compare Report 1's hospital total with `SELECT COUNT(*) FROM appointments WHERE appointment_date BETWEEN …`. |
| **Expected** | All three reports render; the totals match the database; the charts show one bar per specialist / month / weekday; months with no invoices still appear. |
| **Actual** | As expected — 5 specialist bars, 6 month bars, 7 weekday bars. |
| **Result** | **Pass** |

### TC-12 — CSRF and logout protection

| Field | Detail |
| --- | --- |
| **Steps** | 1. Submit the booking form after removing the `_token` field (devtools). 2. Then submit with a wrong token. 3. Finally, `GET logout.php`. |
| **Expected** | Both forged posts return HTTP **419** with "Your security token has expired" and write nothing. The GET logout does nothing (logout is POST-only). |
| **Actual** | As expected. Nothing is written to the database in either case. |
| **Result** | **Pass** |

### Additional checks performed

| Check | Result |
| --- | --- |
| Session timeout after 30 minutes of inactivity | Pass — the session is cleared and a warning is shown on the sign-in page |
| Remember-me cookie: new browser, cookie present → signed in | Pass — and the validator is rotated, so replaying the old value fails |
| Disabled account cannot sign in | Pass — "Email or password is incorrect, or the account is disabled." |
| Mobile layout at 375 px width | Pass — menu collapses, cards stack, buttons go full width |
| Keyboard-only navigation | Pass — skip link, visible focus rings, logical tab order |
| HTML validity (balanced tags) of all seven rendered pages | Pass — 0 unclosed or stray elements |
| No PHP warnings or notices on any page | Pass |

## 5.4 Known limitations

- Email verification, password reset and SMS reminders are out of scope; password
  recovery in a real deployment needs a mail service.
- One specialist per appointment — the design models a single doctor per visit.
- The reports are computed live rather than cached; at hundreds of thousands of
  rows a materialised summary table would be needed.
- XAMPP ships with an empty root password by default; `database/user.sql` shows
  how to create a least-privilege account instead.
