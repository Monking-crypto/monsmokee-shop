<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Ho_Chi_Minh');

require dirname(__DIR__) . '/core/Request.php';
require dirname(__DIR__) . '/core/Response.php';
require dirname(__DIR__) . '/core/Session.php';
require dirname(__DIR__) . '/core/Csrf.php';
require dirname(__DIR__) . '/core/Router.php';
require dirname(__DIR__) . '/app/Middleware/AuthMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/RoleMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/AdminMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/CsrfMiddleware.php';
require dirname(__DIR__) . '/core/Logger.php';
require dirname(__DIR__) . '/app/Services/CustomerOrderService.php';
require dirname(__DIR__) . '/app/Services/ReviewService.php';
require dirname(__DIR__) . '/app/Controllers/Customer/CustomerOrderController.php';
require dirname(__DIR__) . '/app/Controllers/Customer/ReviewController.php';
require dirname(__DIR__) . '/app/Controllers/Admin/ReviewAdminController.php';

use App\Controllers\Admin\ReviewAdminController;
use App\Controllers\Customer\CustomerOrderController;
use App\Controllers\Customer\ReviewController;
use App\Middleware\AdminMiddleware;
use App\Middleware\RoleMiddleware;
use App\Services\CustomerOrderService;
use App\Services\ReviewService;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(
    "CREATE TABLE nguoi_dung (
        id INTEGER PRIMARY KEY, vai_tro_id INTEGER NOT NULL, ho_ten TEXT NOT NULL
     );
     CREATE TABLE vai_tro (
        id INTEGER PRIMARY KEY, ten_vai_tro TEXT NOT NULL
     );
     CREATE TABLE danh_muc (
        id INTEGER PRIMARY KEY, trang_thai INTEGER NOT NULL
     );
     CREATE TABLE san_pham (
        id INTEGER PRIMARY KEY, danh_muc_id INTEGER NOT NULL,
        ten_san_pham TEXT NOT NULL, trang_thai INTEGER NOT NULL
     );
     CREATE TABLE don_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, ma_don TEXT NOT NULL UNIQUE,
        user_id INTEGER NOT NULL, ten_nguoi_nhan TEXT NOT NULL, sdt_nguoi_nhan TEXT NOT NULL,
        hinh_thuc_nhan TEXT NOT NULL, phuong_thuc_thanh_toan TEXT NOT NULL,
        trang_thai TEXT NOT NULL, dia_chi_chi_tiet TEXT NULL, tinh_snapshot TEXT NULL,
        quan_huyen_snapshot TEXT NULL, phuong_xa_snapshot TEXT NULL,
        khu_vuc_id INTEGER NULL, khoang_cach_km REAL NULL, gio_hen_lay TEXT NULL,
        kieu_gio_giao TEXT NULL, gio_giao_du_kien_tu TEXT NULL,
        gio_giao_du_kien_den TEXT NULL, ghi_chu_giao TEXT NULL,
        ghi_chu TEXT NULL, tong_tien_hang INTEGER NOT NULL, so_tien_duoc_giam INTEGER NOT NULL,
        phi_van_chuyen INTEGER NOT NULL, tong_thanh_toan INTEGER NOT NULL,
        da_tru_kho INTEGER NOT NULL DEFAULT 0, ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        ngay_xac_nhan TEXT NULL, ngay_hoan_thanh TEXT NULL, ngay_huy TEXT NULL,
        ly_do_huy TEXT NULL
     );
     CREATE TABLE chi_tiet_don_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, don_hang_id INTEGER NOT NULL,
        san_pham_id INTEGER NOT NULL, ten_san_pham_luc_dat TEXT NOT NULL,
        don_vi_tinh_luc_dat TEXT NULL, so_luong INTEGER NOT NULL,
        gia_goc INTEGER NOT NULL, phan_tram_giam INTEGER NOT NULL,
        gia_chot INTEGER NOT NULL, thanh_tien INTEGER NULL
     );
     CREATE TABLE lich_su_don_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, don_hang_id INTEGER NOT NULL,
        trang_thai_cu TEXT NULL, trang_thai_moi TEXT NOT NULL,
        nguoi_dung_id INTEGER NULL, ghi_chu TEXT NULL,
        ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
     );
     CREATE TABLE danh_gia (
        id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL,
        san_pham_id INTEGER NOT NULL, don_hang_id INTEGER NOT NULL,
        so_sao INTEGER NOT NULL, binh_luan TEXT NULL,
        trang_thai_hien_thi INTEGER NOT NULL DEFAULT 1,
        ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        ngay_cap_nhat TEXT NULL,
        UNIQUE (user_id, san_pham_id)
     );
     CREATE TABLE rate_limit (
        id INTEGER PRIMARY KEY AUTOINCREMENT, khoa TEXT NOT NULL UNIQUE,
        so_lan INTEGER NOT NULL DEFAULT 0, bat_dau TEXT NOT NULL, khoa_den TEXT NULL
     );"
);
$pdo->exec(
    "INSERT INTO vai_tro VALUES (1, 'Customer'), (2, 'Admin');
     INSERT INTO nguoi_dung VALUES
        (1, 1, 'Khách Một'), (2, 1, 'Khách Hai'), (3, 1, 'Khách Ba'), (9, 2, 'Admin Kiểm thử');
     INSERT INTO danh_muc VALUES (1, 1);
     INSERT INTO san_pham VALUES
        (1, 1, 'Sản phẩm Một', 1), (2, 1, 'Sản phẩm Hai', 1),
        (3, 1, 'Sản phẩm Ba', 1), (4, 1, 'Sản phẩm Bốn', 1),
        (5, 1, 'Sản phẩm Năm', 1), (6, 1, 'Sản phẩm Sáu', 1),
        (7, 1, 'Sản phẩm Bảy', 1);
     ALTER TABLE san_pham ADD COLUMN so_luong_ton INTEGER NOT NULL DEFAULT 0;
     INSERT INTO san_pham (id, danh_muc_id, ten_san_pham, trang_thai)
        VALUES (8, 1, 'Sản phẩm hết hàng', 1);
     INSERT INTO don_hang (
        id, ma_don, user_id, ten_nguoi_nhan, sdt_nguoi_nhan,
        hinh_thuc_nhan, phuong_thuc_thanh_toan, trang_thai,
        dia_chi_chi_tiet, tinh_snapshot, quan_huyen_snapshot, phuong_xa_snapshot,
        tong_tien_hang, so_tien_duoc_giam, phi_van_chuyen, tong_thanh_toan,
        da_tru_kho, ngay_tao, ngay_xac_nhan, ngay_hoan_thanh
     ) VALUES
        (1, 'TEST-ORDER-C1-1', 1, 'Khách Một', '0900000001', 'GIAO_HANG', 'COD', 'THANH_CONG',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 1,
         '2026-01-01 10:00:00', '2026-01-01 10:05:00', '2026-01-01 12:00:00'),
        (2, 'TEST-ORDER-C1-2', 1, 'Khách Một', '0900000001', 'GIAO_HANG', 'COD', 'CHO_XU_LY',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 0,
         '2026-01-02 10:00:00', NULL, NULL),
        (3, 'TEST-ORDER-C2-1', 2, 'Khách Hai', '0900000002', 'GIAO_HANG', 'COD', 'THANH_CONG',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 1,
         '2026-01-03 10:00:00', '2026-01-03 10:05:00', '2026-01-03 12:00:00'),
        (4, 'TEST-ORDER-C2-2', 2, 'Khách Hai', '0900000002', 'GIAO_HANG', 'COD', 'THANH_CONG',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 1,
         '2026-01-04 10:00:00', '2026-01-04 10:05:00', '2026-01-04 12:00:00'),
        (5, 'TEST-ORDER-C1-3', 1, 'Khách Một', '0900000001', 'GIAO_HANG', 'COD', 'DANG_GIAO',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 1,
         '2026-01-05 10:00:00', '2026-01-05 10:05:00', NULL),
        (6, 'TEST-ORDER-C3-1', 3, 'Khách Ba', '0900000003', 'GIAO_HANG', 'COD', 'THANH_CONG',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 1,
         '2026-01-06 10:00:00', '2026-01-06 10:05:00', '2026-01-06 12:00:00'),
        (7, 'TEST-ORDER-C3-2', 3, 'Khách Ba', '0900000003', 'GIAO_HANG', 'COD', 'THANH_CONG',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 1,
         '2026-01-07 10:00:00', '2026-01-07 10:05:00', '2026-01-07 12:00:00'),
        (8, 'TEST-ORDER-C3-3', 3, 'Khách Ba', '0900000003', 'GIAO_HANG', 'COD', 'THANH_CONG',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 1,
         '2026-01-08 10:00:00', '2026-01-08 10:05:00', '2026-01-08 12:00:00'),
        (9, 'TEST-ORDER-C3-4', 3, 'Khách Ba', '0900000003', 'GIAO_HANG', 'COD', 'THANH_CONG',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 1,
         '2026-01-09 10:00:00', '2026-01-09 10:05:00', '2026-01-09 12:00:00'),
        (10, 'TEST-ORDER-C3-5', 3, 'Khách Ba', '0900000003', 'GIAO_HANG', 'COD', 'THANH_CONG',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 1,
         '2026-01-10 10:00:00', '2026-01-10 10:05:00', '2026-01-10 12:00:00'),
        (11, 'TEST-ORDER-C1-4', 1, 'Khách Một', '0900000001', 'GIAO_HANG', 'COD', 'DANG_GIAO',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 1,
         '2026-01-11 10:00:00', '2026-01-11 10:05:00', NULL),
        (12, 'TEST-ORDER-SYSTEM-CANCEL', 1, 'Khách Một', '0900000001', 'GIAO_HANG', 'COD', 'DA_HUY',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 0,
         '2026-01-12 10:00:00', NULL, NULL),
        (13, 'TEST-ORDER-STORE-CANCEL', 1, 'Khách Một', '0900000001', 'GIAO_HANG', 'COD', 'DA_HUY',
         'Địa chỉ thử', 'Tỉnh thử', 'Quận thử', 'Phường thử', 100000, 0, 0, 100000, 0,
         '2026-01-13 10:00:00', NULL, NULL);
     UPDATE don_hang SET ly_do_huy = 'Tự động hủy do quá hạn nhận hàng', ngay_huy = '2026-01-12 12:00:00' WHERE id = 12;
     UPDATE don_hang SET ly_do_huy = 'Cửa hàng tạm ngừng phục vụ', ngay_huy = '2026-01-13 12:00:00' WHERE id = 13;
     INSERT INTO chi_tiet_don_hang
        (don_hang_id, san_pham_id, ten_san_pham_luc_dat, don_vi_tinh_luc_dat,
         so_luong, gia_goc, phan_tram_giam, gia_chot, thanh_tien) VALUES
        (1, 1, 'Sản phẩm Một', 'cái', 2, 50000, 0, 50000, 100000),
        (2, 2, 'Sản phẩm Hai', 'cái', 1, 100000, 0, 100000, 100000),
        (3, 1, 'Sản phẩm Một', 'cái', 1, 100000, 0, 100000, 100000),
        (4, 2, 'Sản phẩm Hai', 'cái', 1, 100000, 0, 100000, 100000),
        (5, 1, 'Sản phẩm Một', 'cái', 1, 100000, 0, 100000, 100000),
        (6, 3, 'Sản phẩm Ba', 'cái', 1, 100000, 0, 100000, 100000),
        (7, 4, 'Sản phẩm Bốn', 'cái', 1, 100000, 0, 100000, 100000),
        (8, 5, 'Sản phẩm Năm', 'cái', 1, 100000, 0, 100000, 100000),
        (9, 6, 'Sản phẩm Sáu', 'cái', 1, 100000, 0, 100000, 100000),
        (10, 7, 'Sản phẩm Bảy', 'cái', 1, 100000, 0, 100000, 100000),
        (11, 6, 'Sản phẩm Sáu', 'cái', 1, 100000, 0, 100000, 100000);
     INSERT INTO chi_tiet_don_hang
        (don_hang_id, san_pham_id, ten_san_pham_luc_dat, don_vi_tinh_luc_dat,
         so_luong, gia_goc, phan_tram_giam, gia_chot, thanh_tien)
        VALUES (1, 8, 'Sản phẩm hết hàng', 'cái', 1, 100000, 0, 100000, 100000),
               (6, 8, 'Sản phẩm hết hàng', 'cái', 1, 100000, 0, 100000, 100000);
     INSERT INTO lich_su_don_hang
        (don_hang_id, trang_thai_cu, trang_thai_moi, nguoi_dung_id, ghi_chu) VALUES
        (1, 'CHO_XU_LY', 'THANH_CONG', 9, 'Admin xác nhận kiểm thử'),
        (12, 'CHO_LAY_HANG', 'DA_HUY', NULL, 'Tự động hủy do quá hạn nhận hàng'),
        (13, 'CHO_XU_LY', 'DA_HUY', 9, 'Cửa hàng tạm ngừng phục vụ');"
);

