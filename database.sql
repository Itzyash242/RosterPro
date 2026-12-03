-- Roster Pro – Enterprise User & Access Management Schema
-- Compatible with MySQL 8 / MariaDB (XAMPP)

CREATE DATABASE IF NOT EXISTS userdata CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE userdata;

CREATE TABLE IF NOT EXISTS user_det (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','manager','user') NOT NULL DEFAULT 'user',
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  department VARCHAR(60) NOT NULL DEFAULT 'General',
  job_title VARCHAR(80) NOT NULL DEFAULT 'Team Member',
  phone VARCHAR(30) NOT NULL DEFAULT '',
  last_login TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_username (username),
  INDEX idx_role_status (role, status),
  INDEX idx_department (department)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_id INT UNSIGNED NULL,
  actor_name VARCHAR(60) NOT NULL DEFAULT 'System',
  action VARCHAR(60) NOT NULL,
  target VARCHAR(120) NOT NULL DEFAULT '',
  details VARCHAR(255) NOT NULL DEFAULT '',
  ip_address VARCHAR(45) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_created (created_at),
  INDEX idx_audit_action (action)
) ENGINE=InnoDB;
