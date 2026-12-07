# API MON SMOKEE

Base URL khi chạy XAMPP:

```text
http://localhost/monsmokee/backend/public
```

Mọi response dùng envelope:

```json
{
  "success": true,
  "message": "Thành công",
  "data": {},
  "errors": null
}
```

Response lỗi có `success: false`, `data: null` và lỗi/chi tiết trong `errors`.
Các giá trị `{{...}}` dưới đây là placeholder, cần thay bằng dữ liệu thử cục bộ.

## Session và CSRF

- `GET /api/csrf` tạo/trả `data.csrf_token`. Với mỗi `POST`, gửi token trong header `X-CSRF-Token`.
- CSRF không hợp lệ trả `403` với `errors.code = "CSRF_INVALID"`.
- Giữ cookie session do server trả về xuyên suốt các request; trình duyệt cùng origin tự gửi cookie, REST Client/cURL cần bật cookie jar. Tên mặc định là `MONSMOKEESID`.
- Cookie được đặt `HttpOnly`, `SameSite=Lax`, bật `Secure` khi ứng dụng chạy HTTPS. Thời hạn session mặc định 2 giờ; timeout không hoạt động mặc định là 2 giờ cho Customer và 30 phút cho Admin.
- `POST /api/auth/logout` và `/api/admin/auth/logout` cùng xóa toàn bộ session/cookie; cả hai idempotent và trả `200` khi không có session, session hết hạn hoặc đang chờ OTP. Khi session còn dữ liệu (kể cả giỏ guest/pending OTP), cần CSRF hợp lệ; không có dữ liệu session thì không yêu cầu CSRF. Giỏ Customer lưu trong CSDL không bị xóa. Sau logout, `/api/auth/me` và `/api/admin/me` trả `401`; gọi lại `/api/csrf` để tạo session mới.
- Các request POST bên dưới cần `Content-Type: application/json` và `X-CSRF-Token`, trừ khi có ghi chú khác.

## Quy tắc đăng ký, mật khẩu và OTP

- Đăng ký Customer có hai bước: gọi `register/start`, nhận OTP qua email, rồi gửi email và OTP tới `register/verify`. Chỉ bước verify mới tạo tài khoản và đăng nhập.
- Mật khẩu đăng ký phải có tối thiểu 8 ký tự, ít nhất một chữ thường và một chữ số. Mật khẩu đăng nhập chỉ cần không rỗng; quy tắc độ mạnh không áp dụng khi đăng nhập.
- OTP gồm 6 chữ số, hiệu lực 5 phút, dùng một lần; tối đa 5 lần nhập sai. Có thể yêu cầu gửi lại sau 60 giây; tối đa 5 lần gửi trong một giờ cho email/mục đích và IP.
- OTP không có trong response. Với `MAIL_DRIVER=log`, xem thư thử trong `backend/storage/mail_outbox/`.
- Endpoint tạo/gửi OTP lưu OTP dạng hash rồi trả response trước khi email được gửi. Với response có thao tác gửi sau response, backend tắt `zlib.output_compression` và yêu cầu Apache `no-gzip` để `mod_deflate` không giữ kết nối/chờ callback hoàn tất; các response API khác không bị ảnh hưởng. Vì vậy `200` xác nhận yêu cầu đã được chấp nhận, không khẳng định thư đã tới; nếu chưa nhận được thư, có thể gửi lại sau cooldown 60 giây. Lỗi SMTP được ghi bằng mã chung `OTP_SEND_FAILED`; OTP đã lưu không bị vô hiệu chỉ vì email gửi lỗi.
- Đăng nhập Admin cũng có hai bước: `admin/auth/login` gửi OTP tới email lấy từ tài khoản trong CSDL, sau đó `admin/auth/verify-otp` hoàn tất đăng nhập. Request không nhận email Admin.

## 1. Lấy CSRF token

### `GET /api/csrf`

**Headers:** Không cần CSRF header. Cookie session được tạo/giữ tự động.
**Body:** Không có.

**Response — 200**

```json
{
  "success": true,
  "message": "CSRF token",
  "data": {"csrf_token": "{{csrf_token}}"},
  "errors": null
}
```

**Lỗi:** `500` nếu server không thể xử lý request.

## 2. Bắt đầu đăng ký Customer

### `POST /api/auth/register/start`

**Headers:** `Content-Type: application/json`, `X-CSRF-Token: {{csrf_token}}`
**Body:**

```json
{
  "ho_ten": "{{customer_name}}",
  "so_dien_thoai": "{{customer_phone}}",
  "email": "{{customer_email}}",
  "mat_khau": "{{customer_password}}",
  "nhap_lai_mat_khau": "{{customer_password}}"
}
```

**Response — 200**

```json
{
  "success": true,
  "message": "Mã xác thực đã được gửi đến email",
  "data": {
    "email_masked": "u***@example.invalid",
    "expires_in_seconds": 300,
    "expires_at": "{{iso_datetime}}",
    "resend_after_seconds": 60
  },
  "errors": null
}
```

**Lỗi:** `403` CSRF không hợp lệ; `422` dữ liệu/độ mạnh mật khẩu không hợp lệ; `409` SĐT hoặc email đã tồn tại; `429` cooldown hoặc vượt giới hạn gửi. Email được gửi sau response nên lỗi SMTP không đổi response `200`; người dùng có thể gửi lại sau cooldown.

## 3. Xác nhận đăng ký Customer

### `POST /api/auth/register/verify`

**Headers:** `Content-Type: application/json`, `X-CSRF-Token: {{csrf_token}}`
**Body:**

```json
{
  "email": "{{customer_email}}",
  "otp": "{{six_digit_otp_from_email}}"
}
```

**Response — 201** (tài khoản đã tạo và Customer đã đăng nhập)

```json
{
  "success": true,
  "message": "Đăng ký thành công",
  "data": {
    "user": {
      "id": 123,
      "ho_ten": "{{customer_name}}",
      "so_dien_thoai": "{{customer_phone}}",
      "email": "{{customer_email}}",
      "vai_tro": "Customer"
    },
    "cart_merge": {"adjusted_items": []}
  },
  "errors": null
}
```

**Lỗi:** `403` CSRF không hợp lệ; `422` dữ liệu/OTP sai, hết hạn, đã dùng hoặc nhập sai quá số lần; `409` tài khoản bị trùng hoặc dữ liệu đăng ký tạm không còn hợp lệ. Lỗi OTP sai có thể kèm `errors.remaining_attempts`.

## 4. Gửi lại OTP đăng ký

### `POST /api/auth/otp/resend`

**Headers:** `Content-Type: application/json`, `X-CSRF-Token: {{csrf_token}}`
**Body:**

```json
{"email": "{{customer_email}}"}
```

**Response — 200**

```json
{
  "success": true,
  "message": "Mã xác thực mới đã được gửi đến email",
  "data": {
    "email_masked": "u***@example.invalid",
    "expires_in_seconds": 300,
    "expires_at": "{{iso_datetime}}",
    "resend_after_seconds": 60
  },
  "errors": null
}
```

**Lỗi:** `403` CSRF không hợp lệ; `404` không có yêu cầu đăng ký chờ xác thực; `409` email đã đăng ký; `422` email không hợp lệ; `429` cooldown/giới hạn gửi. `200` xác nhận yêu cầu gửi lại đã được chấp nhận; email có thể đến sau response.

## 5. Đăng nhập chung Customer và Admin

### `POST /api/auth/login`

**Headers:** `Content-Type: application/json`, `X-CSRF-Token: {{csrf_token}}`
**Body:**

```json
{
  "so_dien_thoai": "{{customer_phone}}",
  "mat_khau": "{{customer_password}}"
}
```

**Response Customer hợp lệ — 200**

```json
{
  "success": true,
  "message": "Đăng nhập thành công",
  "data": {
    "user": {
      "id": 123,
      "ho_ten": "{{customer_name}}",
      "so_dien_thoai": "{{customer_phone}}",
      "email": "{{customer_email}}",
      "vai_tro": "Customer"
    },
    "cart_merge": {"adjusted_items": []}
  },
  "errors": null
}
```

**Response Admin hợp lệ — 200, chờ OTP**

```json
{
  "success": true,
  "message": "Mã OTP đăng nhập Admin đã được gửi qua email",
  "data": {
    "otp_required": true,
    "email_masked": "{{admin_email_masked}}",
    "emails_masked": ["{{admin_email_masked}}"],
    "expires_in_seconds": 300,
    "resend_after_seconds": 60
  },
  "errors": null
}
```

Trạng thái chờ OTP không tạo `user_id`, không được coi là phiên Customer/Admin và không truy cập được `/api/auth/me`, `/api/admin/me` hoặc các route nghiệp vụ cần đăng nhập.

**Lỗi:** `403` tài khoản Customer/Admin bị khóa hoặc CSRF không hợp lệ; `401` sai SĐT, sai mật khẩu hoặc SĐT không tồn tại dùng chung một thông báo; `422` dữ liệu đăng nhập rỗng/không hợp lệ; `429` vượt giới hạn 5 lần sai hoặc cooldown OTP, kèm `errors.retry_after`. Với Admin hợp lệ, `200` xác nhận trạng thái chờ OTP được tạo; email gửi sau response.

## 6. Đăng xuất

### `POST /api/auth/logout`

**Headers:** `X-CSRF-Token: {{csrf_token}}` khi session còn dữ liệu; không cần header nếu không có session hoặc session đã hết hạn.
**Body:** Không có.

**Response — 200** (idempotent: session Customer/Admin, session guest, pending OTP, session hết hạn, không có session, hoặc gọi lặp lại)

```json
{
  "success": true,
  "message": "Đăng xuất thành công",
  "data": null,
  "errors": null
}
```

Session bị xóa hoàn toàn và cookie bị hết hạn theo cùng `path`, `domain`, `SameSite` và thuộc tính bảo mật đã cấu hình cho session. Dữ liệu giỏ của guest bị xóa cùng session; giỏ đã lưu trong bảng `gio_hang` của Customer được giữ nguyên. Logout Admin đang pending OTP cũng xóa trạng thái pending.

**Lỗi:** `403` nếu session còn dữ liệu nhưng thiếu/sai CSRF (`errors.code = "CSRF_INVALID"`). Không có session hoặc session đã hết hạn thì không yêu cầu CSRF và vẫn trả `200`.

## 6A. Giỏ hàng

Giỏ hỗ trợ khách chưa đăng nhập (lưu trong session PHP) và Customer đã đăng nhập (lưu trong `gio_hang`, luôn lọc theo `user_id` lấy từ session). Giỏ không giữ chỗ và không trừ kho. Không nhận giá từ client; giá được tính lại bằng `PromotionService::getEffectivePrice` mỗi lần đọc.

### `GET /api/cart`

Không cần CSRF. Có thể dùng `?now=YYYY-MM-DD` chỉ trong `APP_ENV=development` để kiểm tra khuyến mãi theo ngày.

```json
{
  "success": true,
  "message": "Giỏ hàng",
  "data": {
    "items": [{
      "san_pham_id": 1,
      "ten": "Tên sản phẩm",
      "anh_thumb": null,
      "don_vi_tinh": "gói",
      "so_luong": 2,
      "gia_goc": 10000,
      "phan_tram_giam": 10,
      "gia_ban_hieu_luc": 9000,
      "nhan_khuyen_mai": "THU_SAU",
      "thanh_tien": 18000,
      "con_hang": true,
      "canh_bao": null
    }],
    "summary": {
      "tam_tinh": 20000,
      "so_tien_duoc_giam": 2000,
      "tong_tien_hang": 18000
    }
  },
  "errors": null
}
```

`tam_tinh` là tổng theo giá gốc; `tong_tien_hang` là tổng theo giá hiệu lực, mọi số tiền là số nguyên VND. Sản phẩm đã ẩn/hết hàng vẫn được phản ánh trong giỏ cũ với `con_hang: false` và `canh_bao`, nhưng không thể thêm/cập nhật. Trạng thái pending OTP Admin không phải phiên Customer; Admin đã xác thực OTP không dùng giỏ Customer.

### `POST /api/cart/items`

Yêu cầu cookie session và `X-CSRF-Token`.

```json
{"san_pham_id": 1, "so_luong": 2}
```

Thêm sản phẩm; nếu trùng sản phẩm thì cộng dồn. Chỉ nhận hai trường trên. Số lượng phải là JSON integer dương, không vượt tồn kho hoặc `cart.max_qty_per_line`.

### `PATCH /api/cart/items/{san_pham_id}`

Yêu cầu cookie session và `X-CSRF-Token`.

```json
{"so_luong": 2}
```

Đặt số lượng mới, với cùng quy tắc kiểm tra tồn kho và giới hạn dòng.

### `DELETE /api/cart/items/{san_pham_id}` và `DELETE /api/cart`

Yêu cầu cookie session và `X-CSRF-Token`. Xóa lần lượt một dòng hoặc toàn bộ giỏ hiện hành.

Các lỗi ghi: `403` CSRF không hợp lệ hoặc Admin đã xác thực; `422` payload sai, sản phẩm không tồn tại/đang ẩn/hết hàng, số lượng dưới 1/vượt tồn kho/vượt giới hạn; PATCH dòng chưa có trong giỏ cũng trả `422`. DELETE dòng không có trong giỏ là thao tác idempotent, vẫn trả `200`.

### Gộp giỏ sau đăng nhập/đăng ký

Sau khi Customer đăng nhập thành công (kể cả endpoint Admin cũ đang DEPRECATED) hoặc hoàn tất đăng ký, dòng giỏ session được gộp vào giỏ tài khoản, cộng số lượng trùng rồi kẹp theo tồn kho và `max_qty_per_line`. Response thành công có `data.cart_merge.adjusted_items` để báo dòng bị điều chỉnh; giỏ session bị xóa sau khi gộp thành công. Đăng nhập thất bại và Admin đang chờ OTP không gộp, không xóa giỏ session.

## 6B. Xem trước thanh toán và đặt hàng (UC04)

Hai endpoint chỉ dành cho Customer đã đăng nhập và đều cần cookie session cùng `X-CSRF-Token`. Admin, kể cả session đang chờ OTP, không được đặt hàng. Mọi giá được tính lại từ giỏ bằng `PromotionService`; phí giao hàng lấy từ `ShippingService`. Giá/phí/giảm giá/tổng tiền do client gửi không được dùng.

