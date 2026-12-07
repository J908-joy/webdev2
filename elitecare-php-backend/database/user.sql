-- ===========================================================================
-- Optional: create a dedicated MySQL user for the portal (XAMPP)
--
-- XAMPP's default account is  root / (empty password). That is fine for a
-- local school project, but a separate account is better practice and is what
-- you would use on shared hosting.
--
-- Run this once in phpMyAdmin › SQL:
--     SOURCE database/user.sql;      (or paste this file)
-- ===========================================================================

CREATE USER IF NOT EXISTS 'elitecare'@'localhost' IDENTIFIED BY 'ChangeThisPassword!';
GRANT SELECT, INSERT, UPDATE, DELETE ON `elitecare`.* TO 'elitecare'@'localhost';
FLUSH PRIVILEGES;

-- Then set these in config.local.php or as environment variables:
--     ELITECARE_DB_USER     = elitecare
--     ELITECARE_DB_PASSWORD = ChangeThisPassword!
