# Bản đồ chức năng — UC05 Customer orders/reviews và UC08 Admin orders

## UC05 — Đơn hàng Customer

| Phương thức và đường dẫn | Middleware | Controller | Service | Bảng CSDL |
|---|---|---|---|---|
| `GET /api/orders` | `RoleMiddleware(Customer)` — [customer.php:139](../backend/routes/customer.php#L139) | `CustomerOrderController::index` — [CustomerOrderController.php:20](../backend/app/Controllers/Customer/CustomerOrderController.php#L20) | `CustomerOrderService::index` — [CustomerOrderService.php:29](../backend/app/Services/CustomerOrderService.php#L29) | `don_hang`, `lich_su_don_hang`, `nguoi_dung`, `vai_tro` |
| `GET /api/orders/{id}` | `RoleMiddleware(Customer)` — [customer.php:140](../backend/routes/customer.php#L140) | `CustomerOrderController::show` — [CustomerOrderController.php:28](../backend/app/Controllers/Customer/CustomerOrderController.php#L28) | `CustomerOrderService::show` — [CustomerOrderService.php:89](../backend/app/Services/Customer/CustomerOrderService.php#L89) | `don_hang`, `chi_tiet_don_hang`, `lich_su_don_hang`, `nguoi_dung`, `vai_tro` |
| `PATCH /api/orders/{id}/cancel` | `RoleMiddleware(Customer)` + CSRF — [customer.php:141](../backend/routes/customer.php#L141) | `CustomerOrderController::cancel` — [CustomerOrderController.php:39](../backend/app/Controllers/Customer/CustomerOrderController.php#L39) | `CustomerOrderService::cancel` — [CustomerOrderService.php:178](../backend/app/Services/CustomerOrderService.php#L178) | `don_hang`, `lich_su_don_hang` |

## UC05 — Đánh giá sản phẩm và kiểm duyệt

| Phương thức và đường dẫn | Middleware | Controller | Service | Bảng CSDL |
|---|---|---|---|---|
| `GET /api/products/{id}/reviews` | Công khai — [customer.php:146](../backend/routes/customer.php#L146) | `ReviewController::index` — [ReviewController.php:20](../backend/app/Controllers/Customer/ReviewController.php#L20) | `ReviewService::publicIndex` — [ReviewService.php:36](../backend/app/Services/ReviewService.php#L36) | `san_pham`, `danh_muc`, `danh_gia`, `nguoi_dung` |
| `POST /api/products/{id}/reviews` | `RoleMiddleware(Customer)` + CSRF — [customer.php:148](../backend/routes/customer.php#L148) | `ReviewController::create` — [ReviewController.php:31](../backend/app/Controllers/Customer/ReviewController.php#L31) | `ReviewService::create` — [ReviewService.php:98](../backend/app/Services/ReviewService.php#L98) | `nguoi_dung`, `rate_limit`, `don_hang`, `chi_tiet_don_hang`, `danh_gia` |
| `PUT /api/products/{id}/reviews/me` | `RoleMiddleware(Customer)` + CSRF — [customer.php:153](../backend/routes/customer.php#L153) | `ReviewController::updateMine` — [ReviewController.php:44](../backend/app/Controllers/Customer/ReviewController.php#L44) | `ReviewService::updateMine` — [ReviewService.php:150](../backend/app/Services/ReviewService.php#L150) | `danh_gia` |
| `DELETE /api/products/{id}/reviews/me` | `RoleMiddleware(Customer)` + CSRF — [customer.php:158](../backend/routes/customer.php#L158) | `ReviewController::deleteMine` — [ReviewController.php:56](../backend/app/Controllers/Customer/ReviewController.php#L56) | `ReviewService::deleteMine` — [ReviewService.php:162](../backend/app/Services/ReviewService.php#L162) | `danh_gia` |
| `GET /api/admin/reviews` | `AdminMiddleware` — [admin.php:254](../backend/routes/admin.php#L254) | `ReviewAdminController::index` — [ReviewAdminController.php:19](../backend/app/Controllers/Admin/ReviewAdminController.php#L19) | `ReviewService::adminIndex` — [ReviewService.php:174](../backend/app/Services/ReviewService.php#L174) | `danh_gia`, `san_pham`, `nguoi_dung`, `don_hang` |
| `PATCH /api/admin/reviews/{id}/visibility` | `AdminMiddleware` + CSRF — [admin.php:259](../backend/routes/admin.php#L259) | `ReviewAdminController::setVisibility` — [ReviewAdminController.php:27](../backend/app/Controllers/Admin/ReviewAdminController.php#L27) | `ReviewService::setVisibility` — [ReviewService.php:245](../backend/app/Services/ReviewService.php#L245) | `danh_gia` |
| `DELETE /api/admin/reviews/{id}` | `AdminMiddleware` + CSRF — [admin.php:264](../backend/routes/admin.php#L264) | `ReviewAdminController::delete` — [ReviewAdminController.php:38](../backend/app/Controllers/Admin/ReviewAdminController.php#L38) | `ReviewService::deleteAdmin` — [ReviewService.php:267](../backend/app/Services/ReviewService.php#L267) | `danh_gia` |

`danh_gia` đã tồn tại trong schema trước bước này; [migration 010](../database/migrations/010_product_reviews.sql) thêm cờ hiển thị/thời điểm cập nhật và thay unique key bằng `(user_id, san_pham_id)`.

## UC08 — Admin xử lý đơn

## Route, middleware, controller và service

| Phương thức và đường dẫn | Middleware | Controller | Service | Bảng CSDL |
|---|---|---|---|---|
| `GET /api/admin/orders` | `AdminMiddleware` — [admin.php:216](../backend/routes/admin.php) | `OrderAdminController::index` — [OrderAdminController.php:20](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::index` — [OrderAdminService.php:34](../backend/app/Services/OrderAdminService.php) | `don_hang`, `nguoi_dung` |
| `GET /api/admin/orders/summary` | `AdminMiddleware` — [admin.php:221](../backend/routes/admin.php) | `OrderAdminController::summary` — [OrderAdminController.php:31](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::summary` — [OrderAdminService.php:261](../backend/app/Services/OrderAdminService.php) | `don_hang` |
| `GET /api/admin/orders/{id}` | `AdminMiddleware` — [admin.php:226](../backend/routes/admin.php) | `OrderAdminController::show` — [OrderAdminController.php:25](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::show` — [OrderAdminService.php:145](../backend/app/Services/OrderAdminService.php) | `don_hang`, `nguoi_dung`, `chi_tiet_don_hang`, `lich_su_don_hang`, `don_hang_lo_hang`, `lo_hang` |
| `PATCH /api/admin/orders/{id}/confirm` | `AdminMiddleware` + CSRF — [admin.php:231](../backend/routes/admin.php) | `OrderAdminController::confirm` — [OrderAdminController.php:36](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::confirm` — [OrderAdminService.php:289](../backend/app/Services/OrderAdminService.php) | `don_hang`, `chi_tiet_don_hang`, `san_pham`, `lo_hang`, `chi_tiet_phieu_nhap`, `phieu_nhap_kho`, `don_hang_lo_hang`, `lich_su_kho`, `lich_su_don_hang` |
| `PATCH /api/admin/orders/{id}/delivery-window` | `AdminMiddleware` + CSRF — [admin.php](../backend/routes/admin.php) | `OrderAdminController::updateDeliveryWindow` — [OrderAdminController.php](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::updateDeliveryWindow` — [OrderAdminService.php](../backend/app/Services/OrderAdminService.php) | `don_hang`, `lich_su_don_hang` |
| `PATCH /api/admin/orders/{id}/complete` | `AdminMiddleware` + CSRF — [admin.php:236](../backend/routes/admin.php) | `OrderAdminController::complete` — [OrderAdminController.php:43](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::complete` — [OrderAdminService.php:448](../backend/app/Services/OrderAdminService.php) | `don_hang`, `lich_su_don_hang` |
| `PATCH /api/admin/orders/{id}/cancel` | `AdminMiddleware` + CSRF — [admin.php:241](../backend/routes/admin.php) | `OrderAdminController::cancel` — [OrderAdminController.php:50](../backend/app/Controllers/Admin/OrderAdminController.php) | `OrderAdminService::cancel` — [OrderAdminService.php:483](../backend/app/Services/OrderAdminService.php) | `don_hang`, `chi_tiet_don_hang`, `don_hang_lo_hang`, `lo_hang`, `san_pham`, `lich_su_kho`, `lich_su_don_hang` |

## Tự hủy Click & Collect

| Lệnh | Thực thi | Cấu hình/bảng |
|---|---|---|
| `php backend/scripts/auto_cancel_click_collect.php [--dry-run]` | [auto_cancel_click_collect.php:1](../backend/scripts/auto_cancel_click_collect.php) gọi `OrderAdminService::autoCancelOverdue` — [OrderAdminService.php:533](../backend/app/Services/OrderAdminService.php) | `business.php` (`click_collect.auto_cancel_hours`, `order_notifications.automatic_cancelled`); các bảng `don_hang`, `don_hang_lo_hang`, `lo_hang`, `san_pham`, `lich_su_kho`, `lich_su_don_hang` |

## Bảo mật, quyền sở hữu và toàn vẹn dữ liệu

| Biện pháp | Vị trí |
|---|---|
| Admin bắt buộc xác thực đủ OTP và các route ghi kiểm tra CSRF | [admin.php:216](../backend/routes/admin.php), [AdminMiddleware.php](../backend/app/Middleware/AdminMiddleware.php), [CsrfMiddleware.php](../backend/app/Middleware/CsrfMiddleware.php) |
| Truy vấn dữ liệu dùng PDO prepared statements; filter/sort cấu hình qua allowlist | [OrderAdminService.php](../backend/app/Services/OrderAdminService.php) |
| Xác nhận/hủy chạy transaction, khóa đơn/sản phẩm/lô bằng `SELECT ... FOR UPDATE`; chỉ cập nhật tồn với điều kiện đủ số lượng | [OrderAdminService.php:288](../backend/app/Services/OrderAdminService.php), [OrderAdminService.php:483](../backend/app/Services/OrderAdminService.php) |
| Phân bổ theo FEFO, bỏ qua lô đã hết hạn; bảng liên kết dùng để hoàn chính xác khi hủy | [OrderAdminService.php:288](../backend/app/Services/OrderAdminService.php), [OrderAdminService.php:568](../backend/app/Services/OrderAdminService.php), [009_admin_order_processing.sql](../database/migrations/009_admin_order_processing.sql) |
| API lỗi SQL trả thông báo chung, log chỉ ghi loại exception | [OrderAdminController.php:72](../backend/app/Controllers/Admin/OrderAdminController.php) |
| Script tự hủy chỉ chạy CLI, hỗ trợ dry-run và không in chi tiết lỗi CSDL | [auto_cancel_click_collect.php](../backend/scripts/auto_cancel_click_collect.php) |
| Customer API chỉ trả lý do/thời điểm/loại người hủy và lịch sử ghi chú; loại người hủy chỉ là `KHACH`, `CUA_HANG`, `HE_THONG`, không trả ID/tên Admin | [CustomerOrderService.php:143](../backend/app/Services/CustomerOrderService.php#L143), [CustomerOrderService.php:317](../backend/app/Services/CustomerOrderService.php#L317) |
| Email hủy/xác nhận được lập lịch sau response sau khi service commit; mail lỗi chỉ log event và loại exception; cron gửi sau từng đơn commit | [CustomerOrderController.php:45](../backend/app/Controllers/Customer/CustomerOrderController.php#L45), [OrderAdminController.php:40](../backend/app/Controllers/Admin/OrderAdminController.php#L40), [OrderNotificationService.php:34](../backend/app/Services/OrderNotificationService.php#L34), [auto_cancel_click_collect.php:46](../backend/scripts/auto_cancel_click_collect.php#L46) |
| Route đơn Customer yêu cầu đúng vai trò; truy vấn danh sách/chi tiết/cancel đều gắn `user_id`, đơn khác trả cùng `ORDER_NOT_FOUND` | [customer.php:139](../backend/routes/customer.php#L139), [CustomerOrderService.php:29](../backend/app/Services/CustomerOrderService.php#L29), [CustomerOrderService.php:89](../backend/app/Services/CustomerOrderService.php#L89) |
| Hủy Customer khóa dòng đơn `FOR UPDATE`, chỉ đổi `CHO_XU_LY` chưa trừ kho, ghi lịch sử cùng transaction | [CustomerOrderService.php:178](../backend/app/Services/CustomerOrderService.php#L178) |
| Route ghi review Customer yêu cầu role + CSRF; review Admin yêu cầu AdminMiddleware + CSRF | [customer.php:148](../backend/routes/customer.php#L148), [admin.php:259](../backend/routes/admin.php#L259), [CsrfMiddleware.php](../backend/app/Middleware/CsrfMiddleware.php), [AdminMiddleware.php](../backend/app/Middleware/AdminMiddleware.php) |
| Chỉ đơn `THANH_CONG` mới đủ điều kiện đánh giá; tạo review rate limit theo user; DB unique một review/user/sản phẩm | [ReviewService.php:98](../backend/app/Services/ReviewService.php#L98), [ReviewService.php:277](../backend/app/Services/ReviewService.php#L277), [010_product_reviews.sql](../database/migrations/010_product_reviews.sql) |
| Public review chỉ lọc trạng thái hiển thị, chỉ trả tên che và thống kê review hiện; không chọn email/SĐT | [ReviewService.php:36](../backend/app/Services/ReviewService.php#L36), [ReviewService.php:472](../backend/app/Services/ReviewService.php#L472) |

## UC11 — Dashboard và thống kê Admin (Bước 19)

Tất cả API dưới đây là GET chỉ đọc, dùng `AdminMiddleware` (bao gồm xác thực OTP), không cần CSRF. Múi giờ thống kê là `Asia/Ho_Chi_Minh`; doanh thu chỉ lấy đơn `THANH_CONG` theo ngày hoàn tất.

| Phương thức và đường dẫn | Middleware | Controller | Service | Bảng CSDL |
|---|---|---|---|---|
| `GET /api/admin/dashboard` | `AdminMiddleware` — [admin.php:235](../backend/routes/admin.php#L235) | `DashboardController::index` — [DashboardController.php:19](../backend/app/Controllers/Admin/DashboardController.php#L19) | `AdminStatisticsService::dashboard` — [AdminStatisticsService.php:28](../backend/app/Services/AdminStatisticsService.php#L28) | `don_hang`, `nguoi_dung`, `vai_tro`, `san_pham`, `lo_hang`, `chi_tiet_phieu_nhap`, `phieu_nhap_kho`, `chi_tiet_don_hang`, `khuyen_mai` |
| `GET /api/admin/statistics/revenue` | `AdminMiddleware` — [admin.php:240](../backend/routes/admin.php#L240) | `StatisticsController::revenue` — [StatisticsController.php:19](../backend/app/Controllers/Admin/StatisticsController.php#L19) | `AdminStatisticsService::revenue` — [AdminStatisticsService.php:91](../backend/app/Services/AdminStatisticsService.php#L91) | `don_hang` |
| `GET /api/admin/statistics/top-products` | `AdminMiddleware` — [admin.php:245](../backend/routes/admin.php#L245) | `StatisticsController::topProducts` — [StatisticsController.php:27](../backend/app/Controllers/Admin/StatisticsController.php#L27) | `AdminStatisticsService::topProducts` — [AdminStatisticsService.php:109](../backend/app/Services/AdminStatisticsService.php#L109) | `don_hang`, `chi_tiet_don_hang`, `san_pham` |
| `GET /api/admin/statistics/orders` | `AdminMiddleware` — [admin.php:250](../backend/routes/admin.php#L250) | `StatisticsController::orders` — [StatisticsController.php:35](../backend/app/Controllers/Admin/StatisticsController.php#L35) | `AdminStatisticsService::orders` — [AdminStatisticsService.php:132](../backend/app/Services/AdminStatisticsService.php#L132) | `don_hang` |
| `GET /api/admin/statistics/inventory` | `AdminMiddleware` — [admin.php:255](../backend/routes/admin.php#L255) | `StatisticsController::inventory` — [StatisticsController.php:43](../backend/app/Controllers/Admin/StatisticsController.php#L43) | `AdminStatisticsService::inventory` — [AdminStatisticsService.php:190](../backend/app/Services/AdminStatisticsService.php#L190) | `san_pham`, `lo_hang`, `chi_tiet_phieu_nhap`, `phieu_nhap_kho` |
| `GET /api/admin/statistics/customers` | `AdminMiddleware` — [admin.php:260](../backend/routes/admin.php#L260) | `StatisticsController::customers` — [StatisticsController.php:51](../backend/app/Controllers/Admin/StatisticsController.php#L51) | `AdminStatisticsService::customers` — [AdminStatisticsService.php:245](../backend/app/Services/AdminStatisticsService.php#L245) | `nguoi_dung`, `vai_tro`, `don_hang` |

| Bảo đảm và quy tắc | Vị trí |
|---|---|
| Chỉ Admin đã xác thực OTP truy cập; mọi route báo cáo là GET, không có tác dụng phụ | [admin.php:60](../backend/routes/admin.php#L60), [admin.php:235](../backend/routes/admin.php#L235), [AdminMiddleware.php](../backend/app/Middleware/AdminMiddleware.php) |
| SQL dùng prepared statements; filter sort/limit được validate/allowlist; lỗi truy vấn chỉ log loại exception và trả lỗi chung | [AdminStatisticsService.php](../backend/app/Services/AdminStatisticsService.php), [StatisticsController.php:61](../backend/app/Controllers/Admin/StatisticsController.php#L61) |
| Ngày dùng múi giờ cấu hình +07, khoảng inclusive 366 ngày, truy vấn nửa mở; lỗi tham số trả 422 theo trường | [AdminStatisticsService.php:685](../backend/app/Services/AdminStatisticsService.php#L685), [AdminStatisticsService.php:742](../backend/app/Services/AdminStatisticsService.php#L742) |
| Doanh thu chỉ tính đơn `THANH_CONG` theo `ngay_hoan_thanh`; tiền hàng sau giảm tách khỏi tổng thanh toán gồm phí ship | [AdminStatisticsService.php:315](../backend/app/Services/AdminStatisticsService.php#L315), [AdminStatisticsService.php:387](../backend/app/Services/AdminStatisticsService.php#L387) |
| Ngưỡng tồn thấp lấy từ `muc_ton_toi_thieu` (mặc định khi tạo sản phẩm trong business config); hạn lô lọc theo tồn và trạng thái phiếu nhập hợp lệ | [AdminStatisticsService.php:190](../backend/app/Services/AdminStatisticsService.php#L190), [AdminStatisticsService.php:474](../backend/app/Services/AdminStatisticsService.php#L474), [AdminStatisticsService.php:524](../backend/app/Services/AdminStatisticsService.php#L524), [business.php](../backend/config/business.php) |
| Index phục vụ ngày hoàn tất, ngày tạo đơn, khách mới và dòng hàng; migration 011 kiểm tra trước khi thêm | [011_admin_statistics_indexes.sql](../database/migrations/011_admin_statistics_indexes.sql), [schema.sql](../database/schema.sql) |

## UC10 — Quản lý khách hàng Admin (Bước 20)

| Phương thức và đường dẫn | Middleware | Controller | Service | Bảng CSDL |
|---|---|---|---|---|
| `GET /api/admin/customers` | `AdminMiddleware` — [admin.php:269](../backend/routes/admin.php#L269) | `CustomerAdminController::index` — [CustomerAdminController.php:20](../backend/app/Controllers/Admin/CustomerAdminController.php#L20) | `CustomerAdminService::index` — [CustomerAdminService.php:35](../backend/app/Services/CustomerAdminService.php#L35) | `nguoi_dung`, `vai_tro`, `don_hang` |
| `GET /api/admin/customers/{id}` | `AdminMiddleware` — [admin.php:274](../backend/routes/admin.php#L274) | `CustomerAdminController::show` — [CustomerAdminController.php:28](../backend/app/Controllers/Admin/CustomerAdminController.php#L28) | `CustomerAdminService::show` — [CustomerAdminService.php:132](../backend/app/Services/CustomerAdminService.php#L132) | `nguoi_dung`, `vai_tro`, `don_hang`, `danh_gia` |
| `PATCH /api/admin/customers/{id}/lock` | `AdminMiddleware` + CSRF — [admin.php:279](../backend/routes/admin.php#L279) | `CustomerAdminController::lock` — [CustomerAdminController.php:36](../backend/app/Controllers/Admin/CustomerAdminController.php#L36) | `CustomerAdminService::lock` — [CustomerAdminService.php:219](../backend/app/Services/CustomerAdminService.php#L219) | `nguoi_dung` |
| `PATCH /api/admin/customers/{id}/unlock` | `AdminMiddleware` + CSRF — [admin.php:284](../backend/routes/admin.php#L284) | `CustomerAdminController::unlock` — [CustomerAdminController.php:63](../backend/app/Controllers/Admin/CustomerAdminController.php#L63) | `CustomerAdminService::unlock` — [CustomerAdminService.php:261](../backend/app/Services/CustomerAdminService.php#L261) | `nguoi_dung` |

| Bảo đảm | Vị trí |
|---|---|
| Danh sách/chi tiết chỉ chọn hồ sơ khách; thống kê gom nhóm, chi tiêu chỉ cộng `THANH_CONG` | [CustomerAdminService.php:35](../backend/app/Services/CustomerAdminService.php#L35), [CustomerAdminService.php:132](../backend/app/Services/CustomerAdminService.php#L132) |
| Filter/sort dùng allowlist và prepared statements; Admin ID hoặc ID không tồn tại cùng trả `CUSTOMER_NOT_FOUND` | [CustomerAdminService.php:35](../backend/app/Services/CustomerAdminService.php#L35), [CustomerAdminController.php:91](../backend/app/Controllers/Admin/CustomerAdminController.php#L91) |
| Khóa/mở khóa dùng transaction và `SELECT ... FOR UPDATE`; audit chỉ ghi hành động cùng ID, không ghi lý do hay hồ sơ khách | [CustomerAdminService.php:219](../backend/app/Services/CustomerAdminService.php#L219), [CustomerAdminService.php:261](../backend/app/Services/CustomerAdminService.php#L261), [CustomerAdminController.php:106](../backend/app/Controllers/Admin/CustomerAdminController.php#L106) |
| Login sai mật khẩu giữ lỗi chung; khách khóa trả `403 ACCOUNT_LOCKED`; middleware kiểm tra trạng thái CSDL và hủy phiên ở request bảo vệ kế tiếp | [UnifiedLoginService.php:113](../backend/app/Services/UnifiedLoginService.php#L113), [AuthController.php:668](../backend/app/Controllers/Customer/AuthController.php#L668), [AuthMiddleware.php:27](../backend/app/Middleware/AuthMiddleware.php#L27), [RoleMiddleware.php:16](../backend/app/Middleware/RoleMiddleware.php#L16) |
| Migration 012 kiểm tra từng cột trước khi thêm; schema đồng bộ metadata khóa/mở khóa | [012_admin_customer_lock.sql:1](../database/migrations/012_admin_customer_lock.sql#L1), [schema.sql:21](../database/schema.sql#L21) |

## Bước 22 — Nguồn tồn kho theo lô

| Luồng | Thành phần và invariant |
|---|---|
| Công thức tồn bán được | `StockQuery::availableLotConditions`, `availableJoin`, `quantities` và `quantity` tính tổng lô còn số lượng, còn hạn theo ngày Việt Nam, thuộc phiếu nhập `HOAN_THANH` — [StockQuery.php:12](../backend/app/Services/StockQuery.php#L12), [StockQuery.php:29](../backend/app/Services/StockQuery.php#L29), [StockQuery.php:39](../backend/app/Services/StockQuery.php#L39). |
| Danh mục sản phẩm công khai | Danh sách, chi tiết, tìm kiếm, gợi ý và mua kèm dùng truy vấn gộp tồn lô, không đọc cột tồn sản phẩm — [ProductController.php:30](../backend/app/Controllers/Customer/ProductController.php#L30), [ProductController.php:238](../backend/app/Controllers/Customer/ProductController.php#L238), [ProductController.php:270](../backend/app/Controllers/Customer/ProductController.php#L270). |
| Giỏ hàng và checkout | `CartService` trả tồn khả dụng; `CheckoutService` dùng cùng phép tính khi preview và tạo đơn — [CartService.php:21](../backend/app/Services/CartService.php#L21), [CheckoutService.php:22](../backend/app/Services/CheckoutService.php#L22), [CheckoutService.php:53](../backend/app/Services/CheckoutService.php#L53). |
| Nhập, hủy phiếu và điều chỉnh | Chạy trong transaction, khóa sản phẩm/lô; cập nhật lô rồi đồng bộ `san_pham.so_luong_ton` như bản sao và ghi `lich_su_kho` — [StockAdminController.php:26](../backend/app/Controllers/Admin/StockAdminController.php#L26), [StockAdminController.php:326](../backend/app/Controllers/Admin/StockAdminController.php#L326), [StockAdminController.php:633](../backend/app/Controllers/Admin/StockAdminController.php#L633), [StockQuery.php:70](../backend/app/Services/StockQuery.php#L70). |
| Xác nhận/hủy đơn và thống kê | Xác nhận trừ FEFO, hủy hoàn đúng các lô đã liên kết; cảnh báo tồn thấp, dashboard và thống kê tồn dùng tồn khả dụng. Lô hết hạn vẫn nằm trong báo cáo lô riêng — [OrderAdminService.php:288](../backend/app/Services/OrderAdminService.php#L288), [OrderAdminService.php:483](../backend/app/Services/OrderAdminService.php#L483), [AdminStatisticsService.php:190](../backend/app/Services/AdminStatisticsService.php#L190), [StockAdminController.php:609](../backend/app/Controllers/Admin/StockAdminController.php#L609). |
| Migration và seed | Migration 013 tạo tồn đầu kỳ cho sản phẩm chưa có lô, chỉ đồng bộ cột bản sao với sản phẩm đã có lô và trả báo cáo mismatch; seed tạo phiếu/lô/lịch sử cho tồn mẫu — [013_batch_stock_source.sql](../database/migrations/013_batch_stock_source.sql), [seed.sql](../database/seed.sql), [seed_demo.sql](../database/seed_demo.sql). |
| Kiểm thử | Helper tồn chung, lô hết hạn/phiếu chưa hoàn thành và stale shadow: `backend/tests/stock_consistency_test.php`; giỏ/preview/đặt đơn/FEFO/hoàn kho: `cart_test.php`, `checkout_service_test.php`, `admin_orders_test.php`; nhập/điều chỉnh: `inventory_product_features_test.php`. |

Lịch sử kho biểu diễn biến động đã ghi, còn tồn bán được là ảnh chụp hiện thời của các lô hợp lệ. Vì vậy tổng số lượng biến động lịch sử không nhất thiết bằng tồn bán được nếu còn lô hết hạn hoặc phiếu nhập bị hủy; số tồn khả dụng hiện tại không được suy ra từ tổng lịch sử.

## Bước 24 — Tồn kho Admin và tồn đầu kỳ

| Luồng | Thành phần và invariant |
|---|---|
| Danh sách/chi tiết Admin | `so_luong_ton` giữ tương thích nhưng bằng tồn khả dụng; các field mới là `so_luong_kha_dung`, `so_luong_het_han`, `so_lo`. Cùng `StockQuery` như phía khách/FEFO — [ProductAdminController.php:100](../backend/app/Controllers/Admin/ProductAdminController.php#L100), [StockQuery.php:39](../backend/app/Services/StockQuery.php#L39). |
| Tạo sản phẩm có tồn ban đầu | Tồn dương bắt buộc ngày sản xuất và hạn sử dụng; sản phẩm, phiếu nhập, chi tiết, lô, lịch sử và cột tồn bản sao cùng transaction. Tồn bằng 0/bỏ qua không tạo lô — [ProductAdminController.php:202](../backend/app/Controllers/Admin/ProductAdminController.php#L202), [ProductAdminController.php:864](../backend/app/Controllers/Admin/ProductAdminController.php#L864). |
| Sửa sản phẩm | Request có `so_luong_ton` trả `422` hướng dẫn dùng Nhập kho hoặc Điều chỉnh tồn — [ProductAdminController.php:632](../backend/app/Controllers/Admin/ProductAdminController.php#L632). |
| Kiểm tra lệch | Chạy `php backend/scripts/stock_audit.php` hoặc `php backend/scripts/stock_audit.php --json`; CLI chỉ đọc, báo tồn cột lệch, tồn cột dương không có lô, sản phẩm chỉ còn lô hết hạn cùng gợi ý — [stock_audit.php](../backend/scripts/stock_audit.php), [StockAuditService.php](../backend/app/Services/StockAuditService.php). |

