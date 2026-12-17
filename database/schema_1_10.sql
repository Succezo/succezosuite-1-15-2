-- BookMe V1.10 — additive migration. Run once on an existing database
-- (fresh installs already include retry_at in database/schema_v4.sql).
-- The stored procedure makes the column add idempotent on MySQL.
DELIMITER //
CREATE PROCEDURE bookme110_wa_retry()
BEGIN
    DECLARE col_exists INT DEFAULT 0;
    SELECT COUNT(*) INTO col_exists FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bm4_wa_queue' AND COLUMN_NAME = 'retry_at';
    IF col_exists = 0 THEN
        ALTER TABLE bm4_wa_queue ADD COLUMN retry_at DATETIME NULL AFTER claimed_at;
    END IF;
END //
DELIMITER ;
CALL bookme110_wa_retry();
DROP PROCEDURE bookme110_wa_retry();
