SET time_zone = '+07:00';

SET @stock_receipt_admin_nullable = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'phieu_nhap_kho'
    AND COLUMN_NAME = 'admin_id'
    AND IS_NULLABLE = 'YES'
);
SET @stock_receipt_admin_sql = IF(
  @stock_receipt_admin_nullable = 0,
  'ALTER TABLE phieu_nhap_kho MODIFY COLUMN admin_id INT UNSIGNED NULL',
  'SET @stock_receipt_admin_noop = 1'
);
PREPARE stock_receipt_admin_stmt FROM @stock_receipt_admin_sql;
EXECUTE stock_receipt_admin_stmt;
DEALLOCATE PREPARE stock_receipt_admin_stmt;

SET @stock_batch_index_exists = (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'lo_hang'
    AND INDEX_NAME = 'idx_lo_product_expiry'
);
SET @stock_batch_index_sql = IF(
  @stock_batch_index_exists = 0,
  'ALTER TABLE lo_hang ADD INDEX idx_lo_product_expiry (san_pham_id, han_su_dung, id)',
  'SET @stock_batch_index_noop = 1'
);
PREPARE stock_batch_index_stmt FROM @stock_batch_index_sql;
EXECUTE stock_batch_index_stmt;
DEALLOCATE PREPARE stock_batch_index_stmt;

DROP TEMPORARY TABLE IF EXISTS stock_013_existing_mismatch;
CREATE TEMPORARY TABLE stock_013_existing_mismatch AS
SELECT s.id AS san_pham_id,
       s.ten_san_pham,
       s.so_luong_ton AS ton_cot_truoc,
       SUM(b.so_luong_con) AS tong_lo_truoc
FROM san_pham s
JOIN lo_hang b ON b.san_pham_id = s.id
GROUP BY s.id, s.ten_san_pham, s.so_luong_ton
HAVING s.so_luong_ton <> SUM(b.so_luong_con);

INSERT INTO phieu_nhap_kho
    (ma_phieu, admin_id, ngay_nhap, nha_cung_cap, tong_tien_nhap, ghi_chu, trang_thai)
SELECT 'PNOPEN013',
       (SELECT MIN(u.id)
        FROM nguoi_dung u
        JOIN vai_tro r ON r.id = u.vai_tro_id
        WHERE r.ten_vai_tro = 'Admin'),
       CURRENT_TIMESTAMP,
       NULL,
       0,
       'Tồn đầu kỳ (chuyển từ dữ liệu cũ)',
       'HOAN_THANH'
WHERE EXISTS (
    SELECT 1
    FROM san_pham s
    WHERE s.so_luong_ton > 0
      AND NOT EXISTS (SELECT 1 FROM lo_hang b WHERE b.san_pham_id = s.id)
)
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);

INSERT INTO chi_tiet_phieu_nhap
    (phieu_nhap_id, san_pham_id, so_luong_nhap, gia_nhap,
     ngay_san_xuat, han_su_dung, so_lo)
SELECT p.id,
       s.id,
       s.so_luong_ton,
       0,
       DATE_SUB(CURRENT_DATE, INTERVAL 1 DAY),
       DATE_ADD(CURRENT_DATE, INTERVAL 365 DAY),
       CONCAT('TON-DAU-KY-', s.id)
FROM san_pham s
JOIN phieu_nhap_kho p ON p.ma_phieu = 'PNOPEN013'
WHERE s.so_luong_ton > 0
  AND NOT EXISTS (SELECT 1 FROM lo_hang b WHERE b.san_pham_id = s.id)
  AND NOT EXISTS (
      SELECT 1
      FROM chi_tiet_phieu_nhap d
      WHERE d.phieu_nhap_id = p.id AND d.san_pham_id = s.id
  );

INSERT INTO lo_hang
    (san_pham_id, chi_tiet_phieu_nhap_id, ngay_san_xuat, han_su_dung,
     so_luong_nhap, so_luong_con)
SELECT d.san_pham_id,
       d.id,
       d.ngay_san_xuat,
       d.han_su_dung,
       d.so_luong_nhap,
       d.so_luong_nhap
FROM chi_tiet_phieu_nhap d
JOIN phieu_nhap_kho p ON p.id = d.phieu_nhap_id
WHERE p.ma_phieu = 'PNOPEN013'
  AND NOT EXISTS (
      SELECT 1 FROM lo_hang b WHERE b.chi_tiet_phieu_nhap_id = d.id
  );

INSERT INTO lich_su_kho
    (san_pham_id, loai_giao_dich, so_luong_thay_doi, ton_sau_giao_dich,
     tham_chieu_loai, tham_chieu_id, nguoi_thuc_hien_id, ghi_chu)
SELECT d.san_pham_id,
       'NHAP_KHO',
       d.so_luong_nhap,
       d.so_luong_nhap,
       'PHIEU_NHAP',
       d.phieu_nhap_id,
       NULL,
       'Tồn đầu kỳ (chuyển từ dữ liệu cũ)'
FROM chi_tiet_phieu_nhap d
JOIN phieu_nhap_kho p ON p.id = d.phieu_nhap_id
WHERE p.ma_phieu = 'PNOPEN013'
  AND NOT EXISTS (
      SELECT 1
      FROM lich_su_kho h
      WHERE h.san_pham_id = d.san_pham_id
        AND h.loai_giao_dich = 'NHAP_KHO'
        AND h.tham_chieu_loai = 'PHIEU_NHAP'
        AND h.tham_chieu_id = d.phieu_nhap_id
  );

UPDATE san_pham s
LEFT JOIN (
    SELECT b.san_pham_id, SUM(b.so_luong_con) AS so_luong_ton
    FROM lo_hang b
    WHERE b.so_luong_con > 0
      AND (b.han_su_dung IS NULL OR b.han_su_dung >= CURRENT_DATE)
      AND (
          b.chi_tiet_phieu_nhap_id IS NULL
          OR EXISTS (
              SELECT 1
              FROM chi_tiet_phieu_nhap d
              JOIN phieu_nhap_kho p ON p.id = d.phieu_nhap_id
              WHERE d.id = b.chi_tiet_phieu_nhap_id
                AND p.trang_thai = 'HOAN_THANH'
          )
      )
    GROUP BY b.san_pham_id
) available_stock ON available_stock.san_pham_id = s.id
SET s.so_luong_ton = COALESCE(available_stock.so_luong_ton, 0);

SELECT san_pham_id, ten_san_pham, ton_cot_truoc, tong_lo_truoc
FROM stock_013_existing_mismatch
ORDER BY san_pham_id;

DROP TEMPORARY TABLE stock_013_existing_mismatch;
