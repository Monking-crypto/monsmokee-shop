# Kiểm tra bảo mật theo code và test hiện có

Đây là kiểm tra tĩnh cùng đối chiếu các test trong repository; không chạy payload khai thác, không kiểm tra trực tiếp `backend/.env` qua web và không thay đổi mã nguồn.

## Prepared statements và SQL injection

- **Biện pháp:** Các giá trị dữ liệu truy vấn được truyền qua placeholder/prepared statement; các lựa chọn sắp xếp/lọc động dùng allowlist thay vì ghép tên cột từ input.
- **Nơi cài đặt:** `backend/app/Services/CustomerAdminService.php:35-115`; ví dụ truy vấn khuyến mãi `backend/app/Services/PromotionService.php:39-64`; API DB khác được dùng trong Cart/Checkout bằng `prepare()` và `execute()`.
- **Test:** `admin_customers_test.php` kiểm tra tìm kiếm theo tên/email/SĐT và lọc; `checkout_service_test.php` kiểm tra validation và không nhận giá client. Chưa thấy test nào gửi chuỗi SQL injection chuyên biệt; các test liên quan không được xem là bằng chứng kiểm thử khai thác SQL injection.

## CSRF

- **Biện pháp:** Token ngẫu nhiên lưu theo session, so sánh bằng `hash_equals`; middleware từ chối request ghi thiếu/sai token bằng `403 CSRF_INVALID`.
- **Nơi cài đặt:** `backend/core/Csrf.php:11-27`; `backend/app/Middleware/CsrfMiddleware.php:9-19`; Admin routes khai báo guard tại `backend/routes/admin.php:69-93`.
- **Test:** `admin_customers_test.php` xác nhận thiếu CSRF trả `403`; `checkout_service_test.php` xác nhận `403`; `logout_test.php` kiểm tra thiếu/sai token trả `403 CSRF_INVALID` cho Customer và Admin.

## Xác thực và phân quyền Customer/Admin

- **Biện pháp:** Auth middleware yêu cầu session hợp lệ; route Admin dùng `AdminMiddleware`, chỉ chấp nhận Admin đã qua OTP; role guard chặn Customer khỏi route Admin.
- **Nơi cài đặt:** `backend/app/Middleware/AuthMiddleware.php:27-57`; `backend/app/Middleware/AdminMiddleware.php:12-26`; `backend/app/Middleware/RoleMiddleware.php:16-29`; route Admin OTP và guard tại `backend/routes/admin.php:69-93`.
- **Test:** `admin_customers_test.php` kiểm tra chưa đăng nhập `401`, Admin chờ OTP `401`, Customer gọi Admin `403`; `admin_orders_test.php` cũng kiểm tra `401/403`.

## OTP

- **Biện pháp:** OTP được tạo ngẫu nhiên, băm bcrypt trước khi lưu; xác minh có kiểm tra hết hạn, dùng một lần và tăng số lần sai đến ngưỡng cấu hình.
- **Nơi cài đặt:** `backend/app/Services/OtpService.php:45-107,242-314`; các mặc định (300 giây, 5 lần sai, cooldown 60 giây, 5 lần gửi/giờ) tại `backend/config/business.php:26-30`.
- **Test hiện có:** `forgot_password_mail_failure_test.php` xác nhận start trả `200`, gửi lại trong cooldown trả `429`, lỗi gửi mail vẫn giữ OTP đã lưu; `multi_recipient_otp_sender_test.php` xác nhận sender nhiều nơi. Chưa thấy test tự động trực tiếp xác minh OTP hết hạn, OTP dùng một lần, khóa sau lần sai thứ 5 hoặc giới hạn 5 lần gửi/giờ; các hành vi này hiện có bằng chứng trong code nhưng chưa được test chuyên biệt trong bộ test được rà soát.

## Rate limit

