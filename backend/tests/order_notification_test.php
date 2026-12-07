<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Ho_Chi_Minh');

final class Logger
{
    public static array $errors = [];

    public static function error(string $message): void
    {
        self::$errors[] = $message;
    }
}

require dirname(__DIR__) . '/core/Request.php';
require dirname(__DIR__) . '/core/Response.php';
require dirname(__DIR__) . '/core/Session.php';
require dirname(__DIR__) . '/app/Services/StockQuery.php';
require dirname(__DIR__) . '/app/Services/OrderAdminService.php';
require dirname(__DIR__) . '/app/Services/CustomerOrderService.php';
require dirname(__DIR__) . '/app/Services/Mail/OrderNotificationSenderInterface.php';
require dirname(__DIR__) . '/app/Services/Mail/OtpSenderInterface.php';
require dirname(__DIR__) . '/app/Services/Mail/LogOtpSender.php';
require dirname(__DIR__) . '/app/Services/OrderNotificationService.php';
require dirname(__DIR__) . '/app/Controllers/Admin/OrderAdminController.php';
require dirname(__DIR__) . '/app/Controllers/Customer/CustomerOrderController.php';

use App\Controllers\Admin\OrderAdminController;
use App\Controllers\Customer\CustomerOrderController;
use App\Services\CustomerOrderException;
use App\Services\CustomerOrderService;
use App\Services\Mail\OrderNotificationSenderInterface;
use App\Services\OrderAdminException;
use App\Services\OrderAdminService;
use App\Services\OrderNotificationService;

final class OrderNotificationTestPdo extends PDO
{
    private PDO $sqlite;

