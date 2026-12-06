<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Logger;
use PDO;
use RuntimeException;
use Throwable;

final class OrderAdminException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        string $message,
        public readonly array $errors = []
    ) {
        parent::__construct($message);
    }
}

final class OrderAdminService
{
    private const STATUSES = ['CHO_XU_LY', 'DANG_GIAO', 'CHO_LAY_HANG', 'THANH_CONG', 'DA_HUY'];

    public function __construct(
        private PDO $pdo,
        private array $business = [],
        private DateTimeZone $timezone = new DateTimeZone('Asia/Ho_Chi_Minh')
    ) {
    }

    public function index(array $filters): array
    {
        $page = $this->positiveInteger($filters['page'] ?? 1);
        $perPage = $this->positiveInteger($filters['per_page'] ?? 20);
        $errors = [];
        if ($page === null) {
            $errors['page'] = 'page phải là số nguyên dương';
        }
        if ($perPage === null || $perPage > 50) {
            $errors['per_page'] = 'per_page phải từ 1 đến 50';
        }

        $where = [];
        $params = [];
        $status = $filters['trang_thai'] ?? null;
        if ($status !== null && $status !== '') {
            if (!is_string($status) || !in_array($status, self::STATUSES, true)) {
                $errors['trang_thai'] = 'Trạng thái đơn hàng không hợp lệ';
            } else {
                $where[] = 'd.trang_thai = ?';
                $params[] = $status;
            }
        }

        $receivingMethod = $filters['hinh_thuc_nhan'] ?? null;
        if ($receivingMethod !== null && $receivingMethod !== '') {
            if (!is_string($receivingMethod) || !in_array($receivingMethod, ['GIAO_HANG', 'CLICK_COLLECT'], true)) {
                $errors['hinh_thuc_nhan'] = 'Hình thức nhận không hợp lệ';
            } else {
                $where[] = 'd.hinh_thuc_nhan = ?';
                $params[] = $receivingMethod;
            }
        }

        foreach (['tu_ngay' => 'from', 'den_ngay' => 'to'] as $field => $direction) {
            $value = $filters[$field] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if (!is_string($value) || !$this->isDate($value)) {
                $errors[$field] = $field . ' phải đúng định dạng YYYY-MM-DD';
                continue;
            }
            if ($direction === 'from') {
                $where[] = 'd.ngay_tao >= ?';
                $params[] = $value;
            } else {
                $nextDay = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->timezone)
                    ->modify('+1 day')
                    ->format('Y-m-d');
                $where[] = 'd.ngay_tao < ?';
                $params[] = $nextDay;
            }
        }
        if (isset($filters['tu_ngay'], $filters['den_ngay'])
            && is_string($filters['tu_ngay'])
            && is_string($filters['den_ngay'])
            && $this->isDate($filters['tu_ngay'])
            && $this->isDate($filters['den_ngay'])
            && $filters['tu_ngay'] > $filters['den_ngay']) {
            $errors['tu_ngay'] = 'tu_ngay không được sau den_ngay';
        }

        $search = $filters['q'] ?? null;
        if ($search !== null && $search !== '') {
            if (!is_string($search) || mb_strlen($search, 'UTF-8') > 100) {
                $errors['q'] = 'Từ khóa tối đa 100 ký tự';
            } else {
                $where[] = '(d.ma_don LIKE ? OR d.ten_nguoi_nhan LIKE ? OR d.sdt_nguoi_nhan LIKE ? OR u.ho_ten LIKE ? OR u.so_dien_thoai LIKE ?)';
                $term = '%' . trim($search) . '%';
                array_push($params, $term, $term, $term, $term, $term);
            }
        }
        if ($errors !== []) {
            throw new OrderAdminException(422, 'Tham số lọc đơn hàng không hợp lệ', $errors);
        }

