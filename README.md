# MON SMOKEE

Website tạp hóa MON SMOKEE xây dựng bằng PHP thuần, MySQL và Bootstrap 5.

## Yêu cầu
- PHP 8.1+
- MySQL 8 hoặc MariaDB 10.4+
- XAMPP/Laragon
- Composer
- Apache bật `mod_rewrite`, `mod_headers`, `mod_deflate`
- PHP bật `gd` và `fileinfo` để kiểm tra/chuẩn hóa ảnh upload

## Cài đặt cho thành viên mới

1. Cài XAMPP và Composer. Bảo đảm Composer dùng PHP của XAMPP; kiểm tra bằng `composer --version` và `C:\xampp\php\php.exe -v`.
2. Clone/đặt dự án vào `C:\xampp\htdocs\monsmokee`.
3. Sao chép `backend/.env.example` thành `backend/.env`, rồi điền cấu hình:
   - Ứng dụng: `APP_ENV`, `APP_URL`, `APP_DEBUG`, `TIMEZONE`.
   - MySQL: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.
   - Tài khoản Admin: `ADMIN_PHONE`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `ADMIN_NAME`.
   - Email OTP: để `MAIL_DRIVER=log` khi phát triển cục bộ; nếu dùng Gmail SMTP, cấu hình `MAIL_DRIVER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM`, `MAIL_FROM_NAME` theo mục bên dưới.
   - Hotline cửa hàng: cấu hình tùy chọn `STORE_HOTLINE` trong `backend/.env`; chỉ giữ chữ số và dấu `+`, độ dài hợp lệ 8–15 chữ số, dấu `+` nếu có phải ở đầu. Nếu thiếu hoặc sai định dạng, `GET /api/store-info` trả `hotline: null`.
   - Email OTP Admin phụ là tùy chọn: `ADMIN_OTP_EXTRA_EMAILS` nhận tối đa hai email phân tách bằng dấu phẩy. Chỉ cấu hình hộp thư thuộc người quản trị. Gửi OTP đến nhiều hộp thư làm tăng bề mặt rủi ro và nên tránh nếu không cần.
   - Session: `SESSION_NAME`, `SESSION_LIFETIME_SECONDS`, `SESSION_IDLE_TIMEOUT_SECONDS` (mặc định 2 giờ), `ADMIN_SESSION_IDLE_TIMEOUT_SECONDS` (mặc định 30 phút).
   Không commit `backend/.env`; file này chứa thông tin riêng.
4. Mở PowerShell/CMD tại thư mục dự án và cài dependency trong đúng thư mục backend:
   ```text
   cd backend
   composer install
   cd ..
   ```