    public function __construct()
    {
        $this->sqlite = new PDO('sqlite::memory:');
        $this->sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function exec(string $statement): int|false
    {
        return $this->sqlite->exec($statement);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $query = preg_replace('/\s+FOR UPDATE\b/i', '', $query) ?? $query;
        return $this->sqlite->prepare($query, $options);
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

    public function getAttribute(int $attribute): mixed
    {
        return $this->sqlite->getAttribute($attribute);
    }
}

final class RecordingOrderNotificationSender implements OrderNotificationSenderInterface
{
    public array $messages = [];

    public function sendOrderNotification(
        string $email,
        string $subject,
        string $htmlBody,
        string $textBody
    ): void {
        if ($email === 'failure@example.invalid') {
            throw new RuntimeException('SMTP diagnostic must not be logged');
        }
        $this->messages[] = [
            'email' => $email,
            'subject' => $subject,
            'html' => $htmlBody,
            'text' => $textBody,
        ];
    }
}

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$pdo = new OrderNotificationTestPdo();
$pdo->exec(
    "CREATE TABLE vai_tro (id INTEGER PRIMARY KEY, ten_vai_tro TEXT NOT NULL);
     CREATE TABLE nguoi_dung (
        id INTEGER PRIMARY KEY, vai_tro_id INTEGER NOT NULL,
        ho_ten TEXT NOT NULL, email TEXT NOT NULL
     );
     CREATE TABLE don_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, ma_don TEXT NOT NULL UNIQUE,
        user_id INTEGER NOT NULL, hinh_thuc_nhan TEXT NOT NULL,
        phuong_thuc_thanh_toan TEXT NOT NULL DEFAULT 'COD',
        trang_thai TEXT NOT NULL, da_tru_kho INTEGER NOT NULL DEFAULT 0,
        ly_do_huy TEXT NULL, ngay_huy TEXT NULL, nguoi_xu_ly_id INTEGER NULL,
        gio_hen_lay TEXT NULL, kieu_gio_giao TEXT NULL,
        gio_giao_du_kien_tu TEXT NULL, gio_giao_du_kien_den TEXT NULL,
        ghi_chu_giao TEXT NULL, tong_tien_hang INTEGER NOT NULL,
        so_tien_duoc_giam INTEGER NOT NULL, phi_van_chuyen INTEGER NOT NULL,
        tong_thanh_toan INTEGER NOT NULL, ngay_xac_nhan TEXT NULL,
        ngay_hoan_thanh TEXT NULL, ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        ten_nguoi_nhan TEXT NULL, sdt_nguoi_nhan TEXT NULL,
        dia_chi_chi_tiet TEXT NULL, tinh_snapshot TEXT NULL,
        quan_huyen_snapshot TEXT NULL, phuong_xa_snapshot TEXT NULL,
        khu_vuc_id INTEGER NULL, khoang_cach_km REAL NULL, ghi_chu TEXT NULL
     );
     CREATE TABLE chi_tiet_don_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, don_hang_id INTEGER NOT NULL,
        san_pham_id INTEGER NOT NULL, ten_san_pham_luc_dat TEXT NOT NULL,
        don_vi_tinh_luc_dat TEXT NULL, so_luong INTEGER NOT NULL,
        gia_goc INTEGER NOT NULL DEFAULT 12500, phan_tram_giam INTEGER NOT NULL DEFAULT 0,
        gia_chot INTEGER NOT NULL, thanh_tien INTEGER NOT NULL
     );
     CREATE TABLE lich_su_don_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, don_hang_id INTEGER NOT NULL,
        trang_thai_cu TEXT NULL, trang_thai_moi TEXT NOT NULL,
        nguoi_dung_id INTEGER NULL, ghi_chu TEXT NULL,
        ngay_tao TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
     );
     CREATE TABLE san_pham (
        id INTEGER PRIMARY KEY, ten_san_pham TEXT NOT NULL,
        so_luong_ton INTEGER NOT NULL
     );
     CREATE TABLE danh_gia (
        id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL, san_pham_id INTEGER NOT NULL,
        so_sao INTEGER NOT NULL, binh_luan TEXT NULL,
        trang_thai_hien_thi INTEGER NOT NULL, ngay_tao TEXT NULL
     );
     CREATE TABLE phieu_nhap_kho (id INTEGER PRIMARY KEY, trang_thai TEXT NOT NULL);
     CREATE TABLE chi_tiet_phieu_nhap (id INTEGER PRIMARY KEY, phieu_nhap_id INTEGER NOT NULL);
     CREATE TABLE lo_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, san_pham_id INTEGER NOT NULL,
        chi_tiet_phieu_nhap_id INTEGER NULL, han_su_dung TEXT NULL,
        so_luong_con INTEGER NOT NULL
     );
     CREATE TABLE don_hang_lo_hang (
        id INTEGER PRIMARY KEY AUTOINCREMENT, don_hang_id INTEGER NOT NULL,
        chi_tiet_don_hang_id INTEGER NOT NULL, lo_hang_id INTEGER NOT NULL,
        so_luong_tru INTEGER NOT NULL
     );
     CREATE TABLE lich_su_kho (
        id INTEGER PRIMARY KEY AUTOINCREMENT, san_pham_id INTEGER NOT NULL,
        loai_giao_dich TEXT NOT NULL, so_luong_thay_doi INTEGER NOT NULL,
        ton_sau_giao_dich INTEGER NOT NULL, tham_chieu_loai TEXT NULL,
        tham_chieu_id INTEGER NULL, nguoi_thuc_hien_id INTEGER NULL,
        ghi_chu TEXT NULL
     );
     INSERT INTO vai_tro VALUES (1, 'Customer'), (2, 'Admin');
     INSERT INTO nguoi_dung VALUES
        (1, 1, 'Khách A', 'customer-a@example.invalid'),
        (2, 1, 'Khách B', 'customer-b@example.invalid'),
        (3, 1, 'Khách mail lỗi', 'failure@example.invalid'),
        (9, 2, 'Admin kiểm thử', 'admin@example.invalid');
     INSERT INTO san_pham VALUES (1, 'Sản phẩm kiểm thử', 5);
     INSERT INTO phieu_nhap_kho VALUES (1, 'HOAN_THANH');
     INSERT INTO chi_tiet_phieu_nhap VALUES (1, 1);
     INSERT INTO lo_hang (san_pham_id, chi_tiet_phieu_nhap_id, han_su_dung, so_luong_con)
        VALUES (1, 1, '2099-12-31', 5);"
);

