<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Ho_Chi_Minh');

require dirname(__DIR__) . '/core/Request.php';
require dirname(__DIR__) . '/core/Response.php';
require dirname(__DIR__) . '/core/Session.php';
require dirname(__DIR__) . '/core/Router.php';
require dirname(__DIR__) . '/core/Logger.php';
require dirname(__DIR__) . '/app/Middleware/AuthMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/AdminMiddleware.php';
require dirname(__DIR__) . '/app/Services/AdminStatisticsService.php';
require dirname(__DIR__) . '/app/Controllers/Admin/DashboardController.php';
require dirname(__DIR__) . '/app/Controllers/Admin/StatisticsController.php';

use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\StatisticsController;
use App\Middleware\AdminMiddleware;
use App\Services\AdminStatisticsException;
use App\Services\AdminStatisticsService;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$createDatabase = static function (): PDO {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec(
        "CREATE TABLE vai_tro (id INTEGER PRIMARY KEY, ten_vai_tro TEXT NOT NULL);
         CREATE TABLE nguoi_dung (
            id INTEGER PRIMARY KEY, vai_tro_id INTEGER NOT NULL, ho_ten TEXT NOT NULL,
            so_dien_thoai TEXT NOT NULL, trang_thai INTEGER NOT NULL DEFAULT 1,
            ngay_tao TEXT NOT NULL
         );
         CREATE TABLE san_pham (
            id INTEGER PRIMARY KEY, danh_muc_id INTEGER NOT NULL, ten_san_pham TEXT NOT NULL, so_luong_ton INTEGER NOT NULL,
            muc_ton_toi_thieu INTEGER, trang_thai INTEGER NOT NULL DEFAULT 1
         );
         CREATE TABLE danh_muc (
            id INTEGER PRIMARY KEY, trang_thai INTEGER NOT NULL DEFAULT 1
         );
         CREATE TABLE don_hang (
            id INTEGER PRIMARY KEY AUTOINCREMENT, ma_don TEXT NOT NULL UNIQUE,
            user_id INTEGER NOT NULL, hinh_thuc_nhan TEXT NOT NULL,
            phuong_thuc_thanh_toan TEXT NOT NULL, trang_thai TEXT NOT NULL,
            tong_tien_hang INTEGER NOT NULL, tong_thanh_toan INTEGER NOT NULL,
            ngay_tao TEXT NOT NULL, ngay_hoan_thanh TEXT NULL
         );
         CREATE TABLE chi_tiet_don_hang (
            id INTEGER PRIMARY KEY AUTOINCREMENT, don_hang_id INTEGER NOT NULL,
            san_pham_id INTEGER NOT NULL, so_luong INTEGER NOT NULL,
            gia_chot INTEGER NOT NULL, thanh_tien INTEGER NULL
         );
         CREATE TABLE phieu_nhap_kho (
            id INTEGER PRIMARY KEY, trang_thai TEXT NOT NULL
         );
         CREATE TABLE chi_tiet_phieu_nhap (
            id INTEGER PRIMARY KEY, phieu_nhap_id INTEGER NOT NULL,
            so_lo TEXT NULL, gia_nhap INTEGER NOT NULL
         );
         CREATE TABLE lo_hang (
            id INTEGER PRIMARY KEY AUTOINCREMENT, san_pham_id INTEGER NOT NULL,
            chi_tiet_phieu_nhap_id INTEGER NULL, han_su_dung TEXT NULL,
            so_luong_con INTEGER NOT NULL
         );
         CREATE TABLE khuyen_mai (
            id INTEGER PRIMARY KEY, loai TEXT NOT NULL, trang_thai INTEGER NOT NULL,
            ngay_bat_dau TEXT NOT NULL, ngay_ket_thuc TEXT NOT NULL,
            lich_chay_thu INTEGER NULL, ten_chuong_trinh TEXT NOT NULL
         );"
    );
    $pdo->exec("INSERT INTO vai_tro VALUES (1, 'Customer'), (2, 'Admin')");
    return $pdo;
};

$timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
$today = new DateTimeImmutable('today', $timezone);
$todayText = $today->format('Y-m-d');
$tomorrowText = $today->modify('+1 day')->format('Y-m-d');
$yesterdayText = $today->modify('-1 day')->format('Y-m-d');
$pdo = $createDatabase();
$userInsert = $pdo->prepare(
    'INSERT INTO nguoi_dung (id, vai_tro_id, ho_ten, so_dien_thoai, trang_thai, ngay_tao)
     VALUES (?, ?, ?, ?, ?, ?)'
);
$userInsert->execute([1, 1, 'Khách A', '0900000001', 1, $todayText . ' 00:00:00']);
$userInsert->execute([2, 1, 'Khách B', '0900000002', 1, $todayText . ' 12:00:00']);
$userInsert->execute([3, 2, 'Admin thử nghiệm', '0900000003', 1, $todayText . ' 12:00:00']);
$userInsert->execute([4, 1, 'Khách cũ', '0900000004', 0, $yesterdayText . ' 12:00:00']);
$pdo->exec(
    "INSERT INTO danh_muc VALUES (1, 1), (2, 0);
     INSERT INTO san_pham VALUES
        (1, 1, 'Sản phẩm A', 2, 5, 1),
        (2, 1, 'Sản phẩm B', 20, 5, 1),
        (3, 1, 'Sản phẩm ẩn', 0, 10, 0),
        (4, 2, 'Sản phẩm C', 8, 10, 1);
     INSERT INTO phieu_nhap_kho VALUES
        (1, 'HOAN_THANH'), (2, 'HOAN_THANH'), (3, 'HOAN_THANH'), (4, 'DA_HUY');
     INSERT INTO chi_tiet_phieu_nhap VALUES
        (1, 1, 'LOT-A', 100), (2, 2, 'LOT-B', 200),
        (3, 3, 'LOT-C', 300), (4, 4, 'LOT-D', 400);"
);
$lotInsert = $pdo->prepare(
    'INSERT INTO lo_hang (san_pham_id, chi_tiet_phieu_nhap_id, han_su_dung, so_luong_con)
     VALUES (?, ?, ?, ?)'
);
$lotInsert->execute([1, 1, $today->modify('+5 days')->format('Y-m-d'), 4]);
$lotInsert->execute([2, 2, $yesterdayText, 3]);
$lotInsert->execute([2, 3, $today->modify('+15 days')->format('Y-m-d'), 1]);
$lotInsert->execute([4, null, $today->modify('+10 days')->format('Y-m-d'), 2]);
$lotInsert->execute([1, null, $today->modify('+11 days')->format('Y-m-d'), 1]);
$lotInsert->execute([4, 4, $today->modify('+4 days')->format('Y-m-d'), 5]);
$lotInsert->execute([3, null, $yesterdayText, 0]);

