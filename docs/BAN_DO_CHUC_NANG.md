# Bản đồ chức năng — UC08 Admin xử lý đơn

## Route, middleware, controller và service

| Phương thức và đường dẫn | Middleware | Controller | Service | Bảng CSDL |
|---|---|---|---|---|
| `GET /api/admin/orders` | `AdminMiddleware` — [admin.php:216](../backend/routes/admin.php) | `OrderAdminController::index` — [OrderAdminController.php:20](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::index` — [OrderAdminService.php:34](../backend/app/Services/OrderAdminService.php) | `don_hang`, `nguoi_dung` |
| `GET /api/admin/orders/summary` | `AdminMiddleware` — [admin.php:221](../backend/routes/admin.php) | `OrderAdminController::summary` — [OrderAdminController.php:31](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::summary` — [OrderAdminService.php:261](../backend/app/Services/OrderAdminService.php) | `don_hang` |
| `GET /api/admin/orders/{id}` | `AdminMiddleware` — [admin.php:226](../backend/routes/admin.php) | `OrderAdminController::show` — [OrderAdminController.php:25](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::show` — [OrderAdminService.php:145](../backend/app/Services/OrderAdminService.php) | `don_hang`, `nguoi_dung`, `chi_tiet_don_hang`, `lich_su_don_hang`, `don_hang_lo_hang`, `lo_hang` |
| `PATCH /api/admin/orders/{id}/confirm` | `AdminMiddleware` + CSRF — [admin.php:231](../backend/routes/admin.php) | `OrderAdminController::confirm` — [OrderAdminController.php:36](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::confirm` — [OrderAdminService.php:288](../backend/app/Services/OrderAdminService.php) | `don_hang`, `chi_tiet_don_hang`, `san_pham`, `lo_hang`, `chi_tiet_phieu_nhap`, `phieu_nhap_kho`, `don_hang_lo_hang`, `lich_su_kho`, `lich_su_don_hang` |
| `PATCH /api/admin/orders/{id}/complete` | `AdminMiddleware` + CSRF — [admin.php:236](../backend/routes/admin.php) | `OrderAdminController::complete` — [OrderAdminController.php:43](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::complete` — [OrderAdminService.php:448](../backend/app/Services/OrderAdminService.php) | `don_hang`, `lich_su_don_hang` |
| `PATCH /api/admin/orders/{id}/cancel` | `AdminMiddleware` + CSRF — [admin.php:241](../backend/routes/admin.php) | `OrderAdminController::cancel` — [OrderAdminController.php:50](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::cancel` — [OrderAdminService.php:483](../backend/app/Services/OrderAdminService.php) | `don_hang`, `chi_tiet_don_hang`, `don_hang_lo_hang`, `lo_hang`, `san_pham`, `lich_su_kho`, `lich_su_don_hang` |

## Tự hủy Click & Collect

| Lệnh | Thực thi | Cấu hình/bảng |
|---|---|---|
| `php backend/scripts/auto_cancel_click_collect.php [--dry-run]` | [auto_cancel_click_collect.php:1](../backend/scripts/auto_cancel_click_collect.php) gọi `OrderAdminService::autoCancelOverdue` — [OrderAdminService.php:533](../backend/app/Services/OrderAdminService.php) | `business.php` (`click_collect.auto_cancel_hours`); các bảng `don_hang`, `don_hang_lo_hang`, `lo_hang`, `san_pham`, `lich_su_kho`, `lich_su_don_hang` |

## Bảo mật và toàn vẹn kho

| Biện pháp | Vị trí |
|---|---|
| Admin bắt buộc xác thực đủ OTP và các route ghi kiểm tra CSRF | [admin.php:216](../backend/routes/admin.php), [AdminMiddleware.php](../backend/app/Middleware/AdminMiddleware.php), [CsrfMiddleware.php](../backend/app/Middleware/CsrfMiddleware.php) |
| Truy vấn dữ liệu dùng PDO prepared statements; filter/sort cấu hình qua allowlist | [OrderAdminService.php](../backend/app/Services/OrderAdminService.php) |
| Xác nhận/hủy chạy transaction, khóa đơn/sản phẩm/lô bằng `SELECT ... FOR UPDATE`; chỉ cập nhật tồn với điều kiện đủ số lượng | [OrderAdminService.php:288](../backend/app/Services/OrderAdminService.php), [OrderAdminService.php:483](../backend/app/Services/OrderAdminService.php) |
| Phân bổ theo FEFO, bỏ qua lô đã hết hạn; bảng liên kết dùng để hoàn chính xác khi hủy | [OrderAdminService.php:288](../backend/app/Services/OrderAdminService.php), [OrderAdminService.php:568](../backend/app/Services/OrderAdminService.php), [009_admin_order_processing.sql](../database/migrations/009_admin_order_processing.sql) |
| API lỗi SQL trả thông báo chung, log chỉ ghi loại exception | [OrderAdminController.php:72](../backend/app/Controllers/Admin/OrderAdminController.php) |
| Script tự hủy chỉ chạy CLI, hỗ trợ dry-run và không in chi tiết lỗi CSDL | [auto_cancel_click_collect.php](../backend/scripts/auto_cancel_click_collect.php) |

