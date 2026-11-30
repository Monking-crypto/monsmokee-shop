SET @stats_dh_completed_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'don_hang'
    AND INDEX_NAME = 'idx_dh_status_completed_at'
);
SET @stats_dh_completed_sql = IF(
  @stats_dh_completed_exists = 0,
  'ALTER TABLE don_hang ADD INDEX idx_dh_status_completed_at (trang_thai, ngay_hoan_thanh)',
  'SET @stats_dh_completed_noop = 1'
);
PREPARE stats_dh_completed_stmt FROM @stats_dh_completed_sql;
EXECUTE stats_dh_completed_stmt;
DEALLOCATE PREPARE stats_dh_completed_stmt;

SET @stats_dh_created_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'don_hang'
    AND INDEX_NAME = 'idx_dh_created_at_status'
);
SET @stats_dh_created_sql = IF(
  @stats_dh_created_exists = 0,
  'ALTER TABLE don_hang ADD INDEX idx_dh_created_at_status (ngay_tao, trang_thai)',
  'SET @stats_dh_created_noop = 1'
);
PREPARE stats_dh_created_stmt FROM @stats_dh_created_sql;
EXECUTE stats_dh_created_stmt;
DEALLOCATE PREPARE stats_dh_created_stmt;

SET @stats_user_created_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nguoi_dung'
    AND INDEX_NAME = 'idx_user_role_status_created'
);
SET @stats_user_created_sql = IF(
  @stats_user_created_exists = 0,
  'ALTER TABLE nguoi_dung ADD INDEX idx_user_role_status_created (vai_tro_id, trang_thai, ngay_tao)',
  'SET @stats_user_created_noop = 1'
);
PREPARE stats_user_created_stmt FROM @stats_user_created_sql;
EXECUTE stats_user_created_stmt;
DEALLOCATE PREPARE stats_user_created_stmt;

SET @stats_ctdh_product_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chi_tiet_don_hang'
    AND INDEX_NAME = 'idx_ctdh_order_product'
);
SET @stats_ctdh_product_sql = IF(
  @stats_ctdh_product_exists = 0,
  'ALTER TABLE chi_tiet_don_hang ADD INDEX idx_ctdh_order_product (don_hang_id, san_pham_id)',
  'SET @stats_ctdh_product_noop = 1'
);
PREPARE stats_ctdh_product_stmt FROM @stats_ctdh_product_sql;
EXECUTE stats_ctdh_product_stmt;
DEALLOCATE PREPARE stats_ctdh_product_stmt;
