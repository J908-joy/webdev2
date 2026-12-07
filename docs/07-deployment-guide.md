# 7. Deployment Guide

The project runs on XAMPP locally and on free PHP + MySQL hosting. Nothing has to
be compiled and there are no Composer or npm dependencies for the application
itself.

- **Live link:** [`<https://your-site.example/elitecare-php-backend/>`](https://example.com) *(fill in after deploying)*
- **GitHub repository:** <https://github.com/J908-joy/webdev2>

---

## 7.0 Cloning the repository and running it locally

```bash
git clone https://github.com/J908-joy/webdev2.git
cd webdev2
git checkout main          # or the branch you were given
```

The application lives in `elitecare-php-backend/`. Three commands get it running:

```bash
cd elitecare-php-backend
cp config.example.php config.local.php     # then edit the db password + admin login
php tools/setup.php --demo                 # create the database, tables, admin, demo rows
php -S 127.0.0.1:8000                      # or copy the folder into C:\xampp\htdocs\
```

Then open <http://127.0.0.1:8000/> (or
<http://localhost/elitecare-php-backend/> under XAMPP).

Useful variations:

| Command | What it does |
| --- | --- |
| `php tools/setup.php` | Create the database, tables, specialists and the administrator (no demo rows) |
| `php tools/setup.php --demo` | The above **plus** six months of sample appointments and invoices |
| `php tools/setup.php --status` | Show the active driver, database and row counts |
| `php tests/run-tests.php` | Run the 22 automated assertions (uses a throwaway SQLite file) |

**If MySQL is not running**, the pages still open: the application falls back to a
SQLite file in the system temp directory and shows an amber banner explaining it.
That is only for a first look — start MySQL in XAMPP and re-run
`php tools/setup.php` to use the real MySQL database.

---

## 7.1 Local set-up on XAMPP (Windows)

### Step 1 — Install and start XAMPP

1. Download XAMPP (PHP 8.2 or newer) from <https://www.apachefriends.org/>.
2. Install it, then open the **XAMPP Control Panel**.
3. Click **Start** next to **Apache** and next to **MySQL**. Both should turn green.

### Step 2 — Copy the project

Copy the `elitecare-php-backend` folder into `C:\xampp\htdocs\`, so you have:

```
C:\xampp\htdocs\elitecare-php-backend\index.php
```

### Step 3 — Create the database

1. Open <http://localhost/phpmyadmin>.
2. Click the **SQL** tab, then **Choose file**, and select
   `database/schema.sql` from the project folder (or paste its contents).
3. Click **Go**. A database called **`elitecare`** is created with six tables and
   the five specialists.
4. Optional: repeat the import with `database/seed.sql` to get sample
   appointments and invoices so the dashboard and reports are populated.

> The application also creates the tables automatically on the first request, so
> step 3 only needs the `CREATE DATABASE` line if you prefer to run nothing.

### Step 4 — Point PHP at the database

XAMPP's default MySQL account is `root` with **no password**, which is exactly
what `includes/config.php` assumes. If you have set a root password, create
`elitecare-php-backend/config.local.php`:

```php
<?php
return [
    'db' => [
        'driver'   => 'mysql',
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'elitecare',
        'user'     => 'root',
        'password' => 'YOUR_MYSQL_ROOT_PASSWORD',
    ],
    'admin' => [
        'email'    => 'admin@elitecare.test',
        'name'     => 'Hospital Administrator',
        'password' => 'AdminPassword123',   // hashed automatically on first use
    ],
    'security' => [
        'key' => 'change-me-to-a-32-character-random-string',
    ],
];
```

`config.local.php` is listed in `.gitignore`, so it is never committed.

### Administrator account

The administrator is created the first time a page is requested, from either
`config.local.php` or environment variables:

| Setting | Environment variable | Example |
| --- | --- | --- |
| Email | `ELITECARE_ADMIN_EMAIL` | `admin@elitecare.test` |
| Password (plain) | `ELITECARE_ADMIN_PASSWORD` | `AdminPassword123` |
| …or a pre-made hash | `ELITECARE_ADMIN_PASSWORD_HASH` | output of `password_hash()` |
| Display name | `ELITECARE_ADMIN_NAME` | `Hospital Administrator` |
| CSRF / IP-hash secret | `ELITECARE_SECURITY_KEY` | 32+ random characters |

Generate a proper hash instead of storing the plain password:

```bash
php -r 'echo password_hash("YourStrongPassword", PASSWORD_DEFAULT), PHP_EOL;'
```

Public registration can only ever create a **patient**, so the administrator
cannot be created by a visitor.

### Step 5 — Open the portal

Go to **<http://localhost/elitecare-php-backend/>**.

You should now be able to register a patient account, and sign in as the
administrator with the credentials you configured.

---

## 7.2 Deploying to free hosting

Three free providers meet the rubric's requirement: **000webhost**, **InfinityFree**
and **Render**. The instructions below use 000webhost; InfinityFree is identical
apart from the control-panel labels.

### 000webhost / InfinityFree (recommended — fully free, no cold starts)

1. **Create an account** at <https://www.000webhost.com/> (or
   <https://infinityfree.net/>) and choose **Create website** / **New account**.
2. **Upload the files.** Open the file manager (or connect with FTP using the
   credentials shown in the panel) and upload the *contents* of
   `elitecare-php-backend/` into `public_html/` — so `public_html/index.php`
   exists. Upload `includes/`, `assets/`, `database/` alongside it.
3. **Create the database.** In the panel choose **Databases → Manage → Create
   database**, name it `elitecare`. Note the host (`localhost`), database name,
   username and password the panel generates.
4. **Import the schema.** Open phpMyAdmin from the panel, select the new database,
   and import `database/schema.sql`. (Remove or comment out the first
   `CREATE DATABASE`/`USE` lines if the panel does not allow them — the hosting
   already created the database.)
5. **Add `config.local.php`** next to `index.php` with the hosting credentials:

   ```php
   <?php
   return [
       'app'      => ['require_https' => true, 'enable_hsts' => true],
       'db'       => ['driver' => 'mysql', 'host' => 'localhost',
                      'name' => 'a1234567_elitecare',
                      'user' => 'a1234567_elitecare', 'password' => 'THE_DB_PASSWORD'],
       'admin'    => ['email' => 'admin@elitecare.test', 'password' => 'ChangeMeNow123'],
       'security' => ['key' => 'PASTE_A_LONG_RANDOM_STRING_HERE'],
   ];
   ```

6. **Open the site**, sign in as the administrator, add a couple of appointments
   and open the reports to prove MySQL is writing correctly.
7. Copy the public URL (e.g. `https://elitecare-demo.000webhostapp.com`) into
   `docs/01-project-proposal.md` and into your final report.

### Render.com (alternative)

1. Push the repository to GitHub (already done).
2. In Render choose **New → Web Service**, connect the repository.
3. Environment: **PHP**. Build command: *(leave empty)*.
   Start command: `php -S 0.0.0.0:$PORT -t elitecare-php-backend`.
4. Create a **MySQL** instance (Render's free MySQL, or an external free MySQL)
   and set the environment variables from the table in [7.1](#administrator-account):
   `ELITECARE_DB_HOST`, `ELITECARE_DB_USER`, `ELITECARE_DB_PASSWORD`,
   `ELITECARE_DB_NAME`, `ELITECARE_ADMIN_EMAIL`, `ELITECARE_ADMIN_PASSWORD`,
   `ELITECARE_SECURITY_KEY`, `ELITECARE_REQUIRE_HTTPS=1`.
5. Import `database/schema.sql` into that MySQL instance.
6. Deploy and copy the `https://….onrender.com` URL.

> Render's free tier sleeps after inactivity, so the first request after a pause
> can take ~30 seconds. A free static host such as 000webhost avoids that.

### Do not use `php -S` in production

PHP's built-in server is single-threaded and not hardened. On shared hosting
Apache serves the portal; on Render it is only acceptable for a demonstration.

---

## 7.3 Checklist after deploying

| Check | How |
| --- | --- |
| Landing page loads and is styled | Visit `/` — the blue hero should render |
| Registration works | Create a test patient account |
| Sign-in works | Sign in as that patient |
| Booking works | Book an appointment; the row appears immediately |
| Admin pages are protected | Sign in as a patient, open `/billing.php` → expect 403 |
| Administrator works | Sign in as admin; the dashboard tiles show numbers |
| Reports work | `/reports.php` shows three reports and charts |
| CSV export works | Click **Export bills** → a `.csv` downloads |
| HTTPS is enforced | `http://` should redirect to `https://` (or return 426) |
| No debug output | No PHP warnings, notices or stack traces on any page |

---

## 7.4 Updating the deployment

```bash
git add .
git commit -m "Describe the change"
git push origin main
```

Then re-upload the changed files through the hosting file manager (or re-deploy
on Render). If you changed `database/schema.sql`, import the new statements in
phpMyAdmin — the tables use `CREATE TABLE IF NOT EXISTS`, so re-importing is safe.

**Never** commit `config.local.php` or any `.sqlite` file; `.gitignore` already
excludes both. (`config.example.php` is the committed template — copy it to
`config.local.php` and edit that.)

---

## 7.5 Troubleshooting the deployment

| Symptom | Cause and fix |
| --- | --- |
| "Database connection failed" | Wrong host, name, user or password in `config.local.php`; or MySQL is not running (local). |
| "Unknown database 'elitecare'" | Import `database/schema.sql` first, or create the database in the panel. |
| Blank white page | A PHP parse error. Set `ELITECARE_DEBUG=1` **only locally**, or read the host's error log. |
| Styles missing | `assets/css/styles.css` was not uploaded — keep the folder structure exactly as in the repository. |
| 500 on every page | The PHP version is too old. The code needs **PHP 8.0+** (8.2+ recommended). |
| Login works but every action says "session expired" | The host is stripping cookies, or `session.save_path` is not writable. Contact the host. |
| Redirect loop on the sign-in page | `ELITECARE_REQUIRE_HTTPS=1` while the host terminates TLS at a proxy — also set `ELITECARE_TRUSTED_PROXY_IP`. |