### `POST /api/checkout/preview`

Body giao hàng:

```json
{"hinh_thuc_nhan":"GIAO_HANG","khu_vuc_id":1,"kieu_gio_giao":"CANG_SOM"}
```

`kieu_gio_giao` nhận `CANG_SOM` hoặc `TRONG_NGAY_HOAC_NGAY_MAI`; nếu bỏ qua mặc định `CANG_SOM`. Giá trị khác trả `422`. Field này chỉ áp dụng cho giao hàng; Click & Collect không lưu lựa chọn giao hàng.

Body Click & Collect:

```json
{"hinh_thuc_nhan":"CLICK_COLLECT"}
```

Response `200` chứa `items` (snapshot tạm thời theo giá hiện tại), `summary` (`tam_tinh`, `so_tien_duoc_giam`, `tong_tien_hang`, `phi_ship_tam_tinh`, `tong_thanh_toan`), `giao_hang` từ ShippingService và `phuong_thuc_thanh_toan_kha_dung`. Mọi giá trị tiền là số nguyên VND. COD chỉ khả dụng khi tiền hàng sau giảm đạt ngưỡng `cod_min_order` trong `backend/config/business.php`; khu vực giao hàng còn phải đáp ứng điều kiện của ShippingService. Có thể thêm `?now=YYYY-MM-DD` chỉ trong `APP_ENV=development` để kiểm tra khuyến mãi theo ngày.

```json
{
  "success": true,
  "message": "Tạm tính đơn hàng",
  "data": {
    "items": [{
      "san_pham_id": 1,
      "ten": "Tên sản phẩm",
      "don_vi_tinh": "gói",
      "so_luong": 2,
      "gia_goc": 30000,
      "phan_tram_giam": 0,
      "gia_ban_hieu_luc": 30000,
      "nhan_khuyen_mai": null,
      "thanh_tien": 60000,
      "con_hang": true,
      "canh_bao": null
    }],
    "kieu_gio_giao": "CANG_SOM",
    "summary": {
      "tam_tinh": 60000,
      "so_tien_duoc_giam": 0,
      "tong_tien_hang": 60000,
      "phi_ship_tam_tinh": 15000,
      "tong_thanh_toan": 75000
    },
    "giao_hang": {"giao_duoc": true, "cho_phep_cod": true},
    "phuong_thuc_thanh_toan_kha_dung": ["COD"]
  },
  "errors": null
}
```

### `POST /api/orders`

Body giao hàng:

```json
{
  "hinh_thuc_nhan": "GIAO_HANG",
  "ten_nguoi_nhan": "Khách kiểm thử",
  "so_dien_thoai": "{{receiver_phone}}",
  "dia_chi": "Địa chỉ kiểm thử",
  "khu_vuc_id": 1,
  "kieu_gio_giao": "TRONG_NGAY_HOAC_NGAY_MAI",
  "phuong_thuc_thanh_toan": "COD",
  "ghi_chu": "",
  "tong_tien_ky_vong": 75000
}
```

Body Click & Collect dùng `hinh_thuc_nhan: "CLICK_COLLECT"` và thêm `lich_hen` theo định dạng `YYYY-MM-DDTHH:mm`; lịch hẹn phải là ngày cửa hàng hoạt động, chưa qua và nằm trong một khung giờ nhận hàng. Giờ bắt đầu được tính hợp lệ, giờ kết thúc không bao gồm. `ten_nguoi_nhan`, `so_dien_thoai` (`^0\d{9}$`) và `phuong_thuc_thanh_toan: "COD"` là bắt buộc. Giao hàng yêu cầu thêm `dia_chi` và `khu_vuc_id`; `kieu_gio_giao` tùy chọn, hợp lệ là `CANG_SOM` hoặc `TRONG_NGAY_HOAC_NGAY_MAI`, mặc định `CANG_SOM`. Với Click & Collect, field giao hàng bị bỏ qua và không thay đổi luồng lịch hẹn nhận hàng. Chỉ các trường nghiệp vụ này được dùng; mọi trường giá/phí/giảm giá/tổng khác do client gửi đều bị bỏ qua. `tong_tien_ky_vong` là tùy chọn để phát hiện giá đã đổi.

Header `Idempotency-Key` tùy chọn, 1–128 ký tự chữ/số hoặc `._:-`; cùng user và key trong 10 phút sẽ trả đơn đã tạo trước đó thay vì tạo đơn mới. Khi đặt thành công, API khóa giỏ và sản phẩm trong transaction, kiểm tra trạng thái/tồn kho, lưu snapshot dòng hàng và địa chỉ, ghi lịch sử `CHO_XU_LY`, không trừ kho, rồi xóa giỏ trong cùng transaction. Lỗi giữa chừng rollback toàn bộ.

Response thành công lần đầu là `201` với `data.order` và `data.idempotent: false`; gửi lại cùng key trong thời hạn trả `200` cùng đơn trước đó và `idempotent: true`.

```json
{
  "success": true,
  "message": "Đặt hàng thành công",
  "data": {
    "order": {
      "id": 1,
      "ma_don": "{{order_code}}",
      "hinh_thuc_nhan": "GIAO_HANG",
      "phuong_thuc_thanh_toan": "COD",
      "trang_thai": "CHO_XU_LY",
      "ten_nguoi_nhan": "{{receiver_name}}",
      "so_dien_thoai": "{{receiver_phone}}",
      "dia_chi": {
        "chi_tiet": "Địa chỉ kiểm thử",
        "tinh": "Quảng Bình",
        "quan_huyen": "TP. Đồng Hới",
        "phuong_xa": "Phú Hải",
        "khu_vuc_id": 1,
        "khoang_cach_km": 2.6
      },
      "lich_hen": null,
      "kieu_gio_giao": "TRONG_NGAY_HOAC_NGAY_MAI",
      "gio_giao_du_kien_tu": null,
      "gio_giao_du_kien_den": null,
      "ghi_chu_giao": null,
      "items": [{
        "san_pham_id": 1,
        "ten": "Tên sản phẩm",
        "don_vi_tinh": "gói",
        "so_luong": 2,
        "gia_goc": 30000,
        "phan_tram_giam": 0,
        "gia_ban_hieu_luc": 30000,
        "thanh_tien": 60000
      }],
      "summary": {
        "tong_tien_hang": 60000,
        "so_tien_duoc_giam": 0,
        "phi_ship_tam_tinh": 15000,
        "tong_thanh_toan": 75000
      }
    },
    "idempotent": false
  },
  "errors": null
}
```

`409` khi `tong_tien_ky_vong` khác tổng mới trả `errors.code = "ORDER_TOTAL_CHANGED"` và `data.tong_thanh_toan_moi` để client hiển thị lại.

**Lỗi:** `401` chưa đăng nhập hoặc phiên không hợp lệ; `403` sai vai trò hoặc CSRF (`errors.code = "CSRF_INVALID"`); `422` giỏ rỗng (`CART_EMPTY`), sản phẩm không còn bán/không đủ tồn (`PRODUCT_UNAVAILABLE`), COD không khả dụng, khu vực không giao được, thông tin nhận hàng hoặc lịch hẹn sai; `409` tổng tiền thay đổi; `429` vượt giới hạn đặt hàng theo tài khoản (mặc định 5 lần/10 phút, cấu hình `orders` trong `business.php`); `500` lỗi hệ thống. Kho không bị trừ khi khách đặt; việc xác nhận đơn và trừ kho thuộc bước Admin xử lý đơn.

## 7. Thông tin tài khoản hiện tại

### `GET /api/auth/me`

**Headers:** Cookie session. Không cần CSRF header.
**Body:** Không có.

**Response — 200** (thường là Customer; endpoint trả user đang đăng nhập)

```json
{
  "success": true,
  "message": "Thông tin tài khoản hiện tại",
  "data": {
    "user": {
      "id": 123,
      "ho_ten": "{{customer_name}}",
      "so_dien_thoai": "{{customer_phone}}",
      "email": "{{customer_email}}",
      "vai_tro": "Customer"
    }
  },
  "errors": null
}
```

**Lỗi:** `401` chưa đăng nhập, tài khoản không tồn tại/bị khóa hoặc session không hợp lệ.

## 8. Bắt đầu quên mật khẩu Customer

### `POST /api/auth/forgot-password/start`

**Headers:** `Content-Type: application/json`, `X-CSRF-Token: {{csrf_token}}`, cookie session.
**Body:**

```json
{"email": "{{customer_email}}"}
```

**Response — 200** — giống nhau dù email không tồn tại, thuộc Admin, hoặc không có Customer đang hoạt động:

```json
{
  "success": true,
  "message": "Nếu email tồn tại, mã xác thực đã được gửi",
  "data": null,
  "errors": null
}
```

Chỉ Customer đang hoạt động mới nhận OTP.
**Lỗi:** `403` CSRF không hợp lệ; `500` lỗi hệ thống. Việc email không tồn tại hoặc thuộc Admin không làm thay đổi response 200 chung. Khi có Customer hợp lệ, thư OTP được gửi sau response; lỗi SMTP được ghi log chung và không làm lộ trạng thái tài khoản.

## 9. Xác nhận OTP quên mật khẩu — bước 2

### `POST /api/auth/forgot-password/verify-otp`

**Headers:** `Content-Type: application/json`, `X-CSRF-Token: {{csrf_token}}`, cookie session.
**Body:**

```json
{
  "email": "{{customer_email}}",
  "otp": "{{six_digit_otp_from_email}}"
}
```

OTP có 6 chữ số, hết hạn sau 300 giây và tối đa 5 lần nhập sai. OTP đúng được tiêu thụ và cấp ticket ngẫu nhiên; ticket thô chỉ trả đúng một lần, CSDL chỉ lưu SHA-256. Ticket có hiệu lực mặc định 600 giây (cấu hình `password_reset_ticket.ttl_seconds` trong `backend/config/business.php`).

**Response — 200**

```json
{
  "success": true,
  "message": "Mã xác thực hợp lệ",
  "data": {
    "reset_ticket": "{{opaque_reset_ticket}}",
    "expires_in_seconds": 600
  },
  "errors": null
}
```

**Lỗi:** `403` CSRF không hợp lệ; `422` OTP sai/hết hạn/đã dùng, email không tồn tại hoặc không thuộc Customer đang hoạt động. Các trường hợp này dùng cùng thông báo chung; chỉ OTP sai cho tài khoản Customer đang hoạt động có thể kèm `errors.remaining_attempts`. `429` vượt giới hạn 10 lần trong 15 phút theo từng IP và email.

## 10. Đặt mật khẩu mới bằng reset ticket — bước 3

### `POST /api/auth/forgot-password/reset`

**Headers:** `Content-Type: application/json`, `X-CSRF-Token: {{csrf_token}}`, cookie session.
**Body:**

```json
{
  "email": "{{customer_email}}",
  "reset_ticket": "{{opaque_reset_ticket}}",
  "mat_khau": "{{new_customer_password}}",
  "nhap_lai_mat_khau": "{{new_customer_password}}"
}
```

Mật khẩu mới cần ít nhất 8 ký tự, có chữ thường và số; hai trường mật khẩu phải khớp. Ticket phải gắn với đúng email, chưa dùng và chưa hết hạn. Trong một transaction, API khóa dòng ticket, cập nhật mật khẩu bcrypt và đánh dấu ticket đã dùng. Sau thành công session hiện tại bị hủy; khách cần đăng nhập lại.

**Response — 200**

```json
{
  "success": true,
  "message": "Đặt lại mật khẩu thành công, vui lòng đăng nhập lại",
  "data": null,
  "errors": null
}
```

**Lỗi:** `403` CSRF không hợp lệ; `422` ticket sai/hết hạn/đã dùng/không khớp email, hoặc mật khẩu mới không hợp lệ; `429` vượt giới hạn 10 lần trong 15 phút theo từng IP và email. Ticket sai luôn dùng cùng một thông báo chung.

## 11. Endpoint cũ: xác nhận OTP và đặt mật khẩu Customer mới (DEPRECATED)

### `POST /api/auth/forgot-password/verify`

**Headers:** `Content-Type: application/json`, `X-CSRF-Token: {{csrf_token}}`, cookie session.
**Body:**

```json
{
  "email": "{{customer_email}}",
  "otp": "{{six_digit_otp_from_email}}",
  "mat_khau": "{{new_customer_password}}",
  "nhap_lai_mat_khau": "{{new_customer_password}}"
}
```

Mật khẩu mới cần ít nhất 8 ký tự, có chữ thường và số; hai trường mật khẩu phải khớp.

**Response — 200** — OTP đã được tiêu thụ, session hiện tại bị hủy; khách cần đăng nhập lại:

```json
{
  "success": true,
  "message": "Đặt lại mật khẩu thành công, vui lòng đăng nhập lại",
  "data": null,
  "errors": null
}
```

**Lỗi:** `403` CSRF không hợp lệ; `422` dữ liệu/mật khẩu không hợp lệ, OTP sai/hết hạn/đã dùng, hoặc không còn Customer hoạt động; OTP sai có thể kèm `errors.remaining_attempts`. `429` vượt giới hạn verify theo email/IP. Khi lỗi, mật khẩu không bị đổi.

Endpoint gộp này được giữ tương thích với frontend hiện tại. Frontend mới nên chuyển sang luồng `start` → `verify-otp` → `reset`; endpoint cũ sẽ bị xóa sau khi frontend đã chuyển sang hai API mới.

## 12. Gửi lại OTP quên mật khẩu

### `POST /api/auth/forgot-password/resend`

**Headers:** `Content-Type: application/json`, `X-CSRF-Token: {{csrf_token}}`, cookie session.
**Body:**

```json
{"email": "{{customer_email}}"}
```

**Response — 200** — thông báo chung như API bắt đầu; không tiết lộ email có tài khoản hay không:

```json
{
  "success": true,
  "message": "Nếu email tồn tại, mã xác thực đã được gửi",
  "data": null,
  "errors": null
}
```

**Lỗi:** `403` CSRF không hợp lệ; `429` cooldown (60 giây) hoặc vượt giới hạn gửi (tối đa 5 lần/giờ theo email và IP); `500` lỗi hệ thống. Response `200` được trả trước khi thư gửi xong.

Các API `verify-otp`, `reset` và endpoint verify cũ được giới hạn tối đa 10 lần trong 15 phút theo mỗi email và IP. OTP vẫn tự vô hiệu sau 5 lần nhập sai. Ticket và OTP không được đặt trong URL.