$business = [
    'store' => ['address' => 'Địa chỉ cửa hàng kiểm thử'],
    'reviews' => ['max_create_per_window' => 4, 'rate_window_seconds' => 900],
];
$orderService = new CustomerOrderService($pdo, $business);
$reviewService = new ReviewService($pdo, $business);
$orderController = new CustomerOrderController($orderService);
$reviewController = new ReviewController($reviewService);
$reviewAdminController = new ReviewAdminController($reviewService);
$router = new Router();
$customer = static fn(Request $request): bool => RoleMiddleware::handle($request, 'Customer');
$admin = static fn(Request $request): bool => AdminMiddleware::handle($request);
$csrf = static fn(Request $request): bool => \CsrfMiddleware::handle($request);
$router->get('/api/orders', [$orderController, 'index'], [$customer]);
$router->get('/api/orders/{id}', [$orderController, 'show'], [$customer]);
$router->patch('/api/orders/{id}/cancel', [$orderController, 'cancel'], [$customer, $csrf]);
$router->get('/api/products/{id}/reviews', [$reviewController, 'index']);
$router->post('/api/products/{id}/reviews', [$reviewController, 'create'], [$customer, $csrf]);
$router->put('/api/products/{id}/reviews/me', [$reviewController, 'updateMine'], [$customer, $csrf]);
$router->delete('/api/products/{id}/reviews/me', [$reviewController, 'deleteMine'], [$customer, $csrf]);
$router->get('/api/admin/reviews', [$reviewAdminController, 'index'], [$admin]);
$router->patch('/api/admin/reviews/{id}/visibility', [$reviewAdminController, 'setVisibility'], [$admin, $csrf]);
$router->delete('/api/admin/reviews/{id}', [$reviewAdminController, 'delete'], [$admin, $csrf]);

