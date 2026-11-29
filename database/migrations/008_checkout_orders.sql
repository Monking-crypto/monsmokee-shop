SET @dh_hinh_thuc_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'don_hang' AND COLUMN_NAME = 'hinh_thuc_nhan'
);
SET @dh_hinh_thuc_sql = IF(
  @dh_hinh_thuc_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN hinh_thuc_nhan ENUM(''GIAO_HANG'',''CLICK_COLLECT'') NULL AFTER phuong_thuc_nhan',
  'SET @dh_hinh_thuc_noop = 1'
);
PREPARE dh_hinh_thuc_stmt FROM @dh_hinh_thuc_sql;
EXECUTE dh_hinh_thuc_stmt;
DEALLOCATE PREPARE dh_hinh_thuc_stmt;
UPDATE don_hang
SET hinh_thuc_nhan = IF(phuong_thuc_nhan = 'CLICK_COLLECT', 'CLICK_COLLECT', 'GIAO_HANG')
WHERE hinh_thuc_nhan IS NULL;
ALTER TABLE don_hang
  MODIFY COLUMN hinh_thuc_nhan ENUM('GIAO_HANG','CLICK_COLLECT') NOT NULL;

SET @dh_payment_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'don_hang' AND COLUMN_NAME = 'phuong_thuc_thanh_toan'
);
SET @dh_payment_sql = IF(
  @dh_payment_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN phuong_thuc_thanh_toan VARCHAR(20) NOT NULL DEFAULT ''COD'' AFTER hinh_thuc_nhan',
  'SET @dh_payment_noop = 1'
);
PREPARE dh_payment_stmt FROM @dh_payment_sql;
EXECUTE dh_payment_stmt;
DEALLOCATE PREPARE dh_payment_stmt;

SET @dh_tinh_snapshot_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'don_hang' AND COLUMN_NAME = 'tinh_snapshot'
);
SET @dh_tinh_snapshot_sql = IF(
  @dh_tinh_snapshot_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN tinh_snapshot VARCHAR(80) NULL AFTER dia_chi_chi_tiet',
  'SET @dh_tinh_snapshot_noop = 1'
);
PREPARE dh_tinh_snapshot_stmt FROM @dh_tinh_snapshot_sql;
EXECUTE dh_tinh_snapshot_stmt;
DEALLOCATE PREPARE dh_tinh_snapshot_stmt;

SET @dh_quan_snapshot_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'don_hang' AND COLUMN_NAME = 'quan_huyen_snapshot'
);
SET @dh_quan_snapshot_sql = IF(
  @dh_quan_snapshot_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN quan_huyen_snapshot VARCHAR(80) NULL AFTER tinh_snapshot',
  'SET @dh_quan_snapshot_noop = 1'
);
PREPARE dh_quan_snapshot_stmt FROM @dh_quan_snapshot_sql;
EXECUTE dh_quan_snapshot_stmt;
DEALLOCATE PREPARE dh_quan_snapshot_stmt;

SET @dh_phuong_snapshot_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'don_hang' AND COLUMN_NAME = 'phuong_xa_snapshot'
);
SET @dh_phuong_snapshot_sql = IF(
  @dh_phuong_snapshot_exists = 0,
  'ALTER TABLE don_hang ADD COLUMN phuong_xa_snapshot VARCHAR(80) NULL AFTER quan_huyen_snapshot',
  'SET @dh_phuong_snapshot_noop = 1'
);
PREPARE dh_phuong_snapshot_stmt FROM @dh_phuong_snapshot_sql;
EXECUTE dh_phuong_snapshot_stmt;
DEALLOCATE PREPARE dh_phuong_snapshot_stmt;

SET @ct_don_vi_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chi_tiet_don_hang' AND COLUMN_NAME = 'don_vi_tinh_luc_dat'
);
SET @ct_don_vi_sql = IF(
  @ct_don_vi_exists = 0,
  'ALTER TABLE chi_tiet_don_hang ADD COLUMN don_vi_tinh_luc_dat VARCHAR(50) NULL AFTER ten_san_pham_luc_dat',
  'SET @ct_don_vi_noop = 1'
);
PREPARE ct_don_vi_stmt FROM @ct_don_vi_sql;
EXECUTE ct_don_vi_stmt;
DEALLOCATE PREPARE ct_don_vi_stmt;

SET @ct_thanh_tien_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chi_tiet_don_hang' AND COLUMN_NAME = 'thanh_tien'
);
SET @ct_thanh_tien_sql = IF(
  @ct_thanh_tien_exists = 0,
  'ALTER TABLE chi_tiet_don_hang ADD COLUMN thanh_tien DECIMAL(12,0) NULL AFTER gia_chot',
  'SET @ct_thanh_tien_noop = 1'
);
PREPARE ct_thanh_tien_stmt FROM @ct_thanh_tien_sql;
EXECUTE ct_thanh_tien_stmt;
DEALLOCATE PREPARE ct_thanh_tien_stmt;

CREATE TABLE IF NOT EXISTS lich_su_don_hang (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  don_hang_id INT UNSIGNED NOT NULL,
  trang_thai_cu ENUM('CHO_XU_LY','DANG_GIAO','CHO_LAY_HANG','THANH_CONG','DA_HUY') NULL,
  trang_thai_moi ENUM('CHO_XU_LY','DANG_GIAO','CHO_LAY_HANG','THANH_CONG','DA_HUY') NOT NULL,
  nguoi_dung_id INT UNSIGNED NULL,
  ghi_chu VARCHAR(255) NULL,
  ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (don_hang_id) REFERENCES don_hang(id) ON DELETE CASCADE,
  FOREIGN KEY (nguoi_dung_id) REFERENCES nguoi_dung(id),
  INDEX idx_lich_su_don_hang (don_hang_id, ngay_tao)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS don_hang_idempotency (
  user_id INT UNSIGNED NOT NULL,
  idempotency_key_hash CHAR(64) NOT NULL,
  don_hang_id INT UNSIGNED NOT NULL,
  het_han_luc DATETIME NOT NULL,
  ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, idempotency_key_hash),
  UNIQUE KEY uq_don_hang_idempotency_order (don_hang_id),
  INDEX idx_don_hang_idempotency_expiry (het_han_luc),
  FOREIGN KEY (user_id) REFERENCES nguoi_dung(id) ON DELETE CASCADE,
  FOREIGN KEY (don_hang_id) REFERENCES don_hang(id) ON DELETE CASCADE
) ENGINE=InnoDB;