## 13. Đăng nhập Admin — bước 1

**DEPRECATED — giữ tương thích frontend cũ.** Endpoint này dùng chung logic với `POST /api/auth/login`; không còn trả `403` riêng cho tài khoản không phải Admin. Response Admin vẫn là OTP pending, Customer hợp lệ có thể tạo phiên Customer.

### `POST /api/admin/auth/login`

**Headers:** `Content-Type: application/json`, `X-CSRF-Token: {{csrf_token}}`
**Body:** Không gửi email.

```json
{
  "so_dien_thoai": "{{adminPhone}}",
  "mat_khau": "{{adminPassword}}"
}
```

**Response — 200** (chưa phải phiên đăng nhập Admin; chỉ tạo trạng thái chờ OTP)

```json
{
  "success": true,
  "message": "Mã OTP đăng nhập Admin đã được gửi qua email",
  "data": {
    "otp_required": true,
    "email_masked": "ad****@example.invalid",
    "emails_masked": [
      "ad****@example.invalid",
      "se****@example.invalid"
    ],
    "expires_in_seconds": 300,
    "resend_after_seconds": 60
  },
  "errors": null
}
```

**Lỗi:** `403` tài khoản bị khóa hoặc CSRF không hợp lệ; `401` SĐT/mật khẩu sai, SĐT không tồn tại hoặc tài khoản không phải Admin dùng chung thông báo sai thông tin; `422` dữ liệu không hợp lệ; `429` giới hạn 5 lần sai hoặc cooldown/gửi OTP. Response `200` OTP pending được trả trước khi thư gửi xong.

OTP được gửi cùng một mã tới email chính của tài khoản lấy từ CSDL và tối đa hai email phụ cấu hình tùy chọn bằng `ADMIN_OTP_EXTRA_EMAILS` trong `backend/.env`. Chỉ lưu một hash OTP; response chỉ trả email đã che. Cấu hình sai định dạng hoặc quá hai email sẽ làm cấu hình mail không hợp lệ. Không lưu địa chỉ phụ trong CSDL/code/tài liệu và không ghi email/OTP vào log.

## 14. Xác thực OTP Admin — bước 2

### `POST /api/admin/auth/verify-otp`

**Headers:** `Content-Type: application/json`, cookie session pending và `X-CSRF-Token: {{csrf_token}}`
**Body:**

```json
{"otp": "{{adminOtp}}"}
```

**Response — 200** (OTP đã được tiêu thụ; session được nâng cấp thành Admin đã xác thực OTP)

```json
{
  "success": true,
  "message": "Đăng nhập Admin thành công",
  "data": {
    "user": {
      "id": 123,
      "ho_ten": "{{admin_name}}",
      "so_dien_thoai": "{{admin_phone}}",
      "email": "{{admin_email}}",
      "vai_tro": "Admin"
    }
  },
  "errors": null
}
```

**Lỗi:** `401` không có trạng thái chờ OTP hoặc pending đã hết hạn; `403` tài khoản Admin không còn khả dụng/CSRF không hợp lệ; `422` OTP sai, hết hạn hoặc đã dùng. OTP sai kèm `errors.remaining_attempts`; lần sai thứ 5 làm mất hiệu lực OTP và xóa pending.

## 15. Gửi lại OTP Admin

### `POST /api/admin/auth/otp/resend`

**Headers:** `Content-Type: application/json`, cookie session pending và `X-CSRF-Token: {{csrf_token}}`
**Body:** Không nhận email; có thể gửi `{}`.

**Response — 200**

```json
{
  "success": true,
  "message": "Đã gửi lại mã OTP đăng nhập Admin",
  "data": {
    "email_masked": "ad****@example.invalid",
    "emails_masked": [
      "ad****@example.invalid",
      "se****@example.invalid"
    ],
    "expires_in_seconds": 300,
    "resend_after_seconds": 60
  },
  "errors": null
}
```

**Lỗi:** `401` không có pending/OTP chờ; `403` CSRF không hợp lệ hoặc tài khoản Admin không còn khả dụng; `429` cooldown hoặc vượt giới hạn gửi. `200` xác nhận OTP mới đã được tạo; thư được gửi sau response.

### `POST /api/admin/auth/logout`

Đây là alias logout Admin tương thích; hành vi giống `POST /api/auth/logout`. Khi session còn dữ liệu, kể cả session pending OTP, cần cookie session cùng `X-CSRF-Token` hợp lệ; thiếu/sai token trả `403` với `errors.code = "CSRF_INVALID"`. Không có session hoặc session Admin hết hạn do idle (mặc định 30 phút) thì không cần CSRF và trả `200`, đồng thời xóa mọi trạng thái session/cookie. Lặp lại vẫn trả `200`. Session DB cart của Customer không bị ảnh hưởng; sau logout, `GET /api/admin/me` và `GET /api/auth/me` trả `401`.

## 16. Thông tin Admin hiện tại

### `GET /api/admin/me`

**Headers:** Cookie session Admin đã xác thực OTP. Không cần CSRF header.
**Body:** Không có.

**Response — 200**

```json
{
  "success": true,
  "message": "Thông tin tài khoản Admin hiện tại",
  "data": {
    "user": {
      "id": 123,
      "ho_ten": "{{admin_name}}",
      "so_dien_thoai": "{{admin_phone}}",
      "email": "{{admin_email}}",
      "vai_tro": "Admin"
    }
  },
  "errors": null
}
```

**Lỗi:** `401` chưa đăng nhập, session không hợp lệ hoặc tài khoản bị khóa; `403` sai vai trò hoặc session thiếu cờ xác thực OTP. Pending OTP không được xem là đăng nhập.

## 17. Danh mục công khai

### `GET /api/categories`

**Headers:** Không cần CSRF header; session cookie không bắt buộc.
**Query:** Không có.
**Body:** Không có.

Danh mục có `trang_thai = 1` mới được trả về theo `thu_tu`; danh mục bị ẩn cùng các sản phẩm thuộc danh mục đó không xuất hiện trong API công khai.

**Response — 200**

```json
{
  "success": true,
  "message": "Danh sách danh mục",
  "data": {
    "categories": [
      {
        "id": 1,
        "ten_danh_muc": "Nước giải khát",
        "slug": "nuoc-giai-khat",
        "icon": "droplet",
        "thu_tu": 1
      }
    ]
  },
  "errors": null
}
```

**Lỗi:** `500` nếu server không thể truy vấn danh mục.

Response `GET /api/categories` dùng `Cache-Control: public, max-age=300`. Các API khác mặc định `Cache-Control: no-store`; riêng sản phẩm giữ `no-store` vì giá thay đổi theo thời gian. JSON được nén gzip/deflate khi client hỗ trợ.

## 18. Danh sách sản phẩm công khai

### `GET /api/products`

**Headers:** Không cần CSRF header; session cookie không bắt buộc.
**Query tùy chọn:**

- `page`: trang bắt đầu từ 1, mặc định `1`.
- `per_page`: mặc định `12`, phạm vi `1`–`50`.
- `q`: tìm theo tên sản phẩm hoặc tên không dấu, tối đa 100 ký tự.
- `category_id`: id danh mục cần lọc.
- `sort`: `newest` (mặc định), `price_asc` hoặc `price_desc`.
- `min_price`, `max_price`: cận giá là số nguyên VND không âm (tối đa `999999999999`), `min_price <= max_price`. Lọc theo `gia_ban_hieu_luc` sau khi áp dụng khuyến mãi server; cận không gửi thì không giới hạn.
- `near_expiry=1`: chỉ lấy sản phẩm có lô còn hàng hết hạn trong số ngày cận hạn cấu hình; mặc định `0`.
- `now=YYYY-MM-DD`: giả lập ngày để kiểm thử khuyến mãi, chỉ được chấp nhận khi `APP_ENV=development`.

**Body:** Không có.

Chỉ sản phẩm và danh mục có `trang_thai = 1` được trả về. Danh sách chỉ gồm thông tin cho thẻ sản phẩm, không có mô tả dài hoặc tồn kho chính xác; `con_hang` là boolean. Ảnh dùng `anh_thumb`; API không trả ảnh kích thước lớn trong danh sách. `gia_goc`, `phan_tram_giam`, `gia_ban_hieu_luc` và `nhan_khuyen_mai` dùng cùng quy tắc giá hiệu lực như API chi tiết. Chỉ khi `nhan_khuyen_mai` là `CAN_HAN` mới có thêm `han_su_dung` của lô gần nhất còn hàng; sản phẩm khác không trả hạn sử dụng hoặc dữ liệu lô. Endpoint này dùng `Cache-Control: no-store`.

**Response — 200**

```json
{
  "success": true,
  "message": "Danh sách sản phẩm",
  "data": {
    "products": [
      {
        "id": 1,
        "ten_san_pham": "Nước suối 500ml",
        "gia_ban": 5000,
        "gia_goc": 5000,
        "phan_tram_giam": 0,
        "gia_ban_hieu_luc": 5000,
        "nhan_khuyen_mai": null,
        "anh_thumb": "placeholder-product.svg",
        "danh_muc": {
          "id": 1,
          "ten_danh_muc": "Nước giải khát",
          "slug": "nuoc-giai-khat"
        },
        "con_hang": true
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 12,
      "total": 1,
      "has_more": false
    }
  },
  "errors": null
}
```

**Lỗi:** `422` page/per_page/category_id/q/sort/min_price/max_price không hợp lệ hoặc min lớn hơn max; `500` lỗi truy vấn.

## 19. Chi tiết sản phẩm công khai

### `GET /api/products/{id}`

**Headers:** Không cần CSRF header; session cookie không bắt buộc.
**Path:** `id` là id sản phẩm dương.
**Body:** Không có.

**Response — 200**

```json
{
  "success": true,
  "message": "Chi tiết sản phẩm",
  "data": {
    "product": {
      "id": 1,
      "ten_san_pham": "Nước suối 500ml",
      "mo_ta": "Nước uống đóng chai tiện lợi",
      "anh": "placeholder-product.svg",
      "anh_thumb": "placeholder-product.svg",
      "don_vi_tinh": "chai",
      "gia_ban": 5000,
      "gia_goc": 5000,
      "phan_tram_giam": 50,
      "gia_ban_hieu_luc": 2500,
      "nhan_khuyen_mai": "CAN_HAN",
      "danh_muc": {
        "id": 1,
        "ten_danh_muc": "Nước giải khát",
        "slug": "nuoc-giai-khat"
      },
      "con_hang": true,
      "han_su_dung": "2026-11-30"
    }
  },
  "errors": null
}
```

Chỉ sản phẩm đang bán được trả về. Response không chứa số lượng tồn chính xác. Chỉ sản phẩm có `nhan_khuyen_mai = "CAN_HAN"` mới có trường `han_su_dung`, chỉ chứa hạn của lô gần nhất còn hàng; mọi sản phẩm khác không trả trường này hay thông tin lô. API Admin mới trả đủ hạn và lô.
**Lỗi:** `404` id không hợp lệ, sản phẩm không tồn tại hoặc đã ẩn; `500` lỗi truy vấn.

Ngoại lệ: sản phẩm đang giảm cận hạn (`nhan_khuyen_mai = "CAN_HAN"`) được trả `han_su_dung` gần nhất còn hàng để giải thích ưu đãi; không trả số lượng hoặc các dữ liệu lô khác. Sản phẩm giảm theo `THU_SAU` hoặc không giảm tuyệt đối không có trường hạn sử dụng. `?now=YYYY-MM-DD` chỉ hoạt động khi `APP_ENV=development`; môi trường khác trả `422`.

### `GET /api/products/{id}/suggestions`

Không cần CSRF hoặc đăng nhập. Trả tối đa 8 sản phẩm mua kèm: ưu tiên các ID Admin lưu trong `san_pham_mua_kem`, sau đó bổ sung sản phẩm cùng danh mục. Loại sản phẩm đang xem, sản phẩm/danh mục bị ẩn và sản phẩm hết hàng. Mỗi mục dùng giá hiệu lực do server tính; chỉ có `han_su_dung` khi sản phẩm thực sự nhận ưu đãi `CAN_HAN`.

**Response — 200:** `data.product_id` và `data.suggestions[]` với cấu trúc thẻ sản phẩm như danh sách công khai.

**Lỗi:** `404` sản phẩm không tồn tại/đang ẩn; `422` `now` sai định dạng hoặc không thuộc môi trường development; `500` lỗi truy vấn.

## 20. Khuyến mãi hiệu lực công khai

Giá khuyến mãi được tính theo giờ Việt Nam. Thứ Sáu chỉ giảm cho các sản phẩm đã được lưu trong chương trình `THU_SAU` đang hoạt động và còn trong thời hạn. Lô còn hàng có hạn sử dụng không muộn hơn hôm nay cộng số ngày cấu hình được áp dụng mức giảm cận hạn. Nếu đồng thời thỏa hai điều kiện, chỉ áp dụng mức giảm cao hơn, không cộng dồn. Chỉ sản phẩm có nhãn hiệu lực `CAN_HAN` mới trả hạn sử dụng của lô gần nhất còn hàng; sản phẩm khác không trả thông tin lô/hạn.

### `GET /api/products` và `GET /api/products/{id}`

Ngoài `gia_ban` (giá gốc để tương thích), mỗi sản phẩm có:

- `gia_goc`: giá niêm yết VND.
- `phan_tram_giam`: mức giảm hiệu lực, không cộng dồn.
- `gia_ban_hieu_luc`: giá VND sau khi làm tròn, không âm.
- `nhan_khuyen_mai`: `THU_SAU`, `CAN_HAN` hoặc `null`.
- Chỉ khi `nhan_khuyen_mai` là `CAN_HAN`, response có thêm `han_su_dung` của lô gần nhất còn hàng; nhãn khác không trả hạn hoặc dữ liệu lô.

Danh sách hỗ trợ `near_expiry=1` để chỉ lọc sản phẩm có lô cận hạn còn hàng. Tham số `now=YYYY-MM-DD` chỉ được dùng trong `APP_ENV=development`; gửi tham số này ở môi trường khác hoặc sai định dạng trả `422`.

### `GET /api/promotions/active`

