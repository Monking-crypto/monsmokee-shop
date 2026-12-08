# Báo cáo kiểm tra tồn kho công khai

Thời điểm kiểm tra: 2026-12-05 22:21 (+07:00). Chỉ đọc source/remote, GET API và lệnh MySQL `SHOW`, `DESCRIBE`, `SELECT`; không sửa source, không đăng nhập, không gọi API ghi.

## Kết luận 3 dòng

1. **Nguyên nhân chính: A — frontend.** API trả `con_hang: true`, nhưng adapter thêm `so_luong_ton: 0`; thẻ ưu tiên trường số này nên hiển thị “Hết hàng”.
2. Với Bia Budweiser, lỗi **vẫn tái hiện theo frontend hiện tại sau thay đổi SQL**; API và lô DB thực tế đều xác nhận còn 16.
3. Việc đầu tiên: sửa cách adapter/thẻ phân biệt “không có số tồn công khai” với tồn bằng 0; **không cần đổi SQL cho riêng Budweiser**. Migration 013 có dấu hiệu chưa nạp, ảnh hưởng dữ liệu legacy khác.

## Phiên bản và trạng thái

- Backend đọc từ `origin/main`: `78251ac 2026-12-03T02:23:17+07:00 fix: thong nhat nguon ton kho theo lo hang (22)`.
- Frontend trong worktree: `4f97da5 2026-12-04T11:04:47+07:00 feat: chuẩn hóa adapter API frontend`.
- Ban đầu và khi kết thúc khảo sát, `git status` sạch; không có file sửa dở. `git diff --stat HEAD origin/main -- database` rỗng vì thay đổi backend đã nằm trong nhánh hiện tại; không có commit hay thay đổi file.

## SQL mới nhất và trạng thái DB

Commit `78251ac` thêm [013_batch_stock_source.sql](./../database/migrations/013_batch_stock_source.sql), cập nhật [schema.sql](./../database/schema.sql), [seed.sql](./../database/seed.sql) và [seed_demo.sql](./../database/seed_demo.sql).

- Migration 013 không tạo/bỏ bảng nghiệp vụ mới. Nó đổi `phieu_nhap_kho.admin_id` sang nullable, thêm index `(san_pham_id, han_su_dung, id)` cho `lo_hang`, tạo phiếu/lô/lịch sử tồn đầu kỳ cho sản phẩm có tồn cột nhưng chưa có lô, rồi đồng bộ `san_pham.so_luong_ton` theo lô còn số lượng, chưa hết hạn, thuộc phiếu `HOAN_THANH` (hoặc lô không gắn chi tiết phiếu). Migration lưu danh sách lệch trước đồng bộ trong bảng tạm rồi trả ra SELECT. Bằng chứng: migration dòng 3–29, 36–49, 126–150.
- Seed mới có tạo phiếu nhập, chi tiết, lô, lịch sử kho và đồng bộ lại tồn từ lô; seed demo tạo lô cho sản phẩm demo có tồn dương. Bằng chứng: `seed.sql` các đoạn `PNSEEDBASE01`, tạo `lo_hang`, `lich_su_kho`; `seed_demo.sql` đoạn `PNSEEDDEMO01` và điều kiện `demo.so_luong_ton > 0`.
- MySQL XAMPP kết nối được bằng `C:\xampp\mysql\bin\mysql.exe -u root`; database kiểm tra là `monsmokee`. `SHOW TABLES` có `san_pham`, `lo_hang`, `phieu_nhap_kho`, `chi_tiet_phieu_nhap`, `lich_su_kho`.
- Dấu hiệu migration 013 **chưa được nạp đầy đủ** trên DB này: `DESCRIBE phieu_nhap_kho` cho `admin_id IS_NULLABLE=NO`, trong khi schema mới dòng 259 quy định `NULL`; `SHOW INDEX FROM lo_hang` không có `idx_lo_product_expiry` (schema dòng 293 có); `SELECT ... WHERE ma_phieu='PNOPEN013'` không có dòng. Đây là kết luận theo các fingerprint hiện có, không phải dựa vào bảng migration tracking.
- Việc chưa nạp 013 không làm Budweiser hết hàng trong nguồn mới: DB có lô ID 7, còn 16, HSD `2028-11-30`, chi tiết phiếu 4 trạng thái `HOAN_THANH`; cột tồn cũng là 16. Các lô cho Tiger, Heniken và X-Men cũng khớp cột tồn và còn hạn.

## Backend tính tồn kho

