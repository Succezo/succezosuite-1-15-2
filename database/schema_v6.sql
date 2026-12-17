-- BookMe v6 — additive only. No existing table is altered.
-- bm6_integrations: v6 provider configs, separate from the legacy `integrations` table.
-- Secrets are stored as supplied in config_json and are NEVER returned in full by api/v6.php
-- (only masked). v6 does not claim at-rest encryption — see UPGRADE_V6.md.
CREATE TABLE IF NOT EXISTS bm6_integrations (
    id VARCHAR(64) PRIMARY KEY,
    admin_id VARCHAR(64),
    provider VARCHAR(64),
    config_json TEXT,
    enabled TINYINT(1) DEFAULT 1,
    last_test VARCHAR(32),
    last_test_at DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_bm6_admin_provider (admin_id, provider)
);
CREATE TABLE IF NOT EXISTS bm6_deliveries (
    id VARCHAR(64) PRIMARY KEY,
    admin_id VARCHAR(64),
    provider VARCHAR(64),
    event_type VARCHAR(64),
    payload_json TEXT,
    status VARCHAR(32),
    http_status INT DEFAULT 0,
    response_snippet TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_bm6_del_admin (admin_id, created_at)
);
CREATE TABLE IF NOT EXISTS bm6_rules (
    id VARCHAR(64) PRIMARY KEY,
    admin_id VARCHAR(64),
    event_type VARCHAR(64),
    provider VARCHAR(64),
    enabled TINYINT(1) DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_bm6_rules_admin (admin_id, event_type)
);
