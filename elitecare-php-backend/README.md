# EliteCare Hospital Portal — PHP + SQLite

This package connects the existing HTML/CSS/JavaScript pages to a PHP API and a persistent SQLite database. The API creates the database and tables automatically on its first request. The database is stored outside the public project folder in a sibling `elitecare-data` directory by default.

## Requirements (Windows 11)

1. Install PHP 8.x from https://windows.php.net/download/ (x64 Non Thread Safe ZIP is suitable for the PHP CLI server).
2. Extract PHP, for example to `C:\php`, and add that folder to your Windows PATH.
3. In `php.ini`, set `extension_dir="ext"` and enable `extension=pdo_sqlite` and `extension=sqlite3` (remove the leading semicolons).
4. Open a new PowerShell window and verify:

```powershell
php -v
php -m | Select-String 'PDO|pdo_sqlite|sqlite3'
php -r "var_export(PDO::getAvailableDrivers());"
```

The final command must show `sqlite` in the available PDO drivers.

## Configure administrator and start

Run these commands from the extracted project folder in PowerShell. Choose a strong administrator password when prompted. The password is not written directly into the command history.

```powershell
$env:ELITECARE_ADMIN_EMAIL = 'admin@example.com'
$securePassword = Read-Host 'Administrator password' -AsSecureString
$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
try {
    $plainPassword = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
    $env:ELITECARE_ADMIN_PASSWORD_HASH = ($plainPassword | php -r '$p = rtrim(stream_get_contents(STDIN), "\r\n"); echo password_hash($p, PASSWORD_DEFAULT);')
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
    Remove-Variable plainPassword, securePassword, passwordPointer -ErrorAction SilentlyContinue
}
$env:ELITECARE_SECURITY_KEY = php -r 'echo bin2hex(random_bytes(32));'
php -l .\api.php
php -S 127.0.0.1:8000
```

Open http://127.0.0.1:8000/login.html. Keep the PowerShell window open while using the portal. The environment variables are for that server session; configure them securely again when restarting. Do not expose PHP's built-in server to the public internet.

## Features and API

- Patient registration and sign-in: `api.php?resource=auth&action=register|login`
- Current session and CSRF token: `api.php?resource=auth&action=me`
- Sign out: `api.php?resource=auth&action=logout`
- Appointment list/create: `api.php?resource=appointments` (patients see only their own; admins see all)
- Billing list/create: `api.php?resource=billing` (admin only)
- SQLite tables: `users`, `appointments`, `bills`, and `auth_events`

`validation.js` has been updated to send the CSRF token required by the API for appointment and billing submissions. This was necessary because the original form script did not send that header.

## Database location

By default the database is created at `../elitecare-data/hospital.sqlite`, outside the web root. To choose another private path before starting PHP:

```powershell
$env:ELITECARE_DB_PATH = 'C:\EliteCareData\hospital.sqlite'
```

`database/schema.sql` documents the schema; the PHP API applies its own schema automatically.

## Security notes

The API uses password hashing, prepared SQL statements, strict session settings, CSRF checks, role checks, input validation, and authentication rate limiting. Public registration can create patient accounts only. The administrator account is provisioned from environment variables, not from public registration.

This is a school-project demonstration, not a production-ready patient information system. Do not enter real patient data. A public deployment needs HTTPS, professional security review, backups, monitoring, account recovery, and privacy/health-data controls appropriate to the jurisdiction. Use a production web server such as IIS/Apache/Nginx with PHP; do not use `php -S` publicly.
# webdev2
