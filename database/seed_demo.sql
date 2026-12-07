USE monsmokee;
SET NAMES utf8mb4;

INSERT INTO danh_muc (ten_danh_muc, slug, icon, thu_tu) VALUES
('Nước giải khát', 'nuoc-giai-khat', 'box', 1),
('Mì & thực phẩm khô', 'mi-thuc-pham-kho', 'box', 2),
('Bánh kẹo', 'banh-keo', 'box', 3),
('Sữa – Trứng – Đông lạnh', 'sua-trung-dong-lanh', 'box', 4),
('Gia vị – Dầu ăn', 'gia-vi-dau-an', 'box', 5)
ON DUPLICATE KEY UPDATE
    id = id;

CREATE TEMPORARY TABLE seed_demo_products (
    slug VARCHAR(100) NOT NULL,
    ten_san_pham VARCHAR(150) NOT NULL,
    ten_khong_dau VARCHAR(200) NOT NULL,
    mo_ta VARCHAR(1000) NOT NULL,
    don_vi_tinh VARCHAR(30) NOT NULL,
    gia_ban DECIMAL(12,0) NOT NULL,
    so_luong_ton INT NOT NULL,
    muc_ton_toi_thieu INT NOT NULL
) ENGINE=MEMORY;

INSERT INTO seed_demo_products VALUES
('nuoc-giai-khat', 'Nước suối Aquafina 500ml', 'nuoc suoi aquafina 500ml', 'Nước tinh khiết đóng chai tiện mang theo.', 'chai', 6000, 80, 10),
('nuoc-giai-khat', 'Trà xanh Không Độ 455ml', 'tra xanh khong do 455ml', 'Trà xanh đóng chai, dùng lạnh ngon hơn.', 'chai', 10000, 60, 10),
('nuoc-giai-khat', 'Coca-Cola lon 320ml', 'coca cola lon 320ml', 'Nước giải khát có gas lon 320ml.', 'lon', 12000, 72, 10),
('nuoc-giai-khat', 'Nước cam Twister 350ml', 'nuoc cam twister 350ml', 'Thức uống hương cam đóng chai.', 'chai', 11000, 45, 10),
('mi-thuc-pham-kho', 'Mì Hảo Hảo tôm chua cay 75g', 'mi hao hao tom chua cay 75g', 'Mì ăn liền vị tôm chua cay.', 'gói', 4500, 120, 20),
('mi-thuc-pham-kho', 'Mì Omachi sườn hầm 80g', 'mi omachi suon ham 80g', 'Mì khoai tây ăn liền vị sườn hầm.', 'gói', 8000, 75, 15),
('mi-thuc-pham-kho', 'Phở khô Vifon 400g', 'pho kho vifon 400g', 'Bánh phở khô dùng cho món nước hoặc xào.', 'gói', 22000, 35, 10),
('mi-thuc-pham-kho', 'Miến dong Việt Cường 500g', 'mien dong viet cuong 500g', 'Miến dong khô sợi dai.', 'gói', 42000, 25, 8),
('banh-keo', 'Bánh quy Cosy Marie 300g', 'banh quy cosy marie 300g', 'Bánh quy giòn nhẹ dùng ăn sáng hoặc ăn vặt.', 'gói', 32000, 30, 8),
('banh-keo', 'Bánh Oreo socola 133g', 'banh oreo socola 133g', 'Bánh quy kẹp kem vị socola.', 'gói', 18000, 40, 10),
('banh-keo', 'Snack Oishi tôm cay 90g', 'snack oishi tom cay 90g', 'Snack giòn vị tôm cay.', 'gói', 12000, 50, 10),
('banh-keo', 'Kẹo Alpenliebe dâu 90g', 'keo alpenliebe dau 90g', 'Kẹo mềm vị dâu đóng gói.', 'gói', 15000, 28, 8),
('sua-trung-dong-lanh', 'Sữa tươi Vinamilk 100% 1L', 'sua tuoi vinamilk 100 1l', 'Sữa tươi tiệt trùng hộp 1 lít.', 'hộp', 36000, 36, 10),
('sua-trung-dong-lanh', 'Sữa đặc Ông Thọ 380g', 'sua dac ong tho 380g', 'Sữa đặc có đường hộp 380g.', 'hộp', 30000, 32, 8),
('sua-trung-dong-lanh', 'Trứng gà ta hộp 10 quả', 'trung ga ta hop 10 qua', 'Trứng gà ta đóng hộp 10 quả.', 'hộp', 42000, 20, 6),
('sua-trung-dong-lanh', 'Phô mai lát 100g', 'pho mai lat 100g', 'Phô mai lát dùng ăn sáng hoặc làm bánh.', 'gói', 34000, 18, 5),
('gia-vi-dau-an', 'Dầu ăn Tường An 1L', 'dau an tuong an 1l', 'Dầu thực vật chai 1 lít.', 'chai', 58000, 30, 8),
('gia-vi-dau-an', 'Nước mắm Nam Ngư 500ml', 'nuoc mam nam ngu 500ml', 'Nước mắm dùng nêm nếm hằng ngày.', 'chai', 32000, 34, 8),
('gia-vi-dau-an', 'Đường Biên Hòa 1kg', 'duong bien hoa 1kg', 'Đường tinh luyện túi 1kg.', 'túi', 28000, 25, 8),
('gia-vi-dau-an', 'Tương ớt Chinsu 250g', 'tuong ot chinsu 250g', 'Tương ớt chai 250g.', 'chai', 16000, 40, 10);

