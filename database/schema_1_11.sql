-- BookMe V1.11 — advanced business operations.
-- New bm11_* tables are created on demand by BookMe11::ensureTables(),
-- so this file is only strictly required for two things on an existing
-- database: (1) the branch_id column on bookings, so branch reports can
-- count bookings per branch; (2) nothing else — all other V1.11 state is
-- new tables. The column add is guarded so re-running is safe.
DELIMITER //
CREATE PROCEDURE bookme111_bookings_branch()
BEGIN
    DECLARE col_exists INT DEFAULT 0;
    SELECT COUNT(*) INTO col_exists FROM INFORMATION_SCHEMA.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'branch_id';
    IF col_exists = 0 THEN
        ALTER TABLE bookings ADD COLUMN branch_id VARCHAR(64) NULL AFTER admin_id;
    END IF;
END //
DELIMITER ;
CALL bookme111_bookings_branch();
DROP PROCEDURE bookme111_bookings_branch();