$dispatch = static function (string $method, string $path, array $body = [], ?string $token = 'test-csrf-token') use ($router): array {
    if (isset($_SESSION['user_id']) && !isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = 'test-csrf-token';
    }
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_POST = $body;
    $_GET = [];
    if ($token === null) {
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
    } else {
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
    }
    http_response_code(200);
    ob_start();
    $router->dispatch(new Request());
    $raw = (string) ob_get_clean();
    $json = json_decode($raw, true);
    if (!is_array($json)) {
        throw new RuntimeException('Expected JSON response for ' . $method . ' ' . $path);
    }
    return [http_response_code(), $json];
};

$results = [];
$_SESSION = [];
[$results['unauthenticated']] = $dispatch('GET', '/api/orders');
$assert($results['unauthenticated'] === 401, 'Unauthenticated customer order route must return 401');

$_SESSION = ['user_id' => 1, 'user_role' => 'Customer'];
[$listStatus, $listResponse] = $dispatch('GET', '/api/orders');
$orders = $listResponse['data']['orders'] ?? [];
$assert($listStatus === 200 && count($orders) === 6, 'Customer order list must contain only that customer\'s six orders');
$assert(!in_array(3, array_column($orders, 'id'), true), 'Customer order list must not include another customer\'s order');
$assert(
    ($orders[0]['kieu_gio_giao'] ?? null) === 'CANG_SOM'
        && array_key_exists('gio_giao_du_kien_tu', $orders[0])
        && $orders[0]['gio_giao_du_kien_tu'] === null,
    'Legacy orders with a null delivery preference must read as CANG_SOM and have no confirmed window'
);
$storeCancelledFromList = array_values(array_filter(
    $orders,
    static fn(array $order): bool => (int) $order['id'] === 13
))[0] ?? [];
$assert(
    ($storeCancelledFromList['ly_do_huy'] ?? null) === 'Cửa hàng tạm ngừng phục vụ'
        && ($storeCancelledFromList['nguoi_huy_loai'] ?? null) === 'CUA_HANG'
        && ($storeCancelledFromList['lich_su'][0]['nguoi_thuc_hien_loai'] ?? null) === 'CUA_HANG'
        && !array_key_exists('nguoi_dung_id', $storeCancelledFromList['lich_su'][0] ?? []),
    'Customer order list must include cancellation details and sanitized status history'
);
$results['list_mine_only'] = $listStatus;