5. Mở XAMPP Control Panel và bật Apache cùng MySQL. Mở phpMyAdmin rồi import theo thứ tự:
   1. `database/schema.sql`
   2. `database/seed.sql`
   3. Các file trong `database/migrations/`, sắp theo tên tăng dần (ví dụ `001_...sql`, `002_...sql`) và chạy lần lượt.
   4. `database/seed_khu_vuc.sql` (sau migration `006_delivery_area_unique.sql`)
   5. `database/seed_demo.sql` (tùy chọn, dữ liệu dựng giao diện)

   Migration    `001_otp_dang_nhap_admin.sql` thêm mục đích đăng nhập Admin; `002_danh_muc_trang_thai.sql` thêm cờ ẩn/hiện danh mục; `003_stock_receipts.sql` thêm thông tin phiếu nhập và số lô; `004_promotion_pinned_products.sql` phân biệt sản phẩm ghim/ngẫu nhiên; `005_password_reset_tickets.sql` thêm vé đặt lại mật khẩu; `006_delivery_area_unique.sql` chống trùng khu vực giao hàng; `007_inventory_adjustment_and_batch_dates.sql` bảo đảm ngưỡng tồn tối thiểu và cho phép lô cũ chưa có ngày sản xuất/hạn dùng; `008_checkout_orders.sql` thêm hình thức nhận hàng, phương thức thanh toán, snapshot địa chỉ/dòng hàng, lịch sử trạng thái và khóa idempotency cho đặt đơn; `009_admin_order_processing.sql` thêm thời điểm/người xử lý đơn và liên kết phân bổ từng dòng đơn với lô đã trừ để hoàn kho chính xác; `010_product_reviews.sql` bổ sung trạng thái hiển thị, thời điểm cập nhật và ràng buộc một đánh giá/khách/sản phẩm cho bảng `danh_gia`. Migration 010 không xóa đánh giá; nếu database đang có nhiều đánh giá cùng khách/sản phẩm, kiểm tra và xử lý bản ghi trùng có kiểm soát trước khi thêm unique index. Các migration có thể chạy lại an toàn. Với CSDL mới, chạy migration sau schema/seed cơ sở và trước `seed_khu_vuc.sql`; với CSDL đã tồn tại, chọn database `monsmokee` trong phpMyAdmin, mở tab **SQL** và chạy migration lần lượt theo tên. Sau migration 006, có thể nạp lại `database/seed_khu_vuc.sql` trong phpMyAdmin để thêm/cập nhật khoảng cách và trạng thái theo địa chỉ duy nhất. Seed này dùng upsert, không xóa các khu vực khác hoặc các bản ghi cũ có tên khác. **Lưu ý:** `schema.sql` có lệnh xóa và tạo lại database `monsmokee`; không import vào database đang có dữ liệu cần giữ.

   Migration `011_admin_statistics_indexes.sql` bổ sung index cho ngày hoàn tất/ngày tạo đơn, khách mới và dòng chi tiết bán hàng; migration `012_admin_customer_lock.sql` bổ sung metadata khóa/mở khóa Customer; migration `013_batch_stock_source.sql` chuyển tồn cũ chưa có lô thành phiếu/lô tồn đầu kỳ, đồng bộ cột tồn bản sao theo lô khả dụng và báo cáo sản phẩm đã có lô nhưng dữ liệu cũ bị lệch. Các migration kiểm tra trước khi thêm và có thể chạy lại an toàn. `database/schema.sql` đã có các cấu trúc mới; database hiện hữu cần thực thi migration 011, 012 và 013 theo thứ tự. Trước khi chạy 013 trên database đang có dữ liệu, lưu kết quả truy vấn báo cáo mismatch do migration trả về; sản phẩm đã có lô sẽ không được tạo lô bù.

   Tồn khả dụng chỉ được tính từ số lượng còn lại trong lô dương, còn hạn theo giờ Việt Nam và gắn với phiếu nhập `HOAN_THANH` (lô cũ không có hạn tiếp tục theo quy tắc FEFO). Không sửa trực tiếp `san_pham.so_luong_ton` để nhập kho; dùng API nhập/điều chỉnh để cập nhật lô và lịch sử trong transaction. `seed.sql` và `seed_demo.sql` tạo phiếu nhập/lô/lịch sử tương ứng, đồng bộ cột tồn bản sao và seed demo có thể chạy lại mà không nhân đôi lô.

   Với database đang chạy, hãy tự cập nhật từng khu vực hiện có bằng giao diện Admin > Khu vực giao hàng: sửa khoảng cách/trạng thái theo bảng mới và tắt các khu vực không còn phục vụ. Không import lại `schema.sql`; seed upsert không tự loại bỏ các bản ghi khu vực cũ có tên khác.
6. Từ thư mục gốc dự án, chạy `php database/seed_admin.php`. Script tạo/cập nhật Admin từ `ADMIN_*` trong `backend/.env`; mật khẩu được băm bcrypt trước khi lưu.
7. Kiểm tra API bằng trình duyệt hoặc lệnh:
   ```text
   http://localhost/monsmokee/backend/public/api/csrf
   ```
   Kết quả thành công có HTTP 200 và JSON chứa `success: true` cùng `data.csrf_token`.
8. Mở website: `http://localhost/monsmokee/frontend/`.
9. Trang Admin: `http://localhost/monsmokee/frontend/admin/login.html`.

Mặc định OTP dùng `MAIL_DRIVER=log`, mã OTP nằm trong `backend/storage/mail_outbox/*.txt` và `backend/storage/logs/otp.log`.

Các API OTP trả response trước khi gửi thư để không chờ SMTP. Với response có tác vụ gửi sau response, PHP tắt `zlib.output_compression` và đặt `no-gzip` cho request Apache để `mod_deflate` không giữ kết nối/chờ thao tác gửi hoàn tất; các API khác vẫn dùng cấu hình nén thông thường. HTTP 200 nghĩa là yêu cầu OTP đã được lưu và chấp nhận; email có thể tới sau. Nếu chưa nhận được email, người dùng có thể gửi lại sau cooldown 60 giây. Lỗi gửi được ghi bằng mã `OTP_SEND_FAILED`, không kèm OTP, email đầy đủ hoặc chi tiết SMTP; OTP đã lưu vẫn còn hiệu lực.

