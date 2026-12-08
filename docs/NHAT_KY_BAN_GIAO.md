# Nhật ký bàn giao frontend

## 2026-12-03 — Đồng bộ hợp đồng API và chuẩn hóa adapter frontend

### Nguồn xác minh và quy ước chung

- Đã merge `origin/main` vào nhánh `Frontend`; không có xung đột. Commit backend mới nhất được xem: `78251ac` (đồng bộ tồn khả dụng theo lô hợp lệ).
- Endpoint dưới đây chỉ được tính là có thật khi đã đăng ký trong [`backend/routes/customer.php`](../backend/routes/customer.php) hoặc [`backend/routes/admin.php`](../backend/routes/admin.php). Payload/response đối chiếu controller/service tương ứng; chi tiết từng mã lỗi và ví dụ được giữ tại [`docs/API.md`](./API.md).
- Envelope response: `{success, message, data, errors}`. GET không ghi không cần CSRF; request ghi cần cookie session và `X-CSRF-Token` lấy từ `GET /api/csrf`, ngoại trừ logout idempotent không session. Mọi request frontend gửi `credentials: 'include'`.
- Quyền: **Public** không yêu cầu đăng nhập; **Customer** yêu cầu session Customer; **Admin** yêu cầu session Admin đã xác thực OTP. Request ghi Customer/Admin đồng thời cần CSRF.
- Lỗi phổ biến theo route: `401` phiên/quyền đăng nhập; `403` vai trò, OTP hoặc CSRF; `404` tài nguyên không tồn tại/không thuộc khách; `409` trùng dữ liệu/chuyển trạng thái/tổng đơn đổi; `422` validation; `429` giới hạn hoặc cooldown (đọc `errors.retry_after`); `500` lỗi chung, không có chi tiết SQL.

### Sổ route đã đăng ký