[$foreignStatus, $foreignResponse] = $dispatch('GET', '/api/orders/3');
$assert(
    $foreignStatus === 404 && ($foreignResponse['errors']['code'] ?? null) === 'ORDER_NOT_FOUND',
    'Another customer\'s order detail must be indistinguishable from missing order'
);
$results['foreign_order'] = $foreignStatus;
[$detailStatus, $detailResponse] = $dispatch('GET', '/api/orders/1');
$detail = $detailResponse['data']['order'] ?? [];
$assert(
    $detailStatus === 200
        && ($detail['items'][0]['gia_ban_hieu_luc'] ?? null) === 50000
        && ($detail['items'][0]['co_the_danh_gia'] ?? false) === true
        && ($detail['items'][0]['da_danh_gia'] ?? true) === false
        && array_key_exists('danh_gia_cua_toi', $detail['items'][0])
        && $detail['items'][0]['danh_gia_cua_toi'] === null
        && ($detail['summary']['tong_thanh_toan'] ?? null) === 100000
        && count($detail['lich_su'] ?? []) === 1
        && ($detail['lich_su'][0]['nguoi_thuc_hien_loai'] ?? null) === 'CUA_HANG'
        && !array_key_exists('nguoi_dung_id', $detail['lich_su'][0])
        && !array_key_exists('nguoi_thuc_hien', $detail['lich_su'][0])
        && array_key_exists('ly_do_huy', $detail)
        && $detail['ly_do_huy'] === null
        && array_key_exists('thoi_diem_huy', $detail)
        && $detail['thoi_diem_huy'] === null
        && array_key_exists('nguoi_huy_loai', $detail)
        && $detail['nguoi_huy_loai'] === null,
    'Customer order detail must return price snapshots and status history'
);
$results['order_detail'] = $detailStatus;
[$incompleteDetailStatus, $incompleteDetailResponse] = $dispatch('GET', '/api/orders/5');
$incompleteItem = $incompleteDetailResponse['data']['order']['items'][0] ?? [];
$assert(
    $incompleteDetailStatus === 200
        && ($incompleteItem['co_the_danh_gia'] ?? true) === false
        && ($incompleteItem['da_danh_gia'] ?? true) === false
        && array_key_exists('danh_gia_cua_toi', $incompleteItem)
        && $incompleteItem['danh_gia_cua_toi'] === null,
    'An order that is not complete must not offer review creation'
);