## Gửi OTP thật bằng Gmail SMTP

1. Bật **Xác minh 2 bước** cho tài khoản Google.
2. Trong Google Account, mở **Security → 2-Step Verification → App passwords** và tạo App Password.
3. Sao chép App Password 16 ký tự (bỏ khoảng trắng) vào `backend/.env`. Không dùng mật khẩu Gmail thông thường.
4. Đặt cấu hình sau trong `backend/.env`, thay các giá trị giả bằng thông tin tài khoản Gmail bạn kiểm soát:
   ```dotenv
   MAIL_DRIVER=smtp
   MAIL_HOST=smtp.gmail.com
   MAIL_PORT=587
   MAIL_ENCRYPTION=tls
   MAIL_USERNAME=your-gmail-address@gmail.com
   MAIL_PASSWORD=your-16-character-app-password
   MAIL_FROM=your-gmail-address@gmail.com
   MAIL_FROM_NAME=MON SMOKEE
   ```
   `MAIL_FROM` nên là chính tài khoản Gmail đó hoặc một địa chỉ gửi thay mặt đã được Google cho phép.
5. Từ thư mục gốc dự án, gửi thư kiểm tra tới một hộp thư bạn có quyền truy cập:
   ```text
   php backend/scripts/test_email.php recipient@example.com
   ```
   Script in thời gian kết nối, xác thực, gửi và tổng (ms), đồng thời ghi số liệu không nhạy cảm vào `backend/storage/logs/otp_performance.log`. Chỉ dùng địa chỉ kiểm thử thuộc quyền kiểm soát của bạn. SMTP timeout là 10 giây; dùng TLS trên cổng 587 hoặc SSL trên cổng 465. Trên Windows, nếu phân giải được IPv4 thì kết nối ưu tiên IPv4, nhưng chứng chỉ vẫn được xác minh theo tên máy chủ SMTP.
6. Không commit `backend/.env`, không chia sẻ App Password qua chat và không đưa mật khẩu vào lệnh hoặc tài liệu. Các giá trị trong `backend/.env.example` đều là placeholder giả.

Lệnh kiểm tra gửi thư chỉ xác nhận cấu hình SMTP; nó không tạo tài khoản hay OTP trong CSDL.

Không có tài khoản hoặc mật khẩu Admin mặc định; hãy dùng thông tin riêng và không tái sử dụng mật khẩu cá nhân.

## Tự hủy đơn Click & Collect quá hạn

Chạy thử không ghi dữ liệu:

```text
php backend/scripts/auto_cancel_click_collect.php --dry-run
```

Chạy thực tế:

```text
php backend/scripts/auto_cancel_click_collect.php
```

Script chỉ chạy được từ PHP CLI. Thời hạn lấy từ `click_collect.auto_cancel_hours` trong `backend/config/business.php` (mặc định 48 giờ sau lịch hẹn); khi hủy đơn đã xuất kho, script hoàn lại đúng các lô. Để tự động chạy trên Windows, tạo task trong **Task Scheduler** (không tự tạo lịch):

1. **Create Task** → chọn tài khoản hệ thống/vận hành có quyền đọc dự án và truy cập CSDL; bật **Run whether user is logged on or not**.
2. Trigger: lặp mỗi giờ (hoặc theo lịch vận hành mong muốn).
3. Action **Start a program**:
   - Program: `C:\xampp\php\php.exe`
   - Arguments: `C:\xampp\htdocs\monsmokee\backend\scripts\auto_cancel_click_collect.php`
   - Start in: `C:\xampp\htdocs\monsmokee`
4. Trước khi bật task thực tế, chạy thủ công với `--dry-run`, xác nhận số lượng phù hợp và kiểm tra task chạy dưới đúng tài khoản Windows.

Không tạo task bằng URL web; không truyền bí mật qua command-line arguments. Script chỉ in số đơn đã xử lý và không in chi tiết kết nối CSDL.

## Khôi phục tài khoản Admin

Chỉ chạy công cụ này trực tiếp trên máy chủ hoặc máy có quyền truy cập CSDL; script từ chối mọi request web. Từ thư mục gốc dự án, chạy:

```text
php backend/scripts/admin_recovery.php
```