- **Biện pháp:** Có giới hạn theo IP/email hoặc tài khoản cho OTP, đăng nhập, đặt hàng, đổi mật khẩu và tạo đánh giá; phản hồi vượt giới hạn dùng `429` tại các endpoint tương ứng.
- **Nơi cài đặt:** OTP `backend/app/Services/OtpService.php:47-82`; đăng nhập `backend/app/Services/UnifiedLoginService.php:21-108`; checkout `backend/app/Services/CheckoutService.php:527-581`; đánh giá `backend/app/Services/ReviewService.php:276-333`.
- **Test:** `forgot_password_mail_failure_test.php` xác nhận cooldown `429`; `profile_password_test.php` xác nhận lần sai thứ sáu `429`; `customer_orders_reviews_test.php` xác nhận giới hạn đánh giá `429`; `checkout_service_test.php` có ca giới hạn đặt đơn `429`. `unified_login_test.php` kiểm tra service trả trạng thái `rate_limited` khi chạm ngưỡng, không phải kiểm tra mã HTTP.

## Khóa tài khoản Customer

- **Biện pháp:** Đăng nhập đúng mật khẩu cho tài khoản khóa bị từ chối; middleware kiểm tra trạng thái CSDL ở request Customer được bảo vệ và vô hiệu hóa session bị khóa.
- **Nơi cài đặt:** `backend/app/Services/UnifiedLoginService.php:112-117`; `backend/app/Controllers/Customer/AuthController.php:668-705`; `backend/app/Middleware/AuthMiddleware.php:27-54`; `backend/app/Services/CustomerAdminService.php:219-289`.
- **Test:** `admin_customers_test.php` kiểm tra đăng nhập đúng mật khẩu của khách bị khóa `403 ACCOUNT_LOCKED`; session, đặt đơn và tạo đánh giá sau khi khóa bị chặn `401 ACCOUNT_LOCKED`; mở khóa cho phép đăng nhập lại `200`.

## Đánh giá công khai

- **Biện pháp:** Chỉ truy vấn review đang hiển thị; response công khai che tên và chỉ trả tên hiển thị, sao, nội dung, ngày tạo — không chọn email/SĐT.
- **Nơi cài đặt:** `backend/app/Services/ReviewService.php:36-85`; phép che tên tại `backend/app/Services/ReviewService.php:472-485`.
- **Test:** `customer_orders_reviews_test.php` xác nhận review công khai trả `200`, tên được che và không có field `email`/`so_dien_thoai`.

## Chặn truy cập `.env` và `storage`

- **Biện pháp:** `.htaccess` gốc từ chối thư mục ẩn, `backend/.env`, `backend/.env.example`, các thư mục backend nhạy cảm, `database/`, `docs/` và một số file dự án; `backend/storage/.htaccess` từ chối toàn bộ nội dung storage. `.htaccess` ở thư mục gốc bật `Options -Indexes`.
- **Nơi cài đặt:** `.htaccess:1-14`; `backend/storage/.htaccess:1`; `backend/app/.htaccess:1` (cùng các `.htaccess` con được đặt trong backend).
- **Test:** Chưa thấy test tự động hoặc kết quả curl/trình duyệt trong test suite chứng minh HTTP `403/404` cho `.env` và `storage`. Đây là cấu hình Apache được rà tĩnh, không phải xác nhận truy cập thực trên mọi virtual host; cần kiểm tra triển khai Apache riêng.

## Quy tắc mật khẩu

- **Biện pháp:** Mật khẩu mới yêu cầu ít nhất 8 ký tự, có chữ thường và số; lưu bằng bcrypt. Quy tắc mạnh áp dụng lúc tạo/đổi/reset, không áp dụng khi xác minh mật khẩu đăng nhập hiện có.
- **Nơi cài đặt:** `backend/core/Validator.php:7-9,37-39`; `backend/app/Services/PasswordChangeService.php:31-39,145-150`; ví dụ reset bcrypt tại `backend/app/Controllers/Customer/AuthController.php:496-505,558`.
- **Test:** `profile_password_test.php` xác nhận mật khẩu yếu/trùng/xác nhận sai trả `422`; đổi mật khẩu hợp lệ trả `200` và hash mới xác minh được.