[$storeCancelledStatus, $storeCancelledResponse] = $dispatch('GET', '/api/orders/13');
$storeCancelledOrder = $storeCancelledResponse['data']['order'] ?? [];
$assert(
    $storeCancelledStatus === 200
        && ($storeCancelledOrder['ly_do_huy'] ?? null) === 'Cửa hàng tạm ngừng phục vụ'
        && ($storeCancelledOrder['thoi_diem_huy'] ?? null) === '2026-01-13 12:00:00'
        && ($storeCancelledOrder['nguoi_huy_loai'] ?? null) === 'CUA_HANG',
    'Customer must see store cancellation reason, time, and generic actor type'
);
[$systemCancelledStatus, $systemCancelledResponse] = $dispatch('GET', '/api/orders/12');
$systemCancelledOrder = $systemCancelledResponse['data']['order'] ?? [];
$assert(
    $systemCancelledStatus === 200
        && ($systemCancelledOrder['ly_do_huy'] ?? null) === 'Tự động hủy do quá hạn nhận hàng'
        && ($systemCancelledOrder['nguoi_huy_loai'] ?? null) === 'HE_THONG',
    'System cancellation must show the default reason and hide system actor identifiers'
);

[$missingCsrf] = $dispatch('PATCH', '/api/orders/2/cancel', [], null);
$assert($missingCsrf === 403, 'Customer order cancellation without CSRF must return 403');
$results['missing_csrf'] = $missingCsrf;
[$cancelStatus, $cancelResponse] = $dispatch('PATCH', '/api/orders/2/cancel', ['ly_do' => 'Đổi kế hoạch']);
$assert(
    $cancelStatus === 200
        && ($cancelResponse['data']['trang_thai'] ?? null) === 'DA_HUY'
        && (int) $pdo->query('SELECT da_tru_kho FROM don_hang WHERE id = 2')->fetchColumn() === 0,
    'Customer must cancel an unconfirmed order without touching stock: '
        . $cancelStatus . ' ' . json_encode($cancelResponse)
);
$results['cancel_pending'] = $cancelStatus;
[$customerCancelledStatus, $customerCancelledResponse] = $dispatch('GET', '/api/orders/2');
$customerCancelledOrder = $customerCancelledResponse['data']['order'] ?? [];
$assert(
    $customerCancelledStatus === 200
        && ($customerCancelledOrder['ly_do_huy'] ?? null) === 'Đổi kế hoạch'
        && ($customerCancelledOrder['thoi_diem_huy'] ?? null) !== null
        && ($customerCancelledOrder['nguoi_huy_loai'] ?? null) === 'KHACH',
    'Customer cancellation must expose its reason/time with actor type KHACH'
);
[$repeatCancel, $repeatResponse] = $dispatch('PATCH', '/api/orders/2/cancel');
$assert(
    $repeatCancel === 409
        && ($repeatResponse['errors']['code'] ?? null) === 'ORDER_INVALID_TRANSITION',
    'Repeated cancellation must return invalid transition'
);
$results['repeat_cancel'] = $repeatCancel;
[$confirmedCancel, $confirmedResponse] = $dispatch('PATCH', '/api/orders/5/cancel');
$assert(
    $confirmedCancel === 409
        && ($confirmedResponse['errors']['trang_thai_hien_tai'] ?? null) === 'DANG_GIAO',
    'Confirmed order cancellation must return 409 with current status'
);
$results['cancel_confirmed'] = $confirmedCancel;
$_SESSION = [];
[$results['anonymous_cancel']] = $dispatch('PATCH', '/api/orders/2/cancel');
$assert($results['anonymous_cancel'] === 401, 'Anonymous customer cancel route must return 401');
$_SESSION = ['user_id' => 1, 'user_role' => 'Customer'];

