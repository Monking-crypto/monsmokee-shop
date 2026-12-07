SET @opening_stock_type_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'lich_su_kho'
    AND COLUMN_NAME = 'loai_giao_dich'
    AND COLUMN_TYPE LIKE '%TON_DAU_KY%'
);
SET @opening_stock_type_sql = IF(
  @opening_stock_type_exists = 0,
  'ALTER TABLE lich_su_kho MODIFY COLUMN loai_giao_dich ENUM(''NHAP_KHO'',''BAN_HANG'',''HUY_DON'',''DIEU_CHINH'',''TON_DAU_KY'') NOT NULL',
  'SET @opening_stock_type_noop = 1'
);
PREPARE opening_stock_type_stmt FROM @opening_stock_type_sql;
EXECUTE opening_stock_type_stmt;
DEALLOCATE PREPARE opening_stock_type_stmt;

UPDATE lich_su_kho h
JOIN phieu_nhap_kho p
  ON h.tham_chieu_loai = 'PHIEU_NHAP'
 AND h.tham_chieu_id = p.id
SET h.loai_giao_dich = 'TON_DAU_KY'
WHERE h.loai_giao_dich = 'NHAP_KHO'
  AND (
      p.ma_phieu = 'PNOPEN013'
      OR p.ghi_chu = 'Nhập tồn ban đầu khi tạo sản phẩm'
  );