- Route đã đăng ký: `GET /api/products`, `/api/products/{id}`, `/api/promotions/active` tại `backend/routes/customer.php:98-101`; `GET /api/admin/products` tại `backend/routes/admin.php:152`.
- Nguồn chung là `StockQuery`, không phải đọc trực tiếp cột shadow: `availableLotConditions()` yêu cầu `so_luong_con > 0`, `han_su_dung IS NULL OR >= ngày Việt Nam`, và lô gắn chi tiết phải thuộc phiếu `HOAN_THANH` (`backend/app/Services/StockQuery.php:12-26`). `availableJoin()` SUM `lo_hang.so_luong_con` theo sản phẩm (`:29-37`).
- Danh sách/chi tiết công khai tính `con_hang` bằng `COALESCE(available_stock.so_luong_ton, 0) > 0` (`backend/app/Controllers/Customer/ProductController.php:192-199`, `:250-260`), rồi response chỉ đưa boolean `con_hang` (`:426-444`). Không có `so_luong_ton` hay `het_hang` trong response công khai.
- Admin list cũng dùng `StockQuery::availableJoin()` và trả `so_luong_ton` dạng số (`backend/app/Controllers/Admin/ProductAdminController.php:100-119`, mapper `:782-795`). Vì vậy code backend hiện tại dùng **cùng một nguồn lô khả dụng** cho Admin và Public, khác cách biểu diễn: Admin có số lượng, Public chỉ có boolean.
- `GET /api/promotions/active` dùng cùng join, chỉ chọn sản phẩm đang bán, danh mục đang bán và tồn khả dụng dương; response có `con_hang: true`, không trả số tồn (`backend/app/Controllers/Customer/PromotionController.php:49-79`). Promotion không tự làm sản phẩm hết hàng.
- `near_expiry` lọc theo lô còn khả dụng trong khoảng ngày cận hạn (`ProductController.php:110-122`). Giá khuyến mãi được tính riêng; `PromotionService.php:72-103` chỉ kiểm tra lô cận hạn và chọn mức giảm cao hơn. Cận hạn/giảm giá không đổi tồn khả dụng thành 0.
- Các file `CatalogService.php`, `Models/Product.php`, `Models/StockBatch.php`, `InventoryService.php` ở `origin/main` hiện là stub, không phải logic được route trên dùng. Logic liên quan ở controller và `StockQuery`.

## Frontend quyết định “Hết hàng”

- `toProductView()` luôn ghi `so_luong_ton: integer(product.so_luong_ton)` (`frontend/assets/js/core/adapters.js:32-75`). API Public không gửi trường đó nên `integer(undefined)` nhận mặc định `0`; đồng thời `con_hang: true` vẫn được giữ nguyên.
- `product-card.js` xác định có số tồn nếu `so_luong_ton` là số hữu hạn (`:36-37`), rồi ưu tiên `so_luong_ton <= 0` để quyết định hết hàng (`:38`). Giá trị 0 do adapter chèn thắng boolean đúng `con_hang: true`; cùng biến `out` đặt class hết hàng, nhãn hết hàng và disable nút (`:59`, `:66`, `:76`).
- Ví dụ đã tái hiện bằng chính adapter với response dạng API: raw `{id:34, ten_san_pham:"Bia Budweiser", con_hang:true}` → adapted `{so_luong_ton:0, con_hang:true}` → `hasStock=true`, `out=true`.
- Trang chi tiết đọc boolean trước (`frontend/assets/js/pages/product-detail.js:41-43`) nên logic trang chi tiết không mắc lỗi ưu tiên số 0 này. Trang chủ/sản phẩm/cận hạn/flash sale đều dùng `productCard()` hoặc lấy sản phẩm từ API/catalog và vì vậy chịu lỗi ở thẻ.
- Không tìm thấy service worker hay `Cache API` trong `frontend/`. Sản phẩm không được lưu vào localStorage/sessionStorage; `catalog.js:6-18` chỉ giữ Promise danh mục trong bộ nhớ của trang. Product fetch dùng `fetch()` (`api.js:197`) và không chỉ định `cache:`; GET thật trả `Cache-Control: no-store, no-cache, must-revalidate`, nên nguyên nhân cache ít khả năng.
- Config hiện bật `LIVE.catalog` và `LIVE.promotions` (`frontend/assets/js/core/config.js:12-15`); `api.js:58-61` chuyển categories/products/detail/active promotions sang API thật khi các cờ này bật. `USE_MOCK` mặc định vẫn là `true` cho route không có mapping riêng; `/products/{id}/suggestions` chưa được mapping live cụ thể, nên route đó có thể rơi về mock.

## GET thật và bảng đối chiếu

