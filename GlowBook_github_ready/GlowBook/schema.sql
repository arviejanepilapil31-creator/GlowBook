CREATE DATABASE IF NOT EXISTS glowbook CHARACTER SET utf8mb4;
USE glowbook;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  fullname VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('customer','staff','admin') NOT NULL DEFAULT 'customer',
  gender ENUM('female','male') NULL,
  phone VARCHAR(20) NULL,
  approved TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS appointments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  service VARCHAR(100) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  duration VARCHAR(20) NOT NULL,
  appt_date DATE NOT NULL,
  appt_time TIME NOT NULL,
  status ENUM('pending','confirmed','completed','cancelled') NOT NULL DEFAULT 'pending',
  staff_id INT NULL,
  gender_pref ENUM('any','female','male') NOT NULL DEFAULT 'any',
  notes VARCHAR(300) NULL,
  payment_method ENUM('cash','gcash','maya') NOT NULL DEFAULT 'cash',
  payment_ref VARCHAR(30) NULL,
  payment_status ENUM('unpaid','for_verification','paid') NOT NULL DEFAULT 'unpaid',
  decline_reason VARCHAR(200) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_date (appt_date, appt_time),
  INDEX idx_staff (staff_id, appt_date)
);

-- ADMIN / STAFF ACCOUNTS
-- Public registration now only creates CUSTOMER accounts (security fix).
-- To make an admin or staff: register normally, then run:
--   UPDATE users SET role='admin' WHERE email='you@example.com';
--   UPDATE users SET role='staff' WHERE email='staff@example.com';

CREATE TABLE IF NOT EXISTS appointment_history (
  id INT AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT NOT NULL,
  actor_id INT NULL,
  actor_role VARCHAR(20) NOT NULL,
  action VARCHAR(30) NOT NULL,
  details VARCHAR(300) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_appt (appointment_id)
);