| Phương thức + endpoint | Quyền / CSRF | Request | Response thành công và lỗi chính |
|---|---|---|---|
| `GET /api/csrf` | Public / không | Không body | `200 data.csrf_token`; `500`. |
| `GET /api/categories` | Public / không | Không body | `200 data.categories[]` (`id`, `ten_danh_muc`, `slug`, `icon`, `thu_tu`); `500`. |
| `GET /api/products` | Public / không | Query `page`, `per_page`, `q`, `category_id`, `sort`, `min_price`, `max_price`, `near_expiry`, dev-only `now` | `200 data.products[]`, `data.pagination` (`page`, `per_page`, `total`, `has_more`); sản phẩm có giá nguyên VND, ảnh thẻ, danh mục và `con_hang`; chỉ `CAN_HAN` có hạn dùng. `422`, `500`. |
| `GET /api/products/{id}` | Public / không | ID dương | `200 data.product`; `404`, `422` (dev-only `now`), `500`. |
| `GET /api/products/{id}/suggestions` | Public / không | ID; dev-only `now` | `200 data.product_id`, `data.suggestions[]`; `404`, `422`, `500`. |
| `GET /api/promotions/active` | Public / không | Dev-only `now` | `200 data.promotions[]` kèm `products[]`; `422`, `500`. |
| `GET /api/shipping/areas` | Public / không | Query tùy chọn `tinh`, `quan_huyen` | `200 data.areas[]` (`id`, tỉnh/quận/phường, `khoang_cach_km`); `500`. |
| `POST /api/shipping/quote` | Public / CSRF | `khu_vuc_id` integer dương, `tien_hang_sau_giam` integer không âm | `200` phí, miễn phí, COD, khoảng cách, giao được; `403`, `422`, `500`. |
| `GET /api/store-info` | Public / không | Không body | `200` các trường cửa hàng trực tiếp trong `data`, gồm khung giờ Click & Collect; `500`. |
| `GET /api/cart` | Guest/Customer / không | Dev-only `now` | `200 data.items[]`, `data.summary` (`tam_tinh`, `so_tien_duoc_giam`, `tong_tien_hang`); giá do server tính. `422`, `500`; Admin đã xác thực không dùng giỏ Customer. |
| `POST /api/cart/items` | Guest/Customer / CSRF | Chỉ `san_pham_id`, `so_luong` (JSON integer dương) | `200 data:null`; `403`, `422`, `500`. |
| `PATCH /api/cart/items/{san_pham_id}` | Guest/Customer / CSRF | Chỉ `so_luong` integer dương | `200 data:null`; `403`, `422`, `500`. |
| `DELETE /api/cart/items/{san_pham_id}` | Guest/Customer / CSRF | ID trên path, không body | `200 data:null`; `403`, `422`, `500`. |
| `DELETE /api/cart` | Guest/Customer / CSRF | Không body | `200 data:null`; `403`, `500`. |
| `POST /api/checkout/preview` | Customer / CSRF | `hinh_thuc_nhan`; giao hàng thêm `khu_vuc_id` | `200 data.items[]`, `data.summary`, `data.giao_hang`, `data.phuong_thuc_thanh_toan_kha_dung`; `401`, `403`, `422`, `500`. |
| `POST /api/orders` | Customer / CSRF | Nhận hàng: `hinh_thuc_nhan`, `ten_nguoi_nhan`, `so_dien_thoai`, `phuong_thuc_thanh_toan`; giao hàng thêm `dia_chi`, `khu_vuc_id`; Click & Collect thêm `lich_hen`; tùy chọn `ghi_chu`, `tong_tien_ky_vong`; header `Idempotency-Key` tùy chọn | Lần đầu `201 data.order`, `data.idempotent:false`; lặp key `200`, `idempotent:true`; `401`, `403`, `409` tổng mới, `422`, `429`, `500`. Giá/phí client không được dùng. |
| `GET /api/orders` | Customer / không | Query `page`, `per_page`, `trang_thai` | `200 data.orders[]`, `data.pagination`; `401`, `403`, `422`, `500`. |
| `GET /api/orders/{id}` | Customer / không | ID | `200 data.order` snapshot; `401`, `403`, `404 ORDER_NOT_FOUND`, `500`. |
| `PATCH /api/orders/{id}/cancel` | Customer / CSRF | `ly_do` tùy chọn, tối đa 255 ký tự | `200`; `401`, `403`, `404`, `409 ORDER_INVALID_TRANSITION`, `422`, `500`. |
| `GET /api/products/{id}/reviews` | Public / không | Query `page`, `per_page` | `200 data.reviews[]`, `data.summary`; `404 PRODUCT_NOT_FOUND`, `422`, `500`. |
| `POST /api/products/{id}/reviews` | Customer / CSRF | `so_sao` 1–5, `binh_luan` tùy chọn | `201`; `401`, `403`, `404`, `409`, `422`, `429`. |
| `PUT /api/products/{id}/reviews/me` | Customer / CSRF | `so_sao`, `binh_luan` | `200`; `401`, `403`, `404 REVIEW_NOT_FOUND`, `422`. |
| `DELETE /api/products/{id}/reviews/me` | Customer / CSRF | Không body | `200`; `401`, `403`, `404 REVIEW_NOT_FOUND`. |
| `PUT /api/profile` | Customer / CSRF | Chỉ `ho_ten` | `200 data.user`; `401`, `403`, `422 errors.ho_ten`. |
| `PATCH /api/profile/password` | Customer / CSRF | `mat_khau_hien_tai`, `mat_khau_moi`, `xac_nhan_mat_khau_moi` | `200 data:null`; `401`, `403`, `422` theo trường, `429`. |
| `POST /api/auth/register/start` | Public / CSRF | `ho_ten`, `so_dien_thoai`, `email`, `mat_khau`, `nhap_lai_mat_khau` | `200` thời hạn OTP/cooldown; `403`, `409`, `422`, `429`. |
| `POST /api/auth/register/verify` | Public / CSRF | `email`, `otp` | `201 data.user`, `data.cart_merge`; `403`, `409`, `422`, `429`. |
| `POST /api/auth/otp/resend` | Public / CSRF | `email` | `200` thời hạn/cooldown; `403`, `404`, `409`, `422`, `429`. |
| `POST /api/auth/login` | Public / CSRF | `so_dien_thoai`, `mat_khau` | Customer: `200 data.user`; Admin: `200 data.otp_required` (chưa phải phiên Admin); `401`, `403`, `422`, `429`. |
| `GET /api/auth/me` | Customer / không | Không body | `200 data.user`; `401`. |
| `POST /api/auth/logout` | Guest/Customer/Admin / CSRF khi còn session | Không body | `200 data:null` idempotent; `403 CSRF_INVALID` khi session còn nhưng token sai/thiếu. |
| `POST /api/auth/forgot-password/start` | Public / CSRF | `email` | Luôn `200 data:null` để không tiết lộ tài khoản; `403`, `500`. |
| `POST /api/auth/forgot-password/verify-otp` | Public / CSRF | `email`, `otp` | `200 data.reset_ticket`, `expires_in_seconds`; `403`, `422`, `429`. |
| `POST /api/auth/forgot-password/reset` | Public / CSRF | `email`, `reset_ticket`, `mat_khau`, `nhap_lai_mat_khau` | `200 data:null`; `403`, `422`, `429`. |
| `POST /api/auth/forgot-password/verify` | Public / CSRF (endpoint tương thích cũ) | `email`, `otp`, `mat_khau`, `nhap_lai_mat_khau` | `200 data:null`; `403`, `422`, `429`. Luồng mới dùng `start` → `verify-otp` → `reset`. |
| `POST /api/auth/forgot-password/resend` | Public / CSRF | `email` | `200 data:null`; `403`, `429`, `500`. |
| `POST /api/admin/auth/login` | Public / CSRF (alias tương thích) | `so_dien_thoai`, `mat_khau` | `200 data.otp_required`; `401`, `403`, `422`, `429`. |
| `POST /api/admin/auth/verify-otp` | Admin pending / CSRF | `otp` | `200 data.user`; `401`, `403`, `422`. |
| `POST /api/admin/auth/otp/resend` | Admin pending / CSRF | Không nhận email (có thể `{}`) | `200` thời hạn/cooldown; `401`, `403`, `429`. |
| `POST /api/admin/auth/logout` | Admin/pending/guest / CSRF khi còn session | Không body | `200 data:null`; `403 CSRF_INVALID` khi session còn nhưng token sai/thiếu. |
| `GET /api/admin/me` | Admin OTP / không | Không body | `200 data.user`; `401`, `403`. |
| `PUT /api/admin/me` | Admin OTP / CSRF | Chỉ `ho_ten` | `200 data.user`; `401`, `403`, `422 errors.ho_ten`. |
| `PATCH /api/admin/me/password` | Admin OTP / CSRF | `mat_khau_hien_tai`, `mat_khau_moi`, `xac_nhan_mat_khau_moi` | `200 data:null`; `401`, `403`, `422` theo trường, `429`. |
| `GET /api/admin/categories` | Admin OTP / không | Không body | `200 data.categories[]` gồm cả danh mục ẩn; `401`, `403`, `500`. |
| `POST /api/admin/categories` | Admin OTP / CSRF | `ten_danh_muc`, `thu_tu` | `201 data.id`; `401`, `403`, `409`, `422`, `500`. |
| `PUT /api/admin/categories/{id}` | Admin OTP / CSRF | `ten_danh_muc`, `thu_tu` | `200 data.id`; `401`, `403`, `404`, `409`, `422`. |
| `PATCH /api/admin/categories/{id}/visibility` | Admin OTP / CSRF | `trang_thai` 0/1 | `200 data.id,trang_thai`; `401`, `403`, `404`, `422`. |
| `DELETE /api/admin/categories/{id}` | Admin OTP / CSRF | Không body | `200 data.id,deleted`; `401`, `403`, `404`, `409 CATEGORY_HAS_PRODUCTS`. |
| `GET /api/admin/products` | Admin OTP / không | Query `page`, `per_page`, `q`, `category_id`, `trang_thai` | `200 data.products[]`, `data.pagination`; sản phẩm Admin dùng `ten`, `gia` (integer), `anh`, `so_luong_ton`; `401`, `403`, `422`. |
| `GET /api/admin/products/{id}` | Admin OTP / không | ID | `200 data.product` gồm `lo_hang`, tồn và hạn; `401`, `403`, `404`. |
| `POST /api/admin/products` | Admin OTP / CSRF | `ten`, `danh_muc_id`, `gia` integer, `don_vi_tinh`, `mo_ta`, `anh`, `muc_ton_toi_thieu` tùy chọn | `201 data.id`; `401`, `403`, `404`, `409`, `422`. |
| `PUT /api/admin/products/{id}` | Admin OTP / CSRF | Trường tạo sản phẩm (tồn/hạn/trạng thái không nhận) | `200 data.id`; `401`, `403`, `404`, `409`, `422`. |
| `PUT /api/admin/products/{id}/cross-sell` | Admin OTP / CSRF | `san_pham_ids` tối đa 8 ID | `200 data.san_pham_id,san_pham_ids`; `401`, `403`, `404`, `422`. |
| `PATCH /api/admin/products/{id}/visibility` | Admin OTP / CSRF | `trang_thai` 0/1 | `200 data.id,trang_thai`; `401`, `403`, `404`, `422`. |
| `DELETE /api/admin/products/{id}` | Admin OTP / CSRF | Không body | `200 data.id,deleted`; `401`, `403`, `404`, `409 PRODUCT_HAS_HISTORY`. |
| `POST /api/admin/products/{id}/image` | Admin OTP / CSRF | Multipart `image` | `200 data.id,anh,anh_thumb,url,thumb_url`; `401`, `403`, `404`, `413`, `422`. |
| `POST /api/admin/stock-receipts` | Admin OTP / CSRF | `nha_cung_cap`, `ngay_nhap`, `ghi_chu`, `chi_tiet[]` (sản phẩm, số lượng, giá nhập, ngày SX/HSD, số lô) | `201 data.id,ma_phieu,tong_tien_nhap`; `401`, `403`, `404`, `422`, `500`; transaction. |
| `GET /api/admin/stock-receipts` | Admin OTP / không | Query `page`, `per_page`, `from_date`, `to_date` | `200 data.receipts[]`, `data.pagination`; `401`, `403`, `422`. |
| `GET /api/admin/stock-receipts/{id}` | Admin OTP / không | ID | `200 data.receipt`; `401`, `403`, `404`. |
| `POST /api/admin/stock-receipts/{id}/cancel` | Admin OTP / CSRF | Không body | `200`; `401`, `403`, `404`, `409`, `422`; rollback nếu không nhất quán lô/phiếu. |
| `GET /api/admin/batches` | Admin OTP / không | Query `product_id`, `expiring_within_days` hoặc `expired` | `200 data.batches[]`; `401`, `403`, `422`. |
| `GET /api/admin/stock-history` | Admin OTP / không | Query `product_id`, `page`, `per_page` | `200 data.history[]`, `data.pagination`; `401`, `403`, `422`. |
| `GET /api/admin/inventory/low-stock` | Admin OTP / không | Không body | `200 data.products[]`; `401`, `403`, `500`. |
| `GET /api/admin/inventory/expiring` | Admin OTP / không | Query `days` 1–3650, tùy chọn | `200 data.batches[]`; `401`, `403`, `422`. |
| `POST /api/admin/inventory/adjust` | Admin OTP / CSRF | `san_pham_id`, `so_luong_moi`, `ly_do`, ngày SX/HSD tùy lô | `200` dữ liệu điều chỉnh; `401`, `403`, `404`, `409`, `422`; transaction. |
| `GET /api/admin/delivery-areas` | Admin OTP / không | Không body | `200 data.areas[]` gồm cả khu vực tắt; `401`, `403`, `500`. |
| `POST /api/admin/delivery-areas` | Admin OTP / CSRF | `tinh`, `quan_huyen`, `phuong_xa`, `khoang_cach_km`, `ho_tro` | `201 data.id`; `401`, `403`, `409`, `422`. |
| `PUT /api/admin/delivery-areas/{id}` | Admin OTP / CSRF | Cùng trường POST | `200 data.id`; `401`, `403`, `404`, `409`, `422`. |
| `PATCH /api/admin/delivery-areas/{id}/status` | Admin OTP / CSRF | `ho_tro` 0/1 | `200 data.id,ho_tro`; `401`, `403`, `404`, `422`. |
| `GET /api/admin/orders` | Admin OTP / không | Query trang, trạng thái, hình thức nhận, ngày, `q` | `200 data.orders[]`, `data.pagination`; `401`, `403`, `422`. |
| `GET /api/admin/orders/{id}` | Admin OTP / không | ID | `200 data.order` gồm dòng hàng, snapshot, lịch sử và lô xuất; `401`, `403`, `404 ORDER_NOT_FOUND`. |
| `GET /api/admin/orders/summary` | Admin OTP / không | Không body | `200` đếm theo trạng thái và tổng hoàn tất trong ngày; `401`, `403`, `500`. |
| `PATCH /api/admin/orders/{id}/confirm` | Admin OTP / CSRF | Body rỗng | `200`; `401`, `403`, `404`, `409 INSUFFICIENT_STOCK/ORDER_INVALID_TRANSITION`; transaction, FEFO. |
| `PATCH /api/admin/orders/{id}/complete` | Admin OTP / CSRF | Body rỗng | `200`; `401`, `403`, `404`, `409 ORDER_INVALID_TRANSITION`. |
| `PATCH /api/admin/orders/{id}/cancel` | Admin OTP / CSRF | `ly_do` bắt buộc, tối đa 255 ký tự | `200`; `401`, `403`, `404`, `409`, `422`; hoàn kho theo lô trong transaction. |
| `GET /api/admin/reviews` | Admin OTP / không | Query phân trang, `san_pham_id`, `so_sao`, `trang_thai_hien_thi` | `200 data.reviews[]`, pagination; `401`, `403`, `422`. |
| `PATCH /api/admin/reviews/{id}/visibility` | Admin OTP / CSRF | `trang_thai_hien_thi` 0/1 | `200`; `401`, `403`, `404`, `422`. |
| `DELETE /api/admin/reviews/{id}` | Admin OTP / CSRF | Không body | `200`; `401`, `403`, `404`. |
| `GET /api/admin/promotions` | Admin OTP / không | Query `page`, `per_page`, `q`, `loai`, `trang_thai` | `200 data.promotions[]`, `data.pagination`; `401`, `403`, `422`. |
| `GET /api/admin/promotions/{id}` | Admin OTP / không | ID | `200` chương trình và `products[]`; `401`, `403`, `404`. |
| `POST /api/admin/promotions` | Admin OTP / CSRF | Mã/tên, loại, phần trăm, số SP, ngày, trạng thái, ID sản phẩm tùy chọn | `201 data.id`; `401`, `403`, `409`, `422`. |
| `PUT /api/admin/promotions/{id}` | Admin OTP / CSRF | Cùng trường POST | `200 data.id`; `401`, `403`, `404`, `409`, `422`. |
| `PATCH /api/admin/promotions/{id}/status` | Admin OTP / CSRF | `trang_thai` 0/1 | `200`; `401`, `403`, `404`, `422`. |
| `POST /api/admin/promotions/{id}/random-products` | Admin OTP / CSRF | Không body | `200 data.products[]`; `401`, `403`, `404`, `422`. |
| `DELETE /api/admin/promotions/{id}` | Admin OTP / CSRF | Không body | `200`; `401`, `403`, `404`, `409`. |
| `GET /api/admin/dashboard` | Admin OTP / không | Không body | `200` KPI, doanh thu, top bán chạy, đơn mới, cảnh báo kho, khuyến mãi; `401`, `403`, `500`. |
| `GET /api/admin/statistics/revenue` | Admin OTP / không | Query `from`, `to`, `group` | `200 data.series[]`; `401`, `403`, `422`. |
| `GET /api/admin/statistics/top-products` | Admin OTP / không | Query `from`, `to`, `limit`, `sort` | `200 data.products[]`; `401`, `403`, `422`. |
| `GET /api/admin/statistics/orders` | Admin OTP / không | Query `from`, `to` | `200` số lượng theo trạng thái/hình thức/thanh toán; `401`, `403`, `422`. |
| `GET /api/admin/statistics/inventory` | Admin OTP / không | Không body | `200` phân loại tồn và giá trị/lô; `401`, `403`, `500`. |
| `GET /api/admin/statistics/customers` | Admin OTP / không | Query `from`, `to` | `200` khách mới và top chi tiêu; `401`, `403`, `422`. |
| `GET /api/admin/customers` | Admin OTP / không | Query phân trang, `q`, trạng thái, sort/order | `200 data.customers[]`, pagination; `401`, `403`, `422`. |
| `GET /api/admin/customers/{id}` | Admin OTP / không | ID | `200 data.customer`, statistics, recent_orders; `401`, `403`, `404 CUSTOMER_NOT_FOUND`. |
| `PATCH /api/admin/customers/{id}/lock` | Admin OTP / CSRF | `ly_do` bắt buộc, tối đa 255 ký tự | `200`; `401`, `403`, `404`, `409`, `422`; khóa trong transaction. |
| `PATCH /api/admin/customers/{id}/unlock` | Admin OTP / CSRF | Không body | `200`; `401`, `403`, `404`, `409`, `500`. |