- `GET http://localhost/monsmokee-shop/backend/public/api/csrf`: HTTP 200, `success=true`. Không in/lưu token.
- `GET /products?page=1&per_page=50`: HTTP 200, 33 sản phẩm, `has_more=false`. JSON thực tế có các trường tồn: chỉ `con_hang` (boolean); không có `so_luong_ton` hoặc `het_hang`.
- `GET /products/{id}` cho cả 10 ID bên dưới: HTTP 200; boolean `con_hang` giống danh sách và không có `so_luong_ton`.
- Cột DB trong bảng dưới là kết quả SELECT `san_pham.so_luong_ton`, tổng tất cả lô, tổng lô còn hạn và tổng lô khả dụng theo điều kiện `StockQuery`. “Admin theo ảnh” là số người dùng cung cấp, không phải kết quả gọi API Admin (không đăng nhập theo quy định).

| ID | Sản phẩm | Trường tồn kho Public thật | Admin theo ảnh | DB: cột / tất cả lô / còn hạn / khả dụng | Kết quả logic thẻ hiện tại | Khớp? |
|---:|---|---|---:|---|---|---|
| 34 | Bia Budweiser | `con_hang=true`; số tồn không có | 16 | `16 / 16 / 16 / 16` | Hết hàng | **Không** |
| 27 | Dầu gội X-Men | `con_hang=true`; số tồn không có | 20 | `20 / 20 / 20 / 20` | Hết hàng | **Không** |
| 26 | Bia Tiger | `con_hang=true`; số tồn không có | 30 | `30 / 30 / 30 / 30` | Hết hàng | **Không** |
| 25 | Bia Heniken | `con_hang=true`; số tồn không có | 20 | `20 / 20 / 20 / 20` | Hết hàng | **Không** |
| 33 | Hạt nêm Aji-ngon | `con_hang=false`; số tồn không có | 0 | `0 / 0 / 0 / 0` | Hết hàng | Có |
| 32 | Kẹo M&M | `con_hang=false`; số tồn không có | 0 | `0 / 0 / 0 / 0` | Hết hàng | Có |
| 31 | Mì gói Hảo Hảo | `con_hang=false`; số tồn không có | 0 | `0 / 0 / 0 / 0` | Hết hàng | Có |
| 30 | Nước ngọt Coca Cola | `con_hang=false`; số tồn không có | 0 | `0 / 0 / 0 / 0` | Hết hàng | Có |
| 29 | Yagourt Vinamilk | `con_hang=false`; số tồn không có | 0 | `0 / 0 / 0 / 0` | Hết hàng | Có |
| 24 | Nước lau nhà Sunlight | `con_hang=false`; số tồn không có | 0 | `0 / 0 / 0 / 0` | Hết hàng | Có |

JSON thật rút gọn cho Budweiser: `{"id":34,"ten_san_pham":"Bia Budweiser","con_hang":true}`. Kết quả SELECT của Budweiser xác nhận `so_luong_ton=16`, `so_luong_con=16`, HSD `2028-11-30`, phiếu `HOAN_THANH`.

Trong toàn bộ 33 sản phẩm, API báo còn hàng nhưng thẻ hiện tại sẽ tính hết hàng cho **5 sản phẩm**: Bia Budweiser (34), Dầu gội X-Men (27), Bia Tiger (26), Bia Heniken (25), Pepsi (3). Các sản phẩm Public trả `con_hang=false` vẫn hiện hết hàng như mong đợi, nhưng đó không chứng minh cách tính số tồn của thẻ đúng.

## Sai khác DB còn lại ngoài 10 sản phẩm được hỏi

SELECT đối chiếu toàn bộ sản phẩm cho thấy 23 hàng có `san_pham.so_luong_ton` khác tổng lô/tổng lô khả dụng. Đây là dữ liệu legacy còn lệch; với code mới, API Admin cũng đọc nguồn lô chung nên không nên diễn giải cột shadow này thành số tồn mà API Admin hiện trả:

