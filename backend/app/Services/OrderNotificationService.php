<?php
declare(strict_types=1);

namespace App\Services;

use App\Services\Mail\OrderNotificationSenderInterface;
use Logger;
use PDO;
use Throwable;

final class OrderNotificationService
{
    public const CUSTOMER_CANCELLED = 'customer_cancelled';
    public const STORE_CANCELLED = 'store_cancelled';
    public const AUTOMATIC_CANCELLED = 'automatic_cancelled';
    public const CONFIRMED = 'confirmed';
    public const DELIVERY_WINDOW_UPDATED = 'delivery_window_updated';
    public const COMPLETED = 'completed';

    private const DEFAULTS = [
        self::CUSTOMER_CANCELLED => true,
        self::STORE_CANCELLED => true,
        self::AUTOMATIC_CANCELLED => true,
        self::CONFIRMED => true,
        self::DELIVERY_WINDOW_UPDATED => true,
        self::COMPLETED => false,
    ];

    public function __construct(
        private PDO $pdo,
        private OrderNotificationSenderInterface $sender,
        private array $business
    ) {
    }

    public function notify(int $orderId, string $event): void
    {
        if (!array_key_exists($event, self::DEFAULTS)) {
            Logger::error('Order notification skipped: unsupported event');
            return;
        }
        if (!(bool) ($this->business['order_notifications'][$event] ?? self::DEFAULTS[$event])) {
            return;
        }

        try {
            $this->send($orderId, $event);
        } catch (Throwable $error) {
            Logger::error(
                'Order notification delivery failed event=' . $event
                    . ' exception=' . $error::class
            );
        }
    }

