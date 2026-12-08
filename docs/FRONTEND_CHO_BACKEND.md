# Bàn giao tích hợp Frontend – Backend

## Phiên bản và môi trường

- Ngày kiểm tra: 2026-11-26.
- Nhánh frontend: `Frontend`, `HEAD` tại `98d8c30`; các thay đổi của đợt bàn giao này chưa commit.
- Backend đối chiếu: `origin/main` tại `22f0ffd`. Không dùng thay đổi backend cục bộ làm hợp đồng.
- URL XAMPP hiện tại: `http://localhost/monsmokee-shop/frontend/`; `API_BASE` là URL tuyệt đối, ghép từ `location.origin` và đường dẫn dự án trước `/frontend/`, nên hoạt động với cả `monsmokee` và `monsmokee-shop`.

## Cấu hình kết nối

`frontend/assets/js/core/config.js` đặt `USE_MOCK: true`, `USE_AUTH_MOCK: false`. Các luồng được cấu hình rõ trong `LIVE`:

| Nhóm | Cấu hình | Trạng thái |
|---|---:|---|
| Danh mục, sản phẩm, chi tiết | `catalog: true` | Đã kiểm tra GET thành công |
| Siêu sale công khai | `promotions: true` | Đã kiểm tra GET thành công |
| Thông tin cửa hàng | `store: true` | Đã kiểm tra GET thành công |
| Khu vực và báo phí giao hàng | `shipping: true` | GET và POST quote an toàn đã kiểm tra |
| Nhập kho, lịch sử, lô hàng | `adminInventory: true` | Đã bật gọi API thật; chưa smoke-test bằng phiên Admin |
| Quản lý khuyến mãi Admin | `adminPromotions: true` | Đã bật gọi API thật; chưa smoke-test bằng phiên Admin |
| Khu vực giao hàng Admin | `adminDeliveryAreas: true` | Đã bật gọi API thật; chưa smoke-test bằng phiên Admin |

`frontend/assets/js/core/api.js` gửi `credentials: 'same-origin'` cho mọi request; request ghi dữ liệu lấy CSRF qua `GET /csrf`, gửi `X-CSRF-Token` và thử lại một lần khi nhận `403` với `errors.code = CSRF_INVALID`. API client đọc envelope `{success, message, data, errors}`, xử lý các mã lỗi HTTP và nhận `SESSION_EXPIRED`. API cùng origin để PHP session cookie hoạt động.

## Các luồng đã nối với API thật

| Chức năng | API và dữ liệu chính | Ghi chú |
|---|---|---|
| Danh mục | `GET /categories` → `data.categories` | Icon dự phòng theo slug nếu backend không trả icon. |
| Danh sách sản phẩm | `GET /products?page=&per_page=12&sort=&category_id=&q=` → `products`, `pagination.has_more` | Chỉ gửi các sort backend hỗ trợ: `newest`, `price_asc`, `price_desc`. |
| Chi tiết sản phẩm | `GET /products/{id}` → `data.product` | Dùng `gia_goc`, `gia_ban_hieu_luc`, `phan_tram_giam`, `anh`, `anh_thumb`, `danh_muc`, `con_hang`. |
| Hàng cận hạn | `GET /products?near_expiry=1&per_page=20` | Hiển thị HSD khi API xác định khuyến mãi `CAN_HAN`; frontend tính số ngày theo múi giờ Việt Nam và tự sắp xếp. |
| Siêu sale công khai | `GET /promotions/active` → `promotions[]` | Frontend lọc `loai=THU_SAU`; countdown dùng khung Thứ 6 tại Việt Nam, không dùng ngày hết hạn dài hạn của bản ghi khuyến mãi. |
| Thông tin cửa hàng | `GET /store-info` | Khi API lỗi, hiện thông báo và dùng giá trị cấu hình dự phòng. |
| Khu vực giao hàng | `GET /shipping/areas` → `areas[]` | Chọn khu vực từ `tinh`, `quan_huyen`, `phuong_xa`, `khoang_cach_km`. |
| Báo phí | `POST /shipping/quote` | JSON gồm `khu_vuc_id` và `tien_hang_sau_giam` là số nguyên; đọc `phi_ship_tam_tinh`, `mien_phi`, `ly_do`, `cho_phep_cod`, `giao_duoc`. |

Ảnh backend có dạng `uploads/products/...`; file được lưu dưới `backend/uploads`, nên `frontend/assets/js/core/catalog.js` ghép URL dưới `/backend/uploads` (không phải `/backend/public/uploads`). Ảnh placeholder dùng tài nguyên frontend.

## Admin đã nối API nhưng chưa smoke-test với phiên thật