[$notBoughtStatus, $notBoughtResponse] = $dispatch('POST', '/api/products/3/reviews', [
    'so_sao' => 5,
    'binh_luan' => 'Không mua',
]);
$assert(
    $notBoughtStatus === 403 && ($notBoughtResponse['errors']['code'] ?? null) === 'REVIEW_NOT_ALLOWED',
    'Customer without a completed purchase must be forbidden from reviewing'
);
$results['review_not_bought'] = $notBoughtStatus;
[$incompleteStatus] = $dispatch('POST', '/api/products/6/reviews', [
    'so_sao' => 4,
    'binh_luan' => 'Đơn chưa hoàn tất',
]);
$assert($incompleteStatus === 403, 'A non-completed order must not qualify for review');
$results['review_order_incomplete'] = $incompleteStatus;
[$reviewCsrf] = $dispatch('POST', '/api/products/1/reviews', [
    'so_sao' => 5,
    'binh_luan' => 'Thiếu CSRF',
], null);
$assert($reviewCsrf === 403, 'Review create without CSRF must return 403');
$results['review_missing_csrf'] = $reviewCsrf;
[$invalidStars] = $dispatch('POST', '/api/products/1/reviews', [
    'so_sao' => 6,
    'binh_luan' => 'Sao không hợp lệ',
]);
$assert($invalidStars === 422, 'Stars outside 1-5 must return 422');
$results['invalid_stars'] = $invalidStars;
[$longComment] = $dispatch('POST', '/api/products/1/reviews', [
    'so_sao' => 5,
    'binh_luan' => str_repeat('a', 1001),
]);
$assert($longComment === 422, 'Review content longer than 1000 characters must return 422');
$results['long_comment'] = $longComment;

$htmlComment = '<b>Tốt</b> <script>alert(1)</script>';
[$createStatus, $createResponse] = $dispatch('POST', '/api/products/1/reviews', [
    'so_sao' => 5,
    'binh_luan' => $htmlComment,
]);
$reviewId = (int) ($createResponse['data']['review']['id'] ?? 0);
$storedComment = (string) $pdo->query('SELECT binh_luan FROM danh_gia WHERE id = ' . $reviewId)->fetchColumn();
$assert(
    $createStatus === 201
        && $reviewId > 0
        && $storedComment === 'Tốt alert(1)'
        && ($createResponse['data']['review']['so_sao'] ?? null) === 5
        && ($createResponse['data']['review']['binh_luan'] ?? null) === 'Tốt alert(1)'
        && ($createResponse['data']['review']['noi_dung'] ?? null) === 'Tốt alert(1)'
        && ($createResponse['data']['review']['ngay_tao'] ?? null) !== null
        && ($createResponse['data']['review']['trang_thai_hien_thi'] ?? false) === true,
    'Valid review must be created with HTML tags removed'
);
$results['review_create'] = $createStatus;
[$reviewedDetailStatus, $reviewedDetailResponse] = $dispatch('GET', '/api/orders/1');
$reviewedItem = $reviewedDetailResponse['data']['order']['items'][0] ?? [];
$assert(
    $reviewedDetailStatus === 200
        && ($reviewedItem['da_danh_gia'] ?? false) === true
        && ($reviewedItem['co_the_danh_gia'] ?? true) === false
        && ($reviewedItem['danh_gia_cua_toi']['id'] ?? null) === $reviewId
        && ($reviewedItem['danh_gia_cua_toi']['so_sao'] ?? null) === 5
        && ($reviewedItem['danh_gia_cua_toi']['noi_dung'] ?? null) === 'Tốt alert(1)'
        && ($reviewedItem['danh_gia_cua_toi']['trang_thai_hien_thi'] ?? false) === true,
    'Order detail must reflect the customer review immediately after creation'
);
[$duplicateStatus, $duplicateResponse] = $dispatch('POST', '/api/products/1/reviews', [
    'so_sao' => 4,
    'binh_luan' => 'Trùng',
]);
$assert(
    $duplicateStatus === 409
        && ($duplicateResponse['errors']['code'] ?? null) === 'REVIEW_ALREADY_EXISTS',
    'A second review by the same customer for the product must return 409'
);
$results['review_duplicate'] = $duplicateStatus;

[$updateStatus, $updatedResponse] = $dispatch('PUT', '/api/products/1/reviews/me', [
    'so_sao' => 4,
    'binh_luan' => ' Cập nhật ',
]);
$assert(
    $updateStatus === 200
        && ($updatedResponse['data']['review']['so_sao'] ?? null) === 4
        && ($updatedResponse['data']['review']['binh_luan'] ?? null) === 'Cập nhật',
    'Customer must update their own review'
);
$results['review_update'] = $updateStatus;
[$otherReviewStatus] = $dispatch('PUT', '/api/products/2/reviews/me', [
    'so_sao' => 4,
    'binh_luan' => 'Không phải của tôi',
]);
$assert($otherReviewStatus === 404, 'Customer must not edit another customer\'s review');
$results['edit_other_review'] = $otherReviewStatus;

