-- BookMe V1.9 — additive migration for the WhatsApp queue claim.
-- Run once on an existing database (fresh installs already include these
-- in database/schema_v4.sql). Safe to run on a database that already has
-- them: the ENUM modify is idempotent, and the column add is guarded by
-- the stored procedure below (MySQL has no IF NOT EXISTS for columns).
DELIMITER //
CREATE PROCEDURE bookme19_wa_claim()
BEGIN
    DECLARE col_exists INT DEFAULT 0;
    SELECT COUNT(*) INTO col_exists FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bm4_wa_queue' AND COLUMN_NAME = 'claimed_at';
    IF col_exists = 0 THEN
        ALTER TABLE bm4_wa_queue ADD COLUMN claimed_at DATETIME NULL AFTER last_error;
    END IF;
    ALTER TABLE bm4_wa_queue MODIFY status ENUM('queued','sending','sent','failed') DEFAULT 'queued';
END //
DELIMITER ;
CALL bookme19_wa_claim();
DROP PROCEDURE bookme19_wa_claim;
