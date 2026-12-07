<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Ho_Chi_Minh');

require dirname(__DIR__) . '/core/Request.php';
require dirname(__DIR__) . '/core/Response.php';
require dirname(__DIR__) . '/core/Logger.php';
require dirname(__DIR__) . '/core/Session.php';
require dirname(__DIR__) . '/core/Csrf.php';
require dirname(__DIR__) . '/core/Router.php';
require dirname(__DIR__) . '/app/Middleware/AuthMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/AdminMiddleware.php';
require dirname(__DIR__) . '/app/Middleware/CsrfMiddleware.php';
require dirname(__DIR__) . '/app/Services/StockQuery.php';
require dirname(__DIR__) . '/app/Services/OrderAdminService.php';
require dirname(__DIR__) . '/app/Services/Mail/OrderNotificationSenderInterface.php';
require dirname(__DIR__) . '/app/Services/OrderNotificationService.php';
require dirname(__DIR__) . '/app/Controllers/Admin/OrderAdminController.php';

use App\Controllers\Admin\OrderAdminController;
use App\Middleware\AdminMiddleware;
use App\Services\OrderAdminException;
use App\Services\OrderAdminService;

final class AdminOrdersTestPdo extends PDO
{
    private PDO $sqlite;

    public function __construct()
    {
        $this->sqlite = new PDO('sqlite::memory:');
        $this->sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function exec(string $statement): int|false
    {
        return $this->sqlite->exec($this->translate($statement));
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return $this->sqlite->prepare($this->translate($query), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $query = $this->translate($query);
        return $fetchMode === null
            ? $this->sqlite->query($query)
            : $this->sqlite->query($query, $fetchMode, ...$fetchModeArgs);
    }

    public function beginTransaction(): bool
    {
        return $this->sqlite->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->sqlite->commit();
    }

    public function rollBack(): bool
    {
        return $this->sqlite->rollBack();
    }

    public function inTransaction(): bool
    {
        return $this->sqlite->inTransaction();
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->sqlite->lastInsertId($name);
    }

    private function translate(string $query): string
    {
        return preg_replace('/\s+FOR UPDATE\b/i', '', $query) ?? $query;
    }
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$pdo = new AdminOrdersTestPdo();
$pdo->exec(
    "CREATE TABLE nguoi_dung (
        id INTEGER PRIMARY KEY, ho_ten TEXT NOT NULL, so_dien_thoai TEXT NOT NULL,
        email TEXT NOT NULL
     );
     CREATE TABLE san_pham (
        id INTEGER PRIMARY KEY, ten_san_pham TEXT NOT NULL, so_luong_ton INTEGER NOT NULL
     );
     CREATE TABLE don_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, ma_don TEXT NOT NULL UNIQUE,
        user_id INTEGER NOT NULL, ten_nguoi_nhan TEXT NOT NULL, sdt_nguoi_nhan TEXT NOT NULL,
        phuong_thuc_nhan TEXT NOT NULL, hinh_thuc_nhan TEXT NOT NULL,
        phuong_thuc_thanh_toan TEXT NOT NULL, trang_thai TEXT NOT NULL,
        dia_chi_chi_tiet TEXT NULL, tinh_snapshot TEXT NULL, quan_huyen_snapshot TEXT NULL,
        phuong_xa_snapshot TEXT NULL, gio_hen_lay TEXT NULL, thoi_gian_giao_du_kien TEXT NULL,
        kieu_gio_giao TEXT NULL, gio_giao_du_kien_tu TEXT NULL,
        gio_giao_du_kien_den TEXT NULL, ghi_chu_giao TEXT NULL,
        tong_tien_hang INTEGER NOT NULL, so_tien_duoc_giam INTEGER NOT NULL,
        phi_ship_tam_tinh INTEGER NOT NULL, phi_van_chuyen INTEGER NOT NULL,
        tong_thanh_toan INTEGER NOT NULL, ghi_chu TEXT NULL, ly_do_huy TEXT NULL,
        da_tru_kho INTEGER NOT NULL DEFAULT 0, ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        ngay_xac_nhan TEXT NULL, ngay_hoan_thanh TEXT NULL, ngay_huy TEXT NULL,
        nguoi_xu_ly_id INTEGER NULL
     );
     CREATE TABLE chi_tiet_don_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, don_hang_id INTEGER NOT NULL,
        san_pham_id INTEGER NOT NULL, ten_san_pham_luc_dat TEXT NOT NULL,
        don_vi_tinh_luc_dat TEXT NULL, so_luong INTEGER NOT NULL, gia_goc INTEGER NOT NULL,
        phan_tram_giam INTEGER NOT NULL, gia_chot INTEGER NOT NULL, thanh_tien INTEGER NOT NULL
     );
     CREATE TABLE lich_su_don_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, don_hang_id INTEGER NOT NULL,
        trang_thai_cu TEXT NULL, trang_thai_moi TEXT NOT NULL, nguoi_dung_id INTEGER NULL,
        ghi_chu TEXT NULL, ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
     );
     CREATE TABLE phieu_nhap_kho (id INTEGER PRIMARY KEY, trang_thai TEXT NOT NULL);
     CREATE TABLE chi_tiet_phieu_nhap (id INTEGER PRIMARY KEY, phieu_nhap_id INTEGER NOT NULL);
     CREATE TABLE lo_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, san_pham_id INTEGER NOT NULL,
        chi_tiet_phieu_nhap_id INTEGER NULL, ngay_san_xuat TEXT NULL,
        han_su_dung TEXT NULL, so_luong_nhap INTEGER NOT NULL, so_luong_con INTEGER NOT NULL
     );
     CREATE TABLE don_hang_lo_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, don_hang_id INTEGER NOT NULL,
        chi_tiet_don_hang_id INTEGER NOT NULL, lo_hang_id INTEGER NOT NULL,
        so_luong_tru INTEGER NOT NULL, ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE (chi_tiet_don_hang_id, lo_hang_id)
     );
     CREATE TABLE lich_su_kho (
        id INTEGER PRIMARY KEY AUTOINCREMENT, san_pham_id INTEGER NOT NULL,
        loai_giao_dich TEXT NOT NULL, so_luong_thay_doi INTEGER NOT NULL,
        ton_sau_giao_dich INTEGER NOT NULL, tham_chieu_loai TEXT NULL,
        tham_chieu_id INTEGER NULL, nguoi_thuc_hien_id INTEGER NULL,
        ghi_chu TEXT NULL, ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
     );"
);
$pdo->exec(
    "INSERT INTO nguoi_dung VALUES
        (1, 'Khách kiểm thử', '0900000001', 'customer@example.invalid'),
        (2, 'Admin kiểm thử', '0900000002', 'admin@example.invalid');
     INSERT INTO san_pham VALUES (1, 'Sản phẩm FEFO', 14), (2, 'Sản phẩm thiếu', 1);
     INSERT INTO lo_hang (san_pham_id, han_su_dung, so_luong_nhap, so_luong_con) VALUES
        (1, date('now', '+5 days'), 4, 4),
        (1, date('now', '+10 days'), 10, 10),
        (1, date('now', '-1 day'), 2, 2),
        (2, date('now', '+7 days'), 1, 1);"
);