        $condition = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $count = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM don_hang d
             JOIN nguoi_dung u ON u.id = d.user_id' . $condition
        );
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $limit = (int) $perPage;
        $offset = ((int) $page - 1) * $limit;
        $query = $this->pdo->prepare(
            'SELECT d.id, d.ma_don, d.user_id, u.ho_ten AS ten_khach_hang,
                    u.so_dien_thoai AS sdt_khach_hang, d.ten_nguoi_nhan,
                    d.sdt_nguoi_nhan, d.hinh_thuc_nhan, d.trang_thai,
                    d.tong_tien_hang, d.so_tien_duoc_giam, d.phi_van_chuyen,
                    d.tong_thanh_toan, d.ngay_tao, d.gio_hen_lay,
                    CASE WHEN d.hinh_thuc_nhan = \'GIAO_HANG\'
                         THEN COALESCE(d.kieu_gio_giao, \'CANG_SOM\')
                         ELSE NULL END AS kieu_gio_giao,
                    d.gio_giao_du_kien_tu, d.gio_giao_du_kien_den, d.ghi_chu_giao
             FROM don_hang d
             JOIN nguoi_dung u ON u.id = d.user_id' . $condition . '
             ORDER BY d.ngay_tao DESC, d.id DESC
             LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $query->execute($params);
        return [
            'orders' => array_map([$this, 'castOrderListRow'], $query->fetchAll(PDO::FETCH_ASSOC)),
            'pagination' => [
                'page' => (int) $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => (int) ceil($total / $limit),
            ],
        ];
    }

    public function show(int $orderId): array
    {
        $query = $this->pdo->prepare(
            'SELECT d.*, u.ho_ten AS ten_khach_hang, u.so_dien_thoai AS sdt_khach_hang,
                    u.email AS email_khach_hang, p.ho_ten AS ten_nguoi_xu_ly
             FROM don_hang d
             JOIN nguoi_dung u ON u.id = d.user_id
             LEFT JOIN nguoi_dung p ON p.id = d.nguoi_xu_ly_id
             WHERE d.id = ?
             LIMIT 1'
        );
        $query->execute([$orderId]);
        $order = $query->fetch(PDO::FETCH_ASSOC);
        if ($order === false) {
            throw new OrderAdminException(404, 'Không tìm thấy đơn hàng', ['code' => 'ORDER_NOT_FOUND']);
        }

        $linesQuery = $this->pdo->prepare(
            'SELECT id, san_pham_id, ten_san_pham_luc_dat, don_vi_tinh_luc_dat,
                    so_luong, gia_goc, phan_tram_giam, gia_chot,
                    COALESCE(thanh_tien, so_luong * gia_chot) AS thanh_tien
             FROM chi_tiet_don_hang
             WHERE don_hang_id = ?
             ORDER BY id'
        );
        $linesQuery->execute([$orderId]);

        $historyQuery = $this->pdo->prepare(
            'SELECT h.trang_thai_cu, h.trang_thai_moi, h.nguoi_dung_id,
                    u.ho_ten AS nguoi_thuc_hien, h.ghi_chu, h.ngay_tao
             FROM lich_su_don_hang h
             LEFT JOIN nguoi_dung u ON u.id = h.nguoi_dung_id
             WHERE h.don_hang_id = ?
             ORDER BY h.id'
        );
        $historyQuery->execute([$orderId]);

        $allocationQuery = $this->pdo->prepare(
            'SELECT a.chi_tiet_don_hang_id, a.lo_hang_id, a.so_luong_tru, a.ngay_tao,
                    b.san_pham_id, b.ngay_san_xuat, b.han_su_dung
             FROM don_hang_lo_hang a
             JOIN lo_hang b ON b.id = a.lo_hang_id
             WHERE a.don_hang_id = ?
             ORDER BY a.chi_tiet_don_hang_id, b.han_su_dung, b.id'
        );
        $allocationQuery->execute([$orderId]);
        $allocations = array_map(static fn(array $row): array => [
            'chi_tiet_don_hang_id' => (int) $row['chi_tiet_don_hang_id'],
            'san_pham_id' => (int) $row['san_pham_id'],
            'lo_hang_id' => (int) $row['lo_hang_id'],
            'ngay_san_xuat' => $row['ngay_san_xuat'],
            'han_su_dung' => $row['han_su_dung'],
            'so_luong_tru' => (int) $row['so_luong_tru'],
            'ngay_tao' => $row['ngay_tao'],
        ], $allocationQuery->fetchAll(PDO::FETCH_ASSOC));

        $address = $order['hinh_thuc_nhan'] === 'CLICK_COLLECT'
            ? ['loai' => 'CUA_HANG', 'dia_chi' => $this->business['store']['address'] ?? null]
            : [
                'loai' => 'GIAO_HANG',
                'chi_tiet' => $order['dia_chi_chi_tiet'],
                'tinh' => $order['tinh_snapshot'],
                'quan_huyen' => $order['quan_huyen_snapshot'],
                'phuong_xa' => $order['phuong_xa_snapshot'],
            ];
        return [
            'order' => [
                'id' => (int) $order['id'],
                'ma_don' => $order['ma_don'],
                'trang_thai' => $order['trang_thai'],
                'hinh_thuc_nhan' => $order['hinh_thuc_nhan'],
                'khach_hang' => [
                    'user_id' => (int) $order['user_id'],
                    'ho_ten' => $order['ten_khach_hang'],
                    'so_dien_thoai' => $order['sdt_khach_hang'],
                    'email' => $order['email_khach_hang'],
                ],
                'nguoi_nhan' => [
                    'ho_ten' => $order['ten_nguoi_nhan'],
                    'so_dien_thoai' => $order['sdt_nguoi_nhan'],
                ],
                'dia_chi_nhan' => $address,
                'gio_hen_lay' => $order['gio_hen_lay'],
                'kieu_gio_giao' => $order['hinh_thuc_nhan'] === 'GIAO_HANG'
                    ? ($order['kieu_gio_giao'] ?? 'CANG_SOM')
                    : null,
                'gio_giao_du_kien_tu' => $order['gio_giao_du_kien_tu'],
                'gio_giao_du_kien_den' => $order['gio_giao_du_kien_den'],
                'ghi_chu_giao' => $order['ghi_chu_giao'],
                'thoi_gian_giao_du_kien' => $order['thoi_gian_giao_du_kien'],
                'items' => array_map(static fn(array $row): array => [
                    'chi_tiet_don_hang_id' => (int) $row['id'],
                    'san_pham_id' => (int) $row['san_pham_id'],
                    'ten_san_pham' => $row['ten_san_pham_luc_dat'],
                    'don_vi_tinh' => $row['don_vi_tinh_luc_dat'],
                    'so_luong' => (int) $row['so_luong'],
                    'gia_goc' => (int) $row['gia_goc'],
                    'phan_tram_giam' => (int) $row['phan_tram_giam'],
                    'gia_chot' => (int) $row['gia_chot'],
                    'thanh_tien' => (int) $row['thanh_tien'],
                ], $linesQuery->fetchAll(PDO::FETCH_ASSOC)),
                'tong_tien_hang' => (int) $order['tong_tien_hang'],
                'so_tien_duoc_giam' => (int) $order['so_tien_duoc_giam'],
                'phi_ship_tam_tinh' => (int) $order['phi_ship_tam_tinh'],
                'phi_van_chuyen' => (int) $order['phi_van_chuyen'],
                'tong_thanh_toan' => (int) $order['tong_thanh_toan'],
                'phuong_thuc_thanh_toan' => $order['phuong_thuc_thanh_toan'],
                'ghi_chu' => $order['ghi_chu'],
                'ly_do_huy' => $order['ly_do_huy'],
                'da_tru_kho' => (bool) $order['da_tru_kho'],
                'ngay_xac_nhan' => $order['ngay_xac_nhan'],
                'ngay_hoan_thanh' => $order['ngay_hoan_thanh'],
                'ngay_huy' => $order['ngay_huy'],
                'nguoi_xu_ly_id' => $order['nguoi_xu_ly_id'] === null ? null : (int) $order['nguoi_xu_ly_id'],
                'nguoi_xu_ly' => $order['ten_nguoi_xu_ly'],
                'ngay_tao' => $order['ngay_tao'],
                'lich_su' => $historyQuery->fetchAll(PDO::FETCH_ASSOC),
                'lo_hang_da_tru' => $allocations,
            ],
        ];
    }

    public function summary(): array
    {
        $query = $this->pdo->query(
            'SELECT trang_thai, COUNT(*) AS so_don
             FROM don_hang
             GROUP BY trang_thai'
        );
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[(string) $row['trang_thai']] = (int) $row['so_don'];
        }
        $completed = $this->pdo->prepare(
            'SELECT COALESCE(SUM(tong_thanh_toan), 0)
             FROM don_hang
             WHERE trang_thai = \'THANH_CONG\'
               AND ngay_hoan_thanh >= ? AND ngay_hoan_thanh < ?'
        );
        $now = new DateTimeImmutable('now', $this->timezone);
        $start = $now->setTime(0, 0)->format('Y-m-d H:i:s');
        $end = $now->setTime(0, 0)->modify('+1 day')->format('Y-m-d H:i:s');
        $completed->execute([$start, $end]);
        return [
            'so_don_theo_trang_thai' => $counts,
            'tong_tien_don_hoan_tat_trong_ngay' => (int) $completed->fetchColumn(),
        ];
    }

    public function confirm(
        int $orderId,
        int $adminId,
        array $deliveryWindow = [],
        ?DateTimeImmutable $now = null
    ): array
    {
        $now = ($now ?? new DateTimeImmutable('now', $this->timezone))
            ->setTimezone($this->timezone);
        $this->pdo->beginTransaction();
        try {
            $order = $this->lockOrder($orderId);
            if ($order === null) {
                throw new OrderAdminException(404, 'Không tìm thấy đơn hàng', ['code' => 'ORDER_NOT_FOUND']);
            }
            if ($order['trang_thai'] !== 'CHO_XU_LY') {
                throw $this->invalidTransition((string) $order['trang_thai']);
            }
            $window = $order['hinh_thuc_nhan'] === 'GIAO_HANG'
                ? $this->validatedDeliveryWindow($deliveryWindow, $now)
                : null;

            $lines = $this->loadLines($orderId);
            if ($lines === []) {
                throw new OrderAdminException(409, 'Đơn hàng không có dòng sản phẩm hợp lệ', [
                    'code' => 'INSUFFICIENT_STOCK',
                    'san_pham_thieu' => [],
                ]);
            }
            $quantities = [];
            foreach ($lines as $line) {
                $productId = (int) $line['san_pham_id'];
                $quantities[$productId] = ($quantities[$productId] ?? 0) + (int) $line['so_luong'];
            }
            ksort($quantities, SORT_NUMERIC);
            $products = $this->lockProducts(array_keys($quantities));

            $allocations = [];
            $shortages = [];
            foreach ($quantities as $productId => $needed) {
                $product = $products[$productId] ?? null;
                if ($product === null) {
                    $shortages[] = ['san_pham_id' => $productId, 'ten_san_pham' => 'Sản phẩm không tồn tại', 'can' => $needed, 'con' => 0];
                    continue;
                }
                $batches = $this->lockAvailableBatches($productId);
                $availableBatches = array_sum(array_map(
                    static fn(array $batch): int => (int) $batch['so_luong_con'],
                    $batches
                ));
                $available = $availableBatches;
                if ($available < $needed) {
                    $shortages[] = [
                        'san_pham_id' => $productId,
                        'ten_san_pham' => $product['ten_san_pham'],
                        'can' => $needed,
                        'con' => $available,
                    ];
                    continue;
                }

                $remaining = $needed;
                $productAllocations = [];
                foreach ($batches as $batch) {
                    if ($remaining === 0) {
                        break;
                    }
                    $quantity = min($remaining, (int) $batch['so_luong_con']);
                    if ($quantity > 0) {
                        $productAllocations[] = [
                            'product_id' => $productId,
                            'line_id' => null,
                            'batch_id' => (int) $batch['id'],
                            'quantity' => $quantity,
                        ];
                        $remaining -= $quantity;
                    }
                }
                $allocations[$productId] = $productAllocations;
            }
            if ($shortages !== []) {
                throw new OrderAdminException(409, 'Không đủ tồn kho để xác nhận đơn hàng', [
                    'code' => 'INSUFFICIENT_STOCK',
                    'san_pham_thieu' => $shortages,
                ]);
            }

            $batchUpdate = $this->pdo->prepare(
                'UPDATE lo_hang SET so_luong_con = so_luong_con - ?
                 WHERE id = ? AND so_luong_con >= ?'
            );
            $linkInsert = $this->pdo->prepare(
                'INSERT INTO don_hang_lo_hang
                    (don_hang_id, chi_tiet_don_hang_id, lo_hang_id, so_luong_tru)
                 VALUES (?, ?, ?, ?)'
            );
            foreach ($lines as $line) {
                $productId = (int) $line['san_pham_id'];
                $remaining = (int) $line['so_luong'];
                foreach ($allocations[$productId] as &$allocation) {
                    if ($remaining === 0) {
                        break;
                    }
                    $quantity = min($remaining, (int) $allocation['quantity']);
                    if ($quantity === 0) {
                        continue;
                    }
                    $batchUpdate->execute([$quantity, $allocation['batch_id'], $quantity]);
                    if ($batchUpdate->rowCount() !== 1) {
                        throw new RuntimeException('ORDER_BATCH_UPDATE_FAILED');
                    }
                    $linkInsert->execute([$orderId, (int) $line['id'], $allocation['batch_id'], $quantity]);
                    $allocation['quantity'] -= $quantity;
                    $remaining -= $quantity;
                }
                unset($allocation);
                if ($remaining !== 0) {
                    throw new RuntimeException('ORDER_BATCH_ALLOCATION_FAILED');
                }
            }

            $historyStock = $this->pdo->prepare(
                'INSERT INTO lich_su_kho
                    (san_pham_id, loai_giao_dich, so_luong_thay_doi, ton_sau_giao_dich,
                     tham_chieu_loai, tham_chieu_id, nguoi_thuc_hien_id, ghi_chu)
                 VALUES (?, \'BAN_HANG\', ?, ?, \'DON_HANG\', ?, ?, ?)'
            );
            $stocksAfter = StockQuery::quantities(
                $this->pdo,
                array_keys($quantities),
                StockQuery::today($this->timezone)
            );
            $productUpdate = $this->pdo->prepare(
                'UPDATE san_pham SET so_luong_ton = ? WHERE id = ?'
            );
            foreach ($quantities as $productId => $quantity) {
                $productUpdate->execute([$stocksAfter[$productId], $productId]);
                $historyStock->execute([
                    $productId,
                    -$quantity,
                    $stocksAfter[$productId],
                    $orderId,
                    $adminId,
                    'Xuất kho xác nhận đơn ' . $order['ma_don'],
                ]);
            }

            $newStatus = $order['hinh_thuc_nhan'] === 'CLICK_COLLECT' ? 'CHO_LAY_HANG' : 'DANG_GIAO';
            $update = $this->pdo->prepare(
                'UPDATE don_hang
                 SET trang_thai = ?, da_tru_kho = 1, ngay_xac_nhan = CURRENT_TIMESTAMP,
                     nguoi_xu_ly_id = ?, gio_giao_du_kien_tu = ?,
                     gio_giao_du_kien_den = ?, ghi_chu_giao = ?
                 WHERE id = ? AND trang_thai = \'CHO_XU_LY\' AND da_tru_kho = 0'
            );
            $update->execute([
                $newStatus,
                $adminId,
                $window['from'] ?? null,
                $window['to'] ?? null,
                $window['note'] ?? null,
                $orderId,
            ]);
            if ($update->rowCount() !== 1) {
                throw $this->invalidTransition((string) $order['trang_thai']);
            }
            $historyNote = $window === null
                ? 'Admin xác nhận đơn hàng'
                : $this->deliveryWindowHistoryNote('Admin xác nhận đơn hàng', $window);
            $this->insertStatusHistory($orderId, 'CHO_XU_LY', $newStatus, $adminId, $historyNote);
            $this->pdo->commit();
            return [
                'id' => $orderId,
                'ma_don' => $order['ma_don'],
                'trang_thai' => $newStatus,
                'da_tru_kho' => true,
                'gio_giao_du_kien_tu' => $window['from'] ?? null,
                'gio_giao_du_kien_den' => $window['to'] ?? null,
                'ghi_chu_giao' => $window['note'] ?? null,
            ];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function updateDeliveryWindow(
        int $orderId,
        int $adminId,
        array $input,
        ?DateTimeImmutable $now = null
    ): array {
        $now = ($now ?? new DateTimeImmutable('now', $this->timezone))
            ->setTimezone($this->timezone);
        $this->pdo->beginTransaction();
        try {
            $order = $this->lockOrder($orderId);
            if ($order === null) {
                throw new OrderAdminException(404, 'Không tìm thấy đơn hàng', ['code' => 'ORDER_NOT_FOUND']);
            }
            if (
                $order['hinh_thuc_nhan'] !== 'GIAO_HANG'
                || !in_array($order['trang_thai'], ['DANG_GIAO'], true)
                || (int) $order['da_tru_kho'] !== 1
            ) {
                throw $this->invalidTransition((string) $order['trang_thai']);
            }
            $window = $this->validatedDeliveryWindow($input, $now);
            $update = $this->pdo->prepare(
                'UPDATE don_hang
                 SET gio_giao_du_kien_tu = ?, gio_giao_du_kien_den = ?, ghi_chu_giao = ?
                 WHERE id = ? AND trang_thai = \'DANG_GIAO\' AND da_tru_kho = 1'
            );
            $update->execute([$window['from'], $window['to'], $window['note'], $orderId]);
            if ($update->rowCount() !== 1) {
                throw $this->invalidTransition((string) $order['trang_thai']);
            }
            $this->insertStatusHistory(
                $orderId,
                'DANG_GIAO',
                'DANG_GIAO',
                $adminId,
                $this->deliveryWindowHistoryNote('Admin cập nhật khung giờ giao', $window)
            );
            $this->pdo->commit();
            return [
                'id' => $orderId,
                'ma_don' => $order['ma_don'],
                'trang_thai' => $order['trang_thai'],
                'gio_giao_du_kien_tu' => $window['from'],
                'gio_giao_du_kien_den' => $window['to'],
                'ghi_chu_giao' => $window['note'],
            ];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function validatedDeliveryWindow(array $input, DateTimeImmutable $now): array
    {
        $rawFrom = $input['gio_giao_du_kien_tu'] ?? null;
        $rawTo = $input['gio_giao_du_kien_den'] ?? null;
        if (!is_string($rawFrom) || $rawFrom === '' || !is_string($rawTo) || $rawTo === '') {
            throw new OrderAdminException(422, 'Cần chọn khung giờ giao dự kiến', [
                'code' => 'DELIVERY_WINDOW_REQUIRED',
                'gio_giao_du_kien_tu' => 'Bắt buộc chọn giờ bắt đầu',
                'gio_giao_du_kien_den' => 'Bắt buộc chọn giờ kết thúc',
            ]);
        }
        $from = $this->parseDeliveryDateTime($rawFrom);
        $to = $this->parseDeliveryDateTime($rawTo);
        $rawNote = $input['ghi_chu_giao'] ?? null;
        $note = null;
        if ($rawNote !== null) {
            if (!is_string($rawNote)) {
                throw $this->invalidDeliveryWindow(['ghi_chu_giao' => 'Ghi chú giao phải là chuỗi']);
            }
            $note = trim(strip_tags($rawNote));
            if (mb_strlen($note, 'UTF-8') > 255) {
                throw $this->invalidDeliveryWindow(['ghi_chu_giao' => 'Ghi chú giao tối đa 255 ký tự']);
            }
            if ($note === '') {
                $note = null;
            }
        }
        if ($from === null || $to === null) {
            throw $this->invalidDeliveryWindow([
                'gio_giao_du_kien_tu' => 'Dùng định dạng YYYY-MM-DDTHH:mm theo giờ Việt Nam',
                'gio_giao_du_kien_den' => 'Dùng định dạng YYYY-MM-DDTHH:mm theo giờ Việt Nam',
            ]);
        }

        $config = $this->business['delivery_window'] ?? [];
        $tolerance = max(0, (int) ($config['start_past_tolerance_seconds'] ?? 0));
        $maxHours = max(1, (int) ($config['max_duration_hours'] ?? 3));
        $daysAhead = max(0, (int) ($config['days_ahead'] ?? 1));
        $firstAllowedDate = $now->format('Y-m-d');
        $lastAllowedDate = $now->modify('+' . $daysAhead . ' days')->format('Y-m-d');
        $duration = $to->getTimestamp() - $from->getTimestamp();
        $sameAllowedDay = $from->format('Y-m-d') === $to->format('Y-m-d')
            && in_array($from->format('Y-m-d'), [$firstAllowedDate, $lastAllowedDate], true);
        if (
            $from < $now->modify('-' . $tolerance . ' seconds')
            || $to <= $from
            || $duration > $maxHours * 3600
            || !$sameAllowedDay
            || !$this->deliveryWindowWithinBusinessHours($from, $to)
        ) {
            throw $this->invalidDeliveryWindow();
        }

        return [
            'from' => $from->format('Y-m-d H:i:s'),
            'to' => $to->format('Y-m-d H:i:s'),
            'note' => $note,
        ];
    }

    private function parseDeliveryDateTime(string $value): ?DateTimeImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $this->timezone);
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d\TH:i') !== $value
        ) {
            return null;
        }
        return $date;
    }

    private function deliveryWindowWithinBusinessHours(DateTimeImmutable $from, DateTimeImmutable $to): bool
    {
        $minuteFrom = ((int) $from->format('H') * 60) + (int) $from->format('i');
        $minuteTo = ((int) $to->format('H') * 60) + (int) $to->format('i');
        foreach (($this->business['store']['click_collect_windows'] ?? []) as $window) {
            $open = $this->minuteOfDay($window['open'] ?? null);
            $close = $this->minuteOfDay($window['close'] ?? null);
            if ($open !== null && $close !== null && $minuteFrom >= $open && $minuteTo <= $close) {
                return true;
            }
        }
        return false;
    }

    private function minuteOfDay(mixed $value): ?int
    {
        if (!is_string($value) || preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value, $matches) !== 1) {
            return null;
        }
        return ((int) $matches[1] * 60) + (int) $matches[2];
    }

    private function invalidDeliveryWindow(array $fields = []): OrderAdminException
    {
        return new OrderAdminException(422, 'Khung giờ giao dự kiến không hợp lệ', [
            'code' => 'INVALID_DELIVERY_WINDOW',
            ...$fields,
        ]);
    }

    private function deliveryWindowHistoryNote(string $prefix, array $window): string
    {
        $note = $prefix . ': ' . $window['from'] . ' – ' . $window['to'];
        if ($window['note'] !== null) {
            $note .= ' (' . $window['note'] . ')';
        }
        return mb_substr($note, 0, 255);
    }

    public function complete(int $orderId, int $adminId): array
    {
        $this->pdo->beginTransaction();
        try {
            $order = $this->lockOrder($orderId);
            if ($order === null) {
                throw new OrderAdminException(404, 'Không tìm thấy đơn hàng', ['code' => 'ORDER_NOT_FOUND']);
            }
            if (
                !in_array($order['trang_thai'], ['DANG_GIAO', 'CHO_LAY_HANG'], true)
                || (int) $order['da_tru_kho'] !== 1
            ) {
                throw $this->invalidTransition((string) $order['trang_thai']);
            }
            $update = $this->pdo->prepare(
                'UPDATE don_hang
                 SET trang_thai = \'THANH_CONG\', ngay_hoan_thanh = CURRENT_TIMESTAMP,
                     nguoi_xu_ly_id = ?
                 WHERE id = ? AND trang_thai = ?'
            );
            $update->execute([$adminId, $orderId, $order['trang_thai']]);
            if ($update->rowCount() !== 1) {
                throw $this->invalidTransition((string) $order['trang_thai']);
            }
            $this->insertStatusHistory($orderId, (string) $order['trang_thai'], 'THANH_CONG', $adminId, 'Admin hoàn tất đơn hàng');
            $this->pdo->commit();
            return ['id' => $orderId, 'ma_don' => $order['ma_don'], 'trang_thai' => 'THANH_CONG'];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function cancel(int $orderId, string $reason, ?int $adminId, bool $automatic = false): array
    {
        $reason = trim(strip_tags($reason));
        if ($reason === '' || mb_strlen($reason, 'UTF-8') > 255) {
            throw new OrderAdminException(422, 'Lý do hủy đơn không hợp lệ', [
                'ly_do' => 'Lý do hủy là bắt buộc và tối đa 255 ký tự',
            ]);
        }

        $this->pdo->beginTransaction();
        try {
            $order = $this->lockOrder($orderId);
            if ($order === null) {
                throw new OrderAdminException(404, 'Không tìm thấy đơn hàng', ['code' => 'ORDER_NOT_FOUND']);
            }
            if (!in_array($order['trang_thai'], ['CHO_XU_LY', 'DANG_GIAO', 'CHO_LAY_HANG'], true)) {
                throw $this->invalidTransition((string) $order['trang_thai']);
            }
            if ((int) $order['da_tru_kho'] === 1) {
                $this->restoreAllocatedStock($orderId, $adminId, (string) $order['ma_don']);
            }

            $oldStatus = (string) $order['trang_thai'];
            $update = $this->pdo->prepare(
                'UPDATE don_hang
                 SET trang_thai = \'DA_HUY\', da_tru_kho = 0, ly_do_huy = ?,
                     ngay_huy = CURRENT_TIMESTAMP, nguoi_xu_ly_id = ?
                 WHERE id = ? AND trang_thai = ?'
            );
            $update->execute([$reason, $adminId, $orderId, $oldStatus]);
            if ($update->rowCount() !== 1) {
                throw $this->invalidTransition($oldStatus);
            }
            $this->insertStatusHistory(
                $orderId,
                $oldStatus,
                'DA_HUY',
                $adminId,
                $automatic ? $reason : 'Admin hủy đơn: ' . $reason
            );
            $this->pdo->commit();
            return ['id' => $orderId, 'ma_don' => $order['ma_don'], 'trang_thai' => 'DA_HUY', 'ly_do_huy' => $reason];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    public function autoCancelOverdue(bool $dryRun = false, ?callable $onCancelled = null): int
    {
        $hours = max(1, (int) ($this->business['click_collect']['auto_cancel_hours'] ?? 48));
        $deadline = (new DateTimeImmutable('now', $this->timezone))
            ->modify('-' . $hours . ' hours')
            ->format('Y-m-d H:i:s');
        $query = $this->pdo->prepare(
            'SELECT id
             FROM don_hang
             WHERE hinh_thuc_nhan = \'CLICK_COLLECT\'
               AND trang_thai IN (\'CHO_XU_LY\', \'CHO_LAY_HANG\')
               AND gio_hen_lay IS NOT NULL
               AND gio_hen_lay <= ?
             ORDER BY id'
        );
        $query->execute([$deadline]);
        $ids = array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
        if ($dryRun) {
            return count($ids);
        }

        $cancelled = 0;
        foreach ($ids as $id) {
            try {
                $this->cancel($id, 'Tự động hủy do quá hạn nhận hàng', null, true);
                $cancelled++;
                if ($onCancelled !== null) {
                    try {
                        $onCancelled($id);
                    } catch (Throwable $error) {
                        Logger::error('Automatic order notification callback failed: ' . $error::class);
                    }
                }
            } catch (OrderAdminException $error) {
                if ($error->httpStatus !== 409 && $error->httpStatus !== 404) {
                    throw $error;
                }
            }
        }
        return $cancelled;
    }

    private function restoreAllocatedStock(int $orderId, ?int $adminId, string $orderCode): void
    {
        $lines = $this->loadLines($orderId);
        $allocationsQuery = $this->pdo->prepare(
            'SELECT a.chi_tiet_don_hang_id, a.lo_hang_id, a.so_luong_tru,
                    b.san_pham_id
             FROM don_hang_lo_hang a
             JOIN chi_tiet_don_hang l ON l.id = a.chi_tiet_don_hang_id
             JOIN lo_hang b ON b.id = a.lo_hang_id
             WHERE a.don_hang_id = ?
             ORDER BY b.san_pham_id, b.id'
        );
        $allocationsQuery->execute([$orderId]);
        $allocations = $allocationsQuery->fetchAll(PDO::FETCH_ASSOC);
        if ($allocations === []) {
            throw new OrderAdminException(409, 'Thiếu dữ liệu lô đã trừ, không thể hoàn kho an toàn', [
                'code' => 'ORDER_STOCK_ALLOCATION_MISSING',
            ]);
        }

        $expected = [];
        foreach ($lines as $line) {
            $expected[(int) $line['id']] = (int) $line['so_luong'];
        }
        $restored = [];
        $quantities = [];
        foreach ($allocations as $allocation) {
            $lineId = (int) $allocation['chi_tiet_don_hang_id'];
            $quantity = (int) $allocation['so_luong_tru'];
            $restored[$lineId] = ($restored[$lineId] ?? 0) + $quantity;
            $productId = (int) $allocation['san_pham_id'];
            $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
        }
        ksort($expected, SORT_NUMERIC);
        ksort($restored, SORT_NUMERIC);
        if ($expected !== $restored) {
            throw new OrderAdminException(409, 'Dữ liệu lô đã trừ không khớp dòng đơn, không thể hoàn kho', [
                'code' => 'ORDER_STOCK_ALLOCATION_MISMATCH',
            ]);
        }
        ksort($quantities, SORT_NUMERIC);
        $products = $this->lockProducts(array_keys($quantities));
        if (count($products) !== count($quantities)) {
            throw new OrderAdminException(409, 'Không thể tìm đủ sản phẩm để hoàn kho', [
                'code' => 'ORDER_STOCK_ALLOCATION_MISMATCH',
            ]);
        }

        $batchIds = array_values(array_unique(array_map(
            static fn(array $row): int => (int) $row['lo_hang_id'],
            $allocations
        )));
        sort($batchIds, SORT_NUMERIC);
        $placeholders = implode(',', array_fill(0, count($batchIds), '?'));
        $batchLock = $this->pdo->prepare(
            'SELECT id FROM lo_hang WHERE id IN (' . $placeholders . ') ORDER BY id FOR UPDATE'
        );
        $batchLock->execute($batchIds);
        if (count($batchLock->fetchAll(PDO::FETCH_COLUMN)) !== count($batchIds)) {
            throw new OrderAdminException(409, 'Không thể tìm đủ lô để hoàn kho', [
                'code' => 'ORDER_STOCK_ALLOCATION_MISMATCH',
            ]);
        }

        $restoreBatch = $this->pdo->prepare(
            'UPDATE lo_hang SET so_luong_con = so_luong_con + ? WHERE id = ?'
        );
        foreach ($allocations as $allocation) {
            $restoreBatch->execute([(int) $allocation['so_luong_tru'], (int) $allocation['lo_hang_id']]);
            if ($restoreBatch->rowCount() !== 1) {
                throw new RuntimeException('ORDER_BATCH_RESTORE_FAILED');
            }
        }
        $stocksAfter = StockQuery::quantities(
            $this->pdo,
            array_keys($quantities),
            StockQuery::today($this->timezone)
        );
        $restoreProduct = $this->pdo->prepare(
            'UPDATE san_pham SET so_luong_ton = ? WHERE id = ?'
        );
        $history = $this->pdo->prepare(
            'INSERT INTO lich_su_kho
                (san_pham_id, loai_giao_dich, so_luong_thay_doi, ton_sau_giao_dich,
                 tham_chieu_loai, tham_chieu_id, nguoi_thuc_hien_id, ghi_chu)
             VALUES (?, \'HUY_DON\', ?, ?, \'DON_HANG\', ?, ?, ?)'
        );
        foreach ($quantities as $productId => $quantity) {
            $after = $stocksAfter[$productId];
            $restoreProduct->execute([$after, $productId]);
            $history->execute([
                $productId,
                $quantity,
                $after,
                $orderId,
                $adminId,
                'Hoàn kho hủy đơn ' . $orderCode,
            ]);
        }
    }

    private function lockOrder(int $orderId): array|null
    {
        $query = $this->pdo->prepare(
            'SELECT id, ma_don, hinh_thuc_nhan, trang_thai, da_tru_kho
             FROM don_hang WHERE id = ? LIMIT 1 FOR UPDATE'
        );
        $query->execute([$orderId]);
        $order = $query->fetch(PDO::FETCH_ASSOC);
        return $order === false ? null : $order;
    }

    private function loadLines(int $orderId): array
    {
        $query = $this->pdo->prepare(
            'SELECT l.id, l.san_pham_id, l.so_luong, l.ten_san_pham_luc_dat,
                    p.ten_san_pham
             FROM chi_tiet_don_hang l
             LEFT JOIN san_pham p ON p.id = l.san_pham_id
             WHERE l.don_hang_id = ?
             ORDER BY l.san_pham_id, l.id'
        );
        $query->execute([$orderId]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    private function lockProducts(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($productIds), '?'));
        $query = $this->pdo->prepare(
            'SELECT id, ten_san_pham
             FROM san_pham WHERE id IN (' . $placeholders . ')
             ORDER BY id FOR UPDATE'
        );
        $query->execute($productIds);
        $products = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $product) {
            $products[(int) $product['id']] = $product;
        }
        return $products;
    }

    private function lockAvailableBatches(int $productId): array
    {
        $query = $this->pdo->prepare(
            'SELECT b.id, b.so_luong_con
             FROM lo_hang b
             WHERE b.san_pham_id = ? AND ' . StockQuery::availableLotConditions('b') . '
             ORDER BY (b.han_su_dung IS NULL) ASC, b.han_su_dung ASC, b.id ASC
             FOR UPDATE'
        );
        $query->execute([$productId, StockQuery::today($this->timezone)]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    private function insertStatusHistory(
        int $orderId,
        string $oldStatus,
        string $newStatus,
        ?int $adminId,
        string $note
    ): void {
        $query = $this->pdo->prepare(
            'INSERT INTO lich_su_don_hang
                (don_hang_id, trang_thai_cu, trang_thai_moi, nguoi_dung_id, ghi_chu)
             VALUES (?, ?, ?, ?, ?)'
        );
        $query->execute([$orderId, $oldStatus, $newStatus, $adminId, mb_substr($note, 0, 255)]);
    }

    private function invalidTransition(string $currentStatus): OrderAdminException
    {
        return new OrderAdminException(409, 'Trạng thái đơn hàng không cho phép thao tác này', [
            'code' => 'ORDER_INVALID_TRANSITION',
            'trang_thai_hien_tai' => $currentStatus,
        ]);
    }

    private function castOrderListRow(array $row): array
    {
        foreach (['id', 'user_id', 'tong_tien_hang', 'so_tien_duoc_giam', 'phi_van_chuyen', 'tong_thanh_toan'] as $key) {
            $row[$key] = (int) $row[$key];
        }
        return $row;
    }

    private function positiveInteger(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $text = (string) $value;
        if ($text === '' || !ctype_digit($text)) {
            return null;
        }
        $number = filter_var($text, FILTER_VALIDATE_INT);
        return is_int($number) && $number > 0 ? $number : null;
    }

    private function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->timezone);
        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
