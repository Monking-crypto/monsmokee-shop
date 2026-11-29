SET @dh_ngay_xac_nhan_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'don_hang' AND COLUMN_NAME = 'ngay_xac_nhan'
);
SET @dh_ngay_xac_nhan_sql = IF(
  @dh_ngay_xac_nhan_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN ngay_xac_nhan DATETIME NULL AFTER da_tru_kho',
  'SET @dh_ngay_xac_nhan_noop = 1'
);
PREPARE dh_ngay_xac_nhan_stmt FROM @dh_ngay_xac_nhan_sql;
EXECUTE dh_ngay_xac_nhan_stmt;
DEALLOCATE PREPARE dh_ngay_xac_nhan_stmt;

SET @dh_ngay_huy_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'don_hang' AND COLUMN_NAME = 'ngay_huy'
);
SET @dh_ngay_huy_sql = IF(
  @dh_ngay_huy_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN ngay_huy DATETIME NULL AFTER ngay_hoan_thanh',
  'SET @dh_ngay_huy_noop = 1'
);
PREPARE dh_ngay_huy_stmt FROM @dh_ngay_huy_sql;
EXECUTE dh_ngay_huy_stmt;
DEALLOCATE PREPARE dh_ngay_huy_stmt;

SET @dh_nguoi_xu_ly_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'don_hang' AND COLUMN_NAME = 'nguoi_xu_ly_id'
);
SET @dh_nguoi_xu_ly_sql = IF(
  @dh_nguoi_xu_ly_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN nguoi_xu_ly_id INT UNSIGNED NULL AFTER ngay_huy',
  'SET @dh_nguoi_xu_ly_noop = 1'
);
PREPARE dh_nguoi_xu_ly_stmt FROM @dh_nguoi_xu_ly_sql;
EXECUTE dh_nguoi_xu_ly_stmt;
DEALLOCATE PREPARE dh_nguoi_xu_ly_stmt;

CREATE TABLE IF NOT EXISTS don_hang_lo_hang (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  don_hang_id INT UNSIGNED NOT NULL,
  chi_tiet_don_hang_id INT UNSIGNED NOT NULL,
  lo_hang_id INT UNSIGNED NOT NULL,
  so_luong_tru INT UNSIGNED NOT NULL,
  ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_dh_lo_dong (chi_tiet_don_hang_id, lo_hang_id),
  INDEX idx_dh_lo_don (don_hang_id),
  FOREIGN KEY (don_hang_id) REFERENCES don_hang(id) ON DELETE CASCADE,
  FOREIGN KEY (chi_tiet_don_hang_id) REFERENCES chi_tiet_don_hang(id) ON DELETE CASCADE,
  FOREIGN KEY (lo_hang_id) REFERENCES lo_hang(id)
) ENGINE=InnoDB;

SET @dh_nguoi_xu_ly_fk_exists = (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'don_hang'
    AND CONSTRAINT_NAME = 'fk_don_hang_nguoi_xu_ly'
);
SET @dh_nguoi_xu_ly_fk_sql = IF(
  @dh_nguoi_xu_ly_fk_exists = 0,
  'ALTER TABLE don_hang ADD CONSTRAINT fk_don_hang_nguoi_xu_ly FOREIGN KEY (nguoi_xu_ly_id) REFERENCES nguoi_dung(id) ON DELETE SET NULL',
  'SET @dh_nguoi_xu_ly_fk_noop = 1'
);
PREPARE dh_nguoi_xu_ly_fk_stmt FROM @dh_nguoi_xu_ly_fk_sql;
EXECUTE dh_nguoi_xu_ly_fk_stmt;
DEALLOCATE PREPARE dh_nguoi_xu_ly_fk_stmt;