$_SESSION = ['user_id' => 2, 'user_role' => 'Customer'];
[$secondReviewStatus] = $dispatch('POST', '/api/products/1/reviews', [
    'so_sao' => 3,
    'binh_luan' => 'Đánh giá thứ hai',
]);
$assert($secondReviewStatus === 201, 'A second customer with a completed purchase can review');
[$otherOwnedStatus] = $dispatch('POST', '/api/products/2/reviews', [
    'so_sao' => 4,
    'binh_luan' => 'Đánh giá riêng',
]);
$assert($otherOwnedStatus === 201, 'Second customer review for another product must be created');
$otherProductReview = (int) $pdo->query(
    'SELECT id FROM danh_gia WHERE user_id = 2 AND san_pham_id = 2'
)->fetchColumn();
$_SESSION = ['user_id' => 1, 'user_role' => 'Customer'];
[$someoneElsesReview] = $dispatch('PUT', '/api/products/2/reviews/me', [
    'so_sao' => 2,
    'binh_luan' => 'Không được phép',
]);
$assert($someoneElsesReview === 404 && $otherProductReview > 0, 'Customer must not edit another customer\'s rating');

[$publicStatus, $publicResponse] = $dispatch('GET', '/api/products/1/reviews');
$publicData = $publicResponse['data'] ?? [];
$assert(
    $publicStatus === 200
        && ($publicData['summary']['tong_so'] ?? 0) === 2
        && ($publicData['summary']['diem_trung_binh'] ?? null) === 3.5
        && ($publicData['summary']['so_luong_theo_sao'][4] ?? 0) === 1
        && ($publicData['summary']['so_luong_theo_sao'][3] ?? 0) === 1,
    'Public rating average and per-star counts must match visible reviews'
);
$publicReview = $publicData['reviews'][0] ?? [];
$assert(
    isset($publicReview['ten_hien_thi'])
        && !array_key_exists('email', $publicReview)
        && !array_key_exists('so_dien_thoai', $publicReview)
        && !str_contains((string) $publicReview['binh_luan'], '<'),
    'Public review must mask the author, omit contact details, and contain plain text'
);
$results['public_reviews_and_aggregate'] = $publicStatus;
$_SESSION = ['user_id' => 3, 'user_role' => 'Customer'];
[$outOfStockReviewStatus, $outOfStockReviewResponse] = $dispatch(
    'POST',
    '/api/products/8/reviews',
    ['so_sao' => 5, 'binh_luan' => 'Vẫn đánh giá được khi hết hàng']
);
$assert($outOfStockReviewStatus === 201, 'A completed purchase remains eligible when the product is out of stock');
[$outOfStockPublicStatus, $outOfStockPublicResponse] = $dispatch(
    'GET',
    '/api/products/8/reviews'
);
$outOfStockPublicData = $outOfStockPublicResponse['data'] ?? [];
$assert(
    $outOfStockPublicStatus === 200
        && ($outOfStockPublicData['summary']['tong_so'] ?? 0) === 1
        && count($outOfStockPublicData['reviews'] ?? []) === 1,
    'Public reviews and summary must remain available for an active out-of-stock product'
);
$pdo->exec("DELETE FROM rate_limit WHERE khoa = 'review:create:3'");

$_SESSION = ['user_id' => 1, 'user_role' => 'Customer'];
[$customerAdminStatus] = $dispatch('GET', '/api/admin/reviews');
$assert($customerAdminStatus === 403, 'Customer calling admin review endpoint must return 403');
$results['customer_admin_denied'] = $customerAdminStatus;
$_SESSION = ['user_id' => 9, 'user_role' => 'Admin', 'admin_otp_verified' => true];
[$adminMissingCsrf] = $dispatch(
    'PATCH',
    '/api/admin/reviews/1/visibility',
    ['trang_thai_hien_thi' => 0],
    null
);
$assert($adminMissingCsrf === 403, 'Admin review write without CSRF must return 403');
$results['admin_missing_csrf'] = $adminMissingCsrf;
[$adminListStatus, $adminListResponse] = $dispatch('GET', '/api/admin/reviews');
$assert($adminListStatus === 200 && count($adminListResponse['data']['reviews'] ?? []) === 4, 'Admin must list reviews');
$firstReview = (int) $pdo->query('SELECT id FROM danh_gia WHERE user_id = 1 AND san_pham_id = 1')->fetchColumn();
[$hiddenStatus] = $dispatch('PATCH', '/api/admin/reviews/' . $firstReview . '/visibility', [
    'trang_thai_hien_thi' => 0,
]);
$assert($hiddenStatus === 200, 'Admin must hide a review');
$results['admin_hide'] = $hiddenStatus;
$_SESSION = [];
[$hiddenPublicStatus, $hiddenPublicResponse] = $dispatch('GET', '/api/products/1/reviews');
$assert(
    $hiddenPublicStatus === 200
        && ($hiddenPublicResponse['data']['summary']['tong_so'] ?? null) === 1
        && (float) ($hiddenPublicResponse['data']['summary']['diem_trung_binh'] ?? 0) === 3.0,
    'Hidden review must be excluded from public list and aggregates'
);
$results['hidden_not_public'] = $hiddenPublicStatus;
$_SESSION = ['user_id' => 9, 'user_role' => 'Admin', 'admin_otp_verified' => true];
[$adminDeleteStatus] = $dispatch('DELETE', '/api/admin/reviews/' . $otherProductReview);
$assert($adminDeleteStatus === 200, 'Admin must be able to delete a review');
$results['admin_delete'] = $adminDeleteStatus;

