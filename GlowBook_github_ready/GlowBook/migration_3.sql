-- ===== migration_3.sql : RUN ONCE (MySQL 8 / Laragon) =====
USE glowbook;
ALTER TABLE users ADD COLUMN phone VARCHAR(20) NULL;
ALTER TABLE users ADD COLUMN approved TINYINT(1) NOT NULL DEFAULT 1;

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
