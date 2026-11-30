SET @dg_visibility_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'danh_gia'
    AND COLUMN_NAME = 'trang_thai_hien_thi'
);
SET @dg_visibility_sql = IF(
  @dg_visibility_exists = 0,
  'ALTER TABLE danh_gia ADD COLUMN trang_thai_hien_thi TINYINT(1) NOT NULL DEFAULT 1 AFTER binh_luan',
  'SET @dg_visibility_noop = 1'
);
PREPARE dg_visibility_stmt FROM @dg_visibility_sql;
EXECUTE dg_visibility_stmt;
DEALLOCATE PREPARE dg_visibility_stmt;

SET @dg_updated_at_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'danh_gia'
    AND COLUMN_NAME = 'ngay_cap_nhat'
);
SET @dg_updated_at_sql = IF(
  @dg_updated_at_exists = 0,
  'ALTER TABLE danh_gia ADD COLUMN ngay_cap_nhat DATETIME NULL ON UPDATE CURRENT_TIMESTAMP AFTER ngay_tao',
  'SET @dg_updated_at_noop = 1'
);
PREPARE dg_updated_at_stmt FROM @dg_updated_at_sql;
EXECUTE dg_updated_at_stmt;
DEALLOCATE PREPARE dg_updated_at_stmt;

SET @dg_unique_product_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'danh_gia'
    AND INDEX_NAME = 'uq_danh_gia_user_product'
);
SET @dg_unique_product_sql = IF(
  @dg_unique_product_exists = 0,
  'ALTER TABLE danh_gia ADD UNIQUE KEY uq_danh_gia_user_product (user_id, san_pham_id)',
  'SET @dg_unique_product_noop = 1'
);
PREPARE dg_unique_product_stmt FROM @dg_unique_product_sql;
EXECUTE dg_unique_product_stmt;
DEALLOCATE PREPARE dg_unique_product_stmt;

SET @dg_old_unique_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'danh_gia'
    AND INDEX_NAME = 'uq_dg'
);
SET @dg_old_unique_sql = IF(
  @dg_old_unique_exists > 0,
  'ALTER TABLE danh_gia DROP INDEX uq_dg',
  'SET @dg_old_unique_noop = 1'
);
PREPARE dg_old_unique_stmt FROM @dg_old_unique_sql;
EXECUTE dg_old_unique_stmt;
DEALLOCATE PREPARE dg_old_unique_stmt;
