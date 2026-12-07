<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/Services/StockQuery.php';
require dirname(__DIR__) . '/app/Services/PromotionService.php';
require dirname(__DIR__) . '/app/Services/ShippingService.php';
require dirname(__DIR__) . '/app/Services/CheckoutService.php';
require dirname(__DIR__) . '/core/Request.php';
require dirname(__DIR__) . '/core/Response.php';
require dirname(__DIR__) . '/core/Session.php';
require dirname(__DIR__) . '/core/Router.php';
require dirname(__DIR__) . '/core/Csrf.php';
require dirname(__DIR__) . '/app/Middleware/AuthMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/RoleMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/CsrfMiddleware.php';
require dirname(__DIR__) . '/app/Controllers/Customer/OrderController.php';

use App\Services\CheckoutException;
use App\Services\CheckoutService;
use App\Services\PromotionService;
use App\Services\ShippingService;
use App\Controllers\Customer\OrderController;
use App\Middleware\RoleMiddleware;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(
    "CREATE TABLE nguoi_dung (id INTEGER PRIMARY KEY);
     CREATE TABLE danh_muc (id INTEGER PRIMARY KEY, trang_thai INTEGER NOT NULL);
     CREATE TABLE san_pham (
         id INTEGER PRIMARY KEY, danh_muc_id INTEGER NOT NULL, ten_san_pham TEXT NOT NULL,
         don_vi_tinh TEXT NOT NULL, gia_ban INTEGER NOT NULL, so_luong_ton INTEGER NOT NULL,
         trang_thai INTEGER NOT NULL
     );
     CREATE TABLE gio_hang (
         user_id INTEGER NOT NULL, san_pham_id INTEGER NOT NULL, so_luong INTEGER NOT NULL,
         PRIMARY KEY (user_id, san_pham_id)
     );
     CREATE TABLE khu_vuc_giao_hang (
         id INTEGER PRIMARY KEY, tinh TEXT NOT NULL, quan_huyen TEXT NOT NULL,
         phuong_xa TEXT NOT NULL, khoang_cach_km REAL NOT NULL, ho_tro INTEGER NOT NULL
     );
     CREATE TABLE khuyen_mai (
         id INTEGER PRIMARY KEY, loai TEXT NOT NULL, phan_tram_giam INTEGER NOT NULL,
         so_san_pham INTEGER NOT NULL, trang_thai INTEGER NOT NULL,
         ngay_bat_dau TEXT NOT NULL, ngay_ket_thuc TEXT NOT NULL
     );
     CREATE TABLE khuyen_mai_san_pham (khuyen_mai_id INTEGER NOT NULL, san_pham_id INTEGER NOT NULL);
     CREATE TABLE lo_hang (
         san_pham_id INTEGER NOT NULL, so_luong_con INTEGER NOT NULL,
         han_su_dung TEXT NOT NULL, chi_tiet_phieu_nhap_id INTEGER NULL
     );
     CREATE TABLE chi_tiet_phieu_nhap (id INTEGER PRIMARY KEY, phieu_nhap_id INTEGER NOT NULL);
     CREATE TABLE phieu_nhap_kho (id INTEGER PRIMARY KEY, trang_thai TEXT NOT NULL);
     CREATE TABLE rate_limit (
         id INTEGER PRIMARY KEY AUTOINCREMENT, khoa TEXT NOT NULL UNIQUE,
         so_lan INTEGER NOT NULL DEFAULT 0, bat_dau TEXT NOT NULL, khoa_den TEXT NULL
     );
     CREATE TABLE don_hang (
         id INTEGER PRIMARY KEY AUTOINCREMENT, ma_don TEXT NOT NULL UNIQUE, user_id INTEGER NOT NULL,
         ten_nguoi_nhan TEXT NOT NULL, sdt_nguoi_nhan TEXT NOT NULL, phuong_thuc_nhan TEXT NOT NULL,
         hinh_thuc_nhan TEXT NOT NULL, phuong_thuc_thanh_toan TEXT NOT NULL, trang_thai TEXT NOT NULL,
         dia_chi_chi_tiet TEXT NULL, tinh_snapshot TEXT NULL, quan_huyen_snapshot TEXT NULL,
         phuong_xa_snapshot TEXT NULL, khu_vuc_id INTEGER NULL, khoang_cach_km REAL NULL,
         gio_hen_lay TEXT NULL, kieu_gio_giao TEXT NULL,
         gio_giao_du_kien_tu TEXT NULL, gio_giao_du_kien_den TEXT NULL, ghi_chu_giao TEXT NULL,
         tong_tien_hang INTEGER NOT NULL, so_tien_duoc_giam INTEGER NOT NULL,
         khuyen_mai_id INTEGER NULL, phi_ship_tam_tinh INTEGER NOT NULL, phi_van_chuyen INTEGER NOT NULL,
         phi_ship_da_chot INTEGER NOT NULL, tong_thanh_toan INTEGER NOT NULL,
         da_tru_kho INTEGER NOT NULL, ghi_chu TEXT NULL, ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
     );
     CREATE TABLE chi_tiet_don_hang (
         id INTEGER PRIMARY KEY AUTOINCREMENT, don_hang_id INTEGER NOT NULL, san_pham_id INTEGER NOT NULL,
         ten_san_pham_luc_dat TEXT NOT NULL, don_vi_tinh_luc_dat TEXT NULL, so_luong INTEGER NOT NULL,
         gia_goc INTEGER NOT NULL, phan_tram_giam INTEGER NOT NULL, gia_chot INTEGER NOT NULL,
         thanh_tien INTEGER NOT NULL
     );
     CREATE TABLE lich_su_don_hang (
         id INTEGER PRIMARY KEY AUTOINCREMENT, don_hang_id INTEGER NOT NULL, trang_thai_cu TEXT NULL,
         trang_thai_moi TEXT NOT NULL, nguoi_dung_id INTEGER NULL, ghi_chu TEXT NULL
     );
     CREATE TABLE don_hang_idempotency (
         user_id INTEGER NOT NULL, idempotency_key_hash TEXT NOT NULL, don_hang_id INTEGER NOT NULL,
         het_han_luc TEXT NOT NULL, PRIMARY KEY (user_id, idempotency_key_hash)
     );"
);
$pdo->exec(
    "INSERT INTO nguoi_dung (id) VALUES (1), (2);
     INSERT INTO danh_muc (id, trang_thai) VALUES (1, 1), (2, 0);
     INSERT INTO san_pham VALUES
         (1, 1, 'Gạo', 'kg', 30000, 50, 1),
         (2, 1, 'Sữa', 'hộp', 100000, 20, 1),
         (3, 1, 'Bánh', 'gói', 100000, 20, 1),
         (4, 2, 'Ẩn', 'cái', 10000, 20, 1),
         (5, 1, 'Ngừng bán', 'cái', 10000, 20, 0);
     INSERT INTO khu_vuc_giao_hang VALUES
         (1, 'Quảng Bình', 'TP. Đồng Hới', 'Phú Hải', 2.5, 1),
         (2, 'Quảng Bình', 'TP. Đồng Hới', 'Đồng Mỹ', 2.6, 1),
         (3, 'Quảng Bình', 'TP. Đồng Hới', 'Ngoài vùng', 6.1, 1),
         (4, 'Quảng Bình', 'TP. Đồng Hới', 'Không giao', 3.0, 0),
         (5, 'Quảng Bình', 'TP. Đồng Hới', 'Biên 6 km', 6.0, 1);
     INSERT INTO khuyen_mai VALUES
         (1, 'THU_SAU', 10, 10, 1, '2026-01-01 00:00:00', '2026-12-31 23:59:59');
     INSERT INTO khuyen_mai_san_pham VALUES
         (1, 2), (1, 100), (1, 101), (1, 102), (1, 103),
         (1, 104), (1, 105), (1, 106), (1, 107), (1, 108);
     INSERT INTO lo_hang (san_pham_id, so_luong_con, han_su_dung) VALUES
        (1, 50, '2027-03-10'),
        (2, 20, '2027-03-10'),
        (3, 5, '2026-03-10'),
        (3, 15, '2027-03-10');"
);