$orderInsert = $pdo->prepare(
    'INSERT INTO don_hang
        (ma_don, user_id, hinh_thuc_nhan, phuong_thuc_thanh_toan, trang_thai,
         tong_tien_hang, tong_thanh_toan, ngay_tao, ngay_hoan_thanh)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$lineInsert = $pdo->prepare(
    'INSERT INTO chi_tiet_don_hang (don_hang_id, san_pham_id, so_luong, gia_chot, thanh_tien)
     VALUES (?, ?, ?, ?, ?)'
);
$addOrder = static function (
    string $code,
    int $userId,
    string $status,
    string $createdAt,
    ?string $completedAt,
    int $goods,
    int $total,
    array $items = [],
    string $receiveMethod = 'GIAO_HANG'
) use ($pdo, $orderInsert, $lineInsert): int {
    $orderInsert->execute([
        $code,
        $userId,
        $receiveMethod,
        'COD',
        $status,
        $goods,
        $total,
        $createdAt,
        $completedAt,
    ]);
    $orderId = (int) $pdo->lastInsertId();
    foreach ($items as [$productId, $quantity, $unitPrice]) {
        $lineInsert->execute([
            $orderId,
            $productId,
            $quantity,
            $unitPrice,
            $quantity * $unitPrice,
        ]);
    }
    return $orderId;
};
$addOrder('MS-001', 1, 'THANH_CONG', $todayText . ' 00:00:00', $todayText . ' 00:00:00', 2000, 3500, [[1, 2, 1000]]);
$addOrder('MS-002', 1, 'THANH_CONG', $todayText . ' 23:59:59', $todayText . ' 23:59:59', 3000, 4500, [[1, 3, 1000]], 'CLICK_COLLECT');
$addOrder('MS-003', 1, 'THANH_CONG', $tomorrowText . ' 00:00:00', $tomorrowText . ' 00:00:00', 10000, 12000, [[2, 10, 1000]]);
$addOrder('MS-004', 1, 'DA_HUY', $todayText . ' 09:00:00', null, 99000, 99999, [[2, 99, 1000]]);
$addOrder('MS-005', 1, 'CHO_XU_LY', $todayText . ' 10:00:00', null, 1000, 2000);
$addOrder('MS-006', 1, 'DANG_GIAO', $todayText . ' 11:00:00', null, 2000, 3000);
$addOrder('MS-007', 1, 'CHO_LAY_HANG', $todayText . ' 12:00:00', null, 3000, 4000);
$addOrder('MS-008', 2, 'THANH_CONG', $todayText . ' 13:00:00', $todayText . ' 13:00:00', 8000, 9000, [[2, 4, 2000]]);

$service = new AdminStatisticsService($pdo, [
    'stock' => ['low_stock_threshold_default' => 10],
    'promotion' => ['near_expiry_days' => 10, 'friday_iso_weekday' => 5],
], $timezone);
$daily = $service->revenue(['from' => $todayText, 'to' => $todayText]);
$assert(count($daily['series']) === 1, 'Single-day revenue must return one period');
$assert($daily['series'][0]['tien_hang'] === 13000, 'Revenue goods total must exclude canceled and pending orders');
$assert($daily['series'][0]['tong_thanh_toan'] === 17000, 'Revenue total must include only successful orders');
$assert($daily['series'][0]['doanh_thu'] === 17000, 'Chart revenue must use total payment');
$assert(is_int($daily['series'][0]['doanh_thu']), 'Money must be returned as an integer');

$twoDayRange = $service->revenue([
    'from' => $yesterdayText,
    'to' => $todayText,
]);
$assert(count($twoDayRange['series']) === 2, 'Daily series must include every calendar day');
$assert($twoDayRange['series'][0]['doanh_thu'] === 0, 'Missing days must be filled with zero');
$assert($twoDayRange['series'][1]['doanh_thu'] === 17000, '23:59:59 must be included in the requested date');

$monthStart = $today->modify('first day of previous month')->format('Y-m-d');
$monthly = $service->revenue(['from' => $monthStart, 'to' => $todayText, 'group' => 'month']);
$assert(count($monthly['series']) === 2, 'Monthly series must include both calendar months in range');
$assert($monthly['series'][0]['tong_thanh_toan'] === 0, 'Empty months must be filled with zero');
$assert($monthly['series'][1]['tong_thanh_toan'] === 17000, 'Current month revenue must be grouped by completion date');

$topByQuantity = $service->topProducts([
    'from' => $todayText,
    'to' => $todayText,
    'sort' => 'quantity',
]);
$assert($topByQuantity['products'][0]['san_pham_id'] === 1, 'Quantity sorting must rank product A first');
$assert($topByQuantity['products'][0]['so_luong_ban'] === 5, 'Canceled and next-day units must not be counted');
$topByRevenue = $service->topProducts([
    'from' => $todayText,
    'to' => $todayText,
    'sort' => 'revenue',
]);
$assert($topByRevenue['products'][0]['san_pham_id'] === 2, 'Revenue sorting must rank product B first');
$assert($topByRevenue['products'][0]['doanh_thu'] === 8000, 'Top product revenue must use completed order snapshots');

$orderStats = $service->orders(['from' => $todayText, 'to' => $todayText]);
$assert($orderStats['tong_don'] === 7, 'Order distribution must filter on creation date');
$assert($orderStats['don_theo_trang_thai']['DA_HUY'] === 1, 'Canceled order count must be exact');
$assert($orderStats['don_theo_trang_thai']['CHO_XU_LY'] === 1, 'Pending order count must be exact');
$assert($orderStats['don_theo_hinh_thuc_nhan']['CLICK_COLLECT'] === 1, 'Receive method grouping must be exact');
$assert($orderStats['don_theo_phuong_thuc_thanh_toan']['COD'] === 7, 'Payment method grouping must be exact');
$assert(abs($orderStats['ty_le_huy_phan_tram'] - 14.29) < 0.001, 'Cancellation rate must use all orders in the period');

$inventory = $service->inventory();
$assert($inventory['gia_tri_ton_kho_theo_gia_nhap'] === 1300, 'Inventory value must use valid receipt unit costs and remaining lot quantities');
$assert($inventory['so_san_pham_theo_muc'] === [
    'tong_san_pham' => 4,
    'het_hang' => 1,
    'sap_het' => 2,
    'du_hang' => 1,
], 'Inventory product levels must be counted exactly');
$assert(count($inventory['lo_sap_het_han']) === 2, 'Expiring lot list must include the tenth day boundary and exclude canceled receipts');
$assert(count($inventory['lo_da_het_han_con_ton']) === 1, 'Expired lot list must exclude empty lots');
$assert($inventory['lo_sap_het_han'][0]['han_su_dung'] === $today->modify('+5 days')->format('Y-m-d'), 'Expiring lots must sort by date');
$assert(count($inventory['san_pham_sap_het']) === 3, 'Low-stock product list must follow the configured per-product thresholds');

$dayBeforeYesterday = $today->modify('-2 days')->format('Y-m-d');
$customers = $service->customers(['from' => $dayBeforeYesterday, 'to' => $todayText]);
$assert(count($customers['khach_moi_theo_ngay']) === 3, 'Customer registrations must be zero-filled by day');
$assert($customers['khach_moi_theo_ngay'][0]['so_khach'] === 0, 'No-customer registration day must be zero');
$assert($customers['khach_moi_theo_ngay'][2]['so_khach'] === 2, 'Admin accounts must not count as new customers');
$assert($customers['top_khach_chi_tieu'][0]['id'] === 2, 'Top customer must rank by successful payment total');
$assert($customers['top_khach_chi_tieu'][0]['tong_chi'] === 9000, 'Top customer spending must be exact');
$assert($customers['top_khach_chi_tieu'][0]['so_dien_thoai'] === '0900000002', 'Admin customer view may include the phone field used by the existing page');

$dashboard = $service->dashboard();
$assert($dashboard['kpi']['don_thanh_cong_hom_nay'] === 3, 'Dashboard successful-order count must use Vietnam calendar day');
$assert($dashboard['kpi']['doanh_thu_hom_nay'] === 17000, 'Dashboard revenue must exclude canceled and unconfirmed orders');
$assert($dashboard['kpi']['don_thanh_cong_thang'] === 3, 'Dashboard monthly successful-order count must use the Vietnam calendar month');
$assert($dashboard['kpi']['doanh_thu_thang'] === 17000, 'Dashboard monthly revenue must use the completion month');
$assert($dashboard['kpi']['san_pham_dang_ban'] === 2, 'Dashboard must exclude products hidden by their category');
$assert($dashboard['kpi']['lo_sap_het_han_trong_10_ngay'] === 2, 'Dashboard must count expiring lots');
$assert($dashboard['kpi']['lo_da_het_han_con_ton'] === 1, 'Dashboard must count expired lots with remaining stock');
$assert(count($dashboard['don_hang_moi']) === 5, 'Dashboard must return exactly the five most recent orders');
$assert($dashboard['doanh_thu_7_ngay'][0]['doanh_thu'] === 0, 'Dashboard seven-day chart must fill missing days');

$expectInvalid = static function (callable $action, array $fields, string $message) use ($assert): void {
    try {
        $action();
    } catch (AdminStatisticsException $error) {
        $assert($error->httpStatus === 422, "$message must return HTTP 422");
        foreach ($fields as $field) {
            $assert(isset($error->errors[$field]), "$message must include a field error for $field");
        }
        return;
    }
    throw new RuntimeException("$message must be rejected");
};
$expectInvalid(
    static fn() => $service->revenue(['from' => '2026-02-30', 'to' => $todayText]),
    ['from'],
    'Invalid calendar date'
);
$expectInvalid(
    static fn() => $service->orders(['from' => $todayText, 'to' => $yesterdayText]),
    ['from'],
    'Inverted date range'
);
$expectInvalid(
    static fn() => $service->customers([
        'from' => $today->modify('-366 days')->format('Y-m-d'),
        'to' => $todayText,
    ]),
    ['to'],
    'Date range above 366 days'
);
$acceptedMaximumRange = $service->revenue([
    'from' => $today->modify('-365 days')->format('Y-m-d'),
    'to' => $todayText,
]);
$assert(count($acceptedMaximumRange['series']) === 366, 'A 366-day inclusive range must be accepted');
$expectInvalid(
    static fn() => $service->revenue(['from' => 'bad', 'to' => $todayText, 'group' => 'week']),
    ['from', 'group'],
    'Invalid combined filter'
);
$expectInvalid(
    static fn() => $service->topProducts(['limit' => '51']),
    ['limit'],
    'Top product limit'
);
$defaultRange = $service->revenue([]);
$assert(count($defaultRange['series']) === 30, 'Missing date parameters must default to the latest 30 days including today');

$emptyPdo = $createDatabase();
$emptyService = new AdminStatisticsService($emptyPdo, [], $timezone);
$emptyDashboard = $emptyService->dashboard();
$emptyRevenue = $emptyService->revenue(['from' => $todayText, 'to' => $todayText]);
$emptyTopProducts = $emptyService->topProducts(['from' => $todayText, 'to' => $todayText]);
$emptyOrders = $emptyService->orders([]);
$emptyInventory = $emptyService->inventory();
$emptyCustomers = $emptyService->customers(['from' => $todayText, 'to' => $todayText]);
$assert(count($emptyDashboard['doanh_thu_7_ngay']) === 7, 'Empty dashboard must retain chart shape');
$assert($emptyDashboard['kpi']['don_cho_xu_ly'] === 0, 'Empty dashboard counts must be numeric zero');
$assert(count($emptyRevenue['series']) === 1 && $emptyRevenue['series'][0]['doanh_thu'] === 0, 'Empty revenue must retain series shape');
$assert($emptyTopProducts['products'] === [], 'Empty top products must return an empty list');
$assert($emptyOrders['tong_don'] === 0 && $emptyOrders['ty_le_huy_phan_tram'] === 0.0, 'Empty order report must not divide by zero');
$assert($emptyOrders['don_theo_phuong_thuc_thanh_toan']['COD'] === 0, 'Empty payment distribution must retain the current COD key');
$assert($emptyInventory['so_san_pham_theo_muc']['tong_san_pham'] === 0, 'Empty inventory report must retain numeric totals');
$assert(count($emptyCustomers['khach_moi_theo_ngay']) === 1 && $emptyCustomers['top_khach_chi_tieu'] === [], 'Empty customer report must retain list shapes');

$dashboardController = new DashboardController($service);
$statisticsController = new StatisticsController($service);
$router = new Router();
$verifiedAdmin = static fn(Request $request): bool => AdminMiddleware::handle($request);
$router->get('/api/admin/dashboard', [$dashboardController, 'index'], [$verifiedAdmin]);
$router->get('/api/admin/statistics/revenue', [$statisticsController, 'revenue'], [$verifiedAdmin]);
$router->get('/api/admin/statistics/top-products', [$statisticsController, 'topProducts'], [$verifiedAdmin]);
$router->get('/api/admin/statistics/orders', [$statisticsController, 'orders'], [$verifiedAdmin]);
$router->get('/api/admin/statistics/inventory', [$statisticsController, 'inventory'], [$verifiedAdmin]);
$router->get('/api/admin/statistics/customers', [$statisticsController, 'customers'], [$verifiedAdmin]);
$dispatch = static function (string $path, array $query = []) use ($router): array {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_GET = $query;
    http_response_code(200);
    ob_start();
    $router->dispatch(new Request());
    $body = (string) ob_get_clean();
    $json = json_decode($body, true);
    if (!is_array($json)) {
        throw new RuntimeException('Expected JSON response from statistics route');
    }
    return [http_response_code(), $json];
};
$_SESSION = [];
[$unauthenticatedStatus] = $dispatch('/api/admin/dashboard');
$assert($unauthenticatedStatus === 401, 'Unauthenticated Admin dashboard route must return 401');
$_SESSION = ['user_id' => 4, 'user_role' => 'Customer'];
[$customerStatus] = $dispatch('/api/admin/statistics/inventory');
$assert($customerStatus === 403, 'Customer must be forbidden from Admin statistics');
$_SESSION = ['user_id' => 3, 'user_role' => 'Admin', 'admin_otp_verified' => false];
[$pendingOtpStatus] = $dispatch('/api/admin/dashboard');
$assert($pendingOtpStatus === 403, 'Admin pending OTP must be denied from statistics');
$_SESSION = ['user_id' => 3, 'user_role' => 'Admin', 'admin_otp_verified' => true];
[$invalidStatus, $invalidResponse] = $dispatch('/api/admin/statistics/revenue', [
    'from' => 'bad',
    'to' => $todayText,
]);
$assert($invalidStatus === 422 && isset($invalidResponse['errors']['from']), 'Invalid HTTP query must return 422 with field errors');
[$dashboardStatus, $dashboardResponse] = $dispatch('/api/admin/dashboard');
$assert($dashboardStatus === 200 && isset($dashboardResponse['data']['kpi']), 'Verified Admin dashboard route must return 200');
[$revenueStatus, $revenueResponse] = $dispatch('/api/admin/statistics/revenue', [
    'from' => $todayText,
    'to' => $todayText,
]);
$assert($revenueStatus === 200 && isset($revenueResponse['data']['series']), 'Verified Admin revenue route must return 200');
[$topProductsStatus, $topProductsResponse] = $dispatch('/api/admin/statistics/top-products', [
    'from' => $todayText,
    'to' => $todayText,
]);
$assert($topProductsStatus === 200 && isset($topProductsResponse['data']['products']), 'Verified Admin top-products route must return 200');
[$ordersStatus, $ordersResponse] = $dispatch('/api/admin/statistics/orders', [
    'from' => $todayText,
    'to' => $todayText,
]);
$assert($ordersStatus === 200 && isset($ordersResponse['data']['don_theo_trang_thai']), 'Verified Admin orders route must return 200');
[$inventoryStatus, $inventoryResponse] = $dispatch('/api/admin/statistics/inventory');
$assert($inventoryStatus === 200 && isset($inventoryResponse['data']['so_san_pham_theo_muc']), 'Verified Admin inventory route must return 200');
[$customerStatsStatus, $customerStatsResponse] = $dispatch('/api/admin/statistics/customers', [
    'from' => $todayText,
    'to' => $todayText,
]);
$assert($customerStatsStatus === 200 && isset($customerStatsResponse['data']['top_khach_chi_tieu']), 'Verified Admin customer stats route must return 200');

echo 'Admin statistics tests passed: revenue +07 boundaries/zero-fill=13000/17000; top-products quantity/revenue=5/8000; '
    . 'orders total/cancel-rate=7/14.29; inventory value/near-expiry/expired=1300/2/1; '
    . 'customers/dates=2/top-spend=9000; validation/default/empty-shapes/auth=422/30d/0/401-403-200' . PHP_EOL;
