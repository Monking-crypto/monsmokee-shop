SET @delivery_mode_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'don_hang'
    AND COLUMN_NAME = 'kieu_gio_giao'
);
SET @delivery_mode_sql = IF(
  @delivery_mode_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN kieu_gio_giao ENUM(''CANG_SOM'',''TRONG_NGAY_HOAC_NGAY_MAI'') NULL DEFAULT ''CANG_SOM'' AFTER gio_hen_lay',
  'SET @delivery_mode_noop = 1'
);
PREPARE delivery_mode_stmt FROM @delivery_mode_sql;
EXECUTE delivery_mode_stmt;
DEALLOCATE PREPARE delivery_mode_stmt;

SET @delivery_from_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'don_hang'
    AND COLUMN_NAME = 'gio_giao_du_kien_tu'
);
SET @delivery_from_sql = IF(
  @delivery_from_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN gio_giao_du_kien_tu DATETIME NULL AFTER kieu_gio_giao',
  'SET @delivery_from_noop = 1'
);
PREPARE delivery_from_stmt FROM @delivery_from_sql;
EXECUTE delivery_from_stmt;
DEALLOCATE PREPARE delivery_from_stmt;

SET @delivery_to_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'don_hang'
    AND COLUMN_NAME = 'gio_giao_du_kien_den'
);
SET @delivery_to_sql = IF(
  @delivery_to_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN gio_giao_du_kien_den DATETIME NULL AFTER gio_giao_du_kien_tu',
  'SET @delivery_to_noop = 1'
);
PREPARE delivery_to_stmt FROM @delivery_to_sql;
EXECUTE delivery_to_stmt;
DEALLOCATE PREPARE delivery_to_stmt;

SET @delivery_note_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'don_hang'
    AND COLUMN_NAME = 'ghi_chu_giao'
);
SET @delivery_note_sql = IF(
  @delivery_note_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN ghi_chu_giao VARCHAR(255) NULL AFTER gio_giao_du_kien_den',
  'SET @delivery_note_noop = 1'
);
PREPARE delivery_note_stmt FROM @delivery_note_sql;
EXECUTE delivery_note_stmt;
DEALLOCATE PREPARE delivery_note_stmt;
