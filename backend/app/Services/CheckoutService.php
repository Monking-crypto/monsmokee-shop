<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

final class CheckoutService
{
    public function __construct(
        private PDO $pdo,
        private PromotionService $promotionService,
        private ShippingService $shippingService,
        private array $business,
        private DateTimeZone $timezone
    ) {
    }

    public function preview(int $userId, array $input, ?DateTimeImmutable $now = null): array
    {
        $now = ($now ?? new DateTimeImmutable('now', $this->timezone))->setTimezone($this->timezone);
        $fulfillment = $this->fulfillmentInput($input);
        $rows = $this->cartRows($userId, false, StockQuery::today($now));
        if ($rows === []) {
            throw new CheckoutException(422, 'Giỏ hàng đang trống', ['code' => 'CART_EMPTY']);
        }

        $pricing = $this->priceRows($rows, $now, false);
        $shipping = $this->shippingQuote(
            $fulfillment['hinh_thuc_nhan'],
            $fulfillment['khu_vuc_id'],
            $pricing['tong_tien_hang']
        );
        $total = $pricing['tong_tien_hang'] + $shipping['phi_ship_tam_tinh'];

        return [
            'items' => $pricing['items'],
            'kieu_gio_giao' => $fulfillment['kieu_gio_giao'],
            'summary' => [
                'tam_tinh' => $pricing['tam_tinh'],
                'so_tien_duoc_giam' => $pricing['so_tien_duoc_giam'],
                'tong_tien_hang' => $pricing['tong_tien_hang'],
                'phi_ship_tam_tinh' => $shipping['phi_ship_tam_tinh'],
                'tong_thanh_toan' => $total,
            ],
            'giao_hang' => $shipping,
            'phuong_thuc_thanh_toan_kha_dung' => $shipping['cho_phep_cod'] ? ['COD'] : [],
        ];
    }