$_SESSION = ['user_id' => 1, 'user_role' => 'Customer'];
[$deleteMineStatus] = $dispatch('DELETE', '/api/products/1/reviews/me');
$assert(
    $deleteMineStatus === 200
        && $pdo->query('SELECT id FROM danh_gia WHERE user_id = 1 AND san_pham_id = 1')->fetchColumn() === false,
    'Customer must delete their own review'
);
$results['review_delete_mine'] = $deleteMineStatus;
[$afterDeleteStatus, $afterDeleteResponse] = $dispatch('GET', '/api/products/1/reviews');
$assert(
    $afterDeleteStatus === 200
        && ($afterDeleteResponse['data']['summary']['tong_so'] ?? null) === 1
        && (float) ($afterDeleteResponse['data']['summary']['diem_trung_binh'] ?? 0) === 3.0,
    'Deleting own review must leave the public list and rating aggregate current'
);
[$customerAdminWriteStatus] = $dispatch('DELETE', '/api/admin/reviews/' . $otherProductReview);
$assert($customerAdminWriteStatus === 403, 'Customer must not delete an admin review');

$_SESSION = ['user_id' => 3, 'user_role' => 'Customer'];
[$rateFirst] = $dispatch('POST', '/api/products/3/reviews', ['so_sao' => 5]);
[$rateSecond] = $dispatch('POST', '/api/products/4/reviews', ['so_sao' => 4]);
[$rateThird] = $dispatch('POST', '/api/products/5/reviews', ['so_sao' => 3]);
[$rateFourth] = $dispatch('POST', '/api/products/6/reviews', ['so_sao' => 3]);
$assert(
    $rateThird === 201 && $rateFourth === 201,
    'Customer review rate limit should allow the configured number of create operations'
);
[$rateFifth, $rateFifthResponse] = $dispatch('POST', '/api/products/7/reviews', ['so_sao' => 2]);
$assert(
    $rateFirst === 201 && $rateSecond === 201
        && $rateFifth === 429
        && ($rateFifthResponse['errors']['code'] ?? null) === 'REVIEW_RATE_LIMITED',
    'Review creation rate limit must be enforced per customer'
);
$results['review_rate_limit'] = $rateFifth;

echo 'Customer orders/reviews tests passed: '
    . 'order list/detail/foreign detail=' . $results['list_mine_only'] . '/' . $results['order_detail'] . '/' . $results['foreign_order']
    . '; pending/repeat/confirmed cancel=' . $results['cancel_pending'] . '/' . $results['repeat_cancel'] . '/' . $results['cancel_confirmed']
    . '; unauthenticated/missing CSRF=' . $results['unauthenticated'] . '/' . $results['missing_csrf']
    . '; review eligibility/incomplete order=' . $results['review_not_bought'] . '/' . $results['review_order_incomplete']
    . '; review validation=' . $results['invalid_stars'] . '/' . $results['long_comment']
    . '; create/duplicate=' . $results['review_create'] . '/' . $results['review_duplicate']
    . '; update/other-owner/delete=' . $results['review_update'] . '/' . $results['edit_other_review'] . '/' . $results['review_delete_mine']
    . '; public aggregate/masking=' . $results['public_reviews_and_aggregate']
    . '; admin CSRF/hide/delete=' . $results['admin_missing_csrf'] . '/' . $results['admin_hide'] . '/' . $results['admin_delete']
    . '; hidden public/customer admin denied/rate limit=' . $results['hidden_not_public'] . '/' . $results['customer_admin_denied'] . '/' . $results['review_rate_limit']
    . PHP_EOL;