Chọn thao tác trong menu, rồi nhập ID Admin lấy từ mục liệt kê. Công cụ hỗ trợ đặt lại mật khẩu, đổi email, đổi SĐT, mở khóa và liệt kê Admin. Mật khẩu được hỏi kín trong terminal (không truyền mật khẩu qua tham số lệnh), phải có tối thiểu 8 ký tự gồm chữ thường và chữ số, và được băm bcrypt trước khi lưu. SĐT phải có 10 chữ số, bắt đầu bằng `0`; email/SĐT trùng tài khoản khác sẽ bị từ chối. Mở khóa đồng thời xóa giới hạn đăng nhập thuộc ID Admin đó và vô hiệu hóa OTP còn hiệu lực. Sự kiện được ghi vào `backend/storage/logs/admin_recovery.log`, không ghi mật khẩu hoặc hash.

Chỉ người vận hành được ủy quyền mới dùng script; xác minh yêu cầu và quyền sở hữu email/SĐT mới trước khi đổi. Hạn chế quyền truy cập máy chủ, CSDL và log; không chụp/chia sẻ terminal hoặc file log. Không chạy bằng web server, không đưa mật khẩu vào command line, ticket, log hay tài liệu; sau khi khôi phục, Admin nên đăng nhập qua OTP và đổi thông tin theo quy trình phù hợp.

## Bảo mật trước khi chia sẻ qua tunnel

- Dùng `APP_ENV=production` và `APP_DEBUG=false`; ngoài môi trường development, API luôn trả lỗi chung và chỉ ghi chi tiết vào log.
- Root `.htaccess` chặn file cấu hình, mã nguồn, log/outbox, database, tài liệu, dependency và file ẩn; đồng thời tắt liệt kê thư mục. Giữ các rule này khi deploy.
- Chỉ chia sẻ tunnel HTTPS có giới hạn người truy cập; không mở cổng MySQL, không dùng dữ liệu/OTP thật khi demo và tắt tunnel ngay sau khi dùng.
- Thư mục upload chỉ phục vụ ảnh sản phẩm đã chuẩn hóa. Không tải tài liệu riêng tư lên đây; không bật quyền chạy script trong uploads.
- Kiểm tra cấu hình tunnel không trỏ trực tiếp tới thư mục backend nội bộ. Các API đăng nhập/Admin và dữ liệu cá nhân không được cache; chỉ danh mục công khai được cache 5 phút.
- Phát hiện #1 trong rà soát bảo mật (endpoint đăng ký trả `409` khi SĐT/email trùng) là lựa chọn có chủ đích theo tài liệu thiết kế. Giảm thiểu bằng CSRF, giới hạn tần suất, OTP và không lộ dữ liệu khác ngoài nhu cầu.
- Khi triển khai thật, bật `AllowOverride All` để Apache áp dụng các file `.htaccess` bảo vệ `backend/storage`, `backend/uploads` và thư mục nội bộ, hoặc đặt `backend/storage` ngoài thư mục web và cấu hình quyền truy cập tương ứng.

## Bật GD và mod_deflate trong XAMPP

1. Mở **XAMPP Control Panel** → **Apache** → **Config** → **PHP (php.ini)**.
2. Tìm `;extension=gd`, bỏ dấu `;` để thành `extension=gd`, lưu file.
3. Trong **Apache** → **Config** → **httpd.conf**, tìm `#LoadModule deflate_module modules/mod_deflate.so`, bỏ dấu `#` để bật module, lưu file.
4. Chọn **Restart** ở Apache trong XAMPP Control Panel.
5. Kiểm tra PHP CLI có nạp GD:
   ```sh
   php -m | grep -i gd
   ```
   Trong PowerShell có thể dùng `php -m | findstr /i gd`. Để xác nhận WebP encoder:
   ```sh
   php -r "var_export(function_exists('imagewebp'));"
   ```

Nếu GD chưa bật trên một máy, API vẫn lưu ảnh gốc sau khi kiểm tra MIME thật; response có cảnh báo và chưa có thumbnail. Sau khi bật GD, chạy `php backend/scripts/regenerate_images.php` để chuẩn hóa lại ảnh.

## Cron
Chạy mỗi 15 phút bằng Windows Task Scheduler hoặc Linux cron:
```text
php backend/cron/auto_cancel_click_collect.php
php backend/cron/scan_expiry_discount.php
```