    public function createOrder(
        int $userId,
        array $input,
        ?string $idempotencyKey,
        ?DateTimeImmutable $now = null
    ): array {
        $now = ($now ?? new DateTimeImmutable('now', $this->timezone))->setTimezone($this->timezone);
        $keyHash = $this->idempotencyKeyHash($idempotencyKey);
        if ($keyHash !== null) {
            $existingOrder = $this->findIdempotentOrder($userId, $keyHash, $now);
            if ($existingOrder !== null) {
                return ['order' => $existingOrder, 'idempotent' => true];
            }
        }
        $this->consumeOrderRateLimit($userId, $now);
        $orderInput = $this->orderInput($input, $now);

        $this->pdo->beginTransaction();
        try {
            $userLock = $this->pdo->prepare(
                'SELECT id FROM nguoi_dung WHERE id = ?' . $this->forUpdateClause()
            );
            $userLock->execute([$userId]);
            if ($userLock->fetchColumn() === false) {
                throw new CheckoutException(401, 'Phiên đăng nhập không hợp lệ');
            }

            if ($keyHash !== null) {
                $existing = $this->pdo->prepare(
                    'SELECT don_hang_id, het_han_luc
                     FROM don_hang_idempotency
                     WHERE user_id = ? AND idempotency_key_hash = ?
                     ' . $this->forUpdateClause()
                );
                $existing->execute([$userId, $keyHash]);
                $existingRow = $existing->fetch(PDO::FETCH_ASSOC);
                if ($existingRow !== false) {
                    if ((string) $existingRow['het_han_luc'] > $now->format('Y-m-d H:i:s')) {
                        $order = $this->loadOrder((int) $existingRow['don_hang_id'], $userId);
                        if ($order === null) {
                            throw new CheckoutException(409, 'Không thể khôi phục đơn hàng idempotency');
                        }
                        $this->pdo->commit();
                        return ['order' => $order, 'idempotent' => true];
                    }
                    $deleteKey = $this->pdo->prepare(
                        'DELETE FROM don_hang_idempotency
                         WHERE user_id = ? AND idempotency_key_hash = ?'
                    );
                    $deleteKey->execute([$userId, $keyHash]);
                }
            }

            $rows = $this->cartRows($userId, true, StockQuery::today($now));
            if ($rows === []) {
                throw new CheckoutException(422, 'Giỏ hàng đang trống', ['code' => 'CART_EMPTY']);
            }
            $this->lockCartProducts($rows);
            $rows = $this->cartRows($userId, true, StockQuery::today($now));

            $pricing = $this->priceRows($rows, $now, true);
            $area = null;
            if ($orderInput['hinh_thuc_nhan'] === 'GIAO_HANG') {
                $area = $this->deliveryArea((int) $orderInput['khu_vuc_id'], true);
                if ($area === false) {
                    throw new CheckoutException(422, 'Khu vực giao hàng không hợp lệ', [
                        'code' => 'DELIVERY_AREA_UNAVAILABLE',
                        'khu_vuc_id' => 'Không tìm thấy khu vực giao hàng',
                    ]);
                }
            }

            $shipping = $this->shippingQuote(
                $orderInput['hinh_thuc_nhan'],
                $orderInput['khu_vuc_id'],
                $pricing['tong_tien_hang']
            );
            if (!$shipping['giao_duoc']) {
                throw new CheckoutException(422, $shipping['ly_do'], [
                    'code' => 'DELIVERY_NOT_AVAILABLE',
                    'khu_vuc_id' => $orderInput['khu_vuc_id'],
                ]);
            }

            $total = $pricing['tong_tien_hang'] + $shipping['phi_ship_tam_tinh'];
            if (
                $orderInput['tong_tien_ky_vong'] !== null
                && $orderInput['tong_tien_ky_vong'] !== $total
            ) {
                throw new CheckoutException(
                    409,
                    'Tổng thanh toán đã thay đổi, vui lòng xác nhận lại',
                    ['code' => 'ORDER_TOTAL_CHANGED'],
                    ['tong_thanh_toan_moi' => $total]
                );
            }
            if (!$shipping['cho_phep_cod']) {
                throw new CheckoutException(422, 'COD chưa khả dụng cho đơn hàng này', [
                    'code' => 'PAYMENT_NOT_AVAILABLE',
                    'phuong_thuc_thanh_toan' => 'Đơn hàng chưa đủ điều kiện thanh toán COD',
                ]);
            }

            $orderCode = $this->newOrderCode($now);
            $address = $this->addressSnapshot($orderInput, $area);
            $methodForLegacyColumn = $orderInput['hinh_thuc_nhan'] === 'CLICK_COLLECT'
                ? 'CLICK_COLLECT'
                : 'COD';
            $insert = $this->pdo->prepare(
                'INSERT INTO don_hang (
                    ma_don, user_id, ten_nguoi_nhan, sdt_nguoi_nhan,
                    phuong_thuc_nhan, hinh_thuc_nhan, phuong_thuc_thanh_toan, trang_thai,
                    dia_chi_chi_tiet, tinh_snapshot, quan_huyen_snapshot, phuong_xa_snapshot,
                    khu_vuc_id, khoang_cach_km, gio_hen_lay, kieu_gio_giao,
                    tong_tien_hang, so_tien_duoc_giam, khuyen_mai_id,
                    phi_ship_tam_tinh, phi_van_chuyen, phi_ship_da_chot,
                    tong_thanh_toan, da_tru_kho, ghi_chu
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 0, ?)'
            );
            $insert->execute([
                $orderCode,
                $userId,
                $orderInput['ten_nguoi_nhan'],
                $orderInput['so_dien_thoai'],
                $methodForLegacyColumn,
                $orderInput['hinh_thuc_nhan'],
                $orderInput['phuong_thuc_thanh_toan'],
                'CHO_XU_LY',
                $address['dia_chi_chi_tiet'],
                $address['tinh'],
                $address['quan_huyen'],
                $address['phuong_xa'],
                $orderInput['hinh_thuc_nhan'] === 'GIAO_HANG' ? $orderInput['khu_vuc_id'] : null,
                $shipping['khoang_cach_km'],
                $orderInput['lich_hen'],
                $orderInput['kieu_gio_giao'],
                $pricing['tong_tien_hang'],
                $pricing['so_tien_duoc_giam'],
                $pricing['khuyen_mai_id'],
                $shipping['phi_ship_tam_tinh'],
                $shipping['phi_ship_tam_tinh'],
                $total,
                $orderInput['ghi_chu'],
            ]);
            $orderId = (int) $this->pdo->lastInsertId();

            $insertLine = $this->pdo->prepare(
                'INSERT INTO chi_tiet_don_hang (
                    don_hang_id, san_pham_id, ten_san_pham_luc_dat, don_vi_tinh_luc_dat,
                    so_luong, gia_goc, phan_tram_giam, gia_chot, thanh_tien
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($pricing['items'] as $item) {
                $insertLine->execute([
                    $orderId,
                    $item['san_pham_id'],
                    $item['ten'],
                    $item['don_vi_tinh'],
                    $item['so_luong'],
                    $item['gia_goc'],
                    $item['phan_tram_giam'],
                    $item['gia_ban_hieu_luc'],
                    $item['thanh_tien'],
                ]);
            }

            $history = $this->pdo->prepare(
                'INSERT INTO lich_su_don_hang
                 (don_hang_id, trang_thai_cu, trang_thai_moi, nguoi_dung_id, ghi_chu)
                 VALUES (?, NULL, ?, ?, ?)'
            );
            $history->execute([$orderId, 'CHO_XU_LY', $userId, 'Khách tạo đơn hàng']);

            if ($keyHash !== null) {
                $ttl = max(1, (int) ($this->business['orders']['idempotency_ttl_seconds'] ?? 600));
                $expiresAt = $now->modify('+' . $ttl . ' seconds')->format('Y-m-d H:i:s');
                $saveKey = $this->pdo->prepare(
                    'INSERT INTO don_hang_idempotency
                     (user_id, idempotency_key_hash, don_hang_id, het_han_luc)
                     VALUES (?, ?, ?, ?)'
                );
                $saveKey->execute([$userId, $keyHash, $orderId, $expiresAt]);
            }

            $deleteCart = $this->pdo->prepare('DELETE FROM gio_hang WHERE user_id = ?');
            $deleteCart->execute([$userId]);

            $order = $this->loadOrder($orderId, $userId);
            if ($order === null) {
                throw new CheckoutException(500, 'Không thể tạo đơn hàng');
            }
            $this->pdo->commit();
            return ['order' => $order, 'idempotent' => false];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function fulfillmentInput(array $input): array
    {
        $method = $input['hinh_thuc_nhan'] ?? null;
        if (!is_string($method) || !in_array($method, ['GIAO_HANG', 'CLICK_COLLECT'], true)) {
            throw new CheckoutException(422, 'Hình thức nhận hàng không hợp lệ', [
                'hinh_thuc_nhan' => 'Chọn GIAO_HANG hoặc CLICK_COLLECT',
            ]);
        }

        $areaId = null;
        if ($method === 'GIAO_HANG') {
            $areaId = $this->positiveInteger($input['khu_vuc_id'] ?? null);
            if ($areaId === null) {
                throw new CheckoutException(422, 'Khu vực giao hàng không hợp lệ', [
                    'khu_vuc_id' => 'khu_vuc_id phải là số nguyên dương',
                ]);
            }
        }
        $deliveryType = null;
        if ($method === 'GIAO_HANG') {
            $deliveryType = $input['kieu_gio_giao'] ?? 'CANG_SOM';
            if (
                !is_string($deliveryType)
                || !in_array($deliveryType, ['CANG_SOM', 'TRONG_NGAY_HOAC_NGAY_MAI'], true)
            ) {
                throw new CheckoutException(422, 'Kiểu giờ giao hàng không hợp lệ', [
                    'kieu_gio_giao' => 'Chọn CANG_SOM hoặc TRONG_NGAY_HOAC_NGAY_MAI',
                ]);
            }
        }
        return [
            'hinh_thuc_nhan' => $method,
            'khu_vuc_id' => $areaId,
            'kieu_gio_giao' => $deliveryType,
        ];
    }

    private function orderInput(array $input, DateTimeImmutable $now): array
    {
        $fulfillment = $this->fulfillmentInput($input);
        $errors = [];
        $name = $this->plainText($input['ten_nguoi_nhan'] ?? null);
        if ($name === null || mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors['ten_nguoi_nhan'] = 'Họ tên người nhận phải từ 2 đến 100 ký tự';
        }

        $phone = $input['so_dien_thoai'] ?? null;
        if (!is_string($phone) || !preg_match('/^0\d{9}$/', $phone)) {
            $errors['so_dien_thoai'] = 'Số điện thoại phải có đúng 10 chữ số và bắt đầu bằng 0';
        }

        $address = null;
        if ($fulfillment['hinh_thuc_nhan'] === 'GIAO_HANG') {
            $address = $this->plainText($input['dia_chi'] ?? null);
            if ($address === null || mb_strlen($address) < 3 || mb_strlen($address) > 255) {
                $errors['dia_chi'] = 'Địa chỉ giao hàng phải từ 3 đến 255 ký tự';
            }
        }

        $payment = $input['phuong_thuc_thanh_toan'] ?? null;
        if ($payment !== 'COD') {
            $errors['phuong_thuc_thanh_toan'] = 'Hiện chỉ hỗ trợ COD';
        }

        $note = $this->plainText($input['ghi_chu'] ?? null);
        if (isset($input['ghi_chu']) && $note === null) {
            $errors['ghi_chu'] = 'Ghi chú phải là chuỗi';
        } elseif ($note !== null && mb_strlen($note) > 500) {
            $errors['ghi_chu'] = 'Ghi chú không được vượt quá 500 ký tự';
        }

        $expectedTotal = null;
        if (array_key_exists('tong_tien_ky_vong', $input)) {
            $expectedTotal = $this->nonNegativeInteger($input['tong_tien_ky_vong']);
            if ($expectedTotal === null) {
                $errors['tong_tien_ky_vong'] = 'Tổng tiền kỳ vọng phải là số nguyên không âm';
            }
        }

        $appointment = null;
        if ($fulfillment['hinh_thuc_nhan'] === 'CLICK_COLLECT') {
            $appointment = $this->clickCollectAppointment($input['lich_hen'] ?? null, $now);
            if ($appointment instanceof CheckoutException) {
                $errors['lich_hen'] = $appointment->getMessage();
            }
        }

        if ($errors !== []) {
            throw new CheckoutException(422, 'Thông tin đặt hàng không hợp lệ', $errors);
        }

        return [
            ...$fulfillment,
            'ten_nguoi_nhan' => $name,
            'so_dien_thoai' => $phone,
            'dia_chi' => $address,
            'phuong_thuc_thanh_toan' => $payment,
            'ghi_chu' => $note,
            'lich_hen' => $appointment instanceof DateTimeImmutable
                ? $appointment->format('Y-m-d H:i:s')
                : null,
            'tong_tien_ky_vong' => $expectedTotal,
        ];
    }

    private function clickCollectAppointment(mixed $value, DateTimeImmutable $now): DateTimeImmutable|CheckoutException
    {
        if (!is_string($value) || $value === '') {
            return new CheckoutException(422, 'Lịch hẹn nhận hàng là bắt buộc');
        }
        $appointment = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $this->timezone);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $appointment === false
            || ($dateErrors !== false
                && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $appointment->format('Y-m-d\TH:i') !== $value
        ) {
            return new CheckoutException(422, 'Lịch hẹn phải có định dạng YYYY-MM-DDTHH:mm');
        }
        if ($appointment < $now) {
            return new CheckoutException(422, 'Lịch hẹn không được ở quá khứ');
        }

        $store = $this->business['store'] ?? [];
        $openDays = $store['open_iso_weekdays'] ?? [];
        if (!in_array((int) $appointment->format('N'), $openDays, true)) {
            return new CheckoutException(422, 'Cửa hàng không hoạt động vào ngày đã chọn');
        }
        $minuteOfDay = ((int) $appointment->format('H') * 60) + (int) $appointment->format('i');
        foreach (($store['click_collect_windows'] ?? []) as $window) {
            $start = $this->minuteOfDay($window['open'] ?? null);
            $end = $this->minuteOfDay($window['close'] ?? null);
            if ($start !== null && $end !== null && $minuteOfDay >= $start && $minuteOfDay < $end) {
                return $appointment;
            }
        }
        return new CheckoutException(422, 'Lịch hẹn nằm ngoài khung giờ nhận Click & Collect');
    }

    private function minuteOfDay(mixed $value): ?int
    {
        if (!is_string($value) || !preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value, $matches)) {
            return null;
        }
        return ((int) $matches[1] * 60) + (int) $matches[2];
    }