| ID | Sản phẩm | Cột tồn | Tổng lô | Lô còn hạn / khả dụng |
|---:|---|---:|---:|---:|
| 1 | Nước suối Aquafina | 100 | 0 | 0 / 0 |
| 2 | Trà xanh 0 độ | 80 | 0 | 0 / 0 |
| 3 | Pepsi | 110 | 50 | 50 / 50 |
| 4 | Sữa đậu nành Tribeco | 45 | 0 | 0 / 0 |
| 5 | Mì tôm Miliket | 150 | 0 | 0 / 0 |
| 6 | Mì trộn Indomie | 90 | 0 | 0 / 0 |
| 7 | Bún khô | 50 | 0 | 0 / 0 |
| 8 | Hủ tiếu khô nam vang | 30 | 0 | 0 / 0 |
| 9 | Bánh quy Cosy | 40 | 0 | 0 / 0 |
| 10 | Bánh gạo ONE ONE | 35 | 0 | 0 / 0 |
| 11 | Kẹo socola | 25 | 0 | 0 / 0 |
| 12 | Snack khoai tây Lay's | 55 | 0 | 0 / 0 |
| 13 | Sữa tươi TH True Milk | 48 | 20 | 0 / 0 |
| 14 | Trứng gà VFood | 25 | 20 | 0 / 0 |
| 15 | Kem Merino | 18 | 0 | 0 / 0 |
| 16 | Xúc xích Le Gourmet | 35 | 20 | 0 / 0 |
| 17 | Dầu ăn Simply | 60 | 0 | 0 / 0 |
| 18 | Nước mắm Nam Ngư | 40 | 0 | 0 / 0 |
| 19 | Muối iốt | 100 | 0 | 0 / 0 |
| 20 | Tương ớt Chinsu | 45 | 0 | 0 / 0 |
| 21 | Xà phòng tắm | 70 | 0 | 0 / 0 |
| 22 | Dầu gội Nguyên Xuân | 50 | 0 | 0 / 0 |
| 23 | Giấy vệ sinh | 6 | 0 | 0 / 0 |

Ba lô ID 13/14/16 có HSD `2026-11-29`, tức đã hết hạn tại ngày kiểm tra 2026-12-05; chúng không được tính là hàng khả dụng theo SQL mới. Migration 013 có vẻ nhằm chuyển các tồn legacy chưa có lô sang lô đầu kỳ và đồng bộ shadow, nhưng chưa chạy trên DB đã kiểm tra. Không chạy migration trong đợt này.

## Phân loại và đề xuất (không áp dụng)

- **A — lỗi frontend, đã tái hiện:** `frontend/assets/js/core/adapters.js:71-74` không nên biến `so_luong_ton` vắng mặt thành 0 cho response Public. Đề xuất giữ trường không tồn tại/null khi API không gửi; trong `frontend/assets/js/components/product-card.js:36-38`, nếu `con_hang` là boolean thì dùng boolean làm kết luận, chỉ xét `so_luong_ton` khi API thực sự gửi số lượng.
- **B — dữ liệu DB riêng:** migration 013 chưa nạp theo dấu hiệu trên; 23 sản phẩm khác có shadow stock khác batches. Cần xác nhận với backend trước khi chạy migration và kiểm tra phần SELECT mismatch mà migration trả ra.
- **C — cache:** không phải nguyên nhân chính: API gửi `no-store`; không thấy cache sản phẩm bền trong frontend.
- **D — chưa xác minh trực quan:** các trang trình duyệt không được chia sẻ để kiểm tra DOM hiện tại. Kết quả giao diện ở đây được suy ra từ source frontend của worktree và tái hiện adapter logic, không khẳng định đã quan sát trực tiếp trang đang mở.

Tin nhắn có thể gửi backend về DB: “Mình kiểm tra DB `monsmokee`, migration 013 có dấu hiệu chưa nạp: `phieu_nhap_kho.admin_id` vẫn NOT NULL, thiếu index `idx_lo_product_expiry`, không có `PNOPEN013`; SELECT còn 23 sản phẩm lệch tồn cột với lô khả dụng. Nhờ bạn xác nhận migration 013 có cần chạy trên DB này và hướng dẫn đối soát backup/SELECT output trước khi chạy.”

## Tự kiểm tra lại trên trình duyệt

1. Mở F12 → **Network** → **Fetch/XHR**, tải lại trang hoặc bấm Ctrl+F5.
2. Chọn request `products?page=...`, tab **Response**, tìm `Bia Budweiser`; xác nhận API có `con_hang: true` nhưng không có `so_luong_ton`.
3. Xem request Admin `/admin/products` (chỉ khi đã đăng nhập bình thường trên trình duyệt của bạn); đối chiếu `so_luong_ton` của ID 34.
4. Nếu Response còn `con_hang: true` mà thẻ ghi hết hàng, nguyên nhân là xử lý FE sau API, không phải dữ liệu GET cũ.

## Chưa kiểm tra được

- Không gọi API Admin vì cần đăng nhập; số Admin trong bảng lấy từ ảnh người dùng và SELECT cục bộ.
- Không mở/đọc giao diện trình duyệt vì các browser pages chưa được chia sẻ.
- Không chạy migration hoặc thay đổi DB để xác nhận hành vi sau migration. Chưa thể kết luận mọi dữ liệu legacy sẽ được sửa cho đến khi backend xác nhận và migration được vận hành riêng.