$business = [
    'cart' => ['max_qty_per_line' => 99],
    'orders' => ['idempotency_ttl_seconds' => 600, 'max_per_window' => 5, 'rate_window_seconds' => 600],
    'shipping' => [
        'cod_min_order' => 50000,
        'free_ship_min_order' => 150000,
        'free_ship_max_km' => 2.5,
        'fee_default' => 15000,
        'max_service_km' => 6.0,
        'delivery_min_order' => 50000,
    ],
    'promotion' => [
        'near_expiry_days' => 10,
        'near_expiry_percent' => 50,
        'friday_iso_weekday' => 5,
        'friday_product_count' => 10,
    ],
    'service_area' => ['province' => 'Quảng Bình', 'district' => 'TP. Đồng Hới'],
    'store' => [
        'address' => 'Địa chỉ cửa hàng',
        'province' => 'Quảng Bình',
        'district' => 'TP. Đồng Hới',
        'ward' => 'Phú Hải',
        'open_iso_weekdays' => [1, 2, 3, 4, 5, 6, 7],
        'click_collect_windows' => [
            ['open' => '07:00', 'close' => '12:00'],
            ['open' => '13:00', 'close' => '21:30'],
        ],
    ],
    'delivery_window' => [
        'days_ahead' => 1,
        'max_duration_hours' => 3,
        'start_past_tolerance_seconds' => 120,
    ],
];
$timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
$promotion = new PromotionService($pdo, $business, $timezone);
$service = new CheckoutService($pdo, $promotion, new ShippingService($pdo, $business), $business, $timezone);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$insertCart = static function (int $userId, int $productId, int $quantity = 1) use ($pdo): void {
    $query = $pdo->prepare(
        'INSERT INTO gio_hang (user_id, san_pham_id, so_luong) VALUES (?, ?, ?)
         ON CONFLICT(user_id, san_pham_id) DO UPDATE SET so_luong = excluded.so_luong'
    );
    $query->execute([$userId, $productId, $quantity]);
};
$baseOrder = static fn(string $method = 'GIAO_HANG', int $areaId = 2): array => [
    'hinh_thuc_nhan' => $method,
    'ten_nguoi_nhan' => 'Khách kiểm thử',
    'so_dien_thoai' => str_repeat('0', 10),
    'dia_chi' => $method === 'GIAO_HANG' ? 'Địa chỉ kiểm thử' : null,
    'khu_vuc_id' => $method === 'GIAO_HANG' ? $areaId : null,
    'phuong_thuc_thanh_toan' => 'COD',
];
$codes = [];
$now = new DateTimeImmutable('2026-03-06 09:00:00', $timezone);

