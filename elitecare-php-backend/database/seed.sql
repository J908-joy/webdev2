-- ===========================================================================
-- EliteCare Medical Hospital — sample data
--
-- Optional. Import AFTER database/schema.sql if you want the portal to open
-- with a populated dashboard, billing ledger and reports.
--
--   Views › phpMyAdmin › elitecare database › Import › database/seed.sql
--
-- Or use the generator that spreads data over six months:
--   php tools/seed-demo-data.php
-- ===========================================================================

USE `elitecare`;

-- Specialists ----------------------------------------------------------------
INSERT IGNORE INTO `doctors` (`full_name`, `specialty`) VALUES
    ('Dr. David Raya',    'Cardiology'),
    ('Dr. Jane Wanjiku',  'Pediatrics'),
    ('Dr. Michael Otieno','General Medicine'),
    ('Dr. Alice Njeri',   'Dermatology'),
    ('Dr. John Mwangi',   'Orthopedics');

-- Appointments ---------------------------------------------------------------
INSERT INTO `appointments`
    (`doctor_id`, `patient_name`, `patient_email`, `patient_phone`,
     `appointment_date`, `appointment_time`, `reason`, `status`)
VALUES
    (1, 'Joy Wangechi',   'joy.wangechi@example.com',   '+254 712 345 678',
        CURDATE(),                        '09:00', 'Chest tightness when exercising', 'Confirmed'),
    (2, 'Brian Kamau',    'brian.kamau@example.com',    '+254 701 222 333',
        CURDATE(),                        '10:30', 'Routine paediatric check-up',     'Confirmed'),
    (3, 'Mary Njoki',     'mary.njoki@example.com',     '+254 733 444 555',
        DATE_ADD(CURDATE(), INTERVAL 1 DAY), '11:00', 'Follow-up on blood pressure',  'Confirmed'),
    (4, 'Peter Omondi',   'peter.omondi@example.com',   '+254 720 666 777',
        DATE_ADD(CURDATE(), INTERVAL 2 DAY), '14:00', 'Skin rash on both arms',       'Confirmed'),
    (5, 'Faith Chebet',   'faith.chebet@example.com',   '+254 715 888 999',
        DATE_SUB(CURDATE(), INTERVAL 5 DAY), '15:30', 'Lower back pain',              'Completed'),
    (1, 'Samuel Kariuki', 'samuel.kariuki@example.com', '+254 726 111 222',
        DATE_SUB(CURDATE(), INTERVAL 9 DAY), '09:30', 'Annual wellness review',       'Completed'),
    (3, 'Anne Muthoni',   'anne.muthoni@example.com',   '+254 700 333 444',
        DATE_SUB(CURDATE(), INTERVAL 14 DAY),'10:00', 'Repeat prescription request',  'Cancelled'),
    (2, 'Daniel Wekesa',  'daniel.wekesa@example.com',  '+254 711 555 666',
        DATE_SUB(CURDATE(), INTERVAL 20 DAY),'16:00', 'Persistent headaches',         'Completed');

-- Invoices -------------------------------------------------------------------
INSERT INTO `bills`
    (`patient_name`, `consultation_fee`, `medical_fee`, `total_amount`,
     `payment_method`, `payment_status`, `created_at`)
VALUES
    ('Joy Wangechi',   2500.00, 3800.00, 6300.00, 'Mobile Money', 'Paid',   DATE_SUB(NOW(), INTERVAL 3 DAY)),
    ('Brian Kamau',    1500.00,  450.00, 1950.00, 'Cash',         'Paid',   DATE_SUB(NOW(), INTERVAL 6 DAY)),
    ('Mary Njoki',     2000.00, 1200.00, 3200.00, 'Card',         'Unpaid', DATE_SUB(NOW(), INTERVAL 8 DAY)),
    ('Peter Omondi',   3000.00, 5200.00, 8200.00, 'Insurance',    'Paid',   DATE_SUB(NOW(), INTERVAL 12 DAY)),
    ('Faith Chebet',   2000.00, 2400.00, 4400.00, 'Mobile Money', 'Unpaid', DATE_SUB(NOW(), INTERVAL 15 DAY)),
    ('Samuel Kariuki', 1500.00,    0.00, 1500.00, 'Cash',         'Paid',   DATE_SUB(NOW(), INTERVAL 21 DAY)),
    ('Daniel Wekesa',  2500.00,  950.00, 3450.00, 'Card',         'Paid',   DATE_SUB(NOW(), INTERVAL 28 DAY)),
    ('Anne Muthoni',   2000.00,  600.00, 2600.00, 'Insurance',    'Unpaid', DATE_SUB(NOW(), INTERVAL 34 DAY));