- **Kho:** `GET /admin/products`, `GET /admin/categories`, `POST /admin/stock-receipts` với `ngay_nhap`, `nha_cung_cap`, `ghi_chu`, `chi_tiet[{san_pham_id, so_luong, gia_nhap, han_su_dung, so_lo}]`; lịch sử dùng `GET /admin/stock-history`, cảnh báo lô dùng `GET /admin/batches?expiring_within_days=10`.
- **Khuyến mãi:** dùng `GET/POST /admin/promotions`, `GET/PUT /admin/promotions/{id}`, `POST /admin/promotions/{id}/random-products`; chọn sản phẩm gửi trong `san_pham_ids`, bật/tắt bằng `trang_thai`.
- **Khu vực giao hàng:** có trang Admin mới; dùng `GET/POST /admin/delivery-areas`, `PUT /admin/delivery-areas/{id}`, `PATCH /admin/delivery-areas/{id}/status` với các trường đúng validator (`tinh`, `quan_huyen`, `phuong_xa`, `khoang_cach_km`, `ho_tro`).

Các nhóm này đã bật live theo đúng routes và trường request trong backend. Chưa có phiên Admin thử nghiệm để xác minh tại runtime; không gửi request ghi dữ liệu trong lần kiểm tra này. Trước khi dùng thao tác ghi trên dữ liệu thực, hãy smoke-test với tài khoản và dữ liệu thử nghiệm.

## Chưa nối hoặc còn phụ thuộc backend

- Giỏ hàng, đặt hàng và phần lớn dữ liệu Admin khác vẫn theo chế độ mock; không kết luận các chức năng này đã nối API thật.
- Backend `origin/main` không hỗ trợ `sort=best`; trang Bán chạy được ẩn khi catalog live.
- Backend `origin/main` hiện chỉ có `GET /admin/me`, chưa có route cập nhật hồ sơ/mật khẩu. Frontend đã gửi `PUT /admin/me` và `PATCH /admin/me/password`, tương thích với phần route/controller đang sửa cục bộ trong workspace; các route này **chưa có trong backend đã push lên `origin/main`**, nên đổi tên Admin chưa thể hoạt động khi chỉ dùng phiên bản Git hiện tại. Cần backend push/merge hai route trước khi kiểm thử end-to-end.
- Không dựa vào `/api/home`; trang chủ tải các nhóm dữ liệu riêng từ API.
- Đăng nhập khách và Admin tiếp tục là hai luồng/trang riêng. Backend dùng endpoint, rate limit và kiểm tra quyền riêng; tài khoản khách không được đổi sang Admin chỉ bằng giao diện.
- `/admin/dashboard` trong `origin/main` còn là stub; dữ liệu dashboard không được coi là nối thật.

## Kiểm tra API và giao diện

Đã nhận HTTP 200 và `success=true` cho các GET: `/csrf`, `/products`, `/products?near_expiry=1`, `/categories`, `/store-info`, `/promotions/active`, `/shipping/areas`, `/products/{id}`. Đã gửi một `POST /shipping/quote` có CSRF; trả 200 và đủ trường quote, không ghi dữ liệu.

Đã mở trang chủ, trang cận hạn và Siêu sale. Kiểm tra ảnh thẻ cận hạn tại viewport 360/768/1280px: khung ảnh lần lượt 88×88, 112×112, 112×112. Mô phỏng ngày `2026-11-27` trên localhost cho thấy trang sale có 10 sản phẩm và countdown dưới 1 ngày.

Một `401` trên `GET /auth/me` khi mở website chưa đăng nhập là kết quả dự kiến. Chưa thử đăng nhập, OTP/email, các endpoint ghi dữ liệu khác, hoặc Admin thật.

### Kiểm thử Siêu sale cục bộ

Chỉ trên `localhost` hoặc `127.0.0.1`, đặt `localStorage.ms_dev_friday` thành một ngày Thứ 6 hợp lệ dạng `YYYY-MM-DD`; frontend sẽ thêm `now` vào GET sản phẩm/khuyến mãi để kiểm thử. Xóa giá trị sau khi thử. Backend chỉ chấp nhận tham số `now` trong môi trường development.

## Thông báo đơn cần xử lý trong Admin

