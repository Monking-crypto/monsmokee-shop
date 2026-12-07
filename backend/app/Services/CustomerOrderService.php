<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class CustomerOrderException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        string $message,
        public readonly array $errors = []
    ) {
        parent::__construct($message);
    }
}

final class CustomerOrderService
{
    private const STATUSES = ['CHO_XU_LY', 'DANG_GIAO', 'CHO_LAY_HANG', 'THANH_CONG', 'DA_HUY'];

    public function __construct(private PDO $pdo, private array $business = [])
    {
    }

    public function index(int $userId, array $filters): array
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

        $status = $filters['trang_thai'] ?? null;
        if ($status !== null && $status !== ''
            && (!is_string($status) || !in_array($status, self::STATUSES, true))) {
            $errors['trang_thai'] = 'Trạng thái đơn hàng không hợp lệ';
        }
        if ($errors !== []) {
            throw new CustomerOrderException(422, 'Tham số lọc đơn hàng không hợp lệ', $errors);
        }

        $where = ' WHERE user_id = ?';
        $values = [$userId];
        if (is_string($status) && $status !== '') {
            $where .= ' AND trang_thai = ?';
            $values[] = $status;
        }
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM don_hang' . $where);
        $count->execute($values);
        $total = (int) $count->fetchColumn();