$insertOrder = $pdo->prepare(
    'INSERT INTO don_hang
        (ma_don, user_id, hinh_thuc_nhan, trang_thai, da_tru_kho,
         ly_do_huy, gio_hen_lay, tong_tien_hang, so_tien_duoc_giam,
         phi_van_chuyen, tong_thanh_toan)
     VALUES (?, ?, ?, ?, ?, ?, ?, 25000, 0, 0, 25000)'
);
$insertLine = $pdo->prepare(
    'INSERT INTO chi_tiet_don_hang
        (don_hang_id, san_pham_id, ten_san_pham_luc_dat, so_luong, gia_chot, thanh_tien)
     VALUES (?, 1, ?, 2, 12500, 25000)'
);
$addOrder = static function (
    string $code,
    int $userId = 1,
    string $status = 'CHO_XU_LY',
    string $method = 'GIAO_HANG',
    int $stockDeducted = 0,
    ?string $appointment = null,
    ?string $reason = null
) use ($insertOrder, $insertLine, $pdo): int {
    $insertOrder->execute([
        $code,
        $userId,
        $method,
        $status,
        $stockDeducted,
        $reason,
        $appointment,
    ]);
    $orderId = (int) $pdo->lastInsertId();
    $insertLine->execute([$orderId, 'Sản phẩm của ' . $code]);
    return $orderId;
};