    private function cartRows(int $userId, bool $forUpdate = false, ?string $today = null): array
    {
        $sql = 'SELECT c.san_pham_id, c.so_luong, s.id, s.ten_san_pham, s.don_vi_tinh,
                       s.gia_ban, s.trang_thai AS san_pham_trang_thai,
                       d.trang_thai AS danh_muc_trang_thai
                FROM gio_hang c
                LEFT JOIN san_pham s ON s.id = c.san_pham_id
                LEFT JOIN danh_muc d ON d.id = s.danh_muc_id
                WHERE c.user_id = ?
                ORDER BY c.san_pham_id'
            . ($forUpdate ? $this->forUpdateClause() : '');
        $query = $this->pdo->prepare($sql);
        $query->execute([$userId]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $quantities = StockQuery::quantities(
            $this->pdo,
            array_column($rows, 'san_pham_id'),
            $today ?? StockQuery::today($this->timezone)
        );
        foreach ($rows as &$row) {
            $row['so_luong_ton'] = $row['id'] === null
                ? 0
                : ($quantities[(int) $row['san_pham_id']] ?? 0);
        }
        unset($row);
        return $rows;
    }

    private function priceRows(array $rows, DateTimeImmutable $now, bool $requireSellable): array
    {
        $items = [];
        $subtotal = 0;
        $discountTotal = 0;
        $effectiveTotal = 0;
        $promotionIds = [];
        $maxQuantity = max(1, (int) ($this->business['cart']['max_qty_per_line'] ?? 99));

        foreach ($rows as $row) {
            $productId = (int) $row['san_pham_id'];
            $quantity = (int) $row['so_luong'];
            $exists = $row['id'] !== null;
            $sellable = $exists
                && (int) $row['san_pham_trang_thai'] === 1
                && (int) $row['danh_muc_trang_thai'] === 1;
            $stock = $exists ? (int) $row['so_luong_ton'] : 0;
            $available = $sellable
                && $stock > 0
                && $quantity >= 1
                && $quantity <= $stock
                && $quantity <= $maxQuantity;
            if ($requireSellable && !$available) {
                $reason = !$sellable || $stock < 1
                    ? 'Sản phẩm đã ẩn, ngừng bán hoặc hết hàng'
                    : ($quantity > $stock ? 'Tồn kho hiện tại không đủ số lượng' : 'Số lượng vượt giới hạn mỗi dòng');
                throw new CheckoutException(422, $reason, [
                    'code' => 'PRODUCT_UNAVAILABLE',
                    'san_pham_id' => $productId,
                ]);
            }

            $price = $exists
                ? $this->promotionService->getEffectivePrice($row, $now)
                : ['gia_goc' => 0, 'phan_tram_giam' => 0, 'gia_ban_hieu_luc' => 0, 'nguon' => null, 'khuyen_mai_id' => null];
            $lineSubtotal = (int) $price['gia_goc'] * $quantity;
            $lineTotal = (int) $price['gia_ban_hieu_luc'] * $quantity;
            $subtotal += $lineSubtotal;
            $discountTotal += $lineSubtotal - $lineTotal;
            $effectiveTotal += $lineTotal;
            if (is_int($price['khuyen_mai_id'] ?? null)) {
                $promotionIds[] = $price['khuyen_mai_id'];
            }

            $items[] = [
                'san_pham_id' => $productId,
                'ten' => $row['ten_san_pham'],
                'don_vi_tinh' => $row['don_vi_tinh'],
                'so_luong' => $quantity,
                'gia_goc' => (int) $price['gia_goc'],
                'phan_tram_giam' => (int) $price['phan_tram_giam'],
                'gia_ban_hieu_luc' => (int) $price['gia_ban_hieu_luc'],
                'nhan_khuyen_mai' => $price['nguon'],
                'thanh_tien' => $lineTotal,
                'con_hang' => $available,
                'canh_bao' => $available ? null : 'Sản phẩm hiện không đủ điều kiện đặt hàng',
            ];
        }

        $promotionIds = array_values(array_unique($promotionIds));
        return [
            'items' => $items,
            'tam_tinh' => $subtotal,
            'so_tien_duoc_giam' => $discountTotal,
            'tong_tien_hang' => $effectiveTotal,
            'khuyen_mai_id' => count($promotionIds) === 1 ? $promotionIds[0] : null,
        ];
    }

    private function shippingQuote(string $method, ?int $areaId, int $subtotalAfterDiscount): array
    {
        if ($method === 'CLICK_COLLECT') {
            return [
                'phi_ship_tam_tinh' => 0,
                'mien_phi' => true,
                'ly_do' => 'Nhận hàng tại cửa hàng',
                'cho_phep_cod' => $subtotalAfterDiscount
                    >= (int) ($this->business['shipping']['cod_min_order'] ?? PHP_INT_MAX),
                'ly_do_khong_cod' => null,
                'khoang_cach_km' => null,
                'giao_duoc' => true,
            ];
        }
        if ($areaId === null) {
            return [
                'phi_ship_tam_tinh' => 0,
                'mien_phi' => false,
                'ly_do' => 'Cần chọn khu vực giao hàng',
                'cho_phep_cod' => false,
                'ly_do_khong_cod' => 'Cần chọn khu vực giao hàng',
                'khoang_cach_km' => null,
                'giao_duoc' => false,
            ];
        }
        return $this->shippingService->quote($areaId, $subtotalAfterDiscount);
    }

    private function deliveryArea(int $areaId, bool $forUpdate): array|false
    {
        $sql = 'SELECT id, tinh, quan_huyen, phuong_xa, khoang_cach_km, ho_tro
                FROM khu_vuc_giao_hang WHERE id = ? LIMIT 1'
            . ($forUpdate ? $this->forUpdateClause() : '');
        $query = $this->pdo->prepare($sql);
        $query->execute([$areaId]);
        return $query->fetch(PDO::FETCH_ASSOC);
    }

    private function addressSnapshot(array $orderInput, array|false|null $area): array
    {
        if ($orderInput['hinh_thuc_nhan'] === 'CLICK_COLLECT') {
            $store = $this->business['store'];
            return [
                'dia_chi_chi_tiet' => $store['address'],
                'tinh' => $store['province'] ?? null,
                'quan_huyen' => $store['district'] ?? null,
                'phuong_xa' => $store['ward'] ?? null,
            ];
        }
        return [
            'dia_chi_chi_tiet' => $orderInput['dia_chi'],
            'tinh' => $area['tinh'] ?? null,
            'quan_huyen' => $area['quan_huyen'] ?? null,
            'phuong_xa' => $area['phuong_xa'] ?? null,
        ];
    }

    private function consumeOrderRateLimit(int $userId, DateTimeImmutable $now): void
    {
        $config = $this->business['orders'] ?? [];
        $limit = max(1, (int) ($config['max_per_window'] ?? 5));
        $window = max(1, (int) ($config['rate_window_seconds'] ?? 600));
        $key = 'order:create:user:' . $userId;
        $nowValue = $now->format('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $insertIgnore = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                ? 'INSERT OR IGNORE'
                : 'INSERT IGNORE';
            $create = $this->pdo->prepare(
                $insertIgnore . ' INTO rate_limit (khoa, so_lan, bat_dau, khoa_den)
                 VALUES (?, 0, ?, NULL)'
            );
            $create->execute([$key, $nowValue]);

            $elapsedExpression = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                ? '(strftime(\'%s\', ?) - strftime(\'%s\', bat_dau))'
                : 'TIMESTAMPDIFF(SECOND, bat_dau, ?)';
            $query = $this->pdo->prepare(
                'SELECT so_lan, ' . $elapsedExpression . ' AS elapsed_seconds
                 FROM rate_limit WHERE khoa = ?' . $this->forUpdateClause()
            );
            $query->execute([$nowValue, $key]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                throw new CheckoutException(500, 'Không thể kiểm tra giới hạn đặt hàng');
            }

            $elapsed = (int) $row['elapsed_seconds'];
            $count = (int) $row['so_lan'];
            if ($elapsed < 0 || $elapsed >= $window) {
                $elapsed = 0;
                $count = 0;
                $reset = $this->pdo->prepare(
                    'UPDATE rate_limit SET so_lan = 0, bat_dau = ?, khoa_den = NULL WHERE khoa = ?'
                );
                $reset->execute([$nowValue, $key]);
            }
            if ($count >= $limit) {
                $this->pdo->commit();
                throw new CheckoutException(429, 'Đã đặt quá nhiều đơn, vui lòng thử lại sau', [
                    'retry_after' => max(1, $window - $elapsed),
                ]);
            }
            $increment = $this->pdo->prepare(
                'UPDATE rate_limit SET so_lan = so_lan + 1 WHERE khoa = ?'
            );
            $increment->execute([$key]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function findIdempotentOrder(
        int $userId,
        string $keyHash,
        DateTimeImmutable $now
    ): ?array {
        $query = $this->pdo->prepare(
            'SELECT don_hang_id, het_han_luc
             FROM don_hang_idempotency
             WHERE user_id = ? AND idempotency_key_hash = ?'
        );
        $query->execute([$userId, $keyHash]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (
            $row === false
            || (string) $row['het_han_luc'] <= $now->format('Y-m-d H:i:s')
        ) {
            return null;
        }
        $order = $this->loadOrder((int) $row['don_hang_id'], $userId);
        if ($order === null) {
            throw new CheckoutException(409, 'Không thể khôi phục đơn hàng idempotency');
        }
        return $order;
    }

    private function idempotencyKeyHash(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }
        $key = trim($key);
        if (!preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $key)) {
            throw new CheckoutException(422, 'Idempotency-Key không hợp lệ', [
                'Idempotency-Key' => 'Dùng 1-128 ký tự chữ, số, dấu chấm, gạch dưới, hai chấm hoặc gạch ngang',
            ]);
        }
        return hash('sha256', $key);
    }

    private function lockCartProducts(array $rows): void
    {
        $productIds = array_values(array_unique(array_map(
            static fn(array $row): int => (int) $row['san_pham_id'],
            $rows
        )));
        sort($productIds, SORT_NUMERIC);
        $query = $this->pdo->prepare(
            'SELECT id, danh_muc_id FROM san_pham WHERE id = ?' . $this->forUpdateClause()
        );
        $categoryIds = [];
        foreach ($productIds as $productId) {
            $query->execute([$productId]);
            $product = $query->fetch(PDO::FETCH_ASSOC);
            if ($product !== false) {
                $categoryIds[] = (int) $product['danh_muc_id'];
            }
        }
        $categoryIds = array_values(array_unique($categoryIds));
        sort($categoryIds, SORT_NUMERIC);
        $categoryLock = $this->pdo->prepare(
            'SELECT id FROM danh_muc WHERE id = ?' . $this->forUpdateClause()
        );
        foreach ($categoryIds as $categoryId) {
            $categoryLock->execute([$categoryId]);
            $categoryLock->fetchColumn();
        }
    }

    private function forUpdateClause(): string
    {
        return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? ''
            : ' FOR UPDATE';
    }

    private function newOrderCode(DateTimeImmutable $now): string
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $code = 'MS' . $now->format('ymd') . strtoupper(bin2hex(random_bytes(6)));
            $query = $this->pdo->prepare('SELECT id FROM don_hang WHERE ma_don = ? LIMIT 1');
            $query->execute([$code]);
            if ($query->fetchColumn() === false) {
                return $code;
            }
        }
        throw new CheckoutException(500, 'Không thể tạo mã đơn hàng');
    }

    private function loadOrder(int $orderId, int $userId): ?array
    {
        $query = $this->pdo->prepare(
            'SELECT id, ma_don, hinh_thuc_nhan,
                    CASE WHEN hinh_thuc_nhan = \'GIAO_HANG\'
                         THEN COALESCE(kieu_gio_giao, \'CANG_SOM\')
                         ELSE NULL END AS kieu_gio_giao,
                    gio_giao_du_kien_tu, gio_giao_du_kien_den, ghi_chu_giao,
                    phuong_thuc_thanh_toan, trang_thai,
                    ten_nguoi_nhan, sdt_nguoi_nhan, dia_chi_chi_tiet,
                    tinh_snapshot, quan_huyen_snapshot, phuong_xa_snapshot,
                    khu_vuc_id, khoang_cach_km, gio_hen_lay,
                    tong_tien_hang, so_tien_duoc_giam, phi_ship_tam_tinh, tong_thanh_toan,
                    ghi_chu, ngay_tao
             FROM don_hang WHERE id = ? AND user_id = ? LIMIT 1'
        );
        $query->execute([$orderId, $userId]);
        $order = $query->fetch(PDO::FETCH_ASSOC);
        if ($order === false) {
            return null;
        }

        $lines = $this->pdo->prepare(
            'SELECT san_pham_id, ten_san_pham_luc_dat, don_vi_tinh_luc_dat,
                    so_luong, gia_goc, phan_tram_giam, gia_chot, thanh_tien
             FROM chi_tiet_don_hang
             WHERE don_hang_id = ?
             ORDER BY id'
        );
        $lines->execute([$orderId]);
        $items = array_map(
            static fn(array $line): array => [
                'san_pham_id' => (int) $line['san_pham_id'],
                'ten' => $line['ten_san_pham_luc_dat'],
                'don_vi_tinh' => $line['don_vi_tinh_luc_dat'],
                'so_luong' => (int) $line['so_luong'],
                'gia_goc' => (int) $line['gia_goc'],
                'phan_tram_giam' => (int) $line['phan_tram_giam'],
                'gia_ban_hieu_luc' => (int) $line['gia_chot'],
                'thanh_tien' => (int) $line['thanh_tien'],
            ],
            $lines->fetchAll(PDO::FETCH_ASSOC)
        );

        return [
            'id' => (int) $order['id'],
            'ma_don' => $order['ma_don'],
            'hinh_thuc_nhan' => $order['hinh_thuc_nhan'],
            'kieu_gio_giao' => $order['kieu_gio_giao'],
            'gio_giao_du_kien_tu' => $order['gio_giao_du_kien_tu'],
            'gio_giao_du_kien_den' => $order['gio_giao_du_kien_den'],
            'ghi_chu_giao' => $order['ghi_chu_giao'],
            'phuong_thuc_thanh_toan' => $order['phuong_thuc_thanh_toan'],
            'trang_thai' => $order['trang_thai'],
            'ten_nguoi_nhan' => $order['ten_nguoi_nhan'],
            'so_dien_thoai' => $order['sdt_nguoi_nhan'],
            'dia_chi' => [
                'chi_tiet' => $order['dia_chi_chi_tiet'],
                'tinh' => $order['tinh_snapshot'],
                'quan_huyen' => $order['quan_huyen_snapshot'],
                'phuong_xa' => $order['phuong_xa_snapshot'],
                'khu_vuc_id' => $order['khu_vuc_id'] === null ? null : (int) $order['khu_vuc_id'],
                'khoang_cach_km' => $order['khoang_cach_km'] === null
                    ? null
                    : (float) $order['khoang_cach_km'],
            ],
            'lich_hen' => $order['gio_hen_lay'],
            'ghi_chu' => $order['ghi_chu'],
            'items' => $items,
            'summary' => [
                'tong_tien_hang' => (int) $order['tong_tien_hang'],
                'so_tien_duoc_giam' => (int) $order['so_tien_duoc_giam'],
                'phi_ship_tam_tinh' => (int) $order['phi_ship_tam_tinh'],
                'tong_thanh_toan' => (int) $order['tong_thanh_toan'],
            ],
            'ngay_tao' => $order['ngay_tao'],
        ];
    }

    private function plainText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            return null;
        }
        return trim(strip_tags($value));
    }

    private function positiveInteger(mixed $value): ?int
    {
        $integer = $this->nonNegativeInteger($value);
        return $integer !== null && $integer > 0 ? $integer : null;
    }

    private function nonNegativeInteger(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $value = (string) $value;
        if ($value === '' || !ctype_digit($value)) {
            return null;
        }
        $number = filter_var($value, FILTER_VALIDATE_INT);
        return is_int($number) && $number >= 0 ? $number : null;
    }
}

final class CheckoutException extends \RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        string $message,
        public readonly array $errors = [],
        public readonly ?array $data = null
    ) {
        parent::__construct($message);
    }
}