Không cần CSRF hoặc đăng nhập. Trả các chương trình đang bật và trong thời hạn hôm nay, kèm sản phẩm đang hiển thị, danh mục đang hiển thị và còn hàng. Với chương trình `THU_SAU`, chỉ trả vào đúng thứ trong cấu hình (mặc định Thứ Sáu). Sản phẩm đã ẩn/hết hàng vẫn giữ trong danh sách Admin nhưng không xuất hiện công khai.

**Response — 200:** `data.promotions[]` gồm `id`, `ma_khuyen_mai`, `ten_chuong_trinh`, `loai`, `phan_tram_giam`, thời hạn và `products[]`. Sản phẩm kèm giá hiệu lực, nhãn khuyến mãi, `anh_thumb` và `con_hang`; không kèm lô hay hạn sử dụng. `?now=YYYY-MM-DD` chỉ dùng trong development.

## 21. Quản lý khuyến mãi Admin

Tất cả API dưới đây yêu cầu session Admin đã xác thực OTP. Mọi `POST`, `PUT`, `PATCH`, `DELETE` cần cookie session, `X-CSRF-Token` và `Content-Type: application/json`.

### `GET /api/admin/promotions`

Query tùy chọn: `page`, `per_page` (tối đa 50), `q` (mã/tên), `loai` (`THU_SAU`, `CAN_HAN`, `KHAC`), `trang_thai` (`0`/`1`). Trả mã, tên, mức giảm, thời hạn, trạng thái và số sản phẩm đã chọn.

### `GET /api/admin/promotions/{id}`

Trả thông tin chương trình, danh sách sản phẩm kèm `la_chon_thu_cong`/`hop_le`, `che_do_chon_sp` suy ra từ danh sách ghim, và cảnh báo số lượng/sản phẩm cần thay nếu chương trình Thứ Sáu có dưới 10 sản phẩm hợp lệ.

### `POST /api/admin/promotions` và `PUT /api/admin/promotions/{id}`

**Body mẫu:**

```json
{
  "ma_khuyen_mai": "FRIDAY-SAMPLE",
  "ten_chuong_trinh": "Ưu đãi Thứ Sáu",
  "loai": "THU_SAU",
  "phan_tram_giam": 10,
  "so_san_pham": 10,
  "san_pham_ids": [1, 2],
  "ngay_bat_dau": "2026-01-01 00:00:00",
  "ngay_ket_thuc": "2026-12-31 23:59:59",
  "trang_thai": 0
}
```

`san_pham_ids` là danh sách ghim, có thể bỏ qua khi sửa để giữ ghim hiện có. Thứ Sáu yêu cầu đúng 10 sản phẩm; hệ thống lưu ngay các ghim và bốc ngẫu nhiên phần còn lại từ sản phẩm đang bán, còn hàng, thuộc danh mục đang hiển thị. Việc chọn/lưu chạy trong một transaction và không random lại khi khách đọc API. Có thể lưu nháp nếu chưa đủ sản phẩm; kích hoạt khi chưa đủ 10 sản phẩm hợp lệ trả `422` kèm số lượng hiện có. `lich_chay_thu` của `THU_SAU` luôn là `5`. Với loại khác, danh sách gửi lên được lưu thủ công. Ngày có thể là `YYYY-MM-DD` hoặc `YYYY-MM-DD HH:MM:SS`.

**Response:** `201` khi tạo, `200` khi sửa. Mã trùng trả `409`; sản phẩm không tồn tại, ngày/mức giảm/trạng thái không hợp lệ trả `422`.

### `PATCH /api/admin/promotions/{id}/status`

Body `{"trang_thai": 1}` để kích hoạt hoặc `{"trang_thai": 0}` để tạm dừng. Kích hoạt chương trình Thứ Sáu kiểm tra và bốc bù ngẫu nhiên trong transaction; không đủ 10 sản phẩm hợp lệ trả `422`.

### `POST /api/admin/promotions/{id}/random-products`

Bốc lại phần ngẫu nhiên và giữ nguyên mọi sản phẩm Admin đã ghim. Kết quả được lưu; không bốc lại ở request khách hàng. Chương trình Thứ Sáu đang bật chỉ được cập nhật nếu vẫn đủ 10 sản phẩm hợp lệ.

### `DELETE /api/admin/promotions/{id}`

Xóa chương trình chưa được dùng trong đơn hàng (`200`). Nếu đã dùng, trả `409` và chỉ cho phép tạm dừng.

**Lỗi chung:** `401` chưa đăng nhập; `403` sai vai trò, chưa xác thực OTP hoặc CSRF sai; `404` không tồn tại; `409` mã trùng/chương trình đã gắn đơn hàng; `422` tham số hoặc dữ liệu không hợp lệ, hoặc không đủ sản phẩm để kích hoạt; `500` lỗi hệ thống. Thao tác Admin được ghi log với Admin ID, hành động và ID chương trình, không ghi payload nhạy cảm.

## 22. Quản lý danh mục Admin

Tất cả API trong mục này yêu cầu cookie session Admin đã đăng nhập và xác thực OTP. Mọi request ghi dữ liệu phải gửi `X-CSRF-Token` lấy từ `GET /api/csrf`, cookie session và `Content-Type: application/json`.

### `GET /api/admin/categories`

Trả tất cả danh mục, gồm cả danh mục ẩn, với `id`, `ten_danh_muc`, `slug`, `icon`, `thu_tu`, `trang_thai`.

**Response — 200**

```json
{
  "success": true,
  "message": "Danh sách danh mục",
  "data": {
    "categories": [
      {
        "id": 1,
        "ten_danh_muc": "Nước giải khát",
        "slug": "nuoc-giai-khat",
        "icon": "droplet",
        "thu_tu": 1,
        "trang_thai": 1
      }
    ]
  },
  "errors": null
}
```

### `POST /api/admin/categories`

**Body:** Chỉ nhận `ten_danh_muc` và `thu_tu`; slug được tự tạo duy nhất, icon đặt mặc định `box`.

```json
{"ten_danh_muc": "Đồ khô", "thu_tu": 6}
```

Tên là bắt buộc và không trùng; slug tự tạo từ tên, bỏ dấu, chữ thường, gạch ngang; nếu trùng slug, thêm hậu tố số. `thu_tu` tùy chọn. API không nhận `slug`, `icon` hoặc `nhom_con`.
**Response — 201:** `{"success":true,"message":"Đã tạo danh mục","data":{"id":12},"errors":null}`

### `PUT /api/admin/categories/{id}`

**Body:** giống API tạo danh mục. Tên mới không được trùng; slug được cập nhật tự động và duy nhất.
**Response — 200:** `{"success":true,"message":"Đã cập nhật danh mục","data":{"id":12},"errors":null}`

### `PATCH /api/admin/categories/{id}/visibility`

**Body:** `{"trang_thai": 0}` để ẩn, `{"trang_thai": 1}` để hiện. Danh mục còn sản phẩm chỉ có thể ẩn, không thể xóa.
**Response — 200:** `{"success":true,"message":"Đã cập nhật trạng thái danh mục","data":{"id":12,"trang_thai":0},"errors":null}`

### `DELETE /api/admin/categories/{id}`

Chỉ Admin đã hoàn tất OTP và gửi CSRF hợp lệ. Danh mục chỉ bị xóa hẳn khi không còn bất kỳ sản phẩm nào thuộc danh mục, kể cả sản phẩm ẩn hoặc hết hàng; thứ tự `thu_tu` của danh mục khác không bị thay đổi.

- **200:** xóa danh mục rỗng; `data` gồm `id` và `deleted: true`.
- **404:** ID không hợp lệ hoặc danh mục không tồn tại (bao gồm lần xóa lặp lại).
- **409:** danh mục còn sản phẩm; không xóa và gợi ý dùng chức năng Ẩn. `errors.code` là `CATEGORY_HAS_PRODUCTS`, `errors.so_san_pham` là tổng số sản phẩm.
- **401/403:** chưa đăng nhập / sai vai trò hoặc chưa xác thực OTP / CSRF không hợp lệ.

Ví dụ lỗi `409`:

```json
{
  "success": false,
  "message": "Danh mục còn sản phẩm; hãy dùng chức năng Ẩn danh mục thay vì xóa",
  "data": null,
  "errors": {
    "code": "CATEGORY_HAS_PRODUCTS",
    "so_san_pham": 2
  }
}
```

## 23. Quản lý sản phẩm Admin

Các API yêu cầu Admin đã xác thực OTP, cookie session và CSRF cho `POST`, `PUT`, `PATCH`, `DELETE`; mọi response API Admin dùng `Cache-Control: no-store`. Contract sản phẩm dùng `ten`, `danh_muc_id`, `gia`, `don_vi_tinh`, `mo_ta`, `anh`; tạo/sửa còn có thể nhận `muc_ton_toi_thieu` là số nguyên JSON từ `0` đến `2147483647`. Nếu bỏ qua khi tạo, giá trị mặc định lấy từ `business.php`; khi sửa, bỏ qua thì giữ nguyên. `gia` phải là JSON number nguyên dương (không nhận chuỗi hay số thập phân), tối đa `999999999` VND; response trả số nguyên để frontend tự định dạng. Response ảnh có `anh` (800×800) và `anh_thumb` (400×400). Nội dung HTML bị loại bỏ trước khi lưu. Khi tạo, `so_luong_ton` tùy chọn (số nguyên JSON từ 0 đến 2147483647), mặc định 0; nếu lớn hơn 0 thì bắt buộc gửi `ngay_san_xuat` và `han_su_dung` hợp lệ. Tồn ban đầu được tạo thành phiếu nhập, chi tiết, lô và lịch sử kho trong cùng transaction. Khi sửa, không cho gửi `so_luong_ton`; dùng API Nhập kho hoặc Điều chỉnh tồn. Trạng thái không nhận từ payload cập nhật. API từ chối các trường cũ `ten_san_pham`, `gia_ban`, `hinh_anh`, `nhom_con`, `huong_vi`, `dong_goi`; nếu các cột nhóm con/hương vị/đóng gói tồn tại trong CSDL thì không dùng/xóa dữ liệu đó.

### `GET /api/admin/products`

**Query tùy chọn:** `page` (mặc định 1), `per_page` (mặc định 20, tối đa 50), `q`, `category_id`, `trang_thai` (`0` hoặc `1`). Không lọc trạng thái thì trả cả sản phẩm đang bán và đang ẩn.
**Response — 200:** `data.products` kèm `data.pagination`; mỗi sản phẩm có `id`, `danh_muc_id`, `ten_danh_muc`, `ten`, `gia` (JSON integer), `don_vi_tinh`, `mo_ta`, `anh`, `anh_thumb` (có thể `null` nếu ảnh được lưu nguyên bản khi GD chưa bật), `so_luong_ton`, `so_luong_kha_dung`, `so_luong_het_han`, `so_lo`, `muc_ton_toi_thieu`, `trang_thai`.

Các field tồn kho cho giao diện Admin:
- `so_luong_ton`: giữ tương thích, bằng `so_luong_kha_dung`, không đọc từ cột tồn cũ.
- `so_luong_kha_dung`: tổng lượng còn lại trong các lô hợp lệ chưa hết hạn, dùng cùng điều kiện `StockQuery` như API khách/FEFO.
- `so_luong_het_han`: tổng `so_luong_con` của các lô hợp lệ đã hết hạn; không cộng vào lượng bán được.
- `so_lo`: số lô hợp lệ còn số lượng dương, gồm cả lô hết hạn.

### `GET /api/admin/products/{id}`

Trả các trường sản phẩm như danh sách, cùng `tong_ton_kho` (bằng `so_luong_kha_dung`), `so_luong_kha_dung`, `so_luong_het_han`, `so_lo`, `han_su_dung_gan_nhat` và danh sách `lo_hang` còn tồn có số lượng từng lô; `404` nếu không tồn tại.

### `POST /api/admin/products`

**Body:**

```json
{
  "ten": "Bánh quy mẫu",
  "danh_muc_id": 1,
  "gia": 25000,
  "don_vi_tinh": "gói",
  "mo_ta": "Mô tả sản phẩm",
  "anh": null,
  "muc_ton_toi_thieu": 5,
  "so_luong_ton": 0
}
```

`muc_ton_toi_thieu` tùy chọn; nếu bỏ qua sẽ dùng `stock.low_stock_threshold_default` trong `backend/config/business.php`. `so_luong_ton` tùy chọn; mặc định 0 và không tạo phiếu/lô. Nếu nhập số dương, body phải kèm ngày lô:

```json
{
  "so_luong_ton": 12,
  "ngay_san_xuat": "2026-11-01",
  "han_su_dung": "2027-11-01"
}
```

Ngày sản xuất không được ở tương lai; hạn sử dụng phải sau ngày sản xuất và còn hiệu lực. Thiếu/sai số lượng hoặc ngày trả `422`. Sản phẩm, phiếu nhập tồn đầu kỳ, dòng phiếu, lô và lịch sử kho được lưu atomically; tồn khả dụng và cột tồn bản sao được đồng bộ. `so_luong_ton: 0` không cần ngày và không tạo phiếu/lô.
**Response — 201:** `{"success":true,"message":"Đã tạo sản phẩm","data":{"id":25},"errors":null}`

### `PUT /api/admin/products/{id}`

Nhận các trường dữ liệu sản phẩm như API tạo; `muc_ton_toi_thieu` tùy chọn, nếu bỏ qua thì giữ nguyên. `so_luong_ton` không được nhận khi sửa; nếu có, trả `422` hướng dẫn dùng Nhập kho hoặc Điều chỉnh tồn. Không thay đổi tồn kho hoặc ngày sản xuất/hạn sử dụng.
**Response — 200:** `{"success":true,"message":"Đã cập nhật sản phẩm","data":{"id":25},"errors":null}`

### `PUT /api/admin/products/{id}/cross-sell`

Thay danh sách sản phẩm mua kèm trong `san_pham_mua_kem`. Body nhận `san_pham_ids`: mảng tối đa 8 ID nguyên dương, không trùng và không chứa ID sản phẩm hiện tại; mảng rỗng sẽ xóa toàn bộ lựa chọn. Mọi ID phải tồn tại.

```json
{"san_pham_ids": [2, 3]}
```

**Response — 200:** trả `data.san_pham_id` và danh sách `data.san_pham_ids` đã lưu. **Lỗi:** `401/403` chưa xác thực Admin hoặc CSRF sai; `404` sản phẩm gốc không tồn tại; `422` danh sách/ID không hợp lệ.

