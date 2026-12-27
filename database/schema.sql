CREATE DATABASE IF NOT EXISTS klinik_sehat_plus CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE klinik_sehat_plus;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nik_or_rm VARCHAR(32) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('patient', 'admin') NOT NULL DEFAULT 'patient',
  deleted_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS doctors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  polyclinic VARCHAR(80) NOT NULL,
  schedule_day VARCHAR(80) NOT NULL,
  quota INT UNSIGNED NOT NULL DEFAULT 20,
  deleted_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS registrations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  doctor_id INT UNSIGNED NOT NULL,
  visit_date DATE NOT NULL,
  service_name VARCHAR(120) NOT NULL,
  queue_number INT UNSIGNED NOT NULL,
  status ENUM('waiting', 'called', 'done') NOT NULL DEFAULT 'waiting',
  deleted_at DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_reg_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_reg_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id)
);

-- Seed admin awal (password: Admin123!)
INSERT IGNORE INTO users (nik_or_rm, name, password_hash, role)
VALUES (
  'ADMIN001',
  'Petugas Klinik Sehat Plus',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  'admin'
);

-- Seed jadwal dokter awal
INSERT INTO doctors (name, polyclinic, schedule_day, quota)
SELECT 'dr. Ahmad Fauzi, Sp.PD', 'Poli Umum', 'Senin - Jumat', 25
WHERE NOT EXISTS (SELECT 1 FROM doctors WHERE deleted_at IS NULL);