### Đối chiếu response và triển khai

- Đối chiếu tự động đủ 95 cặp method/path đăng ký trong hai file routes với `docs/API.md`: không thiếu cặp nào; một số endpoint được tài liệu gộp chung trong cùng mục.
- Khác biệt schema có chủ đích được adapter xử lý: public product (`ten_san_pham`, `gia_ban`, `gia_ban_hieu_luc`) khác Admin product (`ten`, `gia`); cart tiền nằm trong `summary`; checkout tiền nằm trong `summary`; đặt đơn trả `data.order`, trong khi danh sách trả `data.orders`; response store info trả trực tiếp trong `data`.
- Mọi giá trong view model là số nguyên VND. Ngày giờ hiển thị qua `Intl.DateTimeFormat` với `Asia/Ho_Chi_Minh`; chuỗi datetime không kèm offset được hiểu là giờ Việt Nam.
- Gọi GET/quote thật trong bước này không được thực hiện. Không thực hiện login, OTP/email, API ghi, hoặc thao tác database; cần tự kiểm thử các luồng cần phiên/ghi trên trình duyệt với mock đúng envelope thật.

### File triển khai

- Tạo `frontend/assets/js/core/adapters.js`; nối chuẩn hóa response/request tại `frontend/assets/js/core/api.js`.
- Cart và catalog dùng dữ liệu đã chuẩn hóa từ API client; tiền và định dạng ngày được chuẩn hóa tại `frontend/assets/js/core/format.js`.
- Các cờ `CONFIG.LIVE` hiện bật cho catalog, promotion, store, shipping, cart, checkout, Admin inventory/promotion/delivery-area/orders/dashboard/statistics/customers, customer orders và reviews; auth API live. Những route chưa có cờ LIVE riêng tiếp tục tuân theo `CONFIG.USE_MOCK`.
- Chưa có commit/push cho thay đổi trong mục này.