### `PATCH /api/admin/products/{id}/visibility`

**Body:** `{"trang_thai": 0}` để ẩn, `{"trang_thai": 1}` để hiện.
**Response — 200:** `{"success":true,"message":"Đã cập nhật trạng thái sản phẩm","data":{"id":25,"trang_thai":0},"errors":null}`

### `DELETE /api/admin/products/{id}`

Sản phẩm chỉ được xóa cứng khi chưa có lô hàng, đơn hàng, chi tiết giỏ hàng hoặc lịch sử kho. Khi xóa cứng thành công (`200`), các liên kết không phải lịch sử được dọn và file ảnh cùng thumbnail thuộc `uploads/products/` được xóa. Nếu có lịch sử hoặc đang được tham chiếu trong giỏ, không xóa và trả `409` với `errors.code = PRODUCT_HAS_HISTORY`; response gợi ý dùng `PATCH /api/admin/products/{id}/visibility` với `{"trang_thai":0}` để ngừng bán. Lệnh xóa không tự ẩn sản phẩm. ID không tồn tại trả `404`; Admin cần xác thực OTP và CSRF hợp lệ.

**Lỗi quyền:** `401` chưa đăng nhập; `403` sai vai trò, chưa xác thực OTP hoặc CSRF không hợp lệ.

### `POST /api/admin/products/{id}/image`

Gửi `multipart/form-data` với trường tệp `image`, cookie Admin và `X-CSRF-Token` (không tự đặt `Content-Type` để client tạo multipart boundary). Chỉ nhận JPEG, PNG hoặc WebP; kích thước tối đa 2 MB. MIME được kiểm bằng `finfo`; GD giải mã rồi tạo ảnh vuông 800×800 và thumbnail 400×400 trên nền trắng, giữ trọn ảnh theo tỉ lệ (không crop), chất lượng khoảng 82. Ảnh được mã hóa lại nên EXIF bị loại bỏ. Ưu tiên WebP nếu encoder GD khả dụng, nếu không thì JPEG. Tên file ngẫu nhiên trong `backend/uploads/products/`; ảnh cũ chỉ bị xóa sau khi các file mới được lưu và cập nhật CSDL thành công. Nếu GD chưa bật, vẫn trả `200`, lưu ảnh gốc theo MIME đã kiểm tra và trả cảnh báo cùng `anh_thumb: null`.

**Response — 200:**

```json
{
  "success": true,
  "message": "Đã cập nhật ảnh sản phẩm",
  "data": {
    "id": 25,
    "anh": "uploads/products/0123456789abcdef0123456789abcdef.webp",
    "anh_thumb": "uploads/products/0123456789abcdef0123456789abcdef_thumb.webp",
    "url": "http://localhost/monsmokee/backend/uploads/products/0123456789abcdef0123456789abcdef.webp",
    "thumb_url": "http://localhost/monsmokee/backend/uploads/products/0123456789abcdef0123456789abcdef_thumb.webp"
  },
  "errors": null
}
```

**Lỗi chung:** `401` chưa đăng nhập; `403` không phải Admin/OTP chưa xác thực hoặc CSRF sai; `404` danh mục/sản phẩm không tồn tại; `409` tên danh mục trùng hoặc xóa sản phẩm bị cản bởi liên kết; `413` tệp vượt giới hạn cấu hình PHP; `422` dữ liệu không hợp lệ hoặc ảnh sai loại/kích thước; `500` lỗi hệ thống.

Mọi thao tác ghi thành công được ghi vào `backend/storage/logs/admin_audit.log` dưới dạng thời gian, Admin ID, hành động, loại bản ghi và ID; không ghi payload, mật khẩu hay OTP.

Ảnh tĩnh trong `backend/uploads/products/` được cache `public, max-age=31536000, immutable` vì tên file ngẫu nhiên, và thư mục uploads chặn thực thi PHP. Nếu GD chưa bật, ảnh vẫn được lưu nguyên bản sau khi kiểm tra MIME thật; response có `warning`, `anh_thumb` và `thumb_url` là `null`, đồng thời ghi cảnh báo vào log. Khi GD đã bật, chạy `php backend/scripts/regenerate_images.php` từ thư mục gốc để chuẩn hóa ảnh cũ; script chỉ xóa ảnh cũ sau khi đã ghi xong cả hai biến thể và cập nhật các bản ghi CSDL.

## 24. Phiếu nhập kho, lô hàng và lịch sử kho Admin

Tất cả API dưới đây yêu cầu Admin đã đăng nhập và xác thực OTP. Mọi `POST` cần cookie session, `Content-Type: application/json` và `X-CSRF-Token` lấy từ `GET /api/csrf`.

Nguồn sự thật của tồn khả dụng là tổng `so_luong_con` từ các lô có số lượng dương, hạn sử dụng chưa qua theo ngày Việt Nam và phiếu nhập hợp lệ (`HOAN_THANH`); lô cũ không có hạn vẫn được tính theo cùng điều kiện FEFO. Danh sách/chi tiết công khai, tìm kiếm, gợi ý, giỏ hàng, checkout, thao tác Admin và thống kê đều dùng công thức chung trong `StockQuery`. `san_pham.so_luong_ton` chỉ là bản sao đồng bộ sau thao tác ghi, không phải nguồn đọc. Lô hết hạn không bán được nhưng vẫn hiện trong thống kê Admin và danh sách lô hết hạn. Lịch sử kho là biến động đã ghi trong `lich_su_kho`, không phải phép tính lại tồn khả dụng; tồn khả dụng hiện tại có thể thấp hơn tổng lịch sử do lô hết hạn hoặc phiếu nhập không còn hợp lệ.

Migration `013_batch_stock_source.sql` tạo lô/phiếu/lịch sử tồn đầu kỳ cho sản phẩm chưa có lô nhưng còn tồn ở cột cũ. Sản phẩm đã có lô không được tự bù lô; migration chỉ đồng bộ cột bản sao theo tồn khả dụng và trả danh sách các trường hợp cột cũ lệch tổng lô trước khi đồng bộ. Có thể chạy lại migration an toàn; xem hướng dẫn triển khai ở README.

### `POST /api/admin/stock-receipts`

Tạo phiếu nhập, chi tiết, lô, đồng bộ bản sao tồn và ghi lịch sử trong một transaction. Ngày nhập dùng `YYYY-MM-DD` và không được ở tương lai. Mỗi dòng bắt buộc có `ngay_san_xuat` theo `YYYY-MM-DD`; ngày sản xuất không được ở tương lai hoặc sau ngày nhập. `han_su_dung` bắt buộc, phải sau cả ngày sản xuất và ngày nhập, và chưa hết hạn. Hai ngày được lưu ở chi tiết phiếu và lô; dữ liệu ngày của lô cũ có thể là `NULL`.

**Body:**

```json
{
  "nha_cung_cap": "Nhà cung cấp mẫu",
  "ngay_nhap": "2026-11-23",
  "ghi_chu": "Nhập hàng",
  "chi_tiet": [
    {
      "san_pham_id": 1,
      "so_luong": 12,
      "gia_nhap": 8000,
      "ngay_san_xuat": "2026-11-20",
      "han_su_dung": "2027-11-23",
      "so_lo": "LOT-2026-11"
    }
  ]
}
```

Mỗi phiếu nhận 1–100 dòng; số lượng là số nguyên dương, giá nhập là số nguyên không âm. Sản phẩm phải tồn tại và đang hiển thị. Nếu bất kỳ dòng nào không hợp lệ, không ghi dữ liệu nào.

**Response — 201:**

```json
{
  "success": true,
  "message": "Đã tạo phiếu nhập kho",
  "data": {"id": 15, "ma_phieu": "PN2611230123456789AB", "tong_tien_nhap": 96000},
  "errors": null
}
```

### `GET /api/admin/stock-receipts`

Query tùy chọn `page`, `per_page` (tối đa 50), `from_date`, `to_date` theo `YYYY-MM-DD`. Trả phiếu đã hoàn thành và đã hủy cùng tổng số dòng, nhà cung cấp, ngày nhập, ghi chú, trạng thái và tổng tiền.

### `GET /api/admin/stock-receipts/{id}`

Trả phiếu cùng các dòng hàng, số lô, hạn sử dụng và số lượng lô còn lại; `404` nếu không tồn tại.

### `POST /api/admin/stock-receipts/{id}/cancel`

Hủy trong transaction sau khi khóa phiếu, chi tiết, lô và sản phẩm. Chỉ hủy nếu mỗi lô còn nguyên số lượng nhập; nếu đã xuất hàng, thiếu lô hoặc phiếu đã hủy thì trả `409`, kèm `errors.reason`. Hủy thành công đặt số lượng còn trong lô về 0, đồng bộ lại bản sao tồn từ các lô còn khả dụng, ghi lịch sử và đánh dấu phiếu `DA_HUY`.

### `GET /api/admin/batches`

Trả lô còn hàng, sắp theo hạn sử dụng gần nhất. Query tùy chọn `product_id`, `expiring_within_days` (1–3650) hoặc `expired=1`; không kết hợp hai bộ lọc hạn cùng lúc. Đây là API tra cứu lô/hạn sử dụng chỉ dành cho Admin.

### `GET /api/admin/stock-history`

Query tùy chọn `product_id`, `page`, `per_page` (tối đa 50). Mỗi dòng `data.history[]` trả `ma_phieu` (mã phiếu nhập liên quan, `null` nếu không gắn phiếu), `loai_giao_dich`, số lượng thay đổi có dấu, tồn sau giao dịch, tham chiếu, người thực hiện và thời gian. Phiếu tồn đầu kỳ, gồm `PNOPEN013` và phiếu tạo khi thêm sản phẩm có tồn ban đầu, dùng loại riêng `TON_DAU_KY`; các loại cũ `NHAP_KHO`, `BAN_HANG`, `HUY_DON`, `DIEU_CHINH` vẫn được giữ. Migration 014 thêm loại này an toàn và phân loại lại các bản ghi tồn đầu kỳ cũ. `pagination.total` là số bản ghi lịch sử, không phải tổng số lượng tồn; tồn khả dụng hiện tại được tính từ lô hợp lệ. Tổng biến động lịch sử có thể khác tồn khả dụng hiện tại do lô hết hạn hoặc phiếu nhập không còn hợp lệ.

### Chi tiết sản phẩm Admin

`GET /api/admin/products/{id}` trả thêm `tong_ton_kho`, `lo_hang` còn tồn và `han_su_dung_gan_nhat`. API công khai chỉ trả `han_su_dung` cho sản phẩm đang giảm cận hạn; đầy đủ lô, số lượng và hạn chi tiết chỉ xuất hiện ở API Admin.

**Lỗi chung:** `401` chưa đăng nhập; `403` sai vai trò, chưa xác thực OTP hoặc CSRF sai; `404` không tìm thấy phiếu/sản phẩm; `409` không thể hủy phiếu; `422` dữ liệu dòng nhập, ngày, số lượng, giá hoặc bộ lọc không hợp lệ; `500` lỗi hệ thống.

### `GET /api/admin/inventory/low-stock`

Trả danh sách sản phẩm có tồn khả dụng `<= muc_ton_toi_thieu`, gồm ID, tên, tồn hiện tại và ngưỡng. Ngưỡng có thể đặt khi tạo/sửa sản phẩm; mặc định lấy `stock.low_stock_threshold_default` trong `business.php`.

**Response — 200:** `data.products[]`; API chỉ dành cho Admin đã xác thực OTP.

### `GET /api/admin/inventory/expiring`

Query tùy chọn `days` là số nguyên từ 1 đến 3650; mặc định lấy `promotion.near_expiry_days` trong cấu hình nghiệp vụ. Trả lô còn tồn có hạn từ hôm nay đến hết ngày hôm nay cộng `days`, gồm ngày sản xuất/hạn dùng. Đây là API Admin; lô cũ có thể trả ngày `null`.

**Response — 200:** `data.batches[]`; `422` nếu `days` không hợp lệ.

### `POST /api/admin/inventory/adjust`

Yêu cầu Admin đã xác thực OTP, cookie session và CSRF. Body:

```json
{
  "san_pham_id": 1,
  "so_luong_moi": 8,
  "ly_do": "Kiểm kê định kỳ",
  "ngay_san_xuat": "2026-11-20",
  "han_su_dung": "2027-11-23"
}
```

`so_luong_moi` là tổng tồn khả dụng mới, số nguyên từ 0 đến giới hạn kho; `ly_do` bắt buộc (tối đa 255 ký tự). Trong transaction, khóa sản phẩm và các lô bằng `SELECT ... FOR UPDATE`; tồn hiện tại được tính từ lô, không đọc cột bản sao cũ. Khi giảm, trừ theo FEFO; khi tăng, bắt buộc ngày sản xuất và hạn sử dụng hợp lệ rồi tạo lô điều chỉnh. Sau đó đồng bộ `san_pham.so_luong_ton` và ghi lịch sử `DIEU_CHINH`, chênh lệch có dấu, tồn sau điều chỉnh, Admin ID và lý do. Không cho tồn âm. Cột tồn cũ bị lệch không làm thao tác thất bại; xung đột giữa các lô bị khóa vẫn trả `409`.

**Response — 200:** `data` gồm tồn trước/sau, chênh lệch và ID lịch sử. **Lỗi:** `401/403` chưa xác thực Admin hoặc CSRF sai; `404` sản phẩm không tồn tại; `409` tồn sản phẩm và lô không khớp; `422` số lượng, lý do hoặc ngày lô không hợp lệ.

Mọi thao tác tạo/hủy phiếu nhập được ghi vào `backend/storage/logs/admin_audit.log`, chỉ gồm Admin ID, hành động và ID phiếu. Khi triển khai bán hàng, hệ thống phải xuất lô có hạn sử dụng gần nhất trước (FEFO) trong cùng transaction với việc giảm tồn; cập nhật kho có điều kiện và khóa hàng để tồn không âm.

## 25. Khu vực giao hàng, báo phí ship và thông tin cửa hàng

### `GET /api/shipping/areas`

Trả danh sách khu vực đang hỗ trợ giao hàng dưới dạng danh sách phẳng có `tinh`, `quan_huyen`, `phuong_xa`, `id` và `khoang_cach_km`. Dropdown có thể lấy danh sách tỉnh duy nhất, sau đó lọc bằng `?tinh=...` và `?tinh=...&quan_huyen=...`.