    private function send(int $orderId, string $event): void
    {
        $query = $this->pdo->prepare(
            'SELECT d.id, d.ma_don, d.trang_thai, d.ly_do_huy, d.tong_tien_hang,
                    d.so_tien_duoc_giam, d.phi_van_chuyen, d.tong_thanh_toan,
                    d.hinh_thuc_nhan, d.gio_giao_du_kien_tu,
                    d.gio_giao_du_kien_den, d.ghi_chu_giao,
                    u.email
             FROM don_hang d
             JOIN nguoi_dung u ON u.id = d.user_id
             WHERE d.id = ?
             LIMIT 1'
        );
        $query->execute([$orderId]);
        $order = $query->fetch(PDO::FETCH_ASSOC);
        if ($order === false) {
            throw new \RuntimeException('ORDER_NOTIFICATION_ORDER_NOT_FOUND');
        }

        $itemsQuery = $this->pdo->prepare(
            'SELECT ten_san_pham_luc_dat, so_luong,
                    COALESCE(thanh_tien, so_luong * gia_chot) AS thanh_tien
             FROM chi_tiet_don_hang
             WHERE don_hang_id = ?
             ORDER BY id'
        );
        $itemsQuery->execute([$orderId]);
        $items = $itemsQuery->fetchAll(PDO::FETCH_ASSOC);

        $statusLabels = [
            'DA_HUY' => 'Đã hủy',
            'DANG_GIAO' => 'Đang giao',
            'CHO_LAY_HANG' => 'Chờ lấy hàng',
            'THANH_CONG' => 'Hoàn tất',
        ];
        $status = (string) $order['trang_thai'];
        $statusLabel = $statusLabels[$status] ?? $status;
        $eventLabels = [
            self::CUSTOMER_CANCELLED => 'Xác nhận khách đã hủy đơn',
            self::STORE_CANCELLED => 'Cửa hàng đã hủy đơn',
            self::AUTOMATIC_CANCELLED => 'Đơn hàng đã được tự động hủy',
            self::CONFIRMED => 'Đơn hàng đã được xác nhận',
            self::DELIVERY_WINDOW_UPDATED => 'Cập nhật giờ giao hàng',
            self::COMPLETED => 'Đơn hàng đã hoàn tất',
        ];
        $orderCode = (string) $order['ma_don'];
        $subject = 'MON SMOKEE - ' . $eventLabels[$event] . ' ' . $orderCode;

        $escape = static fn(mixed $value): string => htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
        $html = '<!doctype html><html lang="vi"><body>'
            . '<h2>' . $escape($eventLabels[$event]) . '</h2>'
            . '<p>Mã đơn: <strong>' . $escape($orderCode) . '</strong></p>'
            . '<p>Trạng thái mới: <strong>' . $escape($statusLabel) . '</strong></p>';
        $text = $eventLabels[$event] . "\n"
            . 'Mã đơn: ' . $orderCode . "\n"
            . 'Trạng thái mới: ' . $statusLabel . "\n";

        if (
            $order['hinh_thuc_nhan'] === 'GIAO_HANG'
            && $order['gio_giao_du_kien_tu'] !== null
            && $order['gio_giao_du_kien_den'] !== null
            && in_array($event, [self::CONFIRMED, self::DELIVERY_WINDOW_UPDATED], true)
        ) {
            $from = $this->formatDeliveryTime((string) $order['gio_giao_du_kien_tu']);
            $to = $this->formatDeliveryTime((string) $order['gio_giao_du_kien_den']);
            $html .= '<p>Khung giờ giao dự kiến: <strong>'
                . $escape($from) . ' – ' . $escape($to) . '</strong></p>';
            $text .= 'Khung giờ giao dự kiến: ' . $from . ' – ' . $to . "\n";
            $deliveryNote = trim((string) ($order['ghi_chu_giao'] ?? ''));
            if ($deliveryNote !== '') {
                $html .= '<p>Ghi chú giao: ' . $escape($deliveryNote) . '</p>';
                $text .= 'Ghi chú giao: ' . $deliveryNote . "\n";
            }
        }

        if ($status === 'DA_HUY') {
            $reason = trim((string) ($order['ly_do_huy'] ?? ''));
            if ($reason === '' && $event === self::AUTOMATIC_CANCELLED) {
                $reason = 'Tự động hủy do quá hạn nhận hàng';
            }
            if ($reason !== '') {
                $html .= '<p>Lý do hủy: ' . $escape($reason) . '</p>';
                $text .= 'Lý do hủy: ' . $reason . "\n";
            }
        }

        $html .= '<h3>Sản phẩm trong đơn</h3><ul>';
        $text .= "Sản phẩm trong đơn:\n";
        foreach ($items as $item) {
            $name = (string) $item['ten_san_pham_luc_dat'];
            $quantity = (int) $item['so_luong'];
            $lineTotal = (int) $item['thanh_tien'];
            $html .= '<li>' . $escape($name) . ' × ' . $quantity
                . ' — ' . number_format($lineTotal, 0, ',', '.') . ' ₫</li>';
            $text .= '- ' . $name . ' × ' . $quantity
                . ' — ' . number_format($lineTotal, 0, ',', '.') . " VND\n";
        }

        $total = (int) $order['tong_thanh_toan'];
        $html .= '</ul><p>Tổng thanh toán: <strong>'
            . number_format($total, 0, ',', '.') . ' ₫</strong></p>';
        $text .= 'Tổng thanh toán: ' . number_format($total, 0, ',', '.') . " VND\n";

        $store = $this->business['store'] ?? [];
        $storeName = (string) ($store['name'] ?? 'MON SMOKEE');
        $storeAddress = trim((string) ($store['address'] ?? ''));
        $storePhone = trim((string) ($store['phone'] ?? ''));
        $openTime = trim((string) ($store['open_time'] ?? ''));
        $closeTime = trim((string) ($store['close_time'] ?? ''));
        $html .= '<hr><p>Liên hệ ' . $escape($storeName) . '</p>';
        $text .= 'Liên hệ ' . $storeName . "\n";
        if ($storeAddress !== '') {
            $html .= '<p>Địa chỉ: ' . $escape($storeAddress) . '</p>';
            $text .= 'Địa chỉ: ' . $storeAddress . "\n";
        }
        if ($storePhone !== '') {
            $html .= '<p>Hotline: ' . $escape($storePhone) . '</p>';
            $text .= 'Hotline: ' . $storePhone . "\n";
        }
        if ($openTime !== '' || $closeTime !== '') {
            $hours = trim($openTime . ' – ' . $closeTime, ' –');
            $html .= '<p>Giờ mở cửa: ' . $escape($hours) . '</p>';
            $text .= 'Giờ mở cửa: ' . $hours . "\n";
        }
        $html .= '</body></html>';

        $this->sender->sendOrderNotification(
            (string) $order['email'],
            $subject,
            $html,
            $text
        );
    }

    private function formatDeliveryTime(string $value): string
    {
        $time = \DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $value,
            new \DateTimeZone('Asia/Ho_Chi_Minh')
        );
        return $time === false ? $value : $time->format('d/m/Y H:i');
    }
}