## 2026-11-26 — Tích hợp API và hoàn thiện các luồng A1–A11

- **API client/catalog:** chuẩn hóa mock theo envelope và schema sản phẩm mới; xử lý CSRF, phiên hết hạn, giờ server và ngày kiểm thử Siêu sale.
- **Khách hàng:** nối catalog, chi tiết sản phẩm, cận hạn, Siêu sale, thông tin cửa hàng và giao hàng với các API public. Cart/checkout vẫn mock; không gửi thao tác ghi lên các API khác.
- **Giao diện:** ảnh thẻ cận hạn giữ tỷ lệ vuông tại 360/768/1280px; trang Bán chạy được ẩn khi backend live chưa hỗ trợ `sort=best`.
- **Admin:** cập nhật kho theo `/admin/stock-receipts`, `/admin/stock-history`, `/admin/batches`; chuyển khuyến mãi sang `/admin/promotions`; thêm trang khu vực giao hàng. Ba cờ Admin liên quan vẫn tắt live do chưa có phiên Admin để xác minh.
- **Đăng nhập:** giữ trang Customer và Admin tách biệt; bổ sung liên kết chuyển trang. API login và kiểm tra quyền khác nhau, không gộp luồng.
- **Hồ sơ Admin:** frontend có xử lý lỗi mềm, nhưng `origin/main` tại `22f0ffd` chỉ có `GET /admin/me`; chưa thể xác nhận đổi tên Admin hoạt động với backend chuẩn.
- **Tài liệu:** cập nhật `docs/FRONTEND_CHO_BACKEND.md` theo API thật và giới hạn đã xác minh.

### Kiểm tra

- `node --check` thành công cho 49 file JavaScript trong `frontend/assets/js`.
- GET `/csrf`, `/products`, `/products?near_expiry=1`, `/categories`, `/store-info`, `/promotions/active`, `/shipping/areas`, `/products/{id}` đều trả 200 và `success=true`.
- `POST /shipping/quote` gửi kèm CSRF trả 200; endpoint chỉ báo phí, không ghi dữ liệu.
- Trình duyệt: trang chủ và cận hạn tải được; mô phỏng Thứ 6 cho thấy 10 sản phẩm và countdown khoảng 12 giờ. Có `401` dự kiến từ `/auth/me` do chưa đăng nhập.
- Chưa xác minh thao tác Admin thật, OTP/email, giỏ hàng/đặt hàng thật hoặc endpoint ghi dữ liệu; không dùng tài khoản thật.

### Trạng thái phiên

- Nhánh `Frontend`, `HEAD` trước bàn giao `98d8c30`; backend chuẩn `origin/main` tại `22f0ffd`.
- Thay đổi chưa commit/push tại thời điểm ghi nhật ký. Không stage backend hoặc `docs/BAO_CAO_NOI_API.md`.
