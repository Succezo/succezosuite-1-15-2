-- BookMe V1.3 — additive tables only. No existing table is altered.
-- Run once, after schema_v3.sql / schema_v4.sql / schema_v6.sql.

-- TOTP second factor: secret is stored here (it must be reversible to
-- verify codes). It is never shown in full after setup, and the row is
-- deleted on disable and on password reset (see Security view).
CREATE TABLE IF NOT EXISTS bm13_totp (
  admin_id VARCHAR(64) PRIMARY KEY,
  secret VARCHAR(64) NOT NULL,
  enabled TINYINT(1) DEFAULT 1,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_totp_admin (admin_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One-time backup codes, hashed (never stored in plain text), single use.
CREATE TABLE IF NOT EXISTS bm13_backup_codes (
  id VARCHAR(64) PRIMARY KEY,
  admin_id VARCHAR(64) NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_backup_admin (admin_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
