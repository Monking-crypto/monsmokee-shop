USE monsmokee;
SET NAMES utf8mb4;

-- Khoảng cách và trạng thái theo bảng khu vực được cung cấp.
-- Cần chạy migration 006 trước để có ràng buộc unique địa chỉ.
INSERT INTO khu_vuc_giao_hang
  (tinh, quan_huyen, phuong_xa, khoang_cach_km, ho_tro)
VALUES
  ('Quảng Bình', 'TP. Đồng Hới', 'Phường Phú Hải', 0.0, 1),
  ('Quảng Bình', 'TP. Đồng Hới', 'Phường Đồng Sơn', 13.0, 0),
  ('Quảng Bình', 'TP. Đồng Hới', 'Phường Đức Ninh Đông', 5.0, 1),
  ('Quảng Bình', 'TP. Đồng Hới', 'Phường Hải Thành', 5.2, 1),
  ('Quảng Bình', 'TP. Đồng Hới', 'Phường Nam Lý', 4.8, 1),
  ('Quảng Bình', 'TP. Đồng Hới', 'Phường Đồng Phú', 4.8, 1),
  ('Quảng Bình', 'TP. Đồng Hới', 'Phường Đồng Mỹ', 4.0, 1),
  ('Quảng Bình', 'TP. Đồng Hới', 'Phường Đồng Hải', 3.0, 1),
  ('Quảng Bình', 'TP. Đồng Hới', 'Phường Bắc Lý', 7.0, 0),
  ('Quảng Bình', 'TP. Đồng Hới', 'Phường Bảo Ninh', 5.8, 1)
ON DUPLICATE KEY UPDATE
  khoang_cach_km = VALUES(khoang_cach_km),
  ho_tro = VALUES(ho_tro);