## Đăng xuất và hết hạn session

- **Biện pháp:** Logout xóa trạng thái PHP session và cookie; tuổi tối đa mặc định 2 giờ, idle Customer 2 giờ và Admin 30 phút. Cùng tên cookie mặc định `MONSMOKEESID` và `path=/` được dùng cho role trong cùng ứng dụng.
- **Nơi cài đặt:** `backend/config/app.php:14-18`; `backend/core/Session.php:15-49,83-105`; endpoints logout tại `backend/routes/customer.php:227` và `backend/routes/admin.php:93`.
- **Test:** `logout_test.php` xác nhận logout bình thường/lặp lại `200`, session Admin hết hạn logout `200`, sau logout endpoint tài khoản trả `401`, và CSRF thiếu/sai trả `403`.

## Upload ảnh

- **Biện pháp:** Controller giới hạn 2 MB, kiểm tra MIME thực bằng `finfo` và kiểm tra giải mã ảnh; service chuẩn hóa ảnh 800×800 và thumbnail 400×400, ưu tiên WebP/JPEG, chất lượng 82. Thư mục upload chặn thực thi PHP và đặt cache immutable cho ảnh.
- **Nơi cài đặt:** `backend/app/Controllers/Admin/ProductAdminController.php:443-490,507`; `backend/app/Services/ProductImageService.php:13-17,27-72,170-172`; `backend/uploads/.htaccess:1-14`.
- **Test:** `product_image_service_test.php` xác nhận đầu ra ảnh vuông 800×800/400×400 và lựa chọn WebP/JPEG; đây là test service, không trả mã HTTP. Chưa thấy test upload endpoint trực tiếp để chứng minh mã lỗi cho file quá lớn/MIME sai.

## Tồn kho khả dụng và FEFO

- **Biện pháp:** Tồn bán được tính tập trung từ lô còn số lượng, chưa hết hạn theo giờ Việt Nam và thuộc phiếu nhập hợp lệ; thao tác ghi khóa các hàng trong transaction, giảm theo FEFO và đồng bộ cột tồn cũ như bản sao.
- **Nơi cài đặt:** `backend/app/Services/StockQuery.php:12-77`; sử dụng trong `backend/app/Services/CartService.php:34-56`, `backend/app/Services/CheckoutService.php:399`, `backend/app/Services/OrderAdminService.php:405-640` và `backend/app/Controllers/Admin/StockAdminController.php:76-154,445-474,633-777`.
- **Test:** `stock_consistency_test.php` kiểm tra công thức chung, hạn, trạng thái phiếu, lô FEFO và cột bản sao cũ; `cart_test.php`, `checkout_service_test.php`, `admin_orders_test.php` kiểm tra tồn giỏ/đặt hàng/FEFO và hoàn kho; `inventory_product_features_test.php` kiểm tra nhập và điều chỉnh. Các test này không thay thế test triển khai migration trên database; migration 013 được kiểm chứng riêng trên MariaDB tạm.

## Hạn chế đã biết

- Customer và Admin dùng chung tên session cookie mặc định (`MONSMOKEESID`) và cùng `path=/`; phân biệt quyền dựa trên role/cờ OTP trong session. Không thấy cookie riêng cho Admin trong cấu hình.
- Checkout hiện chỉ chấp nhận phương thức thanh toán `COD`; chưa thấy tích hợp cổng thanh toán online trong `backend/app/Services/CheckoutService.php:296-298`.
- Tự hủy Click & Collect là script chạy CLI; repository hướng dẫn tạo lịch bằng Task Scheduler/cron nhưng không tự cài đặt lịch. Xem `docs/TIEN_DO.md:27`, `README.md:99-105`.
- Kiểm tra này không chạy kiểm thử HTTP Apache cho các đường dẫn nhạy cảm và không thực hiện kiểm thử xâm nhập; các mục chưa có test chuyên biệt được đánh dấu tại từng phần ở trên.
