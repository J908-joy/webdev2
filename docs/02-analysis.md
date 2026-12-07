# 2. System Analysis

## 2.1 Functional requirements

| ID | Requirement | Where it is implemented |
| --- | --- | --- |
| FR-01 | A visitor can create a **patient** account with name, email and a password of at least 12 characters. | `register.php`, `register_patient()` |
| FR-02 | Public registration can never create an administrator. | `register_patient()` always writes `role = 'patient'` |
| FR-03 | A registered user can sign in with email and password, and optionally stay signed in for 30 days. | `login.php`, `attempt_login()`, `issue_remember_token()` |
| FR-04 | A signed-in user can sign out; the session and any remember-me cookie are destroyed. | `logout.php`, `sign_out()` |
| FR-05 | A patient books an appointment by choosing a specialist, date, time and reason. | `appointments.php` (create) |
| FR-06 | The system refuses a slot the specialist already holds, and refuses past dates and times outside 09:00–17:00. | `slot_is_free()`, `validate_appointment_date()`, `validate_appointment_time()` |
| FR-07 | An administrator can book on behalf of any patient. | `appointments.php` — the name and email fields are editable only for admins |
| FR-08 | A patient sees **only their own** appointments; an administrator sees all of them. | `appointments_search($filters, $ownerId)`, `appointment_find($id, $ownerId)` |
| FR-09 | An appointment can be edited, cancelled (status change) and, by an administrator, permanently deleted. | `appointments.php` — update / cancel / delete actions |
| FR-10 | An administrator can mark an appointment Completed. | `appointments.php` — complete action |
| FR-11 | An administrator raises an invoice from a consultation fee and a medical fee; the server computes the total. | `billing.php`, `bill_create()` |
| FR-12 | An administrator records payment method and payment status, and can toggle paid / unpaid. | `billing.php` — mark-paid / mark-unpaid |
| FR-13 | An administrator can delete an invoice. | `billing.php`, `bill_delete()` |
| FR-14 | The system produces **three reports**: appointments per specialist, revenue per month, and appointment status mix / busiest weekdays. | `reports.php`, `report_*()` functions |
| FR-15 | Reports can be filtered by date range, printed, and exported to CSV. | `reports.php` filter form, `export.php` |
| FR-16 | Administrators maintain the specialist register (add, enable, disable). | `doctors.php` |
| FR-17 | Administrators can enable or disable portal accounts. | `doctors.php` — account panel |
| FR-18 | A patient record shows every visit by that patient. | `patients.php`, `patient_history()` |
| FR-19 | Each user can update their own name, email and password. | `profile.php` |
| FR-20 | All lists can be searched and filtered. | `appointments.php`, `billing.php`, `patients.php` |
| FR-21 | Repeated failed sign-in and registration attempts are rate-limited. | `rate_limit()` — 8 logins/15 min, 5 registrations/hour per IP |
| FR-22 | Sessions end after 30 minutes of inactivity. | `bootstrap.php` idle-timeout block |

## 2.2 Non-functional requirements

| ID | Category | Requirement | How it is met |
| --- | --- | --- | --- |
| NFR-01 | Security | Passwords are never stored in recoverable form. | `password_hash()` / `password_verify()` with the default bcrypt cost |
| NFR-02 | Security | No SQL injection. | Every query is a prepared statement with bound parameters |
| NFR-03 | Security | No cross-site scripting. | All output passes through `e()` (`htmlspecialchars`, `ENT_QUOTES`) |
| NFR-04 | Security | No cross-site request forgery. | A 64-hex CSRF token on every state-changing form, compared with `hash_equals()` |
| NFR-05 | Security | Session hijacking is difficult. | `HttpOnly`, `SameSite=Lax`, `Secure` when HTTPS, `session_regenerate_id()` on login and 30-minute idle timeout |
| NFR-06 | Security | Role separation is enforced on the server, not only hidden in the UI. | `require_admin()` and the link-hiding in the layout |
| NFR-07 | Privacy | No real patient data is required for the demo; IPs are hashed. | README warning, `ip_hash()` |
| NFR-08 | Usability | Any screen works on a phone. | CSS Grid / Flexbox, three breakpoints (980, 820, 600 px), mobile menu |
| NFR-09 | Usability | Keyboard and screen-reader users can operate the portal. | Skip link, labels on every field, `aria-invalid`, `role="alert"`, visible focus rings |
| NFR-10 | Usability | Errors are explained next to the field that caused them, and the user's input is preserved. | `error_summary()`, `field_error()`, sticky form values |
| NFR-11 | Usability | The portal works without JavaScript. | JS is progressive enhancement only; all validation is repeated in PHP |
| NFR-12 | Reliability | A missing MySQL server does not show a blank error page. | Clear message, plus an automatic SQLite fallback for development |
| NFR-13 | Performance | A page loads in well under a second on shared hosting. | Indexed columns, `LIMIT`ed lists, no external libraries or CDNs |
| NFR-14 | Maintainability | Code is modular and readable. | Seven `includes/` files, one data-access layer, documented functions |
| NFR-15 | Portability | The same code runs on XAMPP and on free hosting. | All connection settings come from `config.local.php` or environment variables |
| NFR-16 | Testability | The core can be re-tested after any change. | `tests/run-tests.php` runs 30+ automated assertions |

## 2.3 Actors and use cases

**Actors**

- **Visitor** — not signed in; can read the landing page and register or sign in.
- **Patient** — a registered user; books, views and cancels their own appointments.
- **Administrator** — hospital staff; everything a patient can do, plus billing,
  reports, the specialist register, all appointments and account management.

**Use case summary**

| Use case | Actor | Description |
| --- | --- | --- |
| UC-01 Register | Visitor | Create a patient account |
| UC-02 Sign in / out | All | Start or end a session, optionally with a 30-day cookie |
| UC-03 Book appointment | Patient, Admin | Pick a specialist, date, time and reason |
| UC-04 View appointments | Patient, Admin | Patients see their own; admins see the whole register |
| UC-05 Edit appointment | Patient, Admin | Change details (owner only) |
| UC-06 Cancel / complete | Patient, Admin | Change the status of a visit |
| UC-07 Delete appointment | Admin | Permanently remove a record |
| UC-08 Raise invoice | Admin | Enter fees; the server computes the total |
| UC-09 Record payment | Admin | Mark an invoice paid or unpaid |
| UC-10 View patient history | Admin | Every visit for a chosen patient |
| UC-11 Print / export reports | Admin | Three reports, CSV downloads |
| UC-12 Manage specialists | Admin | Add a specialist, enable or disable |
| UC-13 Manage accounts | Admin | Enable or disable a portal account |
| UC-14 Manage own profile | Patient, Admin | Change name, email and password |

### UML use case diagram

![UML use case diagram for the EliteCare portal](diagrams/use-case.svg)

### UML activity diagram — booking an appointment

![Activity diagram for booking an appointment](diagrams/activity-booking.svg)

### UML sequence diagram — signing in

![Sequence diagram for the sign-in process](diagrams/sequence-login.svg)

### UML class diagram — application layers

![Class diagram of the EliteCare application](diagrams/class-diagram.svg)

## 2.4 Assumptions and constraints

- One specialist cannot be in two places at once; the appointment slot is
  therefore unique per specialist.
- The hospital works 09:00–17:00, Monday to Saturday, and appointments start on
  the hour or half-hour.
- A patient is identified by their email address when they book administratively;
  registered patients are identified by their account.
- The system is a **teaching demonstration**: it must not hold real patient data,
  and a production deployment would additionally need HTTPS-only traffic,
  backups, audit logging, account recovery and a data-protection review.
