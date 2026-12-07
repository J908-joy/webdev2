# 6. User Manual

Two audiences use the portal: **patients** and **hospital administrators**.
Everything below works the same on a phone, a tablet or a desktop.

---

## 6.1 Patients

### 6.1.1 Creating an account

1. Open the portal and click **Create account** in the top-right (or **Create a
   patient account** in the hero banner).
2. Fill in your full name, email address and a password of **at least 12
   characters**. Type the password twice.
3. Click **Create patient account**.

You are signed in immediately. Your password is stored only as a secure hash —
nobody, including the administrator, can read it.

> If you see *"An account with that email address already exists"*, use **Sign in**
> instead, or register with a different address.

### 6.1.2 Signing in

1. Click **Sign in**.
2. Enter your email and password.
3. Optionally tick **Keep me signed in on this device for 30 days** — useful on
   your own phone, not on a public computer.
4. Click **Sign in**.

After **30 minutes of inactivity** you are signed out automatically and told why.

### 6.1.3 Booking an appointment

1. Open **Appointments**.
2. Your name and email are filled in for you (you cannot edit them — they are
   your account).
3. Enter your **phone number**, e.g. `+254 712 345 678`.
4. Choose a **specialist** from the drop-down. Each entry shows the department.
5. Choose a **date** — today or later.
6. Choose a **time** between **09:00 and 17:00**.
7. Optionally describe the reason for the visit (up to 1 000 characters).
8. Click **Confirm appointment**.

A green banner confirms the booking and the appointment appears in the list on the
right with the status **Confirmed**.

> *"That specialist already has an appointment at this date and time"* means the
> slot is taken — pick another time or another specialist.

### 6.1.4 Viewing and managing your appointments

The **Your upcoming appointments** card on your dashboard, and the list on the
Appointments page, show every visit with its date, time, specialist, reason and
status:

| Status | Meaning |
| --- | --- |
| **Confirmed** | Booked and waiting to happen |
| **Completed** | The visit has taken place |
| **Cancelled** | You (or the hospital) cancelled it |

- **Edit** changes the date, time, specialist or reason.
- **Cancel** marks the visit as cancelled after a confirmation prompt. It is not
  deleted, so your history stays intact.

Use the search box and the **Specialist**, **Status**, **From** and **To** filters
to find an older visit. Click **Reset** to clear them.

### 6.1.5 Your account

Open **My account** from the header to:

- change your **name** or **email address**, and
- change your **password** (you must enter the current one first).

Changing your password signs you out everywhere, including any device using
"keep me signed in".

### 6.1.6 Signing out

Click **Sign out** in the header. Never just close the browser on a shared
computer — the session would stay open for up to 30 minutes.

---

## 6.2 Administrators

The administrator account is **not** created through the registration page (that
would be a security hole). It is provisioned from configuration — see
[the deployment guide](07-deployment-guide.md#administrator-account) — and every
administrator screen is refused to patients with a 403 page.

### 6.2.1 The dashboard

| Tile | Meaning |
| --- | --- |
| Today's appointments | Visits booked for today (cancelled ones excluded) |
| Registered patients | Distinct patients on record, and how many portal accounts exist |
| Paid this month | Money collected since the 1st, and the number of invoices on file |
| Outstanding | Total of every unpaid invoice |

Below the tiles you get **Today's schedule** (time, patient, specialist, status)
and **Recent activity** — a merged feed of the newest bookings and invoices.

### 6.2.2 The appointment register

Every booking in the hospital, with filters for search text, specialist, status
and date range. Administrators have three extra abilities:

- **Book for any patient** — the name and email fields are editable.
- **Complete** — marks a confirmed visit as completed.
- **Delete** — permanently removes a record (patients can only cancel).

### 6.2.3 Billing

1. Open **Billing**.
2. Enter the patient's full name.
3. Enter the **consultation fee** and the **medication & lab fee** in KSh.
4. Choose the **payment method** (Mobile Money, Cash, Card, Insurance) and the
   **payment status** (Paid or Unpaid).
5. Click **Generate invoice**.

The total is calculated by the server — you cannot mistype it. Every invoice then
appears in the ledger, where you can:

- **Mark paid / Mark unpaid**, and
- **Delete** an invoice (with a confirmation prompt).

Paid rows are tinted green. The footer row totals the invoices currently shown,
and the four tiles at the top summarise the whole ledger.

### 6.2.4 Reports

Set a **date range** and click **Apply range**. Three reports follow:

1. **Appointments per specialist** — a bar chart and a table showing each
   specialist's workload, cancellations and completions, with a hospital total.
2. **Revenue by month** — the last six months of billed, collected and
   outstanding amounts, with totals.
3. **Appointment status and busiest days** — the Confirmed / Completed /
   Cancelled mix as a percentage bar, and bookings per weekday.

**Print / save as PDF** produces a clean sheet (navigation and buttons are
hidden). **Export appointments** and **Export bills** download CSV files that
open directly in Excel or Google Sheets.

### 6.2.5 Patients

Search by name, email or phone to see each patient's visit count, first visit and
latest visit. Click **View** for their complete clinical history. **Export CSV**
downloads the whole list.

### 6.2.6 Specialists and accounts

- **Add specialist** — name and department. New specialists appear in the booking
  form immediately.
- **Disable** — removes a specialist from the booking form without deleting their
  history. **Enable** puts them back.
- **Portal accounts** — enable or disable any patient account. A disabled account
  cannot sign in. You cannot disable your own account.

### 6.2.7 Quick reference

| Task | Where |
| --- | --- |
| Book a visit | Appointments → book form |
| Find a booking | Appointments → search / filters |
| Raise an invoice | Billing → Generate invoice |
| Record a payment | Billing → Mark paid |
| See how busy cardiology was | Reports → Report 1 |
| See this month's income | Reports → Report 2 |
| Send data to Excel | Reports → Export CSV |
| Look up a patient's history | Patients → search → View |
| Add a new department doctor | Specialists → Add specialist |

---

## 6.3 Troubleshooting

| Message | What to do |
| --- | --- |
| *"Email or password is incorrect, or the account is disabled."* | Check the email spelling and the caps lock. If it still fails, an administrator may have disabled the account. |
| *"Too many attempts. Please wait before trying again."* | Wait 15 minutes (sign-in) or an hour (registration). This is a security feature. |
| *"Your security token has expired. Reload the page and submit the form again."* | The page was open too long. Reload and resubmit. |
| *"That specialist already has an appointment at this date and time."* | Choose a different time or specialist. |
| *"The appointment date cannot be in the past."* | Pick today or a later date. |
| *"Appointments are available between 09:00 and 17:00."* | Choose a time inside clinic hours. |
| *"Administrators only"* | That page needs an administrator account. |
| *"MySQL is unreachable…"* banner | The database server is down. Start MySQL in the XAMPP control panel (local) or contact the host. |
| The page looks unstyled | The browser could not load `assets/css/styles.css`; hard-refresh with `Ctrl+F5`. |