$adminOrderId = $addOrder('MAIL-ADMIN-CANCEL');
$invalidOrderId = $addOrder('MAIL-MISSING-REASON');
$systemOrderId = $addOrder(
    'MAIL-AUTO-CANCEL',
    1,
    'CHO_LAY_HANG',
    'CLICK_COLLECT',
    0,
    '2020-01-01 10:00:00'
);
$customerOrderId = $addOrder('MAIL-CUSTOMER-CANCEL');
$failureOrderId = $addOrder('MAIL-SEND-FAILURE', 3);
$completedFlowOrderId = $addOrder('MAIL-COMPLETE-FLOW');
$unsafeReasonOrderId = $addOrder(
    'MAIL-HTML-ESCAPE',
    1,
    'DA_HUY',
    'GIAO_HANG',
    0,
    null,
    '<img src=x onerror=alert(1)>'
);
$pdo->prepare(
    'INSERT INTO lich_su_don_hang
        (don_hang_id, trang_thai_cu, trang_thai_moi, nguoi_dung_id, ghi_chu)
     VALUES (?, \'CHO_XU_LY\', \'DA_HUY\', 9, ?)'
)->execute([$unsafeReasonOrderId, 'Lý do cần escape']);

$business = [
    'store' => [
        'name' => 'MON SMOKEE',
        'address' => 'Địa chỉ kiểm thử',
        'phone' => null,
        'open_time' => '07:00',
        'close_time' => '21:30',
        'click_collect_windows' => [
            ['open' => '07:00', 'close' => '12:00'],
            ['open' => '13:00', 'close' => '21:30'],
        ],
    ],
    'click_collect' => ['auto_cancel_hours' => 48],
    'delivery_window' => [
        'days_ahead' => 1,
        'max_duration_hours' => 3,
        'start_past_tolerance_seconds' => 120,
    ],
    'order_notifications' => ['completed' => true],
];
$sender = new RecordingOrderNotificationSender();
$notificationService = new OrderNotificationService($pdo, $sender, $business);
$adminOrderService = new OrderAdminService($pdo, $business);
$adminController = new OrderAdminController($adminOrderService, $notificationService);
$customerOrderService = new CustomerOrderService($pdo, $business);
$customerController = new CustomerOrderController($customerOrderService, $notificationService);

$dispatch = static function (
    callable $action,
    array $body = [],
    int $expectedStatus = 200
) use ($assert): array {
    $_POST = $body;
    $_SERVER['REQUEST_METHOD'] = 'PATCH';
    $_SERVER['REQUEST_URI'] = '/api/test-order';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    http_response_code(200);
    ob_start();
    $action(new Request());
    $response = (string) ob_get_clean();
    $json = json_decode($response, true);
    $assert(is_array($json), 'Controller must return a JSON envelope');
    $assert(http_response_code() === $expectedStatus, 'Unexpected HTTP status: ' . http_response_code());
    return $json;
};

$_SESSION = ['user_id' => 9, 'user_role' => 'Admin', 'admin_otp_verified' => true];
$adminCancelled = $dispatch(
    static fn(Request $request) => $adminController->cancel($request, ['id' => (string) $adminOrderId]),
    ['ly_do' => 'Rút & kiểm tra']
);
$assert(($adminCancelled['success'] ?? false) === true, 'Admin cancellation should succeed');
$missingReason = $dispatch(
    static fn(Request $request) => $adminController->cancel($request, ['id' => (string) $invalidOrderId]),
    [],
    422
);
$assert(($missingReason['errors']['ly_do'] ?? null) !== null, 'Missing cancel reason must return 422');
$repeatCancel = $dispatch(
    static fn(Request $request) => $adminController->cancel($request, ['id' => (string) $adminOrderId]),
    ['ly_do' => 'Hủy lần nữa'],
    409
);
$assert(($repeatCancel['errors']['code'] ?? null) === 'ORDER_INVALID_TRANSITION', 'Repeated cancel must return 409');
$failedMailResponse = $dispatch(
    static fn(Request $request) => $adminController->cancel($request, ['id' => (string) $failureOrderId]),
    ['ly_do' => 'Lỗi mail'],
    200
);
$assert(($failedMailResponse['success'] ?? false) === true, 'Mail failure must not change the successful API response');

$_SESSION = ['user_id' => 1, 'user_role' => 'Customer'];
$customerCancelled = $dispatch(
    static fn(Request $request) => $customerController->cancel($request, ['id' => (string) $customerOrderId]),
    ['ly_do' => 'Thay đổi kế hoạch']
);
$assert(($customerCancelled['success'] ?? false) === true, 'Customer cancellation should succeed');

$_SESSION = ['user_id' => 9, 'user_role' => 'Admin', 'admin_otp_verified' => true];
$notificationDeliveryDate = (new DateTimeImmutable(
    'tomorrow 09:00',
    new DateTimeZone('Asia/Ho_Chi_Minh')
))->format('Y-m-d');
$notificationWindow = [
    'gio_giao_du_kien_tu' => $notificationDeliveryDate . 'T09:00',
    'gio_giao_du_kien_den' => $notificationDeliveryDate . 'T10:00',
    'ghi_chu_giao' => 'Gọi trước khi giao',
];
$confirmed = $dispatch(
    static fn(Request $request) => $adminController->confirm($request, ['id' => (string) $completedFlowOrderId]),
    $notificationWindow
);
$assert(($confirmed['data']['trang_thai'] ?? null) === 'DANG_GIAO', 'Confirmation should update order status');
$updatedNotificationWindow = [
    'gio_giao_du_kien_tu' => $notificationDeliveryDate . 'T10:00',
    'gio_giao_du_kien_den' => $notificationDeliveryDate . 'T11:00',
    'ghi_chu_giao' => 'Đã đổi lịch',
];
$adminOrderService->updateDeliveryWindow(
    $completedFlowOrderId,
    9,
    $updatedNotificationWindow
);
$notificationService->notify(
    $completedFlowOrderId,
    OrderNotificationService::DELIVERY_WINDOW_UPDATED
);
$assert(
    str_contains($sender->messages[array_key_last($sender->messages)]['text'], 'Cập nhật giờ giao')
        && str_contains($sender->messages[array_key_last($sender->messages)]['text'], '10:00')
        && str_contains($sender->messages[array_key_last($sender->messages)]['text'], 'Đã đổi lịch'),
    'Delivery window update email must contain the updated window and note'
);
$completed = $dispatch(
    static fn(Request $request) => $adminController->complete($request, ['id' => (string) $completedFlowOrderId])
);
$assert(($completed['data']['trang_thai'] ?? null) === 'THANH_CONG', 'Completion should update order status');

$autoService = new OrderAdminService($pdo, $business);
$autoCancelledCount = $autoService->autoCancelOverdue(
    false,
    static fn(int $id) => $notificationService->notify(
        $id,
        OrderNotificationService::AUTOMATIC_CANCELLED
    )
);
$assert($autoCancelledCount === 1, 'Automatic cancellation callback should run after the commit');
$assert(count($sender->messages) === 2, 'CLI auto-cancellation should send immediately after committing');
$autoCancelMessage = $sender->messages[array_key_last($sender->messages)];
$assert(
    str_contains($autoCancelMessage['text'], 'Tự động hủy do quá hạn nhận hàng'),
    'Automatic cancellation email must use the default cancellation reason'
);

$storeCancelledDetail = $customerOrderService->show(1, $adminOrderId)['order'];
$customerCancelledDetail = $customerOrderService->show(1, $customerOrderId)['order'];
$systemCancelledDetail = $customerOrderService->show(1, $systemOrderId)['order'];
$assert(
    $storeCancelledDetail['ly_do_huy'] === 'Rút & kiểm tra'
        && $storeCancelledDetail['nguoi_huy_loai'] === 'CUA_HANG'
        && $storeCancelledDetail['thoi_diem_huy'] !== null,
    'Customer order detail must expose store cancellation reason, time, and generic actor only'
);
$assert(
    $customerCancelledDetail['ly_do_huy'] === 'Thay đổi kế hoạch'
        && $customerCancelledDetail['nguoi_huy_loai'] === 'KHACH',
    'Customer-initiated cancellation must identify only the generic customer actor type'
);
$assert(
    $systemCancelledDetail['ly_do_huy'] === 'Tự động hủy do quá hạn nhận hàng'
        && $systemCancelledDetail['nguoi_huy_loai'] === 'HE_THONG',
    'Automatic cancellation must identify only the system actor and default reason'
);
foreach ($storeCancelledDetail['lich_su'] as $entry) {
    $assert(
        !array_key_exists('nguoi_dung_id', $entry)
            && !array_key_exists('nguoi_thuc_hien', $entry),
        'Customer status history must not reveal actor IDs or admin names'
    );
}
try {
    $customerOrderService->show(2, $adminOrderId);
    throw new RuntimeException('Customer B must not see Customer A cancellation details');
} catch (CustomerOrderException $error) {
    $assert($error->httpStatus === 404, 'Foreign customer order must return 404');
}

$defaultSwitchSender = new RecordingOrderNotificationSender();
(new OrderNotificationService($pdo, $defaultSwitchSender, [
    'store' => $business['store'],
    'order_notifications' => ['store_cancelled' => false, 'completed' => false],
]))->notify($adminOrderId, OrderNotificationService::STORE_CANCELLED);
(new OrderNotificationService($pdo, $defaultSwitchSender, [
    'store' => $business['store'],
    'order_notifications' => [
        'store_cancelled' => false,
        'delivery_window_updated' => false,
        'completed' => false,
    ],
]))
    ->notify($completedFlowOrderId, OrderNotificationService::COMPLETED);
$disabledWindowSender = new OrderNotificationService($pdo, new RecordingOrderNotificationSender(), [
    'store' => $business['store'],
    'order_notifications' => ['delivery_window_updated' => false],
]);
$disabledWindowSender->notify($completedFlowOrderId, OrderNotificationService::DELIVERY_WINDOW_UPDATED);
$assert($defaultSwitchSender->messages === [], 'Disabled notification switches must not send email');

$outboxDir = dirname(__DIR__) . '/storage/mail_outbox';
$outboxBefore = array_fill_keys(glob($outboxDir . '/*.txt') ?: [], true);
$logNotificationService = new OrderNotificationService(
    $pdo,
    new App\Services\Mail\LogOtpSender(),
    $business
);
$logNotificationService->notify($unsafeReasonOrderId, OrderNotificationService::STORE_CANCELLED);
$logNotificationService->notify(
    $completedFlowOrderId,
    OrderNotificationService::DELIVERY_WINDOW_UPDATED
);
$outboxFiles = array_values(array_filter(
    glob($outboxDir . '/*.txt') ?: [],
    static fn(string $path): bool => !isset($outboxBefore[$path])
));
$outboxChecks = [];
try {
    $assert(count($outboxFiles) === 2, 'MAIL_DRIVER=log notifications must create both outbox files');
    $outboxContents = [];
    $outboxHtmlBodies = [];
    if ($outboxFiles !== []) {
        foreach ($outboxFiles as $file) {
            $content = (string) file_get_contents($file);
            $outboxContents[] = $content;
            $htmlParts = explode("\n\nHTML:\n", $content, 2);
            if (isset($htmlParts[1])) {
                $outboxHtmlBodies[] = explode("\n\nVăn bản:\n", $htmlParts[1], 2)[0];
            }
        }
    }
    $allOutboxContent = implode("\n", $outboxContents);
    $allOutboxHtml = implode("\n", $outboxHtmlBodies);
    $outboxChecks = [
        str_contains($allOutboxContent, 'Đến: customer-a@example.invalid'),
        str_contains($allOutboxContent, 'MAIL-HTML-ESCAPE'),
        str_contains($allOutboxHtml, '&lt;img src=x onerror=alert(1)&gt;'),
        !str_contains($allOutboxHtml, '<img src=x onerror=alert(1)>'),
        str_contains($allOutboxContent, 'Cập nhật giờ giao hàng'),
        str_contains($allOutboxContent, '11:00'),
        str_contains($allOutboxContent, 'Đã đổi lịch'),
    ];
    $assert(
        !in_array(false, $outboxChecks, true) && $outboxChecks !== [],
        'Log outbox must target the owner and HTML-escape the cancellation reason; checks='
            . json_encode($outboxChecks)
    );
} finally {
    foreach ($outboxFiles as $file) {
        if (is_file($file) && !unlink($file)) {
            throw new RuntimeException('Could not remove notification test outbox file');
        }
    }
}

register_shutdown_function(static function () use ($assert, $sender, $outboxFiles): void {
    try {
        $assert(count($sender->messages) === 6, 'Expected one email for each successful enabled event');
        $recipients = array_column($sender->messages, 'email');
        $assert(
            !in_array('customer-b@example.invalid', $recipients, true)
                && count(array_filter(
                    $recipients,
                    static fn(string $email): bool => $email === 'customer-a@example.invalid'
                )) === 6,
            'Notifications must go only to the order owner'
        );
        $messages = implode("\n", array_column($sender->messages, 'html'));
        $assert(str_contains($messages, 'Rút &amp; kiểm tra'), 'Admin cancellation reason must be escaped in HTML');
        $assert(str_contains($messages, 'MAIL-CUSTOMER-CANCEL'), 'Customer cancellation confirmation email is missing');
        $assert(str_contains($messages, 'MAIL-COMPLETE-FLOW'), 'Enabled completion notification is missing');
        $assert(str_contains($messages, 'Khung giờ giao dự kiến'), 'Confirmation email must contain the delivery window');
        $assert(str_contains($messages, 'Đã đổi lịch'), 'Confirmation email must contain the delivery note');
        $assert(
            count(Logger::$errors) === 1
                && str_contains(Logger::$errors[0], 'event=store_cancelled')
                && str_contains(Logger::$errors[0], 'RuntimeException')
                && !str_contains(Logger::$errors[0], 'SMTP diagnostic'),
            'Mail failure must be logged without SMTP details or sensitive content; errors='
                . json_encode(Logger::$errors)
        );
        echo "Order notification tests passed: admin/customer/automatic cancel, confirm/complete, log outbox, owner-only, HTML escaping, failure isolation, status history\n";
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage() . PHP_EOL);
        exit(1);
    } finally {
        foreach ($outboxFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
});