$insertCart(1, 1, 2);
$preview = $service->preview(1, ['hinh_thuc_nhan' => 'GIAO_HANG', 'khu_vuc_id' => 2], $now);
$assert(
    $preview['summary']['tong_tien_hang'] === 60000
    && $preview['summary']['phi_ship_tam_tinh'] === 15000
    && $preview['summary']['tong_thanh_toan'] === 75000,
    'Preview must calculate live price and shipping.'
);
$assert($preview['kieu_gio_giao'] === 'CANG_SOM', 'Delivery preference must default to CANG_SOM.');
$codes['preview'] = 200;
$nearArea = $service->preview(1, ['hinh_thuc_nhan' => 'GIAO_HANG', 'khu_vuc_id' => 1], $now);
$assert($nearArea['summary']['phi_ship_tam_tinh'] === 0, 'Exactly 2.5 km must be free shipping.');
$codes['Free shipping at 2.5 km'] = 200;
$maxDistance = $service->preview(1, ['hinh_thuc_nhan' => 'GIAO_HANG', 'khu_vuc_id' => 5], $now);
$assert($maxDistance['summary']['phi_ship_tam_tinh'] === 15000, 'A 60000 total at 6.0 km must pay 15000.');
$codes['Fee at 6 km'] = 200;
$insertCart(1, 1, 5);
$highValue = $service->preview(1, ['hinh_thuc_nhan' => 'GIAO_HANG', 'khu_vuc_id' => 5], $now);
$assert($highValue['summary']['tong_tien_hang'] === 150000, 'High value total was not calculated.');
$assert($highValue['summary']['phi_ship_tam_tinh'] === 0, 'A total of 150000 must be free at 6.0 km.');
$codes['Free shipping at 150000 and 6 km'] = 200;
$pdo->exec('DELETE FROM gio_hang');
$insertCart(1, 1, 2);
$createInput = $baseOrder();
$createInput['gia'] = 1;
$createInput['phi_ship'] = 0;
$created = $service->createOrder(1, $createInput, 'checkout-key-1', $now);
$assert($created['order']['summary']['tong_thanh_toan'] === 75000, 'Client prices must be ignored.');
$assert($created['order']['items'][0]['gia_ban_hieu_luc'] === 30000, 'Order item price snapshot is incorrect.');
$assert($created['order']['kieu_gio_giao'] === 'CANG_SOM', 'Created delivery order must persist the default preference.');
$assert($created['order']['dia_chi']['chi_tiet'] === 'Địa chỉ kiểm thử', 'Delivery address snapshot is missing.');
$assert($created['order']['trang_thai'] === 'CHO_XU_LY', 'Initial order state is incorrect.');
$assert((int) $pdo->query('SELECT so_luong_ton FROM san_pham WHERE id = 1')->fetchColumn() === 50, 'Checkout must not deduct stock.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM lich_su_don_hang')->fetchColumn() === 1, 'Initial order history must be recorded.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM gio_hang WHERE user_id = 1')->fetchColumn() === 0, 'Cart must clear after commit.');
$codes['COD delivery success (client prices ignored)'] = 201;