**Response — 200:**

```json
{
  "success": true,
  "message": "Danh sách khu vực giao hàng",
  "data": {
    "areas": [
      {
        "id": 1,
        "tinh": "Quảng Bình",
        "quan_huyen": "TP. Đồng Hới",
        "phuong_xa": "Phường Phú Hải",
        "khoang_cach_km": 0.0
      }
    ]
  },
  "errors": null
}
```

### `POST /api/shipping/quote`

**Headers:** `Content-Type: application/json`, cookie session, `X-CSRF-Token`.
**Body:**

```json
{"khu_vuc_id": 1, "tien_hang_sau_giam": 50000}
```

**Response — 200:**

```json
{
  "success": true,
  "message": "Báo phí giao hàng tạm tính",
  "data": {
    "phi_ship_tam_tinh": 15000,
    "mien_phi": false,
    "ly_do": "Phí vận chuyển tạm tính theo khu vực",
    "cho_phep_cod": true,
    "ly_do_khong_cod": null,
    "khoang_cach_km": 4.8,
    "giao_duoc": true
  },
  "errors": null
}
```

Các ngưỡng được đọc từ `backend/config/business.php`: miễn phí nếu tiền hàng sau giảm đạt `free_ship_min_order` hoặc khoảng cách không vượt `free_ship_max_km`; ngoài hai điều kiện đó, phí chuẩn `fee_default` áp dụng từ `delivery_min_order` trở lên trong bán kính `max_service_km`. Đơn dưới ngưỡng giao tối thiểu và ở ngoài bán kính miễn phí chỉ hỗ trợ Click & Collect. Ngoài bán kính phục vụ hoặc khu vực tắt thì `giao_duoc=false`. COD chỉ được bật khi đạt `cod_min_order` và khu vực thuộc `service_area`; trường hợp khác trả lý do và gợi ý Click & Collect. Phí trả về chỉ là tạm tính, Admin chốt phí thực tế ở bước đơn hàng.

Theo cấu hình hiện tại, khoảng cách đúng `2.5 km` được miễn phí; tại `2.6 km`, đơn từ `50.000` đến dưới `150.000 VND` chịu phí `15.000 VND`; từ `150.000 VND` được miễn phí trong toàn vùng phục vụ. `6.0 km` vẫn trong vùng, còn `6.1 km` và khu vực `ho_tro=0` không giao được bất kể giá trị đơn.

**Lỗi:** `403` CSRF không hợp lệ; `422` ID khu vực hoặc tiền hàng không hợp lệ; `500` lỗi hệ thống.

### `GET /api/store-info`

Trả tên, địa chỉ, hotline, giờ mở cửa và ngày hoạt động từ cấu hình `store` trong `backend/config/business.php`. Hotline được đọc từ biến môi trường tùy chọn `STORE_HOTLINE` qua lớp `Env`; server chỉ giữ chữ số và dấu `+`, chấp nhận 8–15 chữ số với dấu cộng tùy chọn ở đầu. Biến thiếu hoặc không hợp lệ trả `hotline: null`. `khung_gio_nhan_click_collect` liệt kê các khoảng giờ nhận hàng; hiện cửa hàng nhận từ 07:00–12:00 và 13:00–21:30 mỗi ngày từ Thứ 2 đến Chủ nhật. Response thành công là `200`; lỗi hệ thống là `500`.

```json
{
  "success": true,
  "message": "Thông tin cửa hàng",
  "data": {
    "ten_cua_hang": "MON SMOKEE",
    "dia_chi": "423 Quang Trung, Phường Phú Hải, TP. Đồng Hới",
    "hotline": null,
    "gio_mo_cua": "07:00",
    "gio_dong_cua": "21:30",
    "ngay_hoat_dong": "Thứ 2 đến Chủ nhật",
    "khung_gio_nhan_click_collect": [
      {"gio_bat_dau": "07:00", "gio_ket_thuc": "12:00"},
      {"gio_bat_dau": "13:00", "gio_ket_thuc": "21:30"}
    ]
  },
  "errors": null
}
```

Đặt hotline tại `STORE_HOTLINE` trong `backend/.env` của môi trường triển khai; không ghi giá trị hotline vào mã nguồn, tài liệu, test hoặc `smoke.http`.

## 26. Admin quản lý khu vực giao hàng

Tất cả API yêu cầu Admin đã đăng nhập và xác thực OTP; mọi thao tác ghi cần cookie session và `X-CSRF-Token`. Địa chỉ khu vực không được trùng tổ hợp tỉnh/quận-huyện/phường-xã; khoảng cách là số không âm, tối đa một chữ số thập phân. Không có API xóa cứng; khu vực đã dùng trong đơn có thể được tắt bằng trạng thái `ho_tro=0`.

### `GET /api/admin/delivery-areas`

Trả `200` và tất cả khu vực, gồm khu vực đang tắt:

```json
{
  "success": true,
  "message": "Danh sách khu vực giao hàng",
  "data": {
    "areas": [
      {
        "id": 1,
        "tinh": "Quảng Bình",
        "quan_huyen": "TP. Đồng Hới",
        "phuong_xa": "Phường Phú Hải",
        "khoang_cach_km": 0.0,
        "ho_tro": 1
      }
    ]
  },
  "errors": null
}
```

### `POST /api/admin/delivery-areas`

**Body:**

```json
{
  "tinh": "Quảng Bình",
  "quan_huyen": "TP. Đồng Hới",
  "phuong_xa": "Khu vực mẫu",
  "khoang_cach_km": 3.2,
  "ho_tro": 1
}
```

Trả `201` và ID mới. `409` nếu địa chỉ đã tồn tại; `422` nếu tên, khoảng cách hoặc trạng thái không hợp lệ.

### `PUT /api/admin/delivery-areas/{id}`

Nhận các trường giống POST để cập nhật đầy đủ khu vực. Trả `200`; `404` nếu không tồn tại; `409` nếu trùng; `422` nếu dữ liệu sai.

### `PATCH /api/admin/delivery-areas/{id}/status`

Body `{"ho_tro": 0}` để tắt hoặc `{"ho_tro": 1}` để bật khu vực. Trả `200`; `404` nếu ID không tồn tại; `422` nếu trạng thái không phải 0/1.

Thao tác tạo, sửa và bật/tắt được ghi vào `backend/storage/logs/admin_audit.log` với Admin ID, hành động và ID khu vực.
Lỗi chung: `401` chưa đăng nhập; `403` sai vai trò, chưa xác thực OTP hoặc CSRF sai; `404` không tìm thấy khu vực; `409` địa chỉ trùng; `422` dữ liệu không hợp lệ; `500` lỗi hệ thống.

## 27. Hồ sơ và đổi mật khẩu

Hồ sơ hiện lưu `ho_ten`; schema chưa có ngày sinh hoặc giới tính. Không cho phép đổi số điện thoại/email qua các endpoint này; thay đổi các thông tin đó cần được bổ sung sau bằng luồng OTP riêng. Khi cập nhật tên, server trim khoảng trắng, loại bỏ thẻ HTML và chỉ chấp nhận từ 2 đến 100 ký tự. Những trường khác gửi kèm bị bỏ qua.

Customer xem hồ sơ bằng `GET /api/auth/me`; Admin dùng `GET /api/admin/me`. Response update có cùng cấu trúc `data.user` như endpoint GET tương ứng.

### `PUT /api/profile`

Yêu cầu session Customer đang hoạt động, CSRF header và `Content-Type: application/json`.

```json
{"ho_ten": "{{customer_name}}"}
```

**Response — 200:** `data.user` gồm `id`, `ho_ten`, `so_dien_thoai`, `email`, `vai_tro`. `422` nếu tên không hợp lệ với `errors.ho_ten`; `401` nếu chưa đăng nhập/phiên hết hạn; `403` nếu CSRF sai hoặc vai trò không phải Customer.

### `PUT /api/admin/me`

Yêu cầu Admin đã hoàn thành OTP, CSRF header và `Content-Type: application/json`. Chỉ `ho_ten` được cập nhật. Nếu client gửi kèm `email`, `so_dien_thoai`, `vai_tro` hoặc trường khác, API chấp nhận request và bỏ qua im lặng các trường đó; response vẫn `200` khi `ho_ten` hợp lệ, các giá trị trong CSDL không thay đổi. Đổi email hoặc SĐT cần luồng OTP riêng và sẽ làm sau.

```json
{"ho_ten": "{{admin_name}}"}
```

**Response — 200:** cùng cấu trúc `data.user` với `GET /api/admin/me`. `422` tên không hợp lệ với `errors.ho_ten`; trường email/SĐT/vai trò gửi kèm không gây `422`; `401` chưa đăng nhập hoặc Admin chưa xác thực OTP; `403` Customer/role khác hoặc CSRF sai.

### `PATCH /api/profile/password` và `PATCH /api/admin/me/password`

Yêu cầu đúng vai trò đang đăng nhập; Admin phải hoàn thành OTP. Cần CSRF header và `Content-Type: application/json`.

```json
{
  "mat_khau_hien_tai": "{{current_password}}",
  "mat_khau_moi": "{{new_password}}",
  "xac_nhan_mat_khau_moi": "{{new_password}}"
}
```

Mật khẩu mới phải có ít nhất 8 ký tự, gồm chữ thường và chữ số; phải khác mật khẩu hiện tại và khớp xác nhận. Body dùng `mat_khau_hien_tai`, `mat_khau_moi`, `xac_nhan_mat_khau_moi`. Mỗi lỗi validation trả trong `errors` theo đúng tên ô: `mat_khau_hien_tai` cho thiếu/sai mật khẩu hiện tại; `mat_khau_moi` cho mật khẩu yếu hoặc trùng mật khẩu hiện tại; `xac_nhan_mat_khau_moi` cho thiếu hoặc xác nhận không khớp. Có thể trả nhiều lỗi trường cùng lúc. Mật khẩu hiện tại sai trả `422` (không phải `401`). Sau tối đa 5 lần nhập sai trong 15 phút theo tài khoản, lần tiếp theo trả `429` và `errors.retry_after`. Đổi thành công trả `200`, `data: null`; server băm mật khẩu, tái tạo session ID và vô hiệu hóa reset ticket/OTP quên mật khẩu còn hiệu lực. Response không chứa mật khẩu hoặc hash.

Lỗi chung: `422` dữ liệu/mật khẩu không hợp lệ; `401` chưa đăng nhập hoặc Admin đang chờ OTP; `403` Customer gọi route Admin hoặc CSRF sai; `429` vượt giới hạn mật khẩu hiện tại.

## 28. Admin xử lý đơn hàng, xuất kho và thông báo (Bước 17A, 25–27)

Tất cả route dưới đây yêu cầu Admin đã xác thực OTP; các route `PATCH` cần CSRF header. Mọi thay đổi trạng thái và kho được thực hiện trong transaction, lỗi SQL không được trả ra response.

### `GET /api/admin/orders`

Danh sách đơn mới nhất trước, phân trang bằng `page` (mặc định 1) và `per_page` (mặc định 20, tối đa 50). Lọc tùy chọn:

- `trang_thai`: `CHO_XU_LY`, `DANG_GIAO`, `CHO_LAY_HANG`, `THANH_CONG`, `DA_HUY`.
- `hinh_thuc_nhan`: `GIAO_HANG` hoặc `CLICK_COLLECT`.
- `tu_ngay`, `den_ngay`: `YYYY-MM-DD`, tính cả hai ngày.
- `q`: tìm mã đơn, tên/SĐT người nhận hoặc tên/SĐT tài khoản khách.

Trả `data.orders` và `data.pagination`. Tham số lọc không hợp lệ trả `422` với lỗi theo trường.

### `GET /api/admin/orders/{id}`

Trả `data.order`: `hinh_thuc_nhan` (`GIAO_HANG` hoặc `CLICK_COLLECT`), `gio_hen_lay`, `kieu_gio_giao`, `gio_giao_du_kien_tu`, `gio_giao_du_kien_den`, `ghi_chu_giao`, thông tin khách và người nhận, địa chỉ snapshot hoặc địa chỉ cửa hàng nhận, các dòng hàng với giá snapshot, giảm giá/phí ship/tổng, phương thức thanh toán, lịch sử trạng thái và các lô/số lượng đã phân bổ khi xuất kho. Đơn Click & Collect giữ `gio_hen_lay`, không dùng khung giờ giao; đơn giao hàng trả `gio_hen_lay: null`. Khung giờ giao trước xác nhận là `null`. Với giao hàng, `dia_chi_nhan.chi_tiet` là địa chỉ chi tiết nguyên bản, còn `phuong_xa`, `quan_huyen`, `tinh` là snapshot riêng; backend không ghép các trường này vào `chi_tiet`. Đơn không tồn tại trả `404`, `errors.code = ORDER_NOT_FOUND`.

### `GET /api/admin/orders/summary`

Trả số đơn theo từng trạng thái và tổng thanh toán các đơn `THANH_CONG` hoàn tất trong ngày (theo múi giờ cấu hình `Asia/Ho_Chi_Minh`).

### `PATCH /api/admin/orders/{id}/confirm`

Với đơn Giao hàng, body bắt buộc có khung giờ:

```json
{
  "gio_giao_du_kien_tu": "2026-12-07T09:00",
  "gio_giao_du_kien_den": "2026-12-07T11:00",
  "ghi_chu_giao": "Gọi trước khi giao"
}
```

Giờ dùng `YYYY-MM-DDTHH:mm` theo `Asia/Ho_Chi_Minh`. Bắt đầu không cũ hơn hiện tại quá `delivery_window.start_past_tolerance_seconds`; kết thúc sau bắt đầu; thời lượng tối đa lấy từ `delivery_window.max_duration_hours`; cả hai mốc phải cùng ngày hôm nay hoặc ngày mai theo `delivery_window.days_ahead` và nằm trọn trong một khung `store.click_collect_windows` (không vắt qua giờ nghỉ). Ghi chú tùy chọn, tối đa 255 ký tự sau khi loại HTML. Thiếu một trong hai mốc trả `422 DELIVERY_WINDOW_REQUIRED`; sai định dạng/thời gian trả `422 INVALID_DELIVERY_WINDOW`.