INSERT INTO san_pham
    (danh_muc_id, ten_san_pham, ten_khong_dau, mo_ta, hinh_anh, don_vi_tinh,
     gia_ban, so_luong_ton, muc_ton_toi_thieu, trang_thai)
SELECT d.id, demo.ten_san_pham, demo.ten_khong_dau, demo.mo_ta,
       'placeholder-product.svg', demo.don_vi_tinh, demo.gia_ban,
       0, demo.muc_ton_toi_thieu, 1
FROM seed_demo_products demo
JOIN danh_muc d ON d.slug = demo.slug
WHERE NOT EXISTS (
    SELECT 1
    FROM san_pham existing
    WHERE existing.danh_muc_id = d.id
      AND existing.ten_khong_dau = demo.ten_khong_dau
);

INSERT INTO phieu_nhap_kho
    (ma_phieu, admin_id, ngay_nhap, nha_cung_cap, tong_tien_nhap, ghi_chu, trang_thai)
SELECT 'PNSEEDDEMO01', NULL, CURRENT_TIMESTAMP, 'Dữ liệu seed', 0,
       'Tồn đầu kỳ dữ liệu demo', 'HOAN_THANH'
FROM DUAL
WHERE EXISTS (
    SELECT 1
    FROM seed_demo_products demo
    JOIN danh_muc d ON d.slug = demo.slug
    JOIN san_pham s ON s.danh_muc_id = d.id AND s.ten_khong_dau = demo.ten_khong_dau
    WHERE demo.so_luong_ton > 0
      AND NOT EXISTS (SELECT 1 FROM lo_hang b WHERE b.san_pham_id = s.id)
)
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);

SET @seed_demo_receipt_id = (
    SELECT id FROM phieu_nhap_kho WHERE ma_phieu = 'PNSEEDDEMO01'
);

INSERT INTO chi_tiet_phieu_nhap
    (phieu_nhap_id, san_pham_id, so_luong_nhap, gia_nhap,
     ngay_san_xuat, han_su_dung, so_lo)
SELECT @seed_demo_receipt_id, s.id, demo.so_luong_ton, 0,
       DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY),
       DATE_ADD(CURRENT_DATE, INTERVAL 365 DAY),
       CONCAT('DEMO-SEED-', s.id)
FROM seed_demo_products demo
JOIN danh_muc d ON d.slug = demo.slug
JOIN san_pham s ON s.danh_muc_id = d.id AND s.ten_khong_dau = demo.ten_khong_dau
WHERE @seed_demo_receipt_id IS NOT NULL
  AND demo.so_luong_ton > 0
  AND NOT EXISTS (SELECT 1 FROM lo_hang b WHERE b.san_pham_id = s.id)
  AND NOT EXISTS (
      SELECT 1
      FROM chi_tiet_phieu_nhap existing_detail
      WHERE existing_detail.phieu_nhap_id = @seed_demo_receipt_id
        AND existing_detail.san_pham_id = s.id
  );

INSERT INTO lo_hang
    (san_pham_id, chi_tiet_phieu_nhap_id, ngay_san_xuat, han_su_dung,
     so_luong_nhap, so_luong_con)
SELECT d.san_pham_id, d.id, d.ngay_san_xuat, d.han_su_dung,
       d.so_luong_nhap, d.so_luong_nhap
FROM chi_tiet_phieu_nhap d
WHERE d.phieu_nhap_id = @seed_demo_receipt_id
  AND NOT EXISTS (
      SELECT 1 FROM lo_hang b WHERE b.chi_tiet_phieu_nhap_id = d.id
  );

INSERT INTO lich_su_kho
    (san_pham_id, loai_giao_dich, so_luong_thay_doi, ton_sau_giao_dich,
     tham_chieu_loai, tham_chieu_id, ghi_chu)
SELECT d.san_pham_id, 'TON_DAU_KY', d.so_luong_nhap, d.so_luong_nhap,
       'PHIEU_NHAP', d.phieu_nhap_id, 'Tồn đầu kỳ dữ liệu demo'
FROM chi_tiet_phieu_nhap d
WHERE d.phieu_nhap_id = @seed_demo_receipt_id
  AND NOT EXISTS (
      SELECT 1
      FROM lich_su_kho h
      WHERE h.san_pham_id = d.san_pham_id
        AND h.loai_giao_dich IN ('NHAP_KHO', 'TON_DAU_KY')
        AND h.tham_chieu_loai = 'PHIEU_NHAP'
        AND h.tham_chieu_id = d.phieu_nhap_id
  );

UPDATE san_pham s
JOIN danh_muc d ON d.id = s.danh_muc_id
JOIN seed_demo_products demo ON demo.slug = d.slug
    AND demo.ten_khong_dau = s.ten_khong_dau
LEFT JOIN (
    SELECT b.san_pham_id, SUM(b.so_luong_con) AS so_luong_ton
    FROM lo_hang b
    WHERE b.so_luong_con > 0
      AND (b.han_su_dung IS NULL OR b.han_su_dung >= CURRENT_DATE)
    GROUP BY b.san_pham_id
) stock ON stock.san_pham_id = s.id
SET s.so_luong_ton = COALESCE(stock.so_luong_ton, 0);

DROP TEMPORARY TABLE seed_demo_products;