$replayed = $service->createOrder(1, $createInput, 'checkout-key-1', $now->modify('+1 minute'));
$assert($replayed['idempotent'] && $replayed['order']['id'] === $created['order']['id'], 'Idempotency replay must return the original order.');
$codes['Idempotency replay'] = 200;

$expectStatus = static function (callable $action, int $expected, string $name) use (&$codes, $assert, $pdo): CheckoutException|null {
    try {
        $action();
    } catch (CheckoutException $error) {
        $assert($error->httpStatus === $expected, $name . ' returned ' . $error->httpStatus . ', expected ' . $expected);
        $codes[$name] = $error->httpStatus;
        $resetLimit = $pdo->prepare('DELETE FROM rate_limit WHERE khoa = ?');
        $resetLimit->execute(['order:create:user:1']);
        return $error;
    }
    throw new RuntimeException($name . ' did not fail');
};

$expectStatus(
    static fn() => $service->preview(1, ['hinh_thuc_nhan' => 'GIAO_HANG', 'khu_vuc_id' => 2], $now),
    422,
    'Empty cart'
);

$insertCart(1, 4);
$expectStatus(static fn() => $service->createOrder(1, $baseOrder(), null, $now), 422, 'Hidden category product');
$pdo->exec('DELETE FROM gio_hang');
$pdo->exec('UPDATE lo_hang SET so_luong_con = 0 WHERE san_pham_id = 1');
$insertCart(1, 1, 1);
$expectStatus(static fn() => $service->createOrder(1, $baseOrder(), null, $now), 422, 'Out-of-stock product');
$pdo->exec('UPDATE lo_hang SET so_luong_con = 50 WHERE san_pham_id = 1');
$pdo->exec('DELETE FROM gio_hang');
$insertCart(1, 1, 51);
$expectStatus(static fn() => $service->createOrder(1, $baseOrder(), null, $now), 422, 'Insufficient stock');
$pdo->exec('DELETE FROM gio_hang');
$insertCart(1, 1, 1);
$underMinimum = $baseOrder('GIAO_HANG', 1);
$expectStatus(static fn() => $service->createOrder(1, $underMinimum, null, $now), 422, 'COD below 50000');
$outside = $baseOrder('GIAO_HANG', 3);
$expectStatus(static fn() => $service->createOrder(1, $outside, null, $now), 422, 'Outside service distance');
$unsupported = $baseOrder('GIAO_HANG', 4);
$expectStatus(static fn() => $service->createOrder(1, $unsupported, null, $now), 422, 'Unsupported delivery area');
$invalidPhone = $baseOrder();
$invalidPhone['so_dien_thoai'] = '123';
$expectStatus(static fn() => $service->createOrder(1, $invalidPhone, null, $now), 422, 'Invalid phone');
$invalidDeliveryPreference = $baseOrder();
$invalidDeliveryPreference['kieu_gio_giao'] = 'GIO_TUY_CHON';
$invalidPreferenceError = $expectStatus(
    static fn() => $service->createOrder(1, $invalidDeliveryPreference, null, $now),
    422,
    'Invalid delivery preference'
);
$assert(
    ($invalidPreferenceError?->errors['kieu_gio_giao'] ?? null) !== null,
    'Invalid delivery preference must return a field-specific validation error'
);