Với Click & Collect, khung giờ giao không áp dụng: các field này bị bỏ qua, giữ `gio_hen_lay` và luồng nhận hàng cũ. Chỉ xác nhận đơn `CHO_XU_LY`. Trong một transaction khóa đơn, sản phẩm và lô; kiểm tra/lưu khung giờ trước khi trừ FEFO, bỏ qua lô đã hết hạn, ghi `don_hang_lo_hang`, lịch sử kho `BAN_HANG`, lịch sử đơn và thời điểm/người xác nhận. Lỗi khung giờ rollback toàn bộ, không trừ kho. Giao hàng chuyển sang `DANG_GIAO`, Click & Collect chuyển sang `CHO_LAY_HANG`. Tồn kho chỉ bị trừ tại bước này.

Thành công `200`. Thiếu tồn trả `409`, `errors.code = INSUFFICIENT_STOCK`, `errors.san_pham_thieu` là danh sách `{san_pham_id, ten_san_pham, can, con}`; toàn bộ giao dịch rollback. Xác nhận lặp hoặc trạng thái không hợp lệ trả `409`, `errors.code = ORDER_INVALID_TRANSITION` và `trang_thai_hien_tai`. Không tìm thấy đơn trả `404 ORDER_NOT_FOUND`.

Khi xác nhận thành công, email trạng thái được gửi tới email tài khoản của chủ đơn sau khi response đã gửi và transaction đã commit. Nếu gửi email lỗi, thao tác xác nhận vẫn thành công; lỗi chỉ được ghi log an toàn.

### `PATCH /api/admin/orders/{id}/complete`

Body rỗng. Chỉ đơn đã xác nhận (`DANG_GIAO` hoặc `CHO_LAY_HANG`) mới hoàn tất; cập nhật `ngay_hoan_thanh`, người xử lý và lịch sử. Thành công `200`; trạng thái khác trả `409 ORDER_INVALID_TRANSITION`.

Email hoàn tất mặc định tắt; có thể bật/tắt riêng bằng `order_notifications.completed` trong `backend/config/business.php`. Email xác nhận giao hàng gồm khung giờ dự kiến và ghi chú giao (nếu có); Click & Collect không có phần lịch giao.

### `PATCH /api/admin/orders/{id}/delivery-window`

Body dùng ba field như xác nhận (`gio_giao_du_kien_tu`, `gio_giao_du_kien_den`, `ghi_chu_giao`) và cùng quy tắc kiểm tra thời gian. Chỉ đơn Giao hàng đã xác nhận, đang `DANG_GIAO` và chưa hoàn tất/hủy mới sửa được; đơn Click & Collect hoặc trạng thái không hợp lệ trả `409 ORDER_INVALID_TRANSITION`. Cập nhật và lịch sử đơn được ghi trong transaction. Thành công `200`; gửi email cập nhật giờ giao sau response/commit, lỗi mail chỉ ghi log. Công tắc `order_notifications.delivery_window_updated` mặc định bật. `401` chưa xác thực Admin, `403` CSRF sai, `404 ORDER_NOT_FOUND`, `422 DELIVERY_WINDOW_REQUIRED` hoặc `422 INVALID_DELIVERY_WINDOW`.

### `PATCH /api/admin/orders/{id}/cancel`

Body:

```json
{"ly_do": "{{cancel_reason}}"}
```

Lý do sau trim bắt buộc, tối đa 255 ký tự; thiếu/sai trả `422` với `errors.ly_do`. Đơn `THANH_CONG` hoặc `DA_HUY` không hủy lại được (`409 ORDER_INVALID_TRANSITION`). Nếu kho đã trừ, API khóa và hoàn đúng từng lô theo `don_hang_lo_hang`, cập nhật tồn sản phẩm, ghi lịch sử kho `HUY_DON` và lịch sử đơn trong cùng transaction. Thành công `200`; không tìm thấy đơn trả `404 ORDER_NOT_FOUND`.

Sau khi hủy thành công và response đã được gửi, email tiếng Việt gồm mã đơn, trạng thái, lý do, các dòng hàng, tổng thanh toán và thông tin cửa hàng được gửi tới email tài khoản của chủ đơn. Lý do được escape trong HTML email. Lỗi email không đổi response thành công; request bị từ chối không gửi email.

### Tự hủy Click & Collect

`php backend/scripts/auto_cancel_click_collect.php --dry-run` chỉ đếm đơn Click & Collect đã quá 48 giờ kể từ lịch hẹn. Bỏ `--dry-run` để hủy các đơn còn chờ (`CHO_XU_LY`/`CHO_LAY_HANG`); nếu đã xuất kho, script hoàn về đúng các lô. Lý do được lưu là `Tự động hủy do quá hạn nhận hàng`. Sau khi từng đơn commit, script gửi email cho chủ đơn; lỗi gửi chỉ ghi log và không ngăn xử lý các đơn tiếp theo. Chỉ chạy bằng PHP CLI; cấu hình lịch chạy theo giờ trong Windows Task Scheduler theo hướng dẫn tại README.

Thông báo email có công tắc riêng trong `backend/config/business.php` tại `order_notifications`: `customer_cancelled`, `store_cancelled`, `automatic_cancelled`, `confirmed`, `delivery_window_updated` mặc định bật; `completed` mặc định tắt. Sender dùng `MAIL_DRIVER` hiện có (`smtp` hoặc `log`); với `log`, thư được ghi vào `backend/storage/mail_outbox/`. Không có email gửi lại khi thao tác thất bại hoặc hủy lặp.

## 29. Đơn hàng Customer và đánh giá sản phẩm (Bước 16C, 25, 28)

Các API đơn hàng yêu cầu Customer đã đăng nhập; API ghi yêu cầu `X-CSRF-Token`. Khách chỉ truy cập đơn có `user_id` của chính phiên hiện hành.

### `GET /api/orders`

Danh sách đơn mới nhất trước, hỗ trợ `page` (mặc định 1), `per_page` (mặc định 20, tối đa 50) và lọc tùy chọn `trang_thai` (`CHO_XU_LY`, `DANG_GIAO`, `CHO_LAY_HANG`, `THANH_CONG`, `DA_HUY`). Response có `data.orders` và `data.pagination`. Mỗi đơn giữ nguyên các field cũ và bổ sung `kieu_gio_giao`, `gio_giao_du_kien_tu`, `gio_giao_du_kien_den`, `ghi_chu_giao`, `ly_do_huy`, `thoi_diem_huy`, `nguoi_huy_loai` cùng `lich_su` (trạng thái cũ/mới, ghi chú, thời điểm và `nguoi_thuc_hien_loai`). Với đơn giao hàng cũ có `kieu_gio_giao` null, API đọc tương thích thành `CANG_SOM`; Click & Collect không có kiểu giao hàng. Khung giờ và ghi chú giao vẫn null cho đến khi Admin xác nhận. Với đơn chưa hủy, các field hủy là `null`. `nguoi_huy_loai` chỉ có thể là `KHACH`, `CUA_HANG`, `HE_THONG`; không trả ID hay tên Admin. `422` nếu tham số không hợp lệ; `401` nếu chưa đăng nhập; `403` nếu vai trò không phải Customer.

### `GET /api/orders/{id}`

Trả snapshot đơn của chính khách: dòng hàng và giá đã chốt, địa chỉ snapshot hoặc địa chỉ cửa hàng nhận, lịch hẹn, `kieu_gio_giao`, `gio_giao_du_kien_tu`, `gio_giao_du_kien_den`, `ghi_chu_giao`, phí ship, giảm giá, tổng, phương thức/hình thức nhận và lịch sử trạng thái. Mỗi `items[]` giữ field cũ và bổ sung `san_pham_id`, `co_the_danh_gia`, `da_danh_gia`, `danh_gia_cua_toi`. `co_the_danh_gia` chỉ true khi đơn `THANH_CONG` và khách chưa có đánh giá cho sản phẩm; `da_danh_gia` tính cả đánh giá đang bị ẩn. `danh_gia_cua_toi` là `null` nếu chưa đánh giá, nếu có gồm `id`, `so_sao`, `noi_dung`, `ngay_tao`, `trang_thai_hien_thi`. Tất cả dòng hàng và đánh giá cá nhân được lấy bằng truy vấn gộp, không truy vấn riêng từng sản phẩm. Đơn giao hàng cũ có kiểu null được trả như `CANG_SOM`; Click & Collect giữ lịch hẹn nhận, không dùng các field giao hàng. Khung giờ dự kiến hiện ra sau khi Admin xác nhận. Bổ sung `ly_do_huy`, `thoi_diem_huy` (thời điểm hủy, đồng bộ với `ngay_huy`) và `nguoi_huy_loai` với ba giá trị `KHACH`, `CUA_HANG`, `HE_THONG`; lịch sử mỗi bước có ghi chú và `nguoi_thuc_hien_loai`, không có ID/tên người thực hiện. Đơn tự hủy hiển thị lý do mặc định `Tự động hủy do quá hạn nhận hàng`. Đơn không tồn tại và đơn của khách khác đều trả `404` với `errors.code = ORDER_NOT_FOUND`.

### `PATCH /api/orders/{id}/cancel`

Body tùy chọn:

```json
{"ly_do": "Lý do kiểm thử"}
```

Chỉ đơn đang `CHO_XU_LY` và chưa trừ kho mới hủy được; lý do nếu gửi phải là chuỗi tối đa 255 ký tự sau khi loại thẻ HTML. Hủy ghi `DA_HUY` và lịch sử trong transaction, không thay đổi tồn kho. Khóa cùng dòng đơn bằng `SELECT ... FOR UPDATE` như luồng Admin 17A, vì vậy nếu Admin xác nhận trước thì request hủy nhận `409 ORDER_INVALID_TRANSITION`, kèm `trang_thai_hien_tai`; nếu khách hủy trước thì Admin không thể xác nhận đơn đã hủy. Lỗi trạng thái nhắc khách liên hệ cửa hàng, không hard-code hotline. Hủy lặp hoặc đơn đã xác nhận/hoàn tất trả `409`; đơn ngoài quyền sở hữu trả `404 ORDER_NOT_FOUND`. Khi hủy thành công, email xác nhận được gửi sau response tới email của chính chủ đơn; công tắc là `order_notifications.customer_cancelled`.

Không có API cho Customer tự đặt trạng thái khác. `401` chưa đăng nhập, `403` sai CSRF/vai trò, `422` lý do không hợp lệ.

### `GET /api/products/{id}/reviews`

Endpoint công khai cho sản phẩm đang hiển thị; phân trang bằng `page` và `per_page` (mặc định 10, tối đa 50). Chỉ lấy đánh giá đang hiển thị. `data.summary` có `diem_trung_binh` (null nếu chưa có), `tong_so` và `so_luong_theo_sao` cho đủ mức 1–5. Mỗi đánh giá chỉ có tên hiển thị đã che (ký tự đầu và `***`), số sao, nội dung, thời điểm; không trả email hoặc SĐT. Sản phẩm tồn khả dụng bằng 0 nhưng vẫn đang bán và thuộc danh mục hiển thị vẫn trả danh sách đánh giá và summary bình thường; chỉ sản phẩm không tồn tại, bị ẩn/ngừng bán hoặc thuộc danh mục ẩn trả `404 PRODUCT_NOT_FOUND`.

`GET /api/products/{id}` và từng phần tử trong `GET /api/products` bổ sung `diem_trung_binh` (null nếu chưa có đánh giá hiển thị) và `so_danh_gia` (0 nếu chưa có). Đây là field bổ sung, không thay đổi field cũ. Chỉ đánh giá `trang_thai_hien_thi = 1` tham gia điểm và số lượng; aggregate được tính bằng join gộp theo sản phẩm, không N+1. Sau tạo/sửa/xóa hoặc admin ẩn/hiện đánh giá, giá trị được tính lại trên response kế tiếp.

### `POST /api/products/{id}/reviews`

Yêu cầu Customer đăng nhập, CSRF và đã mua sản phẩm đó trong ít nhất một đơn `THANH_CONG`. Body:

```json
{"so_sao": 5, "binh_luan": "Đánh giá kiểm thử"}
```

`so_sao` là số nguyên 1–5; `binh_luan` tùy chọn, tối đa 1000 ký tự sau khi trim và bỏ thẻ HTML. Có thể gọi endpoint này từ chi tiết đơn bằng `san_pham_id` của dòng hàng; body vẫn chỉ cần `so_sao` và `binh_luan`, không cần gửi `don_hang_id` hay `san_pham_id`. Thành công trả `201` với `data.review` gồm `id`, `san_pham_id`, `don_hang_id`, `so_sao`, `binh_luan`, `noi_dung` (alias bổ sung), `trang_thai_hien_thi`, `ngay_tao`, `ngay_cap_nhat`; UI có thể cập nhật ngay, còn dòng đơn sẽ trả `da_danh_gia: true` ở lần đọc kế tiếp. Mỗi khách chỉ có một đánh giá cho mỗi sản phẩm, gắn với một đơn hoàn tất đủ điều kiện. Rate limit mặc định 5 lần tạo/15 phút theo khách, cấu hình tại `backend/config/business.php`.

Lỗi: `401` chưa đăng nhập; `403 REVIEW_NOT_ALLOWED` chưa có đơn hoàn tất chứa sản phẩm; `403 CSRF_INVALID`; `409 REVIEW_ALREADY_EXISTS`; `422` sai sao/nội dung; `429 REVIEW_RATE_LIMITED`; `404 PRODUCT_NOT_FOUND`.

### `PUT /api/products/{id}/reviews/me` và `DELETE /api/products/{id}/reviews/me`

Chỉ sửa/xóa đánh giá của chính phiên Customer, đều cần CSRF. PUT nhận cùng body với POST và cập nhật số sao/nội dung; DELETE không cần body. Thành công `200`. Nếu khách chưa có đánh giá riêng cho sản phẩm (kể cả khi đánh giá thuộc khách khác) trả `404 REVIEW_NOT_FOUND`, không tiết lộ dữ liệu người khác. `422` body không hợp lệ; `401`/`403` theo phiên, vai trò và CSRF.

### API Admin đánh giá

Tất cả route yêu cầu Admin đã xác thực OTP; PATCH/DELETE còn yêu cầu CSRF.

- `GET /api/admin/reviews`: phân trang, lọc tùy chọn bằng `san_pham_id`, `so_sao`, `trang_thai_hien_thi` (0/1). Trả đánh giá kèm thông tin cần cho kiểm duyệt.
- `PATCH /api/admin/reviews/{id}/visibility`: body `{"trang_thai_hien_thi": 0}` để ẩn, `1` để hiện. Đánh giá ẩn không còn trong danh sách công khai và không được tính vào điểm trung bình/đếm sao.
- `DELETE /api/admin/reviews/{id}`: xóa hẳn đánh giá.