- Frontend dùng `GET /admin/orders?trang_thai=CHO_XU_LY&page=1&per_page=5` làm nguồn số đơn chung cho badge sidebar, chuông, thẻ KPI dashboard và tab Chờ xử lý, đồng thời phát hiện đơn mới; tải lại ngay khi mở Admin, mỗi 30 giây khi tab hiển thị, khi quay lại tab và sau thao tác trạng thái/hủy thành công. Nếu request lỗi, tăng thời gian chờ tối đa 5 phút; `401` dừng polling.
- `GET /admin/orders/summary` cung cấp số lượng theo trạng thái cho các tab danh sách. API danh sách hiện chỉ hỗ trợ phân trang và bộ lọc trạng thái/hình thức/ngày/từ khóa; không có tham số sắp xếp. Backend đang sắp xếp `ngay_tao DESC, id DESC`, vì vậy 5 đơn trong chuông là 5 đơn mới nhất, không thể bảo đảm là 5 đơn chờ lâu nhất toàn hệ thống. Banner chỉ mô tả đơn chờ lâu nhất trong nhóm vừa tải.
- Để đáp ứng thứ tự ưu tiên toàn hệ thống mà không tải cả danh sách, backend cần bổ sung một trong hai khả năng: `sort=oldest` cho `GET /admin/orders`, hoặc trả tối đa 5 đơn chờ lâu nhất cùng số lượng trong `GET /admin/orders/summary`. Frontend hiện không tự sắp xếp trang dữ liệu mới nhất để tránh đưa ra kết luận sai.
- Không có phiên Admin thử nghiệm trong bước này; chưa xác minh trực tiếp API với phiên đăng nhập thật. Kiểm thử tự động dùng dữ liệu giả, không gửi request ghi dữ liệu.

## Thông báo đơn cần xử lý trong Admin

- Frontend dùng `GET /admin/orders?trang_thai=CHO_XU_LY&page=1&per_page=5` để đồng bộ số đơn chờ, danh sách chuông và phát hiện đơn mới; tải lại ngay khi mở Admin, mỗi 30 giây khi tab hiển thị, khi quay lại tab và sau thao tác trạng thái/hủy thành công. Nếu request lỗi, tăng thời gian chờ tối đa 5 phút; `401` dừng polling.
- `GET /admin/orders/summary` cung cấp số lượng theo trạng thái cho các tab danh sách. API danh sách hiện chỉ hỗ trợ phân trang và bộ lọc trạng thái/hình thức/ngày/từ khóa; không có tham số sắp xếp. Backend đang sắp xếp `ngay_tao DESC, id DESC`, vì vậy 5 đơn trong chuông là 5 đơn mới nhất, không thể bảo đảm là 5 đơn chờ lâu nhất toàn hệ thống. Banner chỉ mô tả đơn chờ lâu nhất trong nhóm vừa tải.
- Để đáp ứng thứ tự ưu tiên toàn hệ thống mà không tải cả danh sách, backend cần bổ sung một trong hai khả năng: `sort=oldest` cho `GET /admin/orders`, hoặc trả tối đa 5 đơn chờ lâu nhất cùng số lượng trong `GET /admin/orders/summary`. Frontend hiện không tự sắp xếp trang dữ liệu mới nhất để tránh đưa ra kết luận sai.
- Không có phiên Admin thử nghiệm trong bước này; chưa xác minh trực tiếp API với phiên đăng nhập thật. Kiểm thử tự động dùng dữ liệu giả, không gửi request ghi dữ liệu.

## Giờ giao khách mong muốn và lịch Admin

- Checkout hiện gửi `kieu_gio_giao` (`CANG_SOM` hoặc `TRONG_NGAY_HOAC_NGAY_MAI`) cho `POST /orders`; request không có thời điểm giao cụ thể. `GET /store-info` cung cấp giờ hoạt động để Admin chọn khung giờ.
- Chi tiết đơn Admin hiện có `kieu_gio_giao`, `gio_giao_du_kien_tu`, `gio_giao_du_kien_den` và `ghi_chu_giao`. Modal xác nhận dùng `PATCH /admin/orders/{id}/confirm`; sửa lịch dùng `PATCH /admin/orders/{id}/delivery-window`, cùng body `{gio_giao_du_kien_tu, gio_giao_du_kien_den, ghi_chu_giao}`. Frontend không thay đổi hợp đồng hoặc payload.
- Modal mới dùng lịch ngày dd/mm/yyyy, chọn giờ theo khoảng hoạt động cửa hàng, gợi ý nhanh và kiểm tra ngày hôm nay/ngày mai, khung nằm trong một khoảng hoạt động, thứ tự thời gian và thời lượng tối đa 3 giờ. Backend vẫn là nơi kiểm tra cuối cùng; lỗi `422` theo từng field được giữ lại để sửa.
- **Cần backend xác nhận/hỗ trợ:** hiện backend chưa lưu/trả giờ cụ thể khách mong muốn. Schema có `gio_mong_muon_nhan`, nhưng luồng `POST /orders`, `GET /orders/{id}` và `GET /admin/orders/{id}` chưa dùng trường này. Đề nghị xác nhận có thể nhận `gio_mong_muon_nhan` từ checkout và trả về trong dữ liệu chi tiết khách/Admin hay cần cập nhật hợp đồng khác. Frontend hiện chỉ hiển thị lựa chọn ưu tiên khách đã gửi; không suy diễn thành giờ cụ thể.
- Khung giờ fallback phía frontend phản chiếu giờ hoạt động hiện trả về bởi API (`07:00–12:00`, `13:00–21:30`) khi không nhận được danh sách khoảng giờ. Backend vẫn quyết định tính hợp lệ cuối cùng.
