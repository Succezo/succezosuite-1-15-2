-- ============================================================================
-- BookMe v3 — deeper-module tables (additive only, safe to run on v2 installs)
-- Run once:  mysql bookme < database/schema_v3.sql
-- Or let includes/bookme-v3.php create them automatically on first use.
-- IDs are VARCHAR on purpose: v2 schemas use CHAR(32), VARCHAR(24) and
-- VARCHAR(64) in different places, so no foreign keys are declared here.
-- Existing tables, data and APIs are untouched.
-- ============================================================================

CREATE TABLE IF NOT EXISTS bm3d_waitlist (
  id VARCHAR(64) PRIMARY KEY,
  admin_id VARCHAR(64) NOT NULL,
  service_id VARCHAR(64) NOT NULL,
  staff_id VARCHAR(64) NULL,
  preferred_date DATE NOT NULL,
  preferred_time VARCHAR(16) NULL,
  customer_name VARCHAR(255) NOT NULL,
  customer_email VARCHAR(255) NOT NULL,
  customer_phone VARCHAR(50) NULL,
  status ENUM('waiting','notified','converted','expired') DEFAULT 'waiting',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_waitlist_admin_date (admin_id, preferred_date, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bm3d_service_addons (
  id VARCHAR(64) PRIMARY KEY,
  admin_id VARCHAR(64) NOT NULL,
  service_id VARCHAR(64) NOT NULL,
  name VARCHAR(255) NOT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  extra_minutes INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_addon_service (service_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bm3d_booking_addons (
  booking_id VARCHAR(64) NOT NULL,
  addon_id VARCHAR(64) NOT NULL,
  qty INT NOT NULL DEFAULT 1,
  price_at_booking DECIMAL(10,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (booking_id, addon_id),
  INDEX idx_booking_addon (booking_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bm3d_packages (
  id VARCHAR(64) PRIMARY KEY,
  admin_id VARCHAR(64) NOT NULL,
  name VARCHAR(255) NOT NULL,
  service_ids JSON NULL,
  sessions_total INT NOT NULL DEFAULT 5,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  validity_days INT NOT NULL DEFAULT 90,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_package_admin (admin_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bm3d_package_credits (
  id VARCHAR(64) PRIMARY KEY,
  package_id VARCHAR(64) NOT NULL,
  admin_id VARCHAR(64) NOT NULL,
  customer_email VARCHAR(255) NOT NULL,
  sessions_used INT NOT NULL DEFAULT 0,
  expires_at DATE NULL,
  status ENUM('active','used','expired') DEFAULT 'active',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_credit_customer (admin_id, customer_email, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bm3d_reviews (
  id VARCHAR(64) PRIMARY KEY,
  admin_id VARCHAR(64) NOT NULL,
  booking_id VARCHAR(64) NULL,
  service_id VARCHAR(64) NULL,
  customer_name VARCHAR(255) NOT NULL,
  rating TINYINT NOT NULL,
  comment TEXT NULL,
  status ENUM('pending','approved','hidden') DEFAULT 'pending',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_review_service (service_id, status),
  CONSTRAINT chk_bm3d_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bm3d_customer_notes (
  id VARCHAR(64) PRIMARY KEY,
  admin_id VARCHAR(64) NOT NULL,
  customer_email VARCHAR(255) NOT NULL,
  kind ENUM('preference','allergy','vip','note') DEFAULT 'note',
  note TEXT NOT NULL,
  created_by VARCHAR(64) NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_note_customer (admin_id, customer_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bm3d_loyalty (
  id VARCHAR(64) PRIMARY KEY,
  admin_id VARCHAR(64) NOT NULL,
  customer_email VARCHAR(255) NOT NULL,
  customer_name VARCHAR(255) NULL,
  points INT NOT NULL DEFAULT 0,
  visits INT NOT NULL DEFAULT 0,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_loyalty_admin_email (admin_id, customer_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bm3d_booking_history (
  id VARCHAR(64) PRIMARY KEY,
  booking_id VARCHAR(64) NOT NULL,
  admin_id VARCHAR(64) NOT NULL,
  action ENUM('rescheduled','cancelled','no_show','completed','note') NOT NULL,
  old_date DATE NULL,
  old_time VARCHAR(16) NULL,
  new_date DATE NULL,
  new_time VARCHAR(16) NULL,
  reason VARCHAR(500) NULL,
  actor VARCHAR(64) NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_history_booking (booking_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