$clickCollect = $baseOrder('CLICK_COLLECT');
$clickCollect['lich_hen'] = '2026-03-06T10:30';
$clickCollect['dia_chi'] = null;
$insertCart(1, 1, 2);
$pickup = $service->createOrder(1, $clickCollect, null, $now);
$assert($pickup['order']['hinh_thuc_nhan'] === 'CLICK_COLLECT', 'Click & Collect fulfillment was not stored.');
$assert($pickup['order']['kieu_gio_giao'] === null, 'Click & Collect must not receive a delivery preference.');
$codes['Click & Collect success'] = 201;
$pdo->exec('DELETE FROM gio_hang');
$insertCart(1, 1, 2);
$pastAppointment = $clickCollect;
$pastAppointment['lich_hen'] = '2026-03-06T08:59';
$expectStatus(static fn() => $service->createOrder(1, $pastAppointment, null, $now), 422, 'Past appointment');
$closedAppointment = $clickCollect;
$closedAppointment['lich_hen'] = '2026-03-06T12:30';
$expectStatus(static fn() => $service->createOrder(1, $closedAppointment, null, $now), 422, 'Appointment outside window');
$endBoundaryAppointment = $clickCollect;
$endBoundaryAppointment['lich_hen'] = '2026-03-06T12:00';
$expectStatus(static fn() => $service->createOrder(1, $endBoundaryAppointment, null, $now), 422, 'Appointment at closing boundary');

$insertCart(1, 1, 2);
$mismatch = $baseOrder();
$mismatch['tong_tien_ky_vong'] = 1;
$mismatchError = $expectStatus(static fn() => $service->createOrder(1, $mismatch, null, $now), 409, 'Expected total mismatch');
$assert(($mismatchError?->data['tong_thanh_toan_moi'] ?? null) === 75000, '409 must return the server total.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM gio_hang WHERE user_id = 1')->fetchColumn() === 1, '409 must preserve the cart.');

$ordersBeforeFailure = (int) $pdo->query('SELECT COUNT(*) FROM don_hang')->fetchColumn();
$pdo->exec(
    "CREATE TRIGGER fail_order_line BEFORE INSERT ON chi_tiet_don_hang
     BEGIN SELECT RAISE(ABORT, 'test rollback'); END"
);
try {
    $service->createOrder(1, $baseOrder(), null, $now);
    throw new RuntimeException('Injected line failure should abort checkout.');
} catch (PDOException) {
}
$pdo->exec('DROP TRIGGER fail_order_line');
$assert((int) $pdo->query('SELECT COUNT(*) FROM don_hang')->fetchColumn() === $ordersBeforeFailure, 'Failed checkout must rollback the order header.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM gio_hang WHERE user_id = 1')->fetchColumn() === 1, 'Failed checkout must preserve the cart.');
$codes['Injected transaction failure rollback'] = 500;

