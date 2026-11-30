<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class CustomerAdminException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        string $message,
        public readonly array $errors = []
    ) {
        parent::__construct($message);
    }
}

final class CustomerAdminService
{
    private const ORDER_STATUSES = [
        'CHO_XU_LY',
        'DANG_GIAO',
        'CHO_LAY_HANG',
        'THANH_CONG',
        'DA_HUY',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function index(array $filters): array
    {
        $errors = [];
        $page = $this->positiveInteger($filters['page'] ?? 1);
        $perPage = $this->positiveInteger($filters['per_page'] ?? 20);
        if ($page === null) {
            $errors['page'] = 'page phải là số nguyên dương';
        }
        if ($perPage === null || $perPage > 50) {
            $errors['per_page'] = 'per_page phải từ 1 đến 50';
        }

        $where = ['v.ten_vai_tro = ?'];
        $params = ['Customer'];
        $search = $filters['q'] ?? null;
        if ($search !== null && $search !== '') {
            if (!is_string($search) || mb_strlen($search, 'UTF-8') > 100) {
                $errors['q'] = 'Từ khóa tối đa 100 ký tự';
            } else {
                $where[] = '(u.ho_ten LIKE ? OR u.email LIKE ? OR u.so_dien_thoai LIKE ?)';
                $term = '%' . trim($search) . '%';
                array_push($params, $term, $term, $term);
            }
        }

        $status = $filters['trang_thai'] ?? null;
        if ($status !== null && $status !== '') {
            if (!in_array((string) $status, ['0', '1'], true)) {
                $errors['trang_thai'] = 'trang_thai phải là 0 hoặc 1';
            } else {
                $where[] = 'u.trang_thai = ?';
                $params[] = (int) $status;
            }
        }

        $sort = $filters['sort'] ?? 'ngay_tao';
        if (!is_string($sort) || !in_array($sort, ['ngay_tao', 'tong_chi'], true)) {
            $errors['sort'] = 'sort phải là ngay_tao hoặc tong_chi';
        }
        $direction = $filters['order'] ?? 'desc';
        if (!is_string($direction) || !in_array(strtolower($direction), ['asc', 'desc'], true)) {
            $errors['order'] = 'order phải là asc hoặc desc';
        }
        if ($errors !== []) {
            throw new CustomerAdminException(422, 'Tham số khách hàng không hợp lệ', $errors);
        }

        $condition = ' WHERE ' . implode(' AND ', $where);
        $count = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM nguoi_dung u
             JOIN vai_tro v ON v.id = u.vai_tro_id' . $condition
        );
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $limit = (int) $perPage;
        $offset = ((int) $page - 1) * $limit;
        $sortColumn = $sort === 'tong_chi' ? 'tong_chi' : 'u.ngay_tao';
        $sortDirection = strtoupper((string) $direction);
        $query = $this->pdo->prepare(
            'SELECT u.id, u.ho_ten, u.email, u.so_dien_thoai, u.trang_thai, u.ngay_tao,
                    COALESCE(o.so_don, 0) AS so_don,
                    COALESCE(o.so_don_thanh_cong, 0) AS so_don_thanh_cong,
                    COALESCE(o.tong_chi, 0) AS tong_chi,
                    o.last_order
             FROM nguoi_dung u
             JOIN vai_tro v ON v.id = u.vai_tro_id
             LEFT JOIN (
                 SELECT user_id,
                        COUNT(*) AS so_don,
                        SUM(CASE WHEN trang_thai = ? THEN 1 ELSE 0 END) AS so_don_thanh_cong,
                        SUM(CASE WHEN trang_thai = ? THEN tong_thanh_toan ELSE 0 END) AS tong_chi,
                        MAX(ngay_tao) AS last_order
                 FROM don_hang
                 GROUP BY user_id
             ) o ON o.user_id = u.id' . $condition . '
             ORDER BY ' . $sortColumn . ' ' . $sortDirection . ', u.id DESC
             LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $query->execute(array_merge(['THANH_CONG', 'THANH_CONG'], $params));
        $customers = array_map(
            static fn(array $row): array => self::mapCustomerRow($row),
            $query->fetchAll(PDO::FETCH_ASSOC)
        );

        return [
            'customers' => $customers,
            'pagination' => [
                'page' => (int) $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => (int) ceil($total / $limit),
            ],
        ];
    }

    public function show(int $customerId): array
    {
        $profileQuery = $this->pdo->prepare(
            'SELECT u.id, u.ho_ten, u.email, u.so_dien_thoai, u.trang_thai, u.ngay_tao,
                    u.ly_do_khoa, u.nguoi_khoa_id, u.khoa_luc,
                    u.nguoi_mo_khoa_id, u.mo_khoa_luc,
                    locker.ho_ten AS nguoi_khoa,
                    unlocker.ho_ten AS nguoi_mo_khoa
             FROM nguoi_dung u
             JOIN vai_tro v ON v.id = u.vai_tro_id
             LEFT JOIN nguoi_dung locker ON locker.id = u.nguoi_khoa_id
             LEFT JOIN nguoi_dung unlocker ON unlocker.id = u.nguoi_mo_khoa_id
             WHERE u.id = ? AND v.ten_vai_tro = ?
             LIMIT 1'
        );
        $profileQuery->execute([$customerId, 'Customer']);
        $profile = $profileQuery->fetch(PDO::FETCH_ASSOC);
        if ($profile === false) {
            throw $this->notFound();
        }

        $statsQuery = $this->pdo->prepare(
            'SELECT trang_thai, COUNT(*) AS so_don,
                    SUM(CASE WHEN trang_thai = ? THEN tong_thanh_toan ELSE 0 END) AS tong_chi,
                    MAX(ngay_tao) AS last_order
             FROM don_hang
             WHERE user_id = ?
             GROUP BY trang_thai'
        );
        $statsQuery->execute(['THANH_CONG', $customerId]);
        $ordersByStatus = array_fill_keys(self::ORDER_STATUSES, 0);
        $totalOrders = 0;
        $totalSpent = 0;
        $lastOrderAt = null;
        foreach ($statsQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $status = (string) $row['trang_thai'];
            if (!array_key_exists($status, $ordersByStatus)) {
                continue;
            }
            $ordersByStatus[$status] = (int) $row['so_don'];
            $totalOrders += (int) $row['so_don'];
            if ($status === 'THANH_CONG') {
                $totalSpent = (int) $row['tong_chi'];
            }
            if ($row['last_order'] !== null && (
                $lastOrderAt === null || (string) $row['last_order'] > $lastOrderAt
            )) {
                $lastOrderAt = (string) $row['last_order'];
            }
        }

        $recentQuery = $this->pdo->prepare(
            'SELECT id, ma_don, ngay_tao, trang_thai, tong_thanh_toan
             FROM don_hang
             WHERE user_id = ?
             ORDER BY ngay_tao DESC, id DESC
             LIMIT 10'
        );
        $recentQuery->execute([$customerId]);
        $recentOrders = array_map(
            static fn(array $row): array => [
                'id' => (int) $row['id'],
                'ma_don' => (string) $row['ma_don'],
                'ngay_tao' => $row['ngay_tao'],
                'trang_thai' => (string) $row['trang_thai'],
                'tong_thanh_toan' => (int) $row['tong_thanh_toan'],
            ],
            $recentQuery->fetchAll(PDO::FETCH_ASSOC)
        );

        $reviewQuery = $this->pdo->prepare('SELECT COUNT(*) FROM danh_gia WHERE user_id = ?');
        $reviewQuery->execute([$customerId]);

        return [
            'customer' => self::mapProfileRow($profile),
            'statistics' => [
                'tong_don' => $totalOrders,
                'don_theo_trang_thai' => $ordersByStatus,
                'tong_chi' => $totalSpent,
                'don_gan_nhat' => $recentOrders[0] ?? null,
                'ngay_don_gan_nhat' => $lastOrderAt,
                'so_danh_gia' => (int) $reviewQuery->fetchColumn(),
            ],
            'recent_orders' => $recentOrders,
        ];
    }

    public function lock(int $customerId, string $reason, int $adminId): array
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason, 'UTF-8') > 255) {
            throw new CustomerAdminException(
                422,
                'Lý do khóa không hợp lệ',
                ['ly_do' => 'Lý do bắt buộc và không vượt quá 255 ký tự']
            );
        }

        return $this->changeLockState($customerId, $adminId, function (array $customer) use (
            $customerId,
            $reason,
            $adminId
        ): array {
            if ((int) $customer['trang_thai'] === 0) {
                throw new CustomerAdminException(
                    409,
                    'Tài khoản khách hàng đã bị khóa',
                    ['code' => 'CUSTOMER_ALREADY_LOCKED']
                );
            }
            $update = $this->pdo->prepare(
                'UPDATE nguoi_dung
                 SET trang_thai = 0, ly_do_khoa = ?, nguoi_khoa_id = ?, khoa_luc = ?,
                     nguoi_mo_khoa_id = NULL, mo_khoa_luc = NULL
                 WHERE id = ?'
            );
            $lockedAt = date('Y-m-d H:i:s');
            $update->execute([$reason, $adminId, $lockedAt, $customerId]);
            return [
                'id' => $customerId,
                'trang_thai' => 0,
                'trang_thai_tai_khoan' => 'BI_KHOA',
                'ly_do_khoa' => $reason,
                'nguoi_khoa_id' => $adminId,
                'khoa_luc' => $lockedAt,
            ];
        });
    }

    public function unlock(int $customerId, int $adminId): array
    {
        return $this->changeLockState($customerId, $adminId, function (array $customer) use (
            $customerId,
            $adminId
        ): array {
            if ((int) $customer['trang_thai'] !== 0) {
                throw new CustomerAdminException(
                    409,
                    'Tài khoản khách hàng chưa bị khóa',
                    ['code' => 'CUSTOMER_NOT_LOCKED']
                );
            }
            $unlockedAt = date('Y-m-d H:i:s');
            $update = $this->pdo->prepare(
                'UPDATE nguoi_dung
                 SET trang_thai = 1, ly_do_khoa = NULL,
                     nguoi_mo_khoa_id = ?, mo_khoa_luc = ?
                 WHERE id = ?'
            );
            $update->execute([$adminId, $unlockedAt, $customerId]);
            return [
                'id' => $customerId,
                'trang_thai' => 1,
                'trang_thai_tai_khoan' => 'DANG_HOAT_DONG',
                'ly_do_khoa' => null,
                'nguoi_mo_khoa_id' => $adminId,
                'mo_khoa_luc' => $unlockedAt,
            ];
        });
    }

    private function changeLockState(int $customerId, int $adminId, callable $change): array
    {
        $this->pdo->beginTransaction();
        try {
            $query = $this->pdo->prepare(
                'SELECT u.id, u.trang_thai
                 FROM nguoi_dung u
                 JOIN vai_tro v ON v.id = u.vai_tro_id
                 WHERE u.id = ? AND v.ten_vai_tro = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            $query->execute([$customerId, 'Customer']);
            $customer = $query->fetch(PDO::FETCH_ASSOC);
            if ($customer === false) {
                throw $this->notFound();
            }

            $result = $change($customer);
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function notFound(): CustomerAdminException
    {
        return new CustomerAdminException(
            404,
            'Không tìm thấy khách hàng',
            ['code' => 'CUSTOMER_NOT_FOUND']
        );
    }

    private function positiveInteger(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $value = (string) $value;
        if ($value === '' || !ctype_digit($value) || (int) $value < 1) {
            return null;
        }
        return (int) $value;
    }

    private static function mapCustomerRow(array $row): array
    {
        $id = (int) $row['id'];
        return [
            'id' => $id,
            'ma_khach_hang' => 'KH' . str_pad((string) $id, 6, '0', STR_PAD_LEFT),
            'ho_ten' => (string) $row['ho_ten'],
            'email' => (string) $row['email'],
            'so_dien_thoai' => (string) $row['so_dien_thoai'],
            'trang_thai' => (int) $row['trang_thai'],
            'trang_thai_tai_khoan' => (int) $row['trang_thai'] === 1
                ? 'DANG_HOAT_DONG'
                : 'BI_KHOA',
            'ngay_tao' => $row['ngay_tao'],
            'so_don' => (int) $row['so_don'],
            'so_don_thanh_cong' => (int) $row['so_don_thanh_cong'],
            'tong_chi' => (int) $row['tong_chi'],
            'last_order' => $row['last_order'],
        ];
    }

    private static function mapProfileRow(array $row): array
    {
        $customer = self::mapCustomerRow($row + [
            'so_don' => 0,
            'so_don_thanh_cong' => 0,
            'tong_chi' => 0,
            'last_order' => null,
        ]);
        $customer['ly_do_khoa'] = $row['ly_do_khoa'];
        $customer['nguoi_khoa_id'] = $row['nguoi_khoa_id'] === null
            ? null
            : (int) $row['nguoi_khoa_id'];
        $customer['nguoi_khoa'] = $row['nguoi_khoa'];
        $customer['khoa_luc'] = $row['khoa_luc'];
        $customer['nguoi_mo_khoa_id'] = $row['nguoi_mo_khoa_id'] === null
            ? null
            : (int) $row['nguoi_mo_khoa_id'];
        $customer['nguoi_mo_khoa'] = $row['nguoi_mo_khoa'];
        $customer['mo_khoa_luc'] = $row['mo_khoa_luc'];
        return $customer;
    }
}