$service = new OrderAdminService($pdo, [
    'click_collect' => ['auto_cancel_hours' => 48],
    'store' => [
        'address' => 'Địa chỉ cửa hàng kiểm thử',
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
]);
$serviceNow = new DateTimeImmutable('2026-12-07 08:00:00', new DateTimeZone('Asia/Ho_Chi_Minh'));
$validDeliveryWindow = [
    'gio_giao_du_kien_tu' => '2026-12-07T09:00',
    'gio_giao_du_kien_den' => '2026-12-07T10:00',
    'ghi_chu_giao' => 'Gọi trước khi giao',
];
$insertOrder = static function (
    string $code,
    string $status,
    array $items,
    string $method = 'GIAO_HANG',
    ?string $appointment = null
) use ($pdo): array {
    $insert = $pdo->prepare(
        'INSERT INTO don_hang (
            ma_don, user_id, ten_nguoi_nhan, sdt_nguoi_nhan, phuong_thuc_nhan,
            hinh_thuc_nhan, phuong_thuc_thanh_toan, trang_thai, dia_chi_chi_tiet,
            tinh_snapshot, quan_huyen_snapshot, phuong_xa_snapshot, gio_hen_lay,
            tong_tien_hang, so_tien_duoc_giam, phi_ship_tam_tinh, phi_van_chuyen,
            tong_thanh_toan
         ) VALUES (?, 1, ?, ?, ?, ?, \'COD\', ?, ?, ?, ?, ?, ?, 100000, 0, 0, 0, 100000)'
    );
    $insert->execute([
        $code,
        'Khách nhận',
        '0900000001',
        $method === 'CLICK_COLLECT' ? 'CLICK_COLLECT' : 'COD',
        $method,
        $status,
        $method === 'GIAO_HANG' ? 'Địa chỉ giao' : null,
        'Quảng Bình',
        'TP. Đồng Hới',
        $method === 'GIAO_HANG' ? 'Phú Hải' : null,
        $appointment,
    ]);
    $orderId = (int) $pdo->lastInsertId();
    $lineIds = [];
    foreach ($items as [$productId, $quantity, $name]) {
        $line = $pdo->prepare(
            'INSERT INTO chi_tiet_don_hang
                (don_hang_id, san_pham_id, ten_san_pham_luc_dat, don_vi_tinh_luc_dat,
                 so_luong, gia_goc, phan_tram_giam, gia_chot, thanh_tien)
             VALUES (?, ?, ?, \'cái\', ?, 10000, 0, 10000, ?)'
        );
        $line->execute([$orderId, $productId, $name, $quantity, $quantity * 10000]);
        $lineIds[$productId] = (int) $pdo->lastInsertId();
    }
    return [$orderId, $lineIds];
};
$assertThrows = static function (callable $action, int $status, string $code, string $label) use ($assert): OrderAdminException {
    try {
        $action();
    } catch (OrderAdminException $error) {
        $assert($error->httpStatus === $status, $label . ' returned HTTP ' . $error->httpStatus);
        if ($code !== '') {
            $assert(($error->errors['code'] ?? null) === $code, $label . ' returned the wrong error code');
        }
        return $error;
    }
    throw new RuntimeException($label . ' did not fail');
};

[$shortageOrderId] = $insertOrder('TEST-ORDER-SHORT', 'CHO_XU_LY', [
    [1, 3, 'Sản phẩm FEFO'],
    [2, 2, 'Sản phẩm thiếu'],
]);
$shortage = $assertThrows(
    static fn() => $service->confirm($shortageOrderId, 2, $validDeliveryWindow, $serviceNow),
    409,
    'INSUFFICIENT_STOCK',
    'Insufficient inventory confirmation'
);
$assert(($shortage->errors['san_pham_thieu'][0]['can'] ?? null) === 2, 'Shortage required quantity missing');
$assert(($shortage->errors['san_pham_thieu'][0]['con'] ?? null) === 1, 'Shortage available quantity missing');
$assert((int) $pdo->query('SELECT so_luong_con FROM lo_hang WHERE id = 1')->fetchColumn() === 4, 'Shortage must not change any lot');
$assert((int) $pdo->query('SELECT so_luong_ton FROM san_pham WHERE id = 1')->fetchColumn() === 14, 'Shortage must not change product stock');
$assert((int) $pdo->query('SELECT COUNT(*) FROM don_hang_lo_hang')->fetchColumn() === 0, 'Shortage must not persist allocations');

[$fefoOrderId, $fefoLines] = $insertOrder('TEST-ORDER-FEFO', 'CHO_XU_LY', [
    [1, 7, 'Sản phẩm FEFO'],
]);
$confirmed = $service->confirm($fefoOrderId, 2, $validDeliveryWindow, $serviceNow);
$assert($confirmed['trang_thai'] === 'DANG_GIAO', 'Delivery confirmation status should be DANG_GIAO');
$lotQuantities = $pdo->query('SELECT id, so_luong_con FROM lo_hang WHERE san_pham_id = 1 ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$assert((int) $lotQuantities[1] === 0 && (int) $lotQuantities[2] === 7, 'FEFO must consume earliest unexpired lot first and split across lots');
$assert((int) $lotQuantities[3] === 2, 'Expired stock must not be used by FEFO');
$assert((int) $pdo->query('SELECT so_luong_ton FROM san_pham WHERE id = 1')->fetchColumn() === 7, 'Product stock must decrease by the order quantity');
$allocations = $pdo->prepare(
    'SELECT lo_hang_id, so_luong_tru FROM don_hang_lo_hang WHERE chi_tiet_don_hang_id = ? ORDER BY lo_hang_id'
);
$allocations->execute([$fefoLines[1]]);
$assert($allocations->fetchAll(PDO::FETCH_KEY_PAIR) === [1 => 4, 2 => 3], 'Order-to-lot allocations must match FEFO quantities');
$assert((int) $pdo->query("SELECT COUNT(*) FROM lich_su_kho WHERE tham_chieu_id = $fefoOrderId AND loai_giao_dich = 'BAN_HANG'")->fetchColumn() === 1, 'Confirmation must record stock history');
$assertThrows(
    static fn() => $service->confirm($fefoOrderId, 2, $validDeliveryWindow, $serviceNow),
    409,
    'ORDER_INVALID_TRANSITION',
    'Double confirmation'
);
$assert((int) $pdo->query('SELECT so_luong_ton FROM san_pham WHERE id = 1')->fetchColumn() === 7, 'Double confirmation must not deduct stock again');
$service->complete($fefoOrderId, 2);
$assertThrows(
    static fn() => $service->cancel($fefoOrderId, 'late cancel', 2),
    409,
    'ORDER_INVALID_TRANSITION',
    'Cancel completed order'
);

[$restoreOrderId] = $insertOrder('TEST-ORDER-RESTORE', 'CHO_XU_LY', [
    [1, 5, 'Sản phẩm FEFO'],
]);
$beforeLots = $pdo->query('SELECT id, so_luong_con FROM lo_hang WHERE san_pham_id = 1 ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$service->confirm($restoreOrderId, 2, $validDeliveryWindow, $serviceNow);
$service->cancel($restoreOrderId, 'Khách yêu cầu hủy', 2);
$afterLots = $pdo->query('SELECT id, so_luong_con FROM lo_hang WHERE san_pham_id = 1 ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
$assert($beforeLots === $afterLots, 'Cancel after confirmation must restore exact lots');
$assert((int) $pdo->query('SELECT so_luong_ton FROM san_pham WHERE id = 1')->fetchColumn() === 7, 'Cancel must restore sellable product stock');
$assert((int) $pdo->query("SELECT COUNT(*) FROM lich_su_kho WHERE tham_chieu_id = $restoreOrderId AND loai_giao_dich = 'HUY_DON'")->fetchColumn() === 1, 'Cancel must record stock restoration history');

[$unconfirmedOrderId] = $insertOrder('TEST-ORDER-CANCEL', 'CHO_XU_LY', [
    [2, 1, 'Sản phẩm thiếu'],
]);
$assertThrows(
    static fn() => $service->cancel($unconfirmedOrderId, '', 2),
    422,
    '',
    'Cancel without reason'
);
$service->cancel($unconfirmedOrderId, 'Không còn nhu cầu', 2);
$assert((int) $pdo->query('SELECT so_luong_ton FROM san_pham WHERE id = 2')->fetchColumn() === 1, 'Unconfirmed cancellation must not change stock');
$assertThrows(
    static fn() => $service->complete($unconfirmedOrderId, 2),
    409,
    'ORDER_INVALID_TRANSITION',
    'Complete canceled order'
);
$assertThrows(
    static fn() => $service->confirm(99999, 2),
    404,
    'ORDER_NOT_FOUND',
    'Unknown order'
);
$assertThrows(
    static fn() => $service->complete($restoreOrderId, 2),
    409,
    'ORDER_INVALID_TRANSITION',
    'Complete canceled order'
);
$windowOrderId = $insertOrder('TEST-ORDER-WINDOW', 'CHO_XU_LY', [
    [1, 1, 'Sản phẩm FEFO'],
])[0];
$lotsBeforeInvalidWindow = $pdo->query(
    'SELECT id, so_luong_con FROM lo_hang ORDER BY id'
)->fetchAll(PDO::FETCH_KEY_PAIR);
$missingWindow = $assertThrows(
    static fn() => $service->confirm($windowOrderId, 2, [], $serviceNow),
    422,
    'DELIVERY_WINDOW_REQUIRED',
    'Delivery confirmation without a time window'
);
$assert($lotsBeforeInvalidWindow === $pdo->query(
    'SELECT id, so_luong_con FROM lo_hang ORDER BY id'
)->fetchAll(PDO::FETCH_KEY_PAIR), 'Missing delivery window must not deduct stock');
$invalidWindows = [
    ['gio_giao_du_kien_tu' => '2026-12-07T07:30', 'gio_giao_du_kien_den' => '2026-12-07T08:30'],
    ['gio_giao_du_kien_tu' => '2026-12-07T10:00', 'gio_giao_du_kien_den' => '2026-12-07T09:00'],
    ['gio_giao_du_kien_tu' => '2026-12-07T08:00', 'gio_giao_du_kien_den' => '2026-12-07T11:01'],
    ['gio_giao_du_kien_tu' => '2026-12-09T09:00', 'gio_giao_du_kien_den' => '2026-12-09T10:00'],
    ['gio_giao_du_kien_tu' => '2026-12-07T11:30', 'gio_giao_du_kien_den' => '2026-12-07T13:30'],
    ['gio_giao_du_kien_tu' => '2026-12-07T06:00', 'gio_giao_du_kien_den' => '2026-12-07T07:00'],
];
foreach ($invalidWindows as $invalidWindow) {
    $invalidWindowError = $assertThrows(
        static fn() => $service->confirm($windowOrderId, 2, $invalidWindow, $serviceNow),
        422,
        'INVALID_DELIVERY_WINDOW',
        'Invalid delivery window'
    );
    $assert($invalidWindowError->errors['code'] === 'INVALID_DELIVERY_WINDOW', 'Invalid window error code mismatch');
}
$validWindowConfirm = $service->confirm($windowOrderId, 2, $validDeliveryWindow, $serviceNow);
$savedWindow = $pdo->query(
    'SELECT gio_giao_du_kien_tu, gio_giao_du_kien_den, ghi_chu_giao
     FROM don_hang WHERE id = ' . $windowOrderId
)->fetch(PDO::FETCH_ASSOC);
$assert(
    $validWindowConfirm['trang_thai'] === 'DANG_GIAO'
        && $savedWindow['gio_giao_du_kien_tu'] === '2026-12-07 09:00:00'
        && $savedWindow['gio_giao_du_kien_den'] === '2026-12-07 10:00:00'
        && $savedWindow['ghi_chu_giao'] === 'Gọi trước khi giao',
    'Valid delivery window must be stored atomically with order confirmation'
);
$adminListOrder = $service->index(['q' => 'TEST-ORDER-WINDOW'])['orders'][0] ?? [];
$assert(
    $adminListOrder['kieu_gio_giao'] === 'CANG_SOM'
        && $adminListOrder['gio_giao_du_kien_tu'] === '2026-12-07 09:00:00'
        && $adminListOrder['gio_giao_du_kien_den'] === '2026-12-07 10:00:00'
        && $adminListOrder['ghi_chu_giao'] === 'Gọi trước khi giao',
    'Admin order list must expose delivery preference, confirmed window, and note'
);
$adminDetailOrder = $service->show($windowOrderId)['order'];
$assert(
    $adminDetailOrder['gio_giao_du_kien_tu'] === '2026-12-07 09:00:00'
        && $adminDetailOrder['gio_giao_du_kien_den'] === '2026-12-07 10:00:00'
        && $adminDetailOrder['ghi_chu_giao'] === 'Gọi trước khi giao',
    'Admin order detail must expose confirmed delivery window fields'
);
$updatedWindow = $service->updateDeliveryWindow(
    $windowOrderId,
    2,
    [
        'gio_giao_du_kien_tu' => '2026-12-07T10:00',
        'gio_giao_du_kien_den' => '2026-12-07T11:00',
        'ghi_chu_giao' => 'Đã đổi giờ',
    ],
    $serviceNow
);
$windowHistory = $pdo->prepare(
    'SELECT trang_thai_cu, trang_thai_moi, ghi_chu
     FROM lich_su_don_hang WHERE don_hang_id = ? ORDER BY id DESC LIMIT 1'
);
$windowHistory->execute([$windowOrderId]);
$windowHistoryRow = $windowHistory->fetch(PDO::FETCH_ASSOC);
$assert(
    $updatedWindow['gio_giao_du_kien_tu'] === '2026-12-07 10:00:00'
        && $windowHistoryRow['trang_thai_cu'] === 'DANG_GIAO'
        && $windowHistoryRow['trang_thai_moi'] === 'DANG_GIAO'
        && str_contains($windowHistoryRow['ghi_chu'], 'Admin cập nhật khung giờ giao'),
    'Updating a confirmed delivery window must persist and add order history'
);
$service->complete($windowOrderId, 2);
$assertThrows(
    static fn() => $service->updateDeliveryWindow($windowOrderId, 2, $validDeliveryWindow, $serviceNow),
    409,
    'ORDER_INVALID_TRANSITION',
    'Update completed delivery window'
);
$assertThrows(
    static fn() => $service->updateDeliveryWindow($unconfirmedOrderId, 2, $validDeliveryWindow, $serviceNow),
    409,
    'ORDER_INVALID_TRANSITION',
    'Update canceled delivery window'
);

$futureAppointment = (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))
    ->modify('+2 hours')
    ->format('Y-m-d H:i:s');
[$collectOrderId] = $insertOrder(
    'TEST-ORDER-COLLECT',
    'CHO_XU_LY',
    [[2, 1, 'Sản phẩm thiếu']],
    'CLICK_COLLECT',
    $futureAppointment
);
$collectConfirmed = $service->confirm($collectOrderId, 2);
$assert($collectConfirmed['trang_thai'] === 'CHO_LAY_HANG', 'Click & Collect confirmation must enter CHO_LAY_HANG');
$assert(
    $pdo->query('SELECT gio_giao_du_kien_tu FROM don_hang WHERE id = ' . $collectOrderId)->fetchColumn() === null,
    'Click & Collect confirmation must not require or persist a delivery window'
);
$collectCompleted = $service->complete($collectOrderId, 2);
$assert($collectCompleted['trang_thai'] === 'THANH_CONG', 'Click & Collect order can complete after confirmation');

$overdueAppointment = (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))
    ->modify('-50 hours')
    ->format('Y-m-d H:i:s');
[$overdueOrderId, $overdueLines] = $insertOrder(
    'TEST-ORDER-AUTO',
    'CHO_LAY_HANG',
    [[1, 2, 'Sản phẩm FEFO']],
    'CLICK_COLLECT',
    $overdueAppointment
);
$pdo->exec('UPDATE don_hang SET da_tru_kho = 1 WHERE id = ' . $overdueOrderId);
$pdo->prepare(
    'INSERT INTO don_hang_lo_hang (don_hang_id, chi_tiet_don_hang_id, lo_hang_id, so_luong_tru)
     VALUES (?, ?, 2, 2)'
)->execute([$overdueOrderId, $overdueLines[1]]);
$pdo->exec('UPDATE lo_hang SET so_luong_con = so_luong_con - 2 WHERE id = 2');
$pdo->exec('UPDATE san_pham SET so_luong_ton = so_luong_ton - 2 WHERE id = 1');
$dryRunCount = $service->autoCancelOverdue(true);
$assert($dryRunCount === 1, '--dry-run must count eligible overdue Click & Collect orders');
$assert((string) $pdo->query('SELECT trang_thai FROM don_hang WHERE id = ' . $overdueOrderId)->fetchColumn() === 'CHO_LAY_HANG', '--dry-run must not mutate orders');
$cancelledCount = $service->autoCancelOverdue(false);
$assert($cancelledCount === 1, 'Automatic cancellation must cancel overdue orders');
$assert((string) $pdo->query('SELECT ly_do_huy FROM don_hang WHERE id = ' . $overdueOrderId)->fetchColumn() === 'Tự động hủy do quá hạn nhận hàng', 'Auto cancel reason must be set');
$filterResult = $service->index(['trang_thai' => 'DA_HUY', 'hinh_thuc_nhan' => 'CLICK_COLLECT']);
$assert(count($filterResult['orders']) === 1 && $filterResult['orders'][0]['id'] === $overdueOrderId, 'Order filters must apply status and receiving method');

$controller = new OrderAdminController($service);
$router = new Router();
$verifiedAdmin = static fn(Request $request): bool => AdminMiddleware::handle($request);
$adminCsrf = static fn(Request $request): bool => CsrfMiddleware::handle($request);
$router->get('/api/admin/orders', [$controller, 'index'], [$verifiedAdmin]);
$router->get('/api/admin/orders/summary', [$controller, 'summary'], [$verifiedAdmin]);
$router->get('/api/admin/orders/{id}', [$controller, 'show'], [$verifiedAdmin]);
$router->patch('/api/admin/orders/{id}/confirm', [$controller, 'confirm'], [$verifiedAdmin, $adminCsrf]);
$router->patch('/api/admin/orders/{id}/delivery-window', [$controller, 'updateDeliveryWindow'], [$verifiedAdmin, $adminCsrf]);
$router->patch('/api/admin/orders/{id}/complete', [$controller, 'complete'], [$verifiedAdmin, $adminCsrf]);
$router->patch('/api/admin/orders/{id}/cancel', [$controller, 'cancel'], [$verifiedAdmin, $adminCsrf]);
$dispatch = static function (
    string $method,
    string $path,
    array $body = [],
    ?string $csrf = null
) use ($router): array {
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_POST = $body;
    if ($csrf === null) {
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
    } else {
        $_SERVER['HTTP_X_CSRF_TOKEN'] = $csrf;
    }
    http_response_code(200);
    ob_start();
    $router->dispatch(new Request());
    $json = json_decode((string) ob_get_clean(), true);
    if (!is_array($json)) {
        throw new RuntimeException('Expected JSON controller response');
    }
    return [http_response_code(), $json];
};

$_SESSION = [];
[$unauthenticatedStatus] = $dispatch('GET', '/api/admin/orders');
$assert($unauthenticatedStatus === 401, 'Unauthenticated admin route must return 401');
$_SESSION = ['user_id' => 1, 'user_role' => 'Customer'];
[$customerStatus] = $dispatch('GET', '/api/admin/orders');
$assert($customerStatus === 403, 'Customer calling admin route must return 403');
$_SESSION = ['user_id' => 2, 'user_role' => 'Admin', 'admin_otp_verified' => true, 'csrf_token' => 'valid-test-token'];
[$missingCsrfStatus] = $dispatch('PATCH', '/api/admin/orders/1/confirm');
$assert($missingCsrfStatus === 403, 'Admin write without CSRF must return 403');
$routeWindowOrderId = $insertOrder('TEST-ORDER-WINDOW-ROUTE', 'CHO_XU_LY', [
    [1, 1, 'Sản phẩm FEFO'],
])[0];
$routeDeliveryDate = (new DateTimeImmutable(
    'tomorrow 09:00',
    new DateTimeZone('Asia/Ho_Chi_Minh')
))->format('Y-m-d');
$routeWindowBody = [
    'gio_giao_du_kien_tu' => $routeDeliveryDate . 'T09:00',
    'gio_giao_du_kien_den' => $routeDeliveryDate . 'T10:00',
    'ghi_chu_giao' => 'Khung giờ xác nhận qua API',
];
[$routeConfirmStatus, $routeConfirmResponse] = $dispatch(
    'PATCH',
    '/api/admin/orders/' . $routeWindowOrderId . '/confirm',
    $routeWindowBody,
    'valid-test-token'
);
$assert(
    $routeConfirmStatus === 200
        && ($routeConfirmResponse['data']['gio_giao_du_kien_tu'] ?? null) === $routeDeliveryDate . ' 09:00:00',
    'Admin confirm endpoint must store and return the delivery time window'
);
[$routeEditMissingCsrfStatus] = $dispatch(
    'PATCH',
    '/api/admin/orders/' . $routeWindowOrderId . '/delivery-window',
    $routeWindowBody
);
$assert($routeEditMissingCsrfStatus === 403, 'Delivery window edit endpoint must require CSRF');
$routeWindowBody['gio_giao_du_kien_tu'] = $routeDeliveryDate . 'T10:00';
$routeWindowBody['gio_giao_du_kien_den'] = $routeDeliveryDate . 'T11:00';
[$routeEditStatus, $routeEditResponse] = $dispatch(
    'PATCH',
    '/api/admin/orders/' . $routeWindowOrderId . '/delivery-window',
    $routeWindowBody,
    'valid-test-token'
);
$assert(
    $routeEditStatus === 200
        && ($routeEditResponse['data']['gio_giao_du_kien_tu'] ?? null) === $routeDeliveryDate . ' 10:00:00',
    'Delivery window edit endpoint must update a confirmed order'
);
$pdo->prepare(
    'UPDATE don_hang
     SET dia_chi_chi_tiet = ?, tinh_snapshot = ?, quan_huyen_snapshot = ?, phuong_xa_snapshot = ?
     WHERE id = ?'
)->execute(['12 Lê Lợi', 'Quảng Bình', 'TP. Đồng Hới', 'Phường Đức Ninh', $fefoOrderId]);
[$listStatus, $listResponse] = $dispatch('GET', '/api/admin/orders');
$assert($listStatus === 200 && isset($listResponse['data']['orders']), 'Admin order list route must return 200');
[$detailStatus, $detailResponse] = $dispatch('GET', '/api/admin/orders/' . $fefoOrderId);
$assert($detailStatus === 200 && isset($detailResponse['data']['order']['lo_hang_da_tru']), 'Admin order detail route must return 200');
$deliveryOrder = $detailResponse['data']['order'];
$assert(
    $deliveryOrder['hinh_thuc_nhan'] === 'GIAO_HANG'
        && $deliveryOrder['gio_hen_lay'] === null
        && $deliveryOrder['dia_chi_nhan'] === [
            'loai' => 'GIAO_HANG',
            'chi_tiet' => '12 Lê Lợi',
            'tinh' => 'Quảng Bình',
            'quan_huyen' => 'TP. Đồng Hới',
            'phuong_xa' => 'Phường Đức Ninh',
        ],
    'Delivery detail must return null pickup time and keep street detail separate from area snapshots'
);
[$collectDetailStatus, $collectDetailResponse] = $dispatch('GET', '/api/admin/orders/' . $collectOrderId);
$collectOrder = $collectDetailResponse['data']['order'] ?? [];
$assert(
    $collectDetailStatus === 200
        && $collectOrder['hinh_thuc_nhan'] === 'CLICK_COLLECT'
        && $collectOrder['gio_hen_lay'] === $futureAppointment,
    'Click & Collect detail must preserve receiving type and pickup appointment'
);
[$summaryStatus] = $dispatch('GET', '/api/admin/orders/summary');
$assert($summaryStatus === 200, 'Admin order summary route must return 200');

echo 'Admin order tests passed: shortage rollback=409; FEFO split/expired-batch skip=200; double-confirm=409; '
    . 'complete=200; cancel confirmed restores exact lots=200; cancel pending=200; missing reason=422; '
    . 'invalid transitions=409; missing order=404; auto-cancel dry-run/execute=1/1; '
    . 'auth/customer/CSRF=401/403/403; list/detail/summary=200/200/200; '
    . 'delivery-address/appointment and click-collect appointment verified' . PHP_EOL;
