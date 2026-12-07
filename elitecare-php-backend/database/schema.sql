-- ===========================================================================
-- EliteCare Medical Hospital — MySQL schema
-- SPI 2301 Web Application Development II
--
-- Import this file in phpMyAdmin on XAMPP (or run it with the mysql client):
--     mysql -u root -p < database/schema.sql
--
-- The PHP application also creates these tables on first request, so importing
-- by hand is optional. Keeping the schema in SQL documents the design and makes
-- the database easy to recreate on shared hosting.
-- ===========================================================================

CREATE DATABASE IF NOT EXISTS `elitecare`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `elitecare`;

-- ---------------------------------------------------------------------------
-- users — portal accounts (administrators and patients)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name`     VARCHAR(120) NOT NULL,
    `email`         VARCHAR(254) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL COMMENT 'password_hash() output; never plain text',
    `role`          ENUM('admin','patient') NOT NULL DEFAULT 'patient',
    `is_active`     TINYINT(1) NOT NULL DEFAULT 1,
    `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- doctors — the specialists patients can book
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `doctors` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name`  VARCHAR(120) NOT NULL,
    `specialty`  VARCHAR(80) NOT NULL,
    `is_active`  TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_doctors_name` (`full_name`, `specialty`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- appointments — one row per booked visit
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointments` (
    `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `doctor_id`          INT UNSIGNED NOT NULL,
    `patient_name`       VARCHAR(120) NOT NULL,
    `patient_email`      VARCHAR(254) NOT NULL,
    `patient_phone`      VARCHAR(32) NOT NULL,
    `appointment_date`   DATE NOT NULL,
    `appointment_time`   TIME NOT NULL,
    `reason`             VARCHAR(1000) NOT NULL DEFAULT '',
    `status`             ENUM('Confirmed','Completed','Cancelled') NOT NULL DEFAULT 'Confirmed',
    `created_by_user_id` INT UNSIGNED NULL,
    `created_at`         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_appointments_slot` (`doctor_id`, `appointment_date`, `appointment_time`),
    KEY `idx_appointments_owner` (`created_by_user_id`),
    KEY `idx_appointments_date` (`appointment_date`),
    CONSTRAINT `fk_appointments_doctor`
        FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`),
    CONSTRAINT `fk_appointments_user`
        FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- bills — invoices raised by administrators
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `bills` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `patient_name`     VARCHAR(120) NOT NULL,
    `consultation_fee` DECIMAL(12,2) NOT NULL,
    `medical_fee`      DECIMAL(12,2) NOT NULL,
    `total_amount`     DECIMAL(12,2) NOT NULL COMMENT 'computed by the server, never by the browser',
    `payment_method`   ENUM('Mobile Money','Cash','Card','Insurance') NOT NULL,
    `payment_status`   ENUM('Paid','Unpaid') NOT NULL,
    `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_bills_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- auth_events — rate limiting for sign-in and registration attempts
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `auth_events` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip_hash`     CHAR(64) NOT NULL COMMENT 'HMAC-SHA256 of the client IP; the IP itself is never stored',
    `event_type`  VARCHAR(20) NOT NULL,
    `occurred_at` INT NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_auth_events_window` (`ip_hash`, `event_type`, `occurred_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- remember_tokens — "keep me signed in" cookies (selector / validator pattern)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `remember_tokens` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`        INT UNSIGNED NOT NULL,
    `selector`       CHAR(18) NOT NULL,
    `validator_hash` CHAR(64) NOT NULL,
    `expires_at`     DATETIME NOT NULL,
    `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_remember_selector` (`selector`),
    KEY `idx_remember_user` (`user_id`),
    CONSTRAINT `fk_remember_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- The five hospital departments / specialists seeded by the application
-- (safe to re-run: duplicates are ignored)
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `doctors` (`full_name`, `specialty`) VALUES
    ('Dr. David Raya',    'Cardiology'),
    ('Dr. Jane Wanjiku',  'Pediatrics'),
    ('Dr. Michael Otieno','General Medicine'),
    ('Dr. Alice Njeri',   'Dermatology'),
    ('Dr. John Mwangi',   'Orthopedics');