        $limit = (int) $perPage;
        $offset = ((int) $page - 1) * $limit;
        $query = $this->pdo->prepare(
            'SELECT id, ma_don, hinh_thuc_nhan, phuong_thuc_thanh_toan, trang_thai,
                    tong_tien_hang, so_tien_duoc_giam, phi_van_chuyen,
                    tong_thanh_toan, ngay_tao, gio_hen_lay,
                    CASE WHEN hinh_thuc_nhan = \'GIAO_HANG\'
                         THEN COALESCE(kieu_gio_giao, \'CANG_SOM\')
                         ELSE NULL END AS kieu_gio_giao,
                    gio_giao_du_kien_tu, gio_giao_du_kien_den, ghi_chu_giao,
                    ly_do_huy, ngay_huy
             FROM don_hang' . $where . '
             ORDER BY ngay_tao DESC, id DESC
             LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $query->execute($values);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $histories = $this->loadStatusHistories(array_map(
            static fn(array $row): int => (int) $row['id'],
            $rows
        ));
        $orders = array_map(function (array $row) use ($histories): array {
            foreach (['id', 'tong_tien_hang', 'so_tien_duoc_giam', 'phi_van_chuyen', 'tong_thanh_toan'] as $field) {
                $row[$field] = (int) $row[$field];
            }
            return $this->addCancellationDetails(
                $row,
                $histories[(int) $row['id']] ?? []
            );
        }, $rows);

        return [
            'orders' => $orders,
            'pagination' => [
                'page' => (int) $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => (int) ceil($total / $limit),
            ],
        ];
    }

    public function show(int $userId, int $orderId): array
    {
        $query = $this->pdo->prepare(
            'SELECT id, ma_don, hinh_thuc_nhan, phuong_thuc_thanh_toan, trang_thai,
                    ten_nguoi_nhan, sdt_nguoi_nhan, dia_chi_chi_tiet,
                    tinh_snapshot, quan_huyen_snapshot, phuong_xa_snapshot,
                    khu_vuc_id, khoang_cach_km, gio_hen_lay, ghi_chu,
                    CASE WHEN hinh_thuc_nhan = \'GIAO_HANG\'
                         THEN COALESCE(kieu_gio_giao, \'CANG_SOM\')
                         ELSE NULL END AS kieu_gio_giao,
                    gio_giao_du_kien_tu, gio_giao_du_kien_den, ghi_chu_giao,
                    tong_tien_hang, so_tien_duoc_giam, phi_van_chuyen,
                    tong_thanh_toan, ngay_tao, ngay_xac_nhan, ngay_hoan_thanh,
                    ly_do_huy, ngay_huy
             FROM don_hang
             WHERE id = ? AND user_id = ?
             LIMIT 1'
        );
        $query->execute([$orderId, $userId]);
        $order = $query->fetch(PDO::FETCH_ASSOC);
        if ($order === false) {
            throw $this->notFound();
        }

        $lines = $this->pdo->prepare(
            'SELECT l.san_pham_id, l.ten_san_pham_luc_dat, l.don_vi_tinh_luc_dat,
                    l.so_luong, l.gia_goc, l.phan_tram_giam, l.gia_chot,
                    COALESCE(l.thanh_tien, l.so_luong * l.gia_chot) AS thanh_tien,
                    r.id AS review_id, r.so_sao AS review_so_sao,
                    r.binh_luan AS review_noi_dung, r.ngay_tao AS review_ngay_tao,
                    r.trang_thai_hien_thi AS review_trang_thai_hien_thi
             FROM chi_tiet_don_hang l
             LEFT JOIN danh_gia r
               ON r.user_id = ? AND r.san_pham_id = l.san_pham_id
             WHERE l.don_hang_id = ?
             ORDER BY l.id'
        );
        $lines->execute([$userId, $orderId]);
        $items = array_map(static function (array $line) use ($order): array {
            $hasReview = $line['review_id'] !== null;
            $review = $hasReview ? [
                'id' => (int) $line['review_id'],
                'so_sao' => (int) $line['review_so_sao'],
                'noi_dung' => $line['review_noi_dung'],
                'ngay_tao' => $line['review_ngay_tao'],
                'trang_thai_hien_thi' => (bool) $line['review_trang_thai_hien_thi'],
            ] : null;
            return [
                'san_pham_id' => (int) $line['san_pham_id'],
                'ten' => $line['ten_san_pham_luc_dat'],
                'don_vi_tinh' => $line['don_vi_tinh_luc_dat'],
                'so_luong' => (int) $line['so_luong'],
                'gia_goc' => (int) $line['gia_goc'],
                'phan_tram_giam' => (int) $line['phan_tram_giam'],
                'gia_ban_hieu_luc' => (int) $line['gia_chot'],
                'thanh_tien' => (int) $line['thanh_tien'],
                'co_the_danh_gia' => $order['trang_thai'] === 'THANH_CONG' && !$hasReview,
                'da_danh_gia' => $hasReview,
                'danh_gia_cua_toi' => $review,
            ];
        }, $lines->fetchAll(PDO::FETCH_ASSOC));

        $history = $this->pdo->prepare(
            'SELECT h.trang_thai_cu, h.trang_thai_moi, h.ghi_chu, h.ngay_tao,
                    CASE
                        WHEN h.nguoi_dung_id IS NULL THEN \'HE_THONG\'
                        WHEN r.ten_vai_tro = \'Admin\' THEN \'CUA_HANG\'
                        ELSE \'KHACH\'
                    END AS nguoi_thuc_hien_loai
             FROM lich_su_don_hang h
             LEFT JOIN nguoi_dung u ON u.id = h.nguoi_dung_id
             LEFT JOIN vai_tro r ON r.id = u.vai_tro_id
             WHERE h.don_hang_id = ?
             ORDER BY h.id'
        );
        $history->execute([$orderId]);
        $address = $order['hinh_thuc_nhan'] === 'CLICK_COLLECT'
            ? [
                'loai' => 'CUA_HANG',
                'dia_chi' => $this->business['store']['address'] ?? null,
            ]
            : [
                'loai' => 'GIAO_HANG',
                'chi_tiet' => $order['dia_chi_chi_tiet'],
                'tinh' => $order['tinh_snapshot'],
                'quan_huyen' => $order['quan_huyen_snapshot'],
                'phuong_xa' => $order['phuong_xa_snapshot'],
            ];

        $statusHistory = $history->fetchAll(PDO::FETCH_ASSOC);
        $orderDetails = [
                'id' => (int) $order['id'],
                'ma_don' => $order['ma_don'],
                'hinh_thuc_nhan' => $order['hinh_thuc_nhan'],
                'phuong_thuc_thanh_toan' => $order['phuong_thuc_thanh_toan'],
                'trang_thai' => $order['trang_thai'],
                'ten_nguoi_nhan' => $order['ten_nguoi_nhan'],
                'so_dien_thoai' => $order['sdt_nguoi_nhan'],
                'dia_chi' => $address,
                'lich_hen' => $order['gio_hen_lay'],
                'kieu_gio_giao' => $order['kieu_gio_giao'],
                'gio_giao_du_kien_tu' => $order['gio_giao_du_kien_tu'],
                'gio_giao_du_kien_den' => $order['gio_giao_du_kien_den'],
                'ghi_chu_giao' => $order['ghi_chu_giao'],
                'ghi_chu' => $order['ghi_chu'],
                'items' => $items,
                'summary' => [
                    'tong_tien_hang' => (int) $order['tong_tien_hang'],
                    'so_tien_duoc_giam' => (int) $order['so_tien_duoc_giam'],
                    'phi_van_chuyen' => (int) $order['phi_van_chuyen'],
                    'tong_thanh_toan' => (int) $order['tong_thanh_toan'],
                ],
                'ngay_tao' => $order['ngay_tao'],
                'ngay_xac_nhan' => $order['ngay_xac_nhan'],
                'ngay_hoan_thanh' => $order['ngay_hoan_thanh'],
                'ngay_huy' => $order['ngay_huy'],
                'ly_do_huy' => $order['ly_do_huy'],
                'lich_su' => $statusHistory,
        ];
        return [
            'order' => $this->addCancellationDetails($orderDetails, $statusHistory),
        ];
    }

    public function cancel(int $userId, int $orderId, mixed $rawReason = null): array
    {
        $reason = null;
        if ($rawReason !== null) {
            if (!is_string($rawReason)) {
                throw new CustomerOrderException(422, 'Lý do hủy không hợp lệ', [
                    'ly_do' => 'Lý do hủy phải là chuỗi tối đa 255 ký tự',
                ]);
            }
            $reason = trim(strip_tags($rawReason));
            if (mb_strlen($reason, 'UTF-8') > 255) {
                throw new CustomerOrderException(422, 'Lý do hủy không hợp lệ', [
                    'ly_do' => 'Lý do hủy tối đa 255 ký tự',
                ]);
            }
            $reason = $reason === '' ? null : $reason;
        }

        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare(
                'SELECT id, trang_thai, da_tru_kho
                 FROM don_hang
                 WHERE id = ? AND user_id = ?
                 LIMIT 1' . $this->forUpdateClause()
            );
            $lock->execute([$orderId, $userId]);
            $order = $lock->fetch(PDO::FETCH_ASSOC);
            if ($order === false) {
                throw $this->notFound();
            }
            if ($order['trang_thai'] !== 'CHO_XU_LY' || (int) $order['da_tru_kho'] !== 0) {
                throw new CustomerOrderException(
                    409,
                    'Đơn hàng không còn ở trạng thái chờ xác nhận; vui lòng liên hệ cửa hàng',
                    [
                        'code' => 'ORDER_INVALID_TRANSITION',
                        'trang_thai_hien_tai' => $order['trang_thai'],
                    ]
                );
            }

            $update = $this->pdo->prepare(
                'UPDATE don_hang
                 SET trang_thai = \'DA_HUY\', ly_do_huy = ?,
                     ngay_huy = CURRENT_TIMESTAMP
                 WHERE id = ? AND user_id = ? AND trang_thai = \'CHO_XU_LY\' AND da_tru_kho = 0'
            );
            $update->execute([$reason, $orderId, $userId]);
            if ($update->rowCount() !== 1) {
                throw new CustomerOrderException(
                    409,
                    'Đơn hàng không còn ở trạng thái chờ xác nhận; vui lòng liên hệ cửa hàng',
                    [
                        'code' => 'ORDER_INVALID_TRANSITION',
                        'trang_thai_hien_tai' => $order['trang_thai'],
                    ]
                );
            }

            $history = $this->pdo->prepare(
                'INSERT INTO lich_su_don_hang
                    (don_hang_id, trang_thai_cu, trang_thai_moi, nguoi_dung_id, ghi_chu)
                 VALUES (?, \'CHO_XU_LY\', \'DA_HUY\', ?, ?)'
            );
            $history->execute([
                $orderId,
                $userId,
                $reason === null ? 'Khách hủy đơn hàng' : 'Khách hủy đơn hàng: ' . mb_substr($reason, 0, 230),
            ]);
            $this->pdo->commit();
            return ['id' => $orderId, 'trang_thai' => 'DA_HUY'];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function forUpdateClause(): string
    {
        return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
    }

    private function notFound(): CustomerOrderException
    {
        return new CustomerOrderException(404, 'Không tìm thấy đơn hàng', [
            'code' => 'ORDER_NOT_FOUND',
        ]);
    }

    private function loadStatusHistories(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($orderIds), '?'));
        $query = $this->pdo->prepare(
            'SELECT h.don_hang_id, h.trang_thai_cu, h.trang_thai_moi,
                    h.ghi_chu, h.ngay_tao,
                    CASE
                        WHEN h.nguoi_dung_id IS NULL THEN \'HE_THONG\'
                        WHEN r.ten_vai_tro = \'Admin\' THEN \'CUA_HANG\'
                        ELSE \'KHACH\'
                    END AS nguoi_thuc_hien_loai
             FROM lich_su_don_hang h
             LEFT JOIN nguoi_dung u ON u.id = h.nguoi_dung_id
             LEFT JOIN vai_tro r ON r.id = u.vai_tro_id
             WHERE h.don_hang_id IN (' . $placeholders . ')
             ORDER BY h.don_hang_id, h.id'
        );
        $query->execute($orderIds);
        $histories = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $entry) {
            $orderId = (int) $entry['don_hang_id'];
            unset($entry['don_hang_id']);
            $histories[$orderId][] = $entry;
        }
        return $histories;
    }

    private function addCancellationDetails(array $order, array $history): array
    {
        $order['lich_su'] = $history;
        if (($order['trang_thai'] ?? null) === 'DA_HUY') {
            $cancellation = null;
            foreach ($history as $entry) {
                if (($entry['trang_thai_moi'] ?? null) === 'DA_HUY') {
                    $cancellation = $entry;
                }
            }
            $cancellerType = $cancellation['nguoi_thuc_hien_loai'] ?? 'HE_THONG';
            $reason = $order['ly_do_huy'] ?? null;
            if (
                ($reason === null || $reason === '')
                && $cancellerType === 'HE_THONG'
            ) {
                $reason = 'Tự động hủy do quá hạn nhận hàng';
            }
            $order['ly_do_huy'] = $reason;
            $order['thoi_diem_huy'] = $order['ngay_huy'] ?? null;
            $order['nguoi_huy_loai'] = $cancellerType;
        } else {
            $order['ly_do_huy'] = null;
            $order['thoi_diem_huy'] = null;
            $order['nguoi_huy_loai'] = null;
        }
        return $order;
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
}
