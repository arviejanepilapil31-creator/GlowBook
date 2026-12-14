-- RUN THIS ONCE in phpMyAdmin (SQL tab) on your existing glowbook database.
-- Safe for XAMPP/MariaDB. (On MySQL 8, remove the "IF NOT EXISTS" words and run each line once.)
USE glowbook;

ALTER TABLE users ADD COLUMN IF NOT EXISTS gender ENUM('female','male') NULL AFTER role;

ALTER TABLE appointments
  ADD COLUMN IF NOT EXISTS staff_id INT NULL,
  ADD COLUMN IF NOT EXISTS gender_pref ENUM('any','female','male') NOT NULL DEFAULT 'any',
  ADD COLUMN IF NOT EXISTS notes VARCHAR(300) NULL,
  ADD COLUMN IF NOT EXISTS payment_method ENUM('cash','gcash','maya') NOT NULL DEFAULT 'cash',
  ADD COLUMN IF NOT EXISTS payment_ref VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS payment_status ENUM('unpaid','for_verification','paid') NOT NULL DEFAULT 'unpaid',
  ADD INDEX IF NOT EXISTS idx_staff (staff_id, appt_date);

-- Tell the system if each staff member is female or male (needed for the "girl / boy" choice):
-- UPDATE users SET gender='female' WHERE email='staff@glowbook.com';

-- Added for Accept/Decline (MySQL 8 / Laragon: run this plain line once)
ALTER TABLE appointments ADD COLUMN decline_reason VARCHAR(200) NULL;
