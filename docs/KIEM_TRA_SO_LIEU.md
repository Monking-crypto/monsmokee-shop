# Kiểm tra chéo số liệu nghiệp vụ

Đối chiếu giá trị mặc định trong code với tài liệu hiện có. Giá trị cấu hình môi trường có thể ghi đè các mặc định phiên; không đọc hoặc ghi lại nội dung `.env`.

| Quy tắc | Giá trị trong code (file:dòng) | Giá trị trong docs (file) | Khớp hay lệch |
|---|---|---|---|
| Thời hạn OTP | 300 giây — `backend/config/business.php:27`; áp dụng khi cấp OTP tại `backend/app/Services/OtpService.php:45-46,90-107` | 5 phút/300 giây — `docs/API.md:36,498` | Khớp |
| Số lần nhập sai OTP tối đa | 5 — `backend/config/business.php:28`; vô hiệu OTP khi đạt ngưỡng tại `backend/app/Services/OtpService.php:282-291` | Tối đa 5 lần — `docs/API.md:36,498,604` | Khớp |
| Cooldown gửi lại OTP | 60 giây — `backend/config/business.php:29`; kiểm tra tại `backend/app/Services/OtpService.php:47-60` | 60 giây — `docs/API.md:36,38,602` | Khớp |
| Giới hạn gửi OTP mỗi giờ | Tối đa 5 lần/giờ cho email/mục đích và IP — `backend/config/business.php:30`; kiểm tra tại `backend/app/Services/OtpService.php:62-82` | Tối đa 5 lần/giờ theo email/mục đích và IP — `docs/API.md:36,602` | Khớp |
| Hết hạn phiên Customer và Admin | Tuổi tối đa mặc định 7.200 giây; idle Customer 7.200 giây, Admin 1.800 giây — `backend/config/app.php:14-18`; áp dụng tại `backend/core/Session.php:15-18,30-45` | Tuổi tối đa 2 giờ; idle Customer 2 giờ, Admin 30 phút — `docs/API.md:28` | Khớp |
| Freeship và phí ship | Free ship từ 150.000 VND hoặc trong 2,5 km; phí chuẩn 15.000 VND; mức đơn tối thiểu giao hàng 50.000 VND — `backend/config/business.php:37-42` | Nêu các ngưỡng và phí; ví dụ 2,5/2,6 km và 50.000/150.000 VND — `docs/API.md:1267,1269` | Khớp |
| Bán kính phục vụ tối đa | 6,0 km — `backend/config/business.php:41` | 6,0 km còn giao được; 6,1 km không giao — `docs/API.md:1269` | Khớp |
| Tối thiểu COD | 50.000 VND — `backend/config/business.php:37` | COD dựa vào `cod_min_order`; ví dụ/ngưỡng 50.000 VND — `docs/API.md:1267,1269` | Khớp |
| Khung giờ Click & Collect | 07:00–12:00 và 13:00–21:30 — `backend/config/business.php:16-23` | Cùng hai khung giờ — `docs/API.md:1275,1289-1290` | Khớp |
| Tự hủy Click & Collect | 48 giờ sau giờ hẹn — `backend/config/business.php:45`; điều kiện quét tại `backend/app/Services/OrderAdminService.php:527-544` | 48 giờ — `README.md:99`, `docs/API.md:1441` | Khớp về thời hạn; lưu ý lịch chạy do bên vận hành tự đặt |
| Ngưỡng sắp hết hàng mặc định | 10 — `backend/config/business.php:62` | Tài liệu chỉ nói lấy từ `stock.low_stock_threshold_default`, không ghi số mặc định — `docs/API.md:1057,1182,1616` | Thiếu số cụ thể trong docs; không thấy mâu thuẫn |
| Ngày cận hạn và mức giảm | Trong 10 ngày, giảm 50% — `backend/config/business.php:58-59`; ngày được dùng để tính giá tại `backend/app/Services/PromotionService.php:29-35,70-91` | Tài liệu mô tả ngày cận hạn theo cấu hình, nhưng không nêu tỷ lệ 50% — `docs/API.md:886,1188,1514,1616` | Thiếu tỷ lệ trong docs; phần số ngày có chỗ nói theo cấu hình/ mặc định 10 |
| Giảm Thứ Sáu | Cấu hình có 10% và 10 sản phẩm — `backend/config/business.php:56-59`; giá từ `phan_tram_giam` của chương trình trong DB — `backend/app/Services/PromotionService.php:39-68` | Nêu đúng 10 sản phẩm và cách lưu danh sách — `docs/API.md:902,916,936,942,946`; không nêu tỷ lệ 10% cụ thể | Thiếu tỷ lệ cụ thể trong docs; phần số lượng khớp |
| Giới hạn giỏ hàng | Tối đa 99 sản phẩm mỗi dòng — `backend/config/business.php:63`; kiểm tra tại `backend/app/Services/CartService.php:282-293` | Tài liệu nói giới hạn theo `cart.max_qty_per_line`, không nêu số 99 — `docs/API.md:285,305` | Thiếu số cụ thể trong docs; không thấy mâu thuẫn |
| Giới hạn tạo đánh giá | 5 lần/15 phút theo khách — `backend/config/business.php:51-53`; xử lý tại `backend/app/Services/ReviewService.php:276-333` | 5 lần/15 phút — `docs/API.md:1481` | Khớp |
| Số đánh giá mỗi khách/sản phẩm | Một đánh giá — ràng buộc/kiểm tra tại `backend/app/Services/ReviewService.php:119-136` | Một đánh giá mỗi khách/sản phẩm — `docs/API.md:1481`, `docs/MA_TRAN_USECASE.md:32` | Khớp |
| Mã trạng thái đơn hàng | `CHO_XU_LY`, `DANG_GIAO`, `CHO_LAY_HANG`, `THANH_CONG`, `DA_HUY` — `backend/app/Services/OrderAdminService.php:25` | Cùng các mã — `docs/API.md:1404,1449,1541-1545` | Khớp |

## Ghi chú đối chiếu

- Tài liệu nêu số ngày cận hạn mặc định 10 ngày ở một số luồng thống kê, nhưng không nêu mức giảm cận hạn 50%; mã 50% là cấu hình nghiệp vụ, không phải tỷ lệ được tính động từ `khuyen_mai`.
- `friday_percent` có mặc định 10 trong business config, nhưng giá Thứ Sáu thực tế lấy `phan_tram_giam` của chương trình đang bật trong CSDL. Cấu hình phần trăm và dữ liệu chương trình cần được giữ đồng bộ khi vận hành.
- Các cột ghi “thiếu số cụ thể” chỉ phản ánh nội dung tài liệu hiện đọc được; không kết luận có lỗi thực thi nếu cấu hình code đang đúng.