$pdo->exec('DELETE FROM gio_hang');
$insertCart(1, 2);
$fridayPrice = $service->preview(1, ['hinh_thuc_nhan' => 'CLICK_COLLECT'], $now);
$assert($fridayPrice['items'][0]['phan_tram_giam'] === 10, 'Friday discount must be used in checkout.');
$codes['Friday promotion price'] = 200;
$pdo->exec('DELETE FROM gio_hang');
$insertCart(1, 3);
$nearExpiryPrice = $service->preview(1, ['hinh_thuc_nhan' => 'CLICK_COLLECT'], $now);
$assert($nearExpiryPrice['items'][0]['phan_tram_giam'] === 50, 'Near-expiry price must be used in checkout.');
$codes['Near-expiry promotion price'] = 200;
$pdo->exec('DELETE FROM gio_hang');
$insertCart(1, 2);
$pdo->exec("INSERT INTO lo_hang (san_pham_id, so_luong_con, han_su_dung) VALUES (2, 3, '2026-03-10')");
$higherDiscount = $service->preview(1, ['hinh_thuc_nhan' => 'CLICK_COLLECT'], $now);
$assert($higherDiscount['items'][0]['phan_tram_giam'] === 50, 'Higher near-expiry discount must win without stacking.');
$codes['Higher promotion wins'] = 200;

$pdo->exec('DELETE FROM gio_hang');
$insertCart(2, 1, 1);
$userTwoPreview = $service->preview(2, ['hinh_thuc_nhan' => 'CLICK_COLLECT'], $now);
$assert($userTwoPreview['items'][0]['san_pham_id'] === 1, 'Second user should see only their own cart.');
$assert((int) $pdo->query('SELECT COUNT(*) FROM gio_hang WHERE user_id = 1')->fetchColumn() === 0, 'User 1 cart must remain separate.');
$codes['Customer cart isolation'] = 200;

$pdo->exec('DELETE FROM gio_hang');
$pdo->exec('DELETE FROM rate_limit');
for ($attempt = 0; $attempt < 5; $attempt++) {
    $insertCart(2, 1, 2);
    $service->createOrder(2, $baseOrder(), null, $now);
    $pdo->exec('DELETE FROM gio_hang WHERE user_id = 2');
}
$insertCart(2, 1, 2);
$expectStatus(static fn() => $service->createOrder(2, $baseOrder(), null, $now), 429, 'Order rate limit');

$router = new Router();
$orderController = new OrderController($service, $timezone);
$router->post(
    '/api/orders',
    [$orderController, 'create'],
    [
        static fn(Request $request): bool => RoleMiddleware::handle($request, 'Customer'),
        static fn(Request $request): bool => CsrfMiddleware::handle($request),
    ]
);
$dispatchOrder = static function (array $session, array $body, ?string $csrfToken) use ($router): int {
    $_SESSION = $session;
    $_POST = $body;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/api/orders';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    if ($csrfToken === null) {
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
    } else {
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $csrfToken;
    }
    http_response_code(200);
    ob_start();
    $router->dispatch(new Request());
    $response = ob_get_clean();
    $decoded = json_decode((string) $response, true);
    return http_response_code();
};
$assert(
    $dispatchOrder([], [], null) === 401,
    'Unauthenticated order request must return HTTP 401.'
);
$codes['Unauthenticated'] = 401;
$assert(
    $dispatchOrder(['admin_pending_user_id' => 1], [], null) === 401,
    'Admin pending OTP must not be authenticated.'
);
$codes['Admin pending OTP'] = 401;
$assert(
    $dispatchOrder(['user_id' => 1, 'user_role' => 'Admin', 'admin_otp_verified' => true], [], null) === 403,
    'Admin role must not create Customer orders.'
);
$codes['Admin role'] = 403;
$assert(
    $dispatchOrder(['user_id' => 1, 'user_role' => 'Customer'], [], null) === 403,
    'Missing CSRF must return HTTP 403.'
);
$codes['Missing CSRF'] = 403;
$assert(
    $dispatchOrder(
        ['user_id' => 1, 'user_role' => 'Customer', 'csrf_token' => 'valid-test-token'],
        [],
        'valid-test-token'
    ) === 422,
    'Authenticated Customer with CSRF and empty cart must receive HTTP 422.'
);
$codes['Authenticated empty cart'] = 422;

echo 'Checkout status codes: ' . json_encode($codes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
