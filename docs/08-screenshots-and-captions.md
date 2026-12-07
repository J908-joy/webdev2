# 8. System Interfaces — Screenshots

The report requires screenshots of the interfaces. Take them on your own machine
(after [deploying](07-deployment-guide.md)) so the URL bar shows the real live
address, then paste each one under the matching caption below.

## 8.1 Capture list

| # | Caption for the report | URL to open | What must be visible |
| --- | --- | --- | --- |
| 1 | **Landing page** — public dashboard with the hero banner and the three service cards | `/index.php` | Brand, hero, Sign in / Create account |
| 2 | **Sign-in page** — two-column layout with the security feature list | `/login.php` | Both panels, empty form |
| 3 | **Patient registration** with validation errors | `/register.php` | Submit a short password to capture the error summary + field error |
| 4 | **Patient dashboard** after signing in | `/index.php` | "Welcome back, …", upcoming appointments table |
| 5 | **Booking form** with an appointment just confirmed | `/appointments.php` | Green success banner, filled form, register on the right |
| 6 | **Double-booking refusal** | `/appointments.php` | The "already has an appointment" error |
| 7 | **Administrator dashboard** | `/index.php` (as admin) | Four statistic tiles, today's schedule, recent activity |
| 8 | **Appointment register** with filters applied | `/appointments.php` | Filter bar, badges in three colours, row actions |
| 9 | **Billing ledger** with a new invoice | `/billing.php` | Invoice form, totals tiles, ledger with a green paid row |
| 10 | **Report 1** — appointments per specialist | `/reports.php` | Bar chart + table + total row |
| 11 | **Report 2** — revenue by month | `/reports.php` (scrolled) | Six month bars + totals |
| 12 | **Report 3** — status mix and busiest weekdays | `/reports.php` (scrolled) | Percentage meters + weekday chart |
| 13 | **Patient clinical history** | `/patients.php?email=…` | Visit list for one patient |
| 14 | **Specialists and accounts** | `/doctors.php` | Register with enable/disable |
| 15 | **403 page** shown to a patient visiting billing | `/billing.php` as a patient | "Administrators only" |
| 16 | **Mobile view** | Any page at 375 px width | Collapsed menu, stacked cards |
| 17 | **phpMyAdmin showing the tables and a SELECT** | phpMyAdmin | Proof the data lives in MySQL |
| 18 | **Live deployment** | your public URL | Address bar visible |

## 8.2 How to capture good screenshots

1. Use a full-size browser window (e.g. 1440 × 900) with **no personal tabs,
   bookmarks or notifications** visible.
2. Sign in with demo data only — never real patient information.
3. For the reports, use **Print / save as PDF** if you prefer a document, but a
   browser screenshot keeps the header for context.
4. For mobile, use the browser's device toolbar at 375 × 812.
5. Save each file as `screenshots/01-landing.png` … so the report order matches the
   table above, and put them in `docs/screenshots/`.

## 8.3 Suggested figure captions

> **Figure 1** — Public landing page. The hero banner invites registration while
> the header exposes only the two public actions.
>
> **Figure 2** — Sign-in page. Two columns: the marketing panel reassures the user
> while the form stays the focus.
>
> **Figure 3** — Server-side validation. Every rule is also enforced in PHP, so the
> form cannot be bypassed by disabling JavaScript.
>
> **Figure 5** — A confirmed booking. The success banner quotes the appointment
> number, date and time; the register updates in the same view.
>
> **Figure 7** — Administrator dashboard. Statistic tiles summarise today's load,
> the patient base, collected revenue and outstanding balances.
>
> **Figure 10–12** — The three reports, each a table with a total row and a
> pure-CSS chart, filtered by a validated date range and exportable to CSV.
>
> **Figure 15** — Authorisation is enforced on the server: a patient who types the
> billing URL receives a 403 page rather than the data.
