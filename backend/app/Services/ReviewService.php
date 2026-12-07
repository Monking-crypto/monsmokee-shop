<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class ReviewException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        string $message,
        public readonly array $errors = []
    ) {
        parent::__construct($message);
    }
}

final class ReviewService
{
    private const DEFAULT_PER_PAGE = 10;
    private const MAX_PER_PAGE = 50;

    public function __construct(
        private PDO $pdo,
        private array $business = [],
        private DateTimeZone $timezone = new DateTimeZone('Asia/Ho_Chi_Minh')
    ) {
    }

    public function publicIndex(int $productId, array $filters): array
    {
        $this->requirePublicProduct($productId);
        [$page, $perPage] = $this->pagination($filters);

        $summary = $this->pdo->prepare(
            'SELECT COUNT(*) AS total, AVG(so_sao) AS average
             FROM danh_gia
             WHERE san_pham_id = ? AND trang_thai_hien_thi = 1'
        );
        $summary->execute([$productId]);
        $summaryRow = $summary->fetch(PDO::FETCH_ASSOC);
        $total = (int) $summaryRow['total'];

        $counts = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        $countQuery = $this->pdo->prepare(
            'SELECT so_sao, COUNT(*) AS total
             FROM danh_gia
             WHERE san_pham_id = ? AND trang_thai_hien_thi = 1
             GROUP BY so_sao'
        );
        $countQuery->execute([$productId]);
        foreach ($countQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[(int) $row['so_sao']] = (int) $row['total'];
        }

        $offset = ($page - 1) * $perPage;
        $reviewsQuery = $this->pdo->prepare(
            'SELECT r.id, r.so_sao, r.binh_luan, r.ngay_tao, u.ho_ten
             FROM danh_gia r
             JOIN nguoi_dung u ON u.id = r.user_id
             WHERE r.san_pham_id = ? AND r.trang_thai_hien_thi = 1
             ORDER BY r.ngay_tao DESC, r.id DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset
        );
        $reviewsQuery->execute([$productId]);
        $reviews = array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'ten_hien_thi' => self::maskName((string) $row['ho_ten']),
            'so_sao' => (int) $row['so_sao'],
            'binh_luan' => $row['binh_luan'],
            'ngay_tao' => $row['ngay_tao'],
        ], $reviewsQuery->fetchAll(PDO::FETCH_ASSOC));

        return [
            'reviews' => $reviews,
            'summary' => [
                'diem_trung_binh' => $summaryRow['average'] === null
                    ? null
                    : round((float) $summaryRow['average'], 2),
                'tong_so' => $total,
                'so_luong_theo_sao' => $counts,
            ],
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public function create(int $userId, int $productId, array $input): array
    {
        [$stars, $comment] = $this->validateReviewInput($input);
        $this->consumeCreateRateLimit($userId);

        $this->pdo->beginTransaction();
        try {
            $eligible = $this->pdo->prepare(
                'SELECT d.id
                 FROM don_hang d
                 JOIN chi_tiet_don_hang l ON l.don_hang_id = d.id
                 WHERE d.user_id = ? AND d.trang_thai = \'THANH_CONG\'
                   AND l.san_pham_id = ?
                 ORDER BY d.ngay_hoan_thanh DESC, d.id DESC
                 LIMIT 1'
            );
            $eligible->execute([$userId, $productId]);
            $orderId = $eligible->fetchColumn();
            if ($orderId === false) {
                throw new ReviewException(403, 'Bạn chỉ có thể đánh giá sản phẩm đã mua trong đơn hoàn tất', [
                    'code' => 'REVIEW_NOT_ALLOWED',
                ]);
            }

            $existing = $this->pdo->prepare(
                'SELECT id FROM danh_gia WHERE user_id = ? AND san_pham_id = ? LIMIT 1'
            );
            $existing->execute([$userId, $productId]);
            if ($existing->fetchColumn() !== false) {
                throw $this->alreadyExists();
            }

            $insert = $this->pdo->prepare(
                'INSERT INTO danh_gia
                    (user_id, san_pham_id, don_hang_id, so_sao, binh_luan, trang_thai_hien_thi)
                 VALUES (?, ?, ?, ?, ?, 1)'
            );
            $insert->execute([$userId, $productId, (int) $orderId, $stars, $comment]);
            $reviewId = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
            return ['review' => $this->ownReview($userId, $productId, $reviewId)];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($error instanceof PDOException && $this->isUniqueViolation($error)) {
                throw $this->alreadyExists();
            }
            throw $error;
        }
    }

    public function updateMine(int $userId, int $productId, array $input): array
    {
        [$stars, $comment] = $this->validateReviewInput($input);
        $update = $this->pdo->prepare(
            'UPDATE danh_gia
             SET so_sao = ?, binh_luan = ?, ngay_cap_nhat = CURRENT_TIMESTAMP
             WHERE user_id = ? AND san_pham_id = ?'
        );
        $update->execute([$stars, $comment, $userId, $productId]);
        return ['review' => $this->ownReview($userId, $productId)];
    }

    public function deleteMine(int $userId, int $productId): array
    {
        $delete = $this->pdo->prepare(
            'DELETE FROM danh_gia WHERE user_id = ? AND san_pham_id = ?'
        );
        $delete->execute([$userId, $productId]);
        if ($delete->rowCount() !== 1) {
            throw $this->reviewNotFound();
        }
        return ['san_pham_id' => $productId, 'da_xoa' => true];
    }

    public function adminIndex(array $filters): array
    {
        [$page, $perPage] = $this->pagination($filters);
        $where = [];
        $values = [];
        if (array_key_exists('san_pham_id', $filters) && $filters['san_pham_id'] !== '') {
            $productId = $this->positiveInteger($filters['san_pham_id']);
            if ($productId === null) {
                throw new ReviewException(422, 'Tham số lọc đánh giá không hợp lệ', [
                    'san_pham_id' => 'san_pham_id phải là số nguyên dương',
                ]);
            }
            $where[] = 'r.san_pham_id = ?';
            $values[] = $productId;
        }
        if (array_key_exists('so_sao', $filters) && $filters['so_sao'] !== '') {
            $stars = $this->positiveInteger($filters['so_sao']);
            if ($stars === null || $stars > 5) {
                throw new ReviewException(422, 'Tham số lọc đánh giá không hợp lệ', [
                    'so_sao' => 'so_sao phải từ 1 đến 5',
                ]);
            }
            $where[] = 'r.so_sao = ?';
            $values[] = $stars;
        }
        if (array_key_exists('trang_thai_hien_thi', $filters) && $filters['trang_thai_hien_thi'] !== '') {
            $visibility = $this->visibility($filters['trang_thai_hien_thi']);
            if ($visibility === null) {
                throw new ReviewException(422, 'Tham số lọc đánh giá không hợp lệ', [
                    'trang_thai_hien_thi' => 'Chỉ nhận 0 hoặc 1',
                ]);
            }
            $where[] = 'r.trang_thai_hien_thi = ?';
            $values[] = $visibility;
        }
        $condition = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM danh_gia r' . $condition);
        $count->execute($values);
        $total = (int) $count->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $rows = $this->pdo->prepare(
            'SELECT r.id, r.san_pham_id, s.ten_san_pham, r.user_id, u.ho_ten,
                    r.don_hang_id, d.ma_don, r.so_sao, r.binh_luan,
                    r.trang_thai_hien_thi, r.ngay_tao, r.ngay_cap_nhat
             FROM danh_gia r
             JOIN san_pham s ON s.id = r.san_pham_id
             JOIN nguoi_dung u ON u.id = r.user_id
             JOIN don_hang d ON d.id = r.don_hang_id' . $condition . '
             ORDER BY r.ngay_tao DESC, r.id DESC
             LIMIT ' . $perPage . ' OFFSET ' . $offset
        );
        $rows->execute($values);
        $reviews = array_map(static function (array $row): array {
            foreach (['id', 'san_pham_id', 'user_id', 'don_hang_id', 'so_sao'] as $field) {
                $row[$field] = (int) $row[$field];
            }
            $row['trang_thai_hien_thi'] = (bool) $row['trang_thai_hien_thi'];
            return $row;
        }, $rows->fetchAll(PDO::FETCH_ASSOC));
        return [
            'reviews' => $reviews,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public function setVisibility(int $reviewId, mixed $rawVisibility): array
    {
        $visibility = $this->visibility($rawVisibility);
        if ($visibility === null) {
            throw new ReviewException(422, 'Trạng thái hiển thị không hợp lệ', [
                'trang_thai_hien_thi' => 'Chỉ nhận true, false, 1 hoặc 0',
            ]);
        }
        $update = $this->pdo->prepare(
            'UPDATE danh_gia SET trang_thai_hien_thi = ?, ngay_cap_nhat = CURRENT_TIMESTAMP WHERE id = ?'
        );
        $update->execute([$visibility, $reviewId]);
        if ($update->rowCount() !== 1) {
            $exists = $this->pdo->prepare('SELECT id FROM danh_gia WHERE id = ?');
            $exists->execute([$reviewId]);
            if ($exists->fetchColumn() === false) {
                throw $this->reviewNotFound();
            }
        }
        return ['id' => $reviewId, 'trang_thai_hien_thi' => (bool) $visibility];
    }

    public function deleteAdmin(int $reviewId): array
    {
        $delete = $this->pdo->prepare('DELETE FROM danh_gia WHERE id = ?');
        $delete->execute([$reviewId]);
        if ($delete->rowCount() !== 1) {
            throw $this->reviewNotFound();
        }
        return ['id' => $reviewId, 'da_xoa' => true];
    }

    private function consumeCreateRateLimit(int $userId): void
    {
        $config = $this->business['reviews'] ?? [];
        $max = max(1, (int) ($config['max_create_per_window'] ?? 5));
        $window = max(1, (int) ($config['rate_window_seconds'] ?? 900));
        $now = new DateTimeImmutable('now', $this->timezone);
        $nowText = $now->format('Y-m-d H:i:s');
        $key = 'review:create:' . $userId;
        $this->pdo->beginTransaction();
        try {
            $user = $this->pdo->prepare(
                'SELECT id FROM nguoi_dung WHERE id = ? LIMIT 1' . $this->forUpdateClause()
            );
            $user->execute([$userId]);
            if ($user->fetchColumn() === false) {
                throw new ReviewException(403, 'Không thể đánh giá sản phẩm', [
                    'code' => 'REVIEW_NOT_ALLOWED',
                ]);
            }

            $insertIgnore = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                ? 'INSERT OR IGNORE'
                : 'INSERT IGNORE';
            $insert = $this->pdo->prepare(
                $insertIgnore . ' INTO rate_limit (khoa, so_lan, bat_dau, khoa_den)
                 VALUES (?, 0, ?, NULL)'
            );
            $insert->execute([$key, $nowText]);
            $select = $this->pdo->prepare(
                'SELECT so_lan, bat_dau
                 FROM rate_limit WHERE khoa = ? LIMIT 1' . $this->forUpdateClause()
            );
            $select->execute([$key]);
            $row = $select->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                throw new RuntimeException('REVIEW_RATE_LIMIT_UNAVAILABLE');
            }
            $startedAt = new DateTimeImmutable((string) $row['bat_dau'], $this->timezone);
            if ($now->getTimestamp() - $startedAt->getTimestamp() >= $window) {
                $update = $this->pdo->prepare(
                    'UPDATE rate_limit SET so_lan = 1, bat_dau = ?, khoa_den = NULL WHERE khoa = ?'
                );
                $update->execute([$nowText, $key]);
            } elseif ((int) $row['so_lan'] >= $max) {
                $this->pdo->commit();
                throw new ReviewException(429, 'Bạn đã gửi quá nhiều đánh giá, vui lòng thử lại sau', [
                    'code' => 'REVIEW_RATE_LIMITED',
                ]);
            } else {
                $update = $this->pdo->prepare(
                    'UPDATE rate_limit SET so_lan = so_lan + 1 WHERE khoa = ?'
                );
                $update->execute([$key]);
            }
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function validateReviewInput(array $input): array
    {
        $errors = [];
        $stars = $this->positiveInteger($input['so_sao'] ?? null);
        if ($stars === null || $stars > 5) {
            $errors['so_sao'] = 'so_sao phải là số nguyên từ 1 đến 5';
        }
        $comment = $input['binh_luan'] ?? null;
        if ($comment !== null && !is_string($comment)) {
            $errors['binh_luan'] = 'binh_luan phải là chuỗi tối đa 1000 ký tự';
        } elseif (is_string($comment)) {
            $comment = trim(strip_tags($comment));
            if (mb_strlen($comment, 'UTF-8') > 1000) {
                $errors['binh_luan'] = 'binh_luan tối đa 1000 ký tự';
            } else {
                $comment = $comment === '' ? null : $comment;
            }
        }
        if ($errors !== []) {
            throw new ReviewException(422, 'Dữ liệu đánh giá không hợp lệ', $errors);
        }
        return [$stars, $comment];
    }

    private function requirePublicProduct(int $productId): void
    {
        $query = $this->pdo->prepare(
            'SELECT s.id
             FROM san_pham s
             JOIN danh_muc c ON c.id = s.danh_muc_id
             WHERE s.id = ? AND s.trang_thai = 1 AND c.trang_thai = 1
             LIMIT 1'
        );
        $query->execute([$productId]);
        if ($query->fetchColumn() === false) {
            throw new ReviewException(404, 'Không tìm thấy sản phẩm', [
                'code' => 'PRODUCT_NOT_FOUND',
            ]);
        }
    }

    private function ownReview(int $userId, int $productId, ?int $reviewId = null): array
    {
        $sql =         'SELECT id, san_pham_id, don_hang_id, so_sao, binh_luan,
                       binh_luan AS noi_dung,
                       trang_thai_hien_thi, ngay_tao, ngay_cap_nhat
                FROM danh_gia WHERE user_id = ? AND san_pham_id = ?';
        $values = [$userId, $productId];
        if ($reviewId !== null) {
            $sql .= ' AND id = ?';
            $values[] = $reviewId;
        }
        $sql .= ' LIMIT 1';
        $query = $this->pdo->prepare($sql);
        $query->execute($values);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw $this->reviewNotFound();
        }
        foreach (['id', 'san_pham_id', 'don_hang_id', 'so_sao'] as $field) {
            $row[$field] = (int) $row[$field];
        }
        $row['trang_thai_hien_thi'] = (bool) $row['trang_thai_hien_thi'];
        return $row;
    }

    private function pagination(array $filters): array
    {
        $page = $this->positiveInteger($filters['page'] ?? 1);
        $perPage = $this->positiveInteger($filters['per_page'] ?? self::DEFAULT_PER_PAGE);
        $errors = [];
        if ($page === null) {
            $errors['page'] = 'page phải là số nguyên dương';
        }
        if ($perPage === null || $perPage > self::MAX_PER_PAGE) {
            $errors['per_page'] = 'per_page phải từ 1 đến 50';
        }
        if ($errors !== []) {
            throw new ReviewException(422, 'Tham số phân trang đánh giá không hợp lệ', $errors);
        }
        return [(int) $page, (int) $perPage];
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

    private function visibility(mixed $value): ?int
    {
        if ($value === true || $value === 1 || $value === '1') {
            return 1;
        }
        if ($value === false || $value === 0 || $value === '0') {
            return 0;
        }
        return null;
    }

    private function forUpdateClause(): string
    {
        return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
    }

    private function alreadyExists(): ReviewException
    {
        return new ReviewException(409, 'Bạn đã đánh giá sản phẩm này', [
            'code' => 'REVIEW_ALREADY_EXISTS',
        ]);
    }

    private function reviewNotFound(): ReviewException
    {
        return new ReviewException(404, 'Không tìm thấy đánh giá của bạn', [
            'code' => 'REVIEW_NOT_FOUND',
        ]);
    }

    private function isUniqueViolation(PDOException $error): bool
    {
        $message = strtolower($error->getMessage());
        return str_contains($message, 'uq_danh_gia_user_product')
            || str_contains($message, 'unique constraint failed: danh_gia.user_id, danh_gia.san_pham_id');
    }

    private static function maskName(string $name): string
    {
        $name = trim($name);
        return ($name === '' ? 'K' : mb_substr($name, 0, 1, 'UTF-8')) . '***';
    }
}
