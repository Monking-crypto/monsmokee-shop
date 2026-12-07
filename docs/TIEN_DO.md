# Tiến độ dự án MON SMOKEE

Cập nhật: 03/12/2026

## Đã hoàn thành

- Backend Auth: đăng ký, đăng nhập, đăng xuất, xem phiên Customer/Admin và xác thực Admin hai bước.
- Quên mật khẩu hai bước: OTP email, reset ticket và giới hạn gửi/nhập sai.
- Quản lý danh mục.
- Quản lý sản phẩm công khai và Admin.
- Nhập kho, lô hàng, lịch sử kho, hủy phiếu nhập và kiểm tra tồn kho.
- Khuyến mãi Thứ 6, cận hạn và tính giá hiệu lực bằng dịch vụ server.
- Khu vực giao hàng, báo phí ship và thông tin cửa hàng.
- Chuẩn hóa ảnh sản phẩm và thumbnail.
- Chặn lộ file, đường dẫn nội bộ, cấu hình và tài liệu nhạy cảm.
- Bước 14E: đăng nhập chung Customer/Admin bằng `/api/auth/login`; Admin chỉ tạo session chờ OTP, endpoint Admin cũ được giữ DEPRECATED; đồng nhất lỗi sai thông tin, tài khoản khóa và rate limit.
- Bước 16A: giỏ session cho guest, giỏ CSDL cho Customer, kiểm tra tồn/giới hạn, tính giá bằng PromotionService và gộp giỏ sau đăng nhập/đăng ký.
- Bước 13B: lọc sản phẩm theo khoảng giá hiệu lực, gợi ý mua kèm ưu tiên cấu hình Admin rồi bổ sung cùng danh mục; quản trị danh sách mua kèm.
- Bước 11C: nhập kho bắt buộc ngày sản xuất từng dòng; lô cũ cho phép ngày null; điều chỉnh tồn trong transaction với khóa lô, FEFO khi giảm và tạo lô khi tăng; ngưỡng tồn tối thiểu cùng API cảnh báo tồn thấp/lô sắp hết hạn.
- Bước 14F: hồ sơ Customer/Admin chỉ sửa họ tên; đổi mật khẩu qua dịch vụ dùng chung, yêu cầu mật khẩu hiện tại, giới hạn sai theo tài khoản, tái tạo session và vô hiệu hóa reset ticket/OTP còn hiệu lực.
- Bước 14G: script CLI khôi phục tài khoản Admin để đặt lại mật khẩu, đổi email/SĐT, mở khóa và liệt kê; có xác thực đầu vào và audit log không chứa mật khẩu.
- Bước 14H: xóa danh mục chỉ khi không còn sản phẩm; rà soát xóa sản phẩm theo lô/đơn hàng/giỏ hàng/lịch sử kho, trả 409 khi còn tham chiếu lịch sử và giữ chức năng ẩn riêng.
- Bước 15B: cập nhật seed khu vực theo khoảng cách/trạng thái được cung cấp, upsert theo ràng buộc unique; cấu hình địa chỉ, giờ mở cửa và hai khung Click & Collect. Hotline cấu hình tùy chọn qua `STORE_HOTLINE`, chuẩn hóa an toàn và trả null nếu thiếu/sai định dạng; database khu vực đang chạy phải cập nhật thủ công qua Admin > Khu vực giao hàng.
- Bước 14I: đo thời gian các giai đoạn SMTP không ghi thông tin nhạy cảm; gom các recipient Admin thành một thư, đặt timeout 10 giây và gửi OTP sau khi API response đóng. Đã xác nhận `mod_deflate` nén response API dạng gzip theo kiểu chunked khiến curl chờ callback 3 giây; response có tác vụ sau response nay tắt zlib output compression và Apache `no-gzip`. Kiểm tra curl bằng sender giả chậm 3 giây: gzip/identity đều hoàn tất dưới 1 giây. SMTP lỗi ghi `OTP_SEND_FAILED`, giữ OTP đã lưu và cho phép gửi lại sau cooldown 60 giây.
- Rà soát logout: `/api/auth/logout` và alias `/api/admin/auth/logout` idempotent; CSRF cần khi session còn dữ liệu, session thiếu/hết hạn/pending OTP vẫn được dọn và trả 200; DB cart Customer được giữ lại.
- Bước 16B / UC04: `POST /api/checkout/preview` và `POST /api/orders`; tính giá/ship phía server, kiểm tra tồn và địa chỉ/lịch hẹn, lưu snapshot + lịch sử trạng thái trong transaction, chống gửi trùng 10 phút, xóa giỏ sau khi tạo đơn; chưa trừ kho.
- Bước 17A / UC08: Admin xem danh sách/chi tiết/tổng quan đơn; xác nhận đơn khóa đơn/sản phẩm/lô, trừ FEFO và ghi phân bổ theo dòng đơn; hoàn tất chỉ sau xác nhận; hủy hoàn kho đúng lô; migration 009 thêm metadata xử lý và bảng liên kết đơn-lô. Script CLI tự hủy Click & Collect quá hạn có `--dry-run`; Task Scheduler chỉ được hướng dẫn, chưa tự đặt lịch.
- Bước 16C / UC05: Customer xem danh sách/chi tiết đơn chỉ của mình và hủy khi còn `CHO_XU_LY`, chưa trừ kho; khóa đơn trong transaction, ghi lịch sử để tránh race với Admin xác nhận. Đánh giá chỉ cho sản phẩm trong đơn `THANH_CONG`, giới hạn một đánh giá/khách/sản phẩm và rate limit theo khách; public có thống kê sao, che tên, chỉ hiện đánh giá được bật. Admin lọc, ẩn/hiện hoặc xóa đánh giá; migration 010 cập nhật bảng `danh_gia`.
- Bước 19 / UC11: Dashboard và 5 API thống kê Admin chỉ đọc, yêu cầu Admin hoàn tất OTP. Doanh thu chỉ tính `THANH_CONG` theo `ngay_hoan_thanh` giờ Việt Nam, tách tiền hàng/tổng thanh toán; chuỗi ngày/tháng điền 0, lọc ngày tối đa 366 ngày. Dashboard gồm KPI, 5 đơn mới nhất, top sản phẩm, cảnh báo tồn và hạn; migration 011 bổ sung index tra cứu thống kê và chạy lặp an toàn.
- Bước 20 / UC10: Admin tìm/lọc/phân trang khách hàng và xem thống kê đơn/đánh giá; chi tiêu chỉ tính `THANH_CONG`. Khóa/mở khóa yêu cầu CSRF, lưu lý do và actor/thời điểm; login đúng mật khẩu cho khách bị khóa trả `403 ACCOUNT_LOCKED`, phiên đang hoạt động bị từ chối request Customer kế tiếp. Migration 012 bổ sung metadata khóa/mở khóa, chạy lại an toàn.
- Bước 22: thống nhất tồn khả dụng theo lô còn hạn, phiếu nhập hợp lệ và ngày Việt Nam qua `StockQuery`; danh sách/chi tiết sản phẩm, giỏ hàng, checkout, FEFO, nhập/điều chỉnh/hủy kho, cảnh báo và thống kê dùng cùng nguồn. Cột tồn sản phẩm chỉ được đồng bộ sau ghi. Migration 013 chuyển tồn cũ chưa có lô, không bù lô cho sản phẩm đã có lô và xuất báo cáo mismatch; seed tạo lô cùng tồn. Test riêng xác nhận bộ lọc tồn/FEFO; suite còn một test thống kê Admin lỗi độc lập về đơn hoàn tất ngày tương lai (mã thoát 255), các test còn lại đã chạy đạt. Migration 013 và seed demo đã được chạy hai lần trên MariaDB tạm, không chạy migration trên DB đang hoạt động.
- Bước 25 / UC05, UC08: API đơn Customer trả `ly_do_huy`, `thoi_diem_huy`, `nguoi_huy_loai` và lịch sử trạng thái có ghi chú, không lộ ID/tên Admin; đơn tự hủy có lý do mặc định. Email trạng thái gửi đến email tài khoản của chủ đơn sau response/commit cho hủy Customer/Admin, xác nhận và (nếu bật) hoàn tất; cron gửi trực tiếp sau từng đơn commit. Nội dung HTML escape lý do, lỗi mail chỉ ghi log; switch từng event nằm trong `order_notifications` và sender dùng MAIL_DRIVER hiện có.
- Bước 24 / UC07: API Admin list/detail giữ `so_luong_ton` nhưng tính bằng `StockQuery`, đồng thời trả `so_luong_kha_dung`, `so_luong_het_han`, `so_lo`. Tạo sản phẩm hỗ trợ tồn đầu kỳ có ngày sản xuất/hạn dùng, ghi phiếu/chi tiết/lô/lịch sử trong một transaction; sửa sản phẩm từ chối `so_luong_ton`. Thêm `backend/scripts/stock_audit.php` CLI chỉ đọc, hỗ trợ `--json`, báo ba nhóm lệch tồn và gợi ý xử lý.
- Bước 27 / UC04, UC08: Checkout nhận `kieu_gio_giao` (mặc định `CANG_SOM`); Admin xác nhận đơn giao hàng cùng khung `gio_giao_du_kien_tu`/`gio_giao_du_kien_den` trong transaction FEFO, có kiểm tra giờ Việt Nam và lịch mở cửa cấu hình. Admin có thể sửa khung trước khi hoàn tất/hủy; ghi lịch sử, gửi email xác nhận/cập nhật sau commit và có switch riêng. Click & Collect giữ nguyên `lich_hen`. Migration 015 thêm các cột giao hàng, ngày giờ cũ chưa có khung giữ `NULL`.
- Bước 28 / UC05: Chi tiết đơn Customer trả `san_pham_id`, `co_the_danh_gia`, `da_danh_gia`, `danh_gia_cua_toi` cho từng dòng bằng truy vấn gộp; POST đánh giá thành công trả ngay nội dung vừa tạo. GET sản phẩm list/detail bổ sung `diem_trung_binh` và `so_danh_gia`, chỉ tính đánh giá công khai. Đánh giá sản phẩm hết tồn vẫn hiển thị nếu sản phẩm còn được bán; trạng thái ẩn/ngừng bán vẫn trả 404.

## Còn lại

- Rà soát bảo mật toàn bộ API và bộ lọc truy cập.
- Tạo lệnh cài đặt CSDL một lần: database/install.php.
- Cron quét giảm cận hạn.
