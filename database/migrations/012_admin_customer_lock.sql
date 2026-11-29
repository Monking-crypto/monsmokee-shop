SET @customer_lock_reason_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nguoi_dung'
    AND COLUMN_NAME = 'ly_do_khoa'
);
SET @customer_lock_reason_sql = IF(
  @customer_lock_reason_exists = 0,
  'ALTER TABLE nguoi_dung ADD COLUMN ly_do_khoa VARCHAR(255) NULL AFTER trang_thai',
  'SET @customer_lock_reason_noop = 1'
);
PREPARE customer_lock_reason_stmt FROM @customer_lock_reason_sql;
EXECUTE customer_lock_reason_stmt;
DEALLOCATE PREPARE customer_lock_reason_stmt;

SET @customer_locked_by_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nguoi_dung'
    AND COLUMN_NAME = 'nguoi_khoa_id'
);
SET @customer_locked_by_sql = IF(
  @customer_locked_by_exists = 0,
  'ALTER TABLE nguoi_dung ADD COLUMN nguoi_khoa_id INT UNSIGNED NULL AFTER ly_do_khoa',
  'SET @customer_locked_by_noop = 1'
);
PREPARE customer_locked_by_stmt FROM @customer_locked_by_sql;
EXECUTE customer_locked_by_stmt;
DEALLOCATE PREPARE customer_locked_by_stmt;

SET @customer_locked_at_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nguoi_dung'
    AND COLUMN_NAME = 'khoa_luc'
);
SET @customer_locked_at_sql = IF(
  @customer_locked_at_exists = 0,
  'ALTER TABLE nguoi_dung ADD COLUMN khoa_luc DATETIME NULL AFTER nguoi_khoa_id',
  'SET @customer_locked_at_noop = 1'
);
PREPARE customer_locked_at_stmt FROM @customer_locked_at_sql;
EXECUTE customer_locked_at_stmt;
DEALLOCATE PREPARE customer_locked_at_stmt;

SET @customer_unlocked_by_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nguoi_dung'
    AND COLUMN_NAME = 'nguoi_mo_khoa_id'
);
SET @customer_unlocked_by_sql = IF(
  @customer_unlocked_by_exists = 0,
  'ALTER TABLE nguoi_dung ADD COLUMN nguoi_mo_khoa_id INT UNSIGNED NULL AFTER khoa_luc',
  'SET @customer_unlocked_by_noop = 1'
);
PREPARE customer_unlocked_by_stmt FROM @customer_unlocked_by_sql;
EXECUTE customer_unlocked_by_stmt;
DEALLOCATE PREPARE customer_unlocked_by_stmt;

SET @customer_unlocked_at_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nguoi_dung'
    AND COLUMN_NAME = 'mo_khoa_luc'
);
SET @customer_unlocked_at_sql = IF(
  @customer_unlocked_at_exists = 0,
  'ALTER TABLE nguoi_dung ADD COLUMN mo_khoa_luc DATETIME NULL AFTER nguoi_mo_khoa_id',
  'SET @customer_unlocked_at_noop = 1'
);
PREPARE customer_unlocked_at_stmt FROM @customer_unlocked_at_sql;
EXECUTE customer_unlocked_at_stmt;
DEALLOCATE PREPARE customer_unlocked_at_stmt;