Mã lỗi chung Admin: `401` chưa đăng nhập, `403` sai vai trò/OTP hoặc CSRF, `404 REVIEW_NOT_FOUND`, `422` bộ lọc/trạng thái không hợp lệ.

Migration `database/migrations/010_product_reviews.sql` bổ sung trạng thái hiển thị, thời điểm sửa và unique `(user_id, san_pham_id)` cho bảng đánh giá hiện có. Migration giữ dữ liệu hiện tại; nếu CSDL đã có nhiều đánh giá của cùng một khách cho cùng sản phẩm, cần xử lý trùng có kiểm soát trước khi thêm unique index. `database/schema.sql` đã đồng bộ cấu trúc mới.

## 30. Dashboard và thống kê Admin (UC11)

Tất cả endpoint trong mục này chỉ đọc dữ liệu và yêu cầu Admin đã đăng nhập, xác thực OTP đầy đủ (`AdminMiddleware`). Vì không có thao tác ghi, các GET không yêu cầu CSRF. Response dùng envelope chung; lỗi truy vấn chỉ trả thông báo chung, không trả SQL hoặc stack trace.

### Quy ước thời gian và doanh thu

- Múi giờ là `Asia/Ho_Chi_Minh` (`+07:00`); khoảng ngày tính cả `from` và `to`, truy vấn theo khoảng nửa mở từ 00:00 ngày `from` đến 00:00 ngày sau `to`.
- Doanh thu chỉ cộng đơn `THANH_CONG`, theo `ngay_hoan_thanh`; đơn bị hủy, đang xử lý hoặc chưa hoàn tất không được tính.
- `tien_hang` là tiền hàng sau giảm giá (`don_hang.tong_tien_hang`); `tong_thanh_toan` là tiền hàng sau giảm cộng phí vận chuyển (`don_hang.tong_thanh_toan`). Trường `doanh_thu` dùng cho biểu đồ tương thích giao diện hiện tại và bằng `tong_thanh_toan`.
- `from` và `to` nếu có phải là ngày thực theo `YYYY-MM-DD`; khoảng tối đa 366 ngày, `from` không lớn hơn `to`. Nếu cả hai bỏ trống, mặc định 30 ngày gần nhất tính cả hôm nay. Nếu chỉ thiếu `from`, ngày bắt đầu là 29 ngày trước `to`; nếu chỉ thiếu `to`, dùng hôm nay. Sai định dạng, ngày không hợp lệ, khoảng đảo hoặc quá dài trả `422`, `errors` có lỗi theo từng trường.

### `GET /api/admin/dashboard`

Trả số liệu tổng quan trong một lần gọi. `data.kpi` có doanh thu và số đơn hoàn tất hôm nay/tháng này; số đơn theo trạng thái; khách mới hôm nay/tháng này và khách đang hoạt động; sản phẩm đang bán/sắp hết; số lô sắp hết hạn trong số ngày cấu hình (mặc định 10) và số lô hết hạn còn tồn. Trường `doanh_thu_hom_nay`/`doanh_thu_thang` tương thích giao diện hiện tại, còn các đối tượng `*_chi_tiet` tách `tien_hang`, `tong_thanh_toan` và `doanh_thu`.

Các mảng `doanh_thu_7_ngay` và `doanh_thu_30_ngay` điền đủ ngày, kể cả ngày không có đơn. `top_ban_chay` là 5 sản phẩm theo số lượng trong 30 ngày gần nhất, chỉ tính đơn hoàn tất. `don_hang_moi` có tối đa 5 đơn mới nhất, tương thích field của dashboard hiện có. `canh_bao_kho.sap_het` và `canh_bao_kho.can_han` giới hạn 50 dòng; sản phẩm cận hạn được gộp theo sản phẩm và dùng hạn gần nhất. `khuyen_mai` có `ten` và `dang_chay`.

Các mảng doanh thu trong ví dụ dưới đây được rút gọn; response thực tế luôn có đủ 7 và 30 ngày tương ứng.

```json
{
  "success": true,
  "message": "Tổng quan Dashboard",
  "data": {
    "kpi": {
      "doanh_thu_hom_nay": 170000,
      "doanh_thu_thang": 820000,
      "doanh_thu_hom_nay_chi_tiet": {
        "tien_hang": 150000,
        "tong_thanh_toan": 170000,
        "doanh_thu": 170000
      },
      "doanh_thu_thang_chi_tiet": {
        "tien_hang": 760000,
        "tong_thanh_toan": 820000,
        "doanh_thu": 820000
      },
      "don_thanh_cong_hom_nay": 3,
      "don_thanh_cong_thang": 12,
      "so_don_theo_trang_thai": {
        "CHO_XU_LY": 2,
        "DANG_GIAO": 1,
        "CHO_LAY_HANG": 1,
        "THANH_CONG": 12,
        "DA_HUY": 1
      },
      "don_cho_xu_ly": 2,
      "don_cho_lay_hang": 1,
      "khach_moi_hom_nay": 2,
      "khach_moi_thang": 8,
      "tong_khach_dang_hoat_dong": 40,
      "san_pham_dang_ban": 60,
      "san_pham_sap_het": 4,
      "san_pham_can_han": 2,
      "lo_sap_het_han_trong_10_ngay": 3,
      "lo_da_het_han_con_ton": 1
    },
    "doanh_thu_7_ngay": [
      {"ngay": "2026-11-30", "tien_hang": 150000, "tong_thanh_toan": 170000, "doanh_thu": 170000}
    ],
    "doanh_thu_30_ngay": [
      {"ngay": "2026-11-30", "tien_hang": 150000, "tong_thanh_toan": 170000, "doanh_thu": 170000}
    ],
    "top_ban_chay": [
      {"san_pham_id": 1, "ten_san_pham": "Sản phẩm kiểm thử", "so_luong_ban": 5, "luot_ban": 5, "doanh_thu": 150000}
    ],
    "don_hang_moi": [
      {
        "id": 101,
        "ma_don_hang": "MS20261130ABC123",
        "khach_hang": {"ho_ten": "Khách kiểm thử"},
        "hinh_thuc_nhan": "giao_hang",
        "tong": 170000,
        "trang_thai": "thanh_cong",
        "created_at": "2026-11-30 10:00:00"
      }
    ],
    "canh_bao_kho": {"sap_het": [], "can_han": []},
    "khuyen_mai": {"ten": null, "dang_chay": false}
  },
  "errors": null
}
```

### `GET /api/admin/statistics/revenue?from=YYYY-MM-DD&to=YYYY-MM-DD&group=day|month`

`group` mặc định `day`. Trả `data.series`; mỗi phần tử theo ngày có `ngay`, theo tháng có `thang` (`YYYY-MM`), và cả hai loại đều có `tien_hang`, `tong_thanh_toan`, `doanh_thu`. Các ngày/tháng không có đơn vẫn xuất hiện với giá trị 0.

```json
{
  "success": true,
  "message": "Thống kê doanh thu",
  "data": {
    "from": "2026-11-29",
    "to": "2026-11-30",
    "group": "day",
    "series": [
      {"ngay": "2026-11-29", "tien_hang": 0, "tong_thanh_toan": 0, "doanh_thu": 0},
      {"ngay": "2026-11-30", "tien_hang": 150000, "tong_thanh_toan": 170000, "doanh_thu": 170000}
    ]
  },
  "errors": null
}
```

### `GET /api/admin/statistics/top-products?from&to&limit&sort`

`limit` mặc định 10, từ 1 đến 50; `sort` mặc định `quantity`, nhận `quantity` hoặc `revenue`. Chỉ đơn `THANH_CONG`, theo ngày hoàn tất. `data.products` gồm `san_pham_id`, `ten_san_pham`, `so_luong_ban`, `doanh_thu`; `doanh_thu` là tổng tiền dòng hàng theo snapshot sau khuyến mãi.

### `GET /api/admin/statistics/orders?from&to`

Thống kê đơn theo ngày tạo trong khoảng, trả tổng số đơn, `don_theo_trang_thai`, `don_theo_hinh_thuc_nhan`, `don_theo_phuong_thuc_thanh_toan`, số đơn hủy và `ty_le_huy_phan_tram`. Tỷ lệ hủy = đơn `DA_HUY` / tổng đơn trong khoảng × 100; nếu không có đơn, tỷ lệ là số 0.

### `GET /api/admin/statistics/inventory`

Không có tham số. `data.so_san_pham_theo_muc` gồm `tong_san_pham`, `het_hang`, `sap_het`, `du_hang`; mức sắp hết lấy từ `muc_ton_toi_thieu` của sản phẩm, được tạo mặc định từ `stock.low_stock_threshold_default` trong `backend/config/business.php`. `gia_tri_ton_kho_theo_gia_nhap` tính số lượng còn trong lô nhân giá nhập của phiếu hợp lệ; lô không có giá nhập được tính riêng trong `so_lo_chua_co_gia_nhap`. Danh sách sản phẩm sắp hết, lô sắp hết hạn và lô hết hạn còn tồn tối đa 50 dòng mỗi loại. Hạn sắp hết mặc định 10 ngày theo cấu hình khuyến mãi cận hạn.

### `GET /api/admin/statistics/customers?from&to`

Trả `khach_moi_theo_ngay` liên tục theo ngày và `top_khach_chi_tieu` tối đa 10 khách. Chi tiêu chỉ tính đơn `THANH_CONG` theo ngày hoàn tất trong khoảng; thông tin gồm họ tên, SĐT, số đơn, tổng chi và thời điểm mua gần nhất. SĐT đầy đủ chỉ được trả trong API Admin, phù hợp trang quản lý khách hàng hiện tại; không trả email, mật khẩu hoặc hash.

**Lỗi chung:** `401` chưa đăng nhập; `403` sai vai trò hoặc Admin chưa xác thực OTP; `422` tham số không hợp lệ, ví dụ:

```json
{
  "success": false,
  "message": "Tham số thống kê không hợp lệ",
  "data": null,
  "errors": {
    "from": "from phải theo định dạng YYYY-MM-DD",
    "to": "Khoảng ngày không được vượt quá 366 ngày"
  }
}
```

## 31. Quản lý khách hàng Admin (UC10, Bước 20)

Tất cả route yêu cầu Admin đã đăng nhập và xác thực OTP đầy đủ (`AdminMiddleware`). Các thao tác `PATCH` cần cookie session và `X-CSRF-Token` lấy từ `GET /api/csrf`. API chỉ chọn người dùng có vai trò `Customer`; không trả mật khẩu/hash và không cung cấp thao tác xóa, đổi email hoặc đổi mật khẩu khách.

### `GET /api/admin/customers`

Query tùy chọn: `page` (mặc định `1`), `per_page` (mặc định `20`, tối đa `50`), `q` (tìm họ tên/email/SĐT, tối đa 100 ký tự), `trang_thai` (`1` đang hoạt động hoặc `0` bị khóa), `sort` (`ngay_tao` hoặc `tong_chi`, mặc định `ngay_tao`) và `order` (`asc`/`desc`, mặc định `desc`). Chi tiêu chỉ cộng `don_hang.tong_thanh_toan` của đơn `THANH_CONG`; `so_don` đếm mọi trạng thái. Dữ liệu đơn được tổng hợp theo khách trong một truy vấn gộp.

`data.customers[]` gồm `id`, mã hiển thị `ma_khach_hang` (`KH` + ID đệm số 0), `ho_ten`, `email`, `so_dien_thoai`, `trang_thai`, `trang_thai_tai_khoan`, `ngay_tao`, `so_don`, `so_don_thanh_cong`, `tong_chi` và `last_order`. `data.pagination` gồm `page`, `per_page`, `total`, `total_pages`.

### `GET /api/admin/customers/{id}`

Trả `data.customer` là hồ sơ không nhạy cảm, kèm metadata khóa/mở khóa; `data.statistics` gồm `tong_don`, số đơn `don_theo_trang_thai`, `tong_chi` chỉ từ đơn thành công, `don_gan_nhat`, `ngay_don_gan_nhat`, `so_danh_gia`; `data.recent_orders` tối đa 10 đơn mới nhất, chỉ gồm mã, ngày tạo, trạng thái và tổng thanh toán. ID không tồn tại hoặc không thuộc vai trò Customer trả `404` với `errors.code = CUSTOMER_NOT_FOUND`.

### `PATCH /api/admin/customers/{id}/lock`

Body JSON: `{"ly_do":"Lý do khóa"}`. Lý do bắt buộc, tối đa 255 ký tự. Transaction khóa dòng khách bằng `SELECT ... FOR UPDATE`, đặt `trang_thai = 0`, lưu lý do, Admin thực hiện và thời điểm. Khách bị khóa không thể đăng nhập bằng mật khẩu đúng; mật khẩu sai vẫn trả lỗi thông tin đăng nhập chung. Phiên Customer đang tồn tại bị hủy ở request được bảo vệ kế tiếp; đơn đang xử lý được giữ nguyên.

### `PATCH /api/admin/customers/{id}/unlock`

Không cần body. Transaction đặt `trang_thai = 1`, xóa lý do khóa và lưu Admin/thời điểm mở khóa. Khách có thể đăng nhập lại sau khi mở khóa.

**Mã lỗi:** `401` chưa đăng nhập hoặc Admin chưa hoàn tất OTP; `403` không đủ vai trò hoặc CSRF sai; `404 CUSTOMER_NOT_FOUND` ID không tồn tại/không phải khách; `409 CUSTOMER_ALREADY_LOCKED` khóa lặp; `409 CUSTOMER_NOT_LOCKED` mở khóa tài khoản đang hoạt động; `422` tham số lọc hoặc lý do khóa không hợp lệ; `500` lỗi máy chủ với thông báo chung. Khóa/mở khóa ghi audit chỉ với Admin ID, hành động và ID khách; không ghi lý do hay dữ liệu hồ sơ vào log.

Migration `database/migrations/012_admin_customer_lock.sql` bổ sung metadata khóa/mở khóa theo cách chạy lại an toàn; với database đang dùng, chạy migration 012 một lần theo hướng dẫn cài đặt (chạy lại cũng an toàn), không import lại `schema.sql`.
