<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;

final class AdminStatisticsService
{
    private const ORDER_STATUSES = [
        'CHO_XU_LY',
        'DANG_GIAO',
        'CHO_LAY_HANG',
        'THANH_CONG',
        'DA_HUY',
    ];

    public function __construct(
        private PDO $pdo,
        private array $businessConfig = [],
        private DateTimeZone $timezone = new DateTimeZone('Asia/Ho_Chi_Minh')
    ) {
    }

    public function dashboard(): array
    {
        $now = new DateTimeImmutable('now', $this->timezone);
        $today = $now->format('Y-m-d');
        $tomorrow = $now->modify('+1 day')->format('Y-m-d');
        $monthStart = $now->modify('first day of this month')->format('Y-m-d');
        $nextMonth = $now->modify('first day of next month')->format('Y-m-d');
        $todayTotals = $this->revenueTotals($today, $tomorrow);
        $monthTotals = $this->revenueTotals($monthStart, $nextMonth);
        $statusCounts = $this->allOrderStatusCounts();
        $todayCompleted = $this->completedOrderCount($today, $tomorrow);
        $monthCompleted = $this->completedOrderCount($monthStart, $nextMonth);
        $lowStock = $this->lowStockProducts();
        $nearExpiryDays = $this->nearExpiryDays();
        $expiryUntil = $now->modify('+' . $nearExpiryDays . ' days')->format('Y-m-d');
        $nearExpiryProducts = $this->nearExpiryProducts($today, $expiryUntil);
        $expiredCount = $this->batchCount($today, null);
        $nearExpiryBatchCount = $this->batchCount($today, $expiryUntil);
        $recentRange = $this->makeRange(
            $now->modify('-29 days')->format('Y-m-d'),
            $today
        );
        $sevenDayRange = $this->makeRange(
            $now->modify('-6 days')->format('Y-m-d'),
            $today
        );
        $thirtyDayRange = $this->makeRange(
            $now->modify('-29 days')->format('Y-m-d'),
            $today
        );

        return [
            'kpi' => [
                'doanh_thu_hom_nay' => $todayTotals['tong_thanh_toan'],
                'doanh_thu_thang' => $monthTotals['tong_thanh_toan'],
                'doanh_thu_hom_nay_chi_tiet' => $todayTotals,
                'doanh_thu_thang_chi_tiet' => $monthTotals,
                'don_thanh_cong_hom_nay' => $todayCompleted,
                'don_thanh_cong_thang' => $monthCompleted,
                'so_don_theo_trang_thai' => $statusCounts,
                'don_cho_xu_ly' => $statusCounts['CHO_XU_LY'],
                'don_cho_lay_hang' => $statusCounts['CHO_LAY_HANG'],
                'khach_moi_hom_nay' => $this->newCustomerCount($today, $tomorrow),
                'khach_moi_thang' => $this->newCustomerCount($monthStart, $nextMonth),
                'tong_khach_dang_hoat_dong' => $this->activeCustomerCount(),
                'san_pham_dang_ban' => $this->activeProductCount(),
                'san_pham_sap_het' => $this->lowStockCount(),
                'san_pham_can_han' => $this->nearExpiryProductCount($today, $expiryUntil),
                'lo_sap_het_han_trong_10_ngay' => $nearExpiryBatchCount,
                'lo_da_het_han_con_ton' => $expiredCount,
            ],
            'doanh_thu_7_ngay' => $this->revenueSeries($sevenDayRange, 'day'),
            'doanh_thu_30_ngay' => $this->revenueSeries($thirtyDayRange, 'day'),
            'top_ban_chay' => $this->topProductsForRange($recentRange, 5, 'quantity'),
            'don_hang_moi' => $this->latestOrders(),
            'canh_bao_kho' => [
                'sap_het' => array_slice($lowStock, 0, 50),
                'can_han' => array_slice($nearExpiryProducts, 0, 50),
            ],
            'khuyen_mai' => $this->activeFridayPromotion($now),
        ];
    }

    public function revenue(array $query): array
    {
        $errors = [];
        $range = $this->parseRange($query, $errors);
        $group = $query['group'] ?? 'day';
        if (!is_string($group) || !in_array($group, ['day', 'month'], true)) {
            $errors['group'] = 'group phải là day hoặc month';
        }
        $this->throwIfInvalid($errors);

        return [
            'from' => $range['from'],
            'to' => $range['to'],
            'group' => $group,
            'series' => $this->revenueSeries($range, $group),
        ];
    }

    public function topProducts(array $query): array
    {
        $errors = [];
        $range = $this->parseRange($query, $errors);
        $limit = $this->integerQueryValue($query['limit'] ?? 10, 'limit', $errors);
        $sort = $query['sort'] ?? 'quantity';
        if ($limit === null || $limit < 1 || $limit > 50) {
            $errors['limit'] = 'limit phải là số nguyên từ 1 đến 50';
        }
        if (!is_string($sort) || !in_array($sort, ['quantity', 'revenue'], true)) {
            $errors['sort'] = 'sort phải là quantity hoặc revenue';
        }
        $this->throwIfInvalid($errors);

        return [
            'from' => $range['from'],
            'to' => $range['to'],
            'limit' => $limit,
            'sort' => $sort,
            'products' => $this->topProductsForRange($range, $limit, $sort),
        ];
    }

    public function orders(array $query): array
    {
        $errors = [];
        $range = $this->parseRange($query, $errors);
        $this->throwIfInvalid($errors);

        $statement = $this->pdo->prepare(
            'SELECT trang_thai, COUNT(*) AS so_don
             FROM don_hang
             WHERE ngay_tao >= ? AND ngay_tao < ?
             GROUP BY trang_thai'
        );
        $statement->execute([$range['start'], $range['end']]);
        $byStatus = array_fill_keys(self::ORDER_STATUSES, 0);
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byStatus[(string) $row['trang_thai']] = (int) $row['so_don'];
        }

        $receiveStatement = $this->pdo->prepare(
            'SELECT hinh_thuc_nhan, COUNT(*) AS so_don
             FROM don_hang
             WHERE ngay_tao >= ? AND ngay_tao < ?
             GROUP BY hinh_thuc_nhan'
        );
        $receiveStatement->execute([$range['start'], $range['end']]);
        $byReceiveMethod = ['GIAO_HANG' => 0, 'CLICK_COLLECT' => 0];
        foreach ($receiveStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byReceiveMethod[(string) $row['hinh_thuc_nhan']] = (int) $row['so_don'];
        }

        $paymentStatement = $this->pdo->prepare(
            'SELECT phuong_thuc_thanh_toan, COUNT(*) AS so_don
             FROM don_hang
             WHERE ngay_tao >= ? AND ngay_tao < ?
             GROUP BY phuong_thuc_thanh_toan'
        );
        $paymentStatement->execute([$range['start'], $range['end']]);
        $byPaymentMethod = ['COD' => 0];
        foreach ($paymentStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byPaymentMethod[(string) $row['phuong_thuc_thanh_toan']] = (int) $row['so_don'];
        }

        $totalOrders = array_sum($byStatus);
        $cancelledOrders = $byStatus['DA_HUY'];
        return [
            'from' => $range['from'],
            'to' => $range['to'],
            'tong_don' => $totalOrders,
            'don_theo_trang_thai' => $byStatus,
            'don_theo_hinh_thuc_nhan' => $byReceiveMethod,
            'don_theo_phuong_thuc_thanh_toan' => $byPaymentMethod,
            'so_don_huy' => $cancelledOrders,
            'ty_le_huy_phan_tram' => $totalOrders === 0
                ? 0.0
                : round($cancelledOrders * 100 / $totalOrders, 2),
        ];
    }

    public function inventory(): array
    {
        $threshold = $this->lowStockDefault();
        $levels = $this->pdo->prepare(
            'SELECT COUNT(*) AS tong_san_pham,
                    COALESCE(SUM(CASE WHEN COALESCE(available_stock.so_luong_ton, 0) <= 0 THEN 1 ELSE 0 END), 0) AS het_hang,
                    COALESCE(SUM(CASE
                        WHEN COALESCE(available_stock.so_luong_ton, 0) > 0
                         AND COALESCE(available_stock.so_luong_ton, 0) <= COALESCE(s.muc_ton_toi_thieu, ?)
                        THEN 1 ELSE 0 END), 0) AS sap_het,
                    COALESCE(SUM(CASE
                        WHEN COALESCE(available_stock.so_luong_ton, 0) > COALESCE(s.muc_ton_toi_thieu, ?)
                        THEN 1 ELSE 0 END), 0) AS du_hang
             FROM san_pham s
             ' . StockQuery::availableJoin('s')
        );
        $levels->execute([$threshold, $threshold, StockQuery::today($this->timezone)]);
        $levelCounts = $levels->fetch(PDO::FETCH_ASSOC) ?: [];

        $valuation = $this->pdo->prepare(
            "SELECT COALESCE(SUM(
                        CASE WHEN d.id IS NOT NULL AND p.id IS NOT NULL
                             THEN b.so_luong_con * d.gia_nhap ELSE 0 END
                    ), 0) AS gia_tri_ton_kho_theo_gia_nhap,
                    COALESCE(SUM(CASE WHEN b.so_luong_con > 0
                                       AND (d.id IS NULL OR p.id IS NULL)
                                      THEN 1 ELSE 0 END), 0) AS so_lo_chua_co_gia_nhap
             FROM lo_hang b
             LEFT JOIN chi_tiet_phieu_nhap d ON d.id = b.chi_tiet_phieu_nhap_id
             LEFT JOIN phieu_nhap_kho p
               ON p.id = d.phieu_nhap_id AND p.trang_thai = 'HOAN_THANH'
             WHERE b.so_luong_con > 0
               AND (d.id IS NULL OR p.id IS NOT NULL)"
        );
        $valuation->execute();
        $valuationRow = $valuation->fetch(PDO::FETCH_ASSOC) ?: [];

        $today = new DateTimeImmutable('today', $this->timezone);
        $until = $today->modify('+' . $this->nearExpiryDays() . ' days');
        return [
            'gia_tri_ton_kho_theo_gia_nhap' => (int) ($valuationRow['gia_tri_ton_kho_theo_gia_nhap'] ?? 0),
            'so_lo_chua_co_gia_nhap' => (int) ($valuationRow['so_lo_chua_co_gia_nhap'] ?? 0),
            'so_san_pham_theo_muc' => [
                'tong_san_pham' => (int) ($levelCounts['tong_san_pham'] ?? 0),
                'het_hang' => (int) ($levelCounts['het_hang'] ?? 0),
                'sap_het' => (int) ($levelCounts['sap_het'] ?? 0),
                'du_hang' => (int) ($levelCounts['du_hang'] ?? 0),
            ],
            'san_pham_sap_het' => $this->lowStockProducts(),
            'lo_sap_het_han' => $this->expiringLots(
                $today->format('Y-m-d'),
                $until->format('Y-m-d')
            ),
            'lo_da_het_han_con_ton' => $this->expiredLots($today->format('Y-m-d')),
        ];
    }

    public function customers(array $query): array
    {
        $errors = [];
        $range = $this->parseRange($query, $errors);
        $this->throwIfInvalid($errors);

        $newCustomers = $this->pdo->prepare(
            'SELECT DATE(u.ngay_tao) AS ngay, COUNT(*) AS so_khach
             FROM nguoi_dung u
             JOIN vai_tro v ON v.id = u.vai_tro_id
             WHERE v.ten_vai_tro = ?
               AND u.ngay_tao >= ? AND u.ngay_tao < ?
             GROUP BY DATE(u.ngay_tao)'
        );
        $newCustomers->execute(['Customer', $range['start'], $range['end']]);
        $byDay = [];
        foreach ($newCustomers->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byDay[(string) $row['ngay']] = (int) $row['so_khach'];
        }

        $newCustomersSeries = [];
        foreach ($this->daysBetween($range['from'], $range['to']) as $day) {
            $newCustomersSeries[] = [
                'ngay' => $day,
                'so_khach' => $byDay[$day] ?? 0,
            ];
        }

        $topCustomers = $this->pdo->prepare(
            'SELECT u.id, u.ho_ten, u.so_dien_thoai,
                    COUNT(d.id) AS so_don,
                    COALESCE(SUM(d.tong_thanh_toan), 0) AS tong_chi,
                    MAX(d.ngay_hoan_thanh) AS last_order
             FROM don_hang d
             JOIN nguoi_dung u ON u.id = d.user_id
             JOIN vai_tro v ON v.id = u.vai_tro_id
             WHERE v.ten_vai_tro = ?
               AND d.trang_thai = ?
               AND d.ngay_hoan_thanh >= ? AND d.ngay_hoan_thanh < ?
             GROUP BY u.id, u.ho_ten, u.so_dien_thoai
             ORDER BY tong_chi DESC, u.id ASC
             LIMIT 10'
        );
        $topCustomers->execute([
            'Customer',
            'THANH_CONG',
            $range['start'],
            $range['end'],
        ]);
        $customers = array_map(
            static fn(array $row): array => [
                'id' => (int) $row['id'],
                'ho_ten' => (string) $row['ho_ten'],
                'so_dien_thoai' => (string) $row['so_dien_thoai'],
                'so_don' => (int) $row['so_don'],
                'tong_chi' => (int) $row['tong_chi'],
                'last_order' => $row['last_order'],
            ],
            $topCustomers->fetchAll(PDO::FETCH_ASSOC)
        );

        return [
            'from' => $range['from'],
            'to' => $range['to'],
            'khach_moi_theo_ngay' => $newCustomersSeries,
            'top_khach_chi_tieu' => $customers,
        ];
    }

    private function revenueSeries(array $range, string $group): array
    {
        $periodExpression = $group === 'month'
            ? "SUBSTR(ngay_hoan_thanh, 1, 7)"
            : 'DATE(ngay_hoan_thanh)';
        $statement = $this->pdo->prepare(
            'SELECT ' . $periodExpression . ' AS ky,
                    COALESCE(SUM(tong_tien_hang), 0) AS tien_hang,
                    COALESCE(SUM(tong_thanh_toan), 0) AS tong_thanh_toan
             FROM don_hang
             WHERE trang_thai = ?
               AND ngay_hoan_thanh >= ? AND ngay_hoan_thanh < ?
             GROUP BY ky'
        );
        $statement->execute(['THANH_CONG', $range['start'], $range['end']]);
        $values = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $values[(string) $row['ky']] = [
                'tien_hang' => (int) $row['tien_hang'],
                'tong_thanh_toan' => (int) $row['tong_thanh_toan'],
            ];
        }

        $series = [];
        $periods = $group === 'month'
            ? $this->monthsBetween($range['from'], $range['to'])
            : $this->daysBetween($range['from'], $range['to']);
        foreach ($periods as $period) {
            $totals = $values[$period] ?? ['tien_hang' => 0, 'tong_thanh_toan' => 0];
            $series[] = [
                $group === 'month' ? 'thang' : 'ngay' => $period,
                'tien_hang' => $totals['tien_hang'],
                'tong_thanh_toan' => $totals['tong_thanh_toan'],
                'doanh_thu' => $totals['tong_thanh_toan'],
            ];
        }
        return $series;
    }

    private function topProductsForRange(array $range, int $limit, string $sort): array
    {
        $orderColumn = $sort === 'revenue' ? 'doanh_thu' : 'so_luong_ban';
        $statement = $this->pdo->prepare(
            'SELECT s.id AS san_pham_id, s.ten_san_pham,
                    COALESCE(SUM(c.so_luong), 0) AS so_luong_ban,
                    COALESCE(SUM(COALESCE(c.thanh_tien, c.so_luong * c.gia_chot)), 0) AS doanh_thu
             FROM don_hang d
             JOIN chi_tiet_don_hang c ON c.don_hang_id = d.id
             JOIN san_pham s ON s.id = c.san_pham_id
             WHERE d.trang_thai = ?
               AND d.ngay_hoan_thanh >= ? AND d.ngay_hoan_thanh < ?
             GROUP BY s.id, s.ten_san_pham
             ORDER BY ' . $orderColumn . ' DESC, s.id ASC
             LIMIT ?'
        );
        $statement->bindValue(1, 'THANH_CONG', PDO::PARAM_STR);
        $statement->bindValue(2, $range['start'], PDO::PARAM_STR);
        $statement->bindValue(3, $range['end'], PDO::PARAM_STR);
        $statement->bindValue(4, $limit, PDO::PARAM_INT);
        $statement->execute();
        return array_map(
            static fn(array $row): array => [
                'san_pham_id' => (int) $row['san_pham_id'],
                'ten_san_pham' => (string) $row['ten_san_pham'],
                'so_luong_ban' => (int) $row['so_luong_ban'],
                'luot_ban' => (int) $row['so_luong_ban'],
                'doanh_thu' => (int) $row['doanh_thu'],
            ],
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    private function revenueTotals(string $from, string $toExclusive): array
    {
        $statement = $this->pdo->prepare(
            'SELECT COALESCE(SUM(tong_tien_hang), 0) AS tien_hang,
                    COALESCE(SUM(tong_thanh_toan), 0) AS tong_thanh_toan
             FROM don_hang
             WHERE trang_thai = ?
               AND ngay_hoan_thanh >= ? AND ngay_hoan_thanh < ?'
        );
        $statement->execute([
            'THANH_CONG',
            $from . ' 00:00:00',
            $toExclusive . ' 00:00:00',
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];
        $goods = (int) ($row['tien_hang'] ?? 0);
        $total = (int) ($row['tong_thanh_toan'] ?? 0);
        return [
            'tien_hang' => $goods,
            'tong_thanh_toan' => $total,
            'doanh_thu' => $total,
        ];
    }

    private function completedOrderCount(string $from, string $toExclusive): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM don_hang
             WHERE trang_thai = ? AND ngay_hoan_thanh >= ? AND ngay_hoan_thanh < ?'
        );
        $statement->execute([
            'THANH_CONG',
            $from . ' 00:00:00',
            $toExclusive . ' 00:00:00',
        ]);
        return (int) $statement->fetchColumn();
    }

    private function allOrderStatusCounts(): array
    {
        $counts = array_fill_keys(self::ORDER_STATUSES, 0);
        $statement = $this->pdo->prepare(
            'SELECT trang_thai, COUNT(*) AS so_don FROM don_hang GROUP BY trang_thai'
        );
        $statement->execute();
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[(string) $row['trang_thai']] = (int) $row['so_don'];
        }
        return $counts;
    }

    private function newCustomerCount(string $from, string $toExclusive): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM nguoi_dung u
             JOIN vai_tro v ON v.id = u.vai_tro_id
             WHERE v.ten_vai_tro = ? AND u.ngay_tao >= ? AND u.ngay_tao < ?'
        );
        $statement->execute(['Customer', $from . ' 00:00:00', $toExclusive . ' 00:00:00']);
        return (int) $statement->fetchColumn();
    }

    private function activeCustomerCount(): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM nguoi_dung u
             JOIN vai_tro v ON v.id = u.vai_tro_id
             WHERE v.ten_vai_tro = ? AND u.trang_thai = 1'
        );
        $statement->execute(['Customer']);
        return (int) $statement->fetchColumn();
    }

    private function activeProductCount(): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM san_pham s
             JOIN danh_muc d ON d.id = s.danh_muc_id
             WHERE s.trang_thai = 1 AND d.trang_thai = 1'
        );
        $statement->execute();
        return (int) $statement->fetchColumn();
    }

    private function lowStockProducts(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT s.id AS san_pham_id, s.ten_san_pham,
                    COALESCE(available_stock.so_luong_ton, 0) AS so_luong_ton,
                    COALESCE(s.muc_ton_toi_thieu, ?) AS muc_ton_toi_thieu
             FROM san_pham s
             ' . StockQuery::availableJoin('s') . '
             WHERE COALESCE(available_stock.so_luong_ton, 0) <= COALESCE(s.muc_ton_toi_thieu, ?)
             ORDER BY so_luong_ton ASC, s.id ASC
             LIMIT 50'
        );
        $threshold = $this->lowStockDefault();
        $statement->execute([
            $threshold,
            StockQuery::today($this->timezone),
            $threshold,
        ]);
        return array_map(
            static fn(array $row): array => [
                'san_pham_id' => (int) $row['san_pham_id'],
                'ten_san_pham' => (string) $row['ten_san_pham'],
                'so_luong_ton' => (int) $row['so_luong_ton'],
                'muc_ton_toi_thieu' => (int) $row['muc_ton_toi_thieu'],
            ],
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    private function lowStockCount(): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM san_pham s
             ' . StockQuery::availableJoin('s') . '
             WHERE COALESCE(available_stock.so_luong_ton, 0) <= COALESCE(s.muc_ton_toi_thieu, ?)'
        );
        $statement->execute([
            StockQuery::today($this->timezone),
            $this->lowStockDefault(),
        ]);
        return (int) $statement->fetchColumn();
    }

    private function nearExpiryProductCount(string $from, string $to): int
    {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT b.san_pham_id)
             FROM lo_hang b
             LEFT JOIN chi_tiet_phieu_nhap d ON d.id = b.chi_tiet_phieu_nhap_id
             LEFT JOIN phieu_nhap_kho p
               ON p.id = d.phieu_nhap_id AND p.trang_thai = 'HOAN_THANH'
             WHERE b.so_luong_con > 0
               AND b.han_su_dung >= ? AND b.han_su_dung <= ?
               AND (d.id IS NULL OR p.id IS NOT NULL)"
        );
        $statement->execute([$from, $to]);
        return (int) $statement->fetchColumn();
    }

    private function nearExpiryProducts(string $from, string $to): array
    {
        $statement = $this->pdo->prepare(
            "SELECT b.san_pham_id, s.ten_san_pham, MIN(b.han_su_dung) AS hsd,
                    SUM(b.so_luong_con) AS so_luong_ton
             FROM lo_hang b
             JOIN san_pham s ON s.id = b.san_pham_id
             LEFT JOIN chi_tiet_phieu_nhap d ON d.id = b.chi_tiet_phieu_nhap_id
             LEFT JOIN phieu_nhap_kho p
               ON p.id = d.phieu_nhap_id AND p.trang_thai = 'HOAN_THANH'
             WHERE b.so_luong_con > 0
               AND b.han_su_dung >= ? AND b.han_su_dung <= ?
               AND (d.id IS NULL OR p.id IS NOT NULL)
             GROUP BY b.san_pham_id, s.ten_san_pham
             ORDER BY hsd ASC, b.san_pham_id ASC
             LIMIT 50"
        );
        $statement->execute([$from, $to]);
        $today = new DateTimeImmutable($from, $this->timezone);
        return array_map(
            static function (array $row) use ($today): array {
                $expiry = new DateTimeImmutable((string) $row['hsd'], $today->getTimezone());
                return [
                    'san_pham_id' => (int) $row['san_pham_id'],
                    'ten_san_pham' => (string) $row['ten_san_pham'],
                    'hsd' => (string) $row['hsd'],
                    'near_expiry_days' => (int) $today->diff($expiry)->format('%a'),
                    'so_luong_ton' => (int) $row['so_luong_ton'],
                ];
            },
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    private function batchCount(string $today, ?string $until): int
    {
        $condition = $until === null ? 'b.han_su_dung < ?' : 'b.han_su_dung >= ? AND b.han_su_dung <= ?';
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM lo_hang b
             LEFT JOIN chi_tiet_phieu_nhap d ON d.id = b.chi_tiet_phieu_nhap_id
             LEFT JOIN phieu_nhap_kho p
               ON p.id = d.phieu_nhap_id AND p.trang_thai = 'HOAN_THANH'
             WHERE b.so_luong_con > 0 AND $condition
               AND (d.id IS NULL OR p.id IS NOT NULL)"
        );
        $statement->execute($until === null ? [$today] : [$today, $until]);
        return (int) $statement->fetchColumn();
    }

    private function expiringLots(string $from, string $to): array
    {
        $statement = $this->pdo->prepare(
            "SELECT b.id AS lo_hang_id, b.san_pham_id, s.ten_san_pham,
                    d.so_lo, b.han_su_dung, b.so_luong_con, d.gia_nhap
             FROM lo_hang b
             JOIN san_pham s ON s.id = b.san_pham_id
             LEFT JOIN chi_tiet_phieu_nhap d ON d.id = b.chi_tiet_phieu_nhap_id
             LEFT JOIN phieu_nhap_kho p
               ON p.id = d.phieu_nhap_id AND p.trang_thai = 'HOAN_THANH'
             WHERE b.so_luong_con > 0
               AND b.han_su_dung >= ? AND b.han_su_dung <= ?
               AND (d.id IS NULL OR p.id IS NOT NULL)
             ORDER BY b.han_su_dung ASC, b.id ASC
             LIMIT 50"
        );
        $statement->execute([$from, $to]);
        return array_map(
            static fn(array $row): array => [
                'lo_hang_id' => (int) $row['lo_hang_id'],
                'san_pham_id' => (int) $row['san_pham_id'],
                'ten_san_pham' => (string) $row['ten_san_pham'],
                'so_lo' => $row['so_lo'],
                'han_su_dung' => (string) $row['han_su_dung'],
                'so_luong_con' => (int) $row['so_luong_con'],
                'gia_nhap' => $row['gia_nhap'] === null ? null : (int) $row['gia_nhap'],
            ],
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    private function expiredLots(string $today): array
    {
        $statement = $this->pdo->prepare(
            "SELECT b.id AS lo_hang_id, b.san_pham_id, s.ten_san_pham,
                    d.so_lo, b.han_su_dung, b.so_luong_con, d.gia_nhap
             FROM lo_hang b
             JOIN san_pham s ON s.id = b.san_pham_id
             LEFT JOIN chi_tiet_phieu_nhap d ON d.id = b.chi_tiet_phieu_nhap_id
             LEFT JOIN phieu_nhap_kho p
               ON p.id = d.phieu_nhap_id AND p.trang_thai = 'HOAN_THANH'
             WHERE b.so_luong_con > 0 AND b.han_su_dung < ?
               AND (d.id IS NULL OR p.id IS NOT NULL)
             ORDER BY b.han_su_dung ASC, b.id ASC
             LIMIT 50"
        );
        $statement->execute([$today]);
        return array_map(
            static fn(array $row): array => [
                'lo_hang_id' => (int) $row['lo_hang_id'],
                'san_pham_id' => (int) $row['san_pham_id'],
                'ten_san_pham' => (string) $row['ten_san_pham'],
                'so_lo' => $row['so_lo'],
                'han_su_dung' => (string) $row['han_su_dung'],
                'so_luong_con' => (int) $row['so_luong_con'],
                'gia_nhap' => $row['gia_nhap'] === null ? null : (int) $row['gia_nhap'],
            ],
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    private function latestOrders(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT d.id, d.ma_don, d.hinh_thuc_nhan, d.trang_thai,
                    d.tong_thanh_toan, d.ngay_tao, u.ho_ten
             FROM don_hang d
             JOIN nguoi_dung u ON u.id = d.user_id
             ORDER BY d.ngay_tao DESC, d.id DESC
             LIMIT 5'
        );
        $statement->execute();
        return array_map(
            static fn(array $row): array => [
                'id' => (int) $row['id'],
                'ma_don_hang' => (string) $row['ma_don'],
                'khach_hang' => ['ho_ten' => (string) $row['ho_ten']],
                'hinh_thuc_nhan' => strtolower((string) $row['hinh_thuc_nhan']),
                'tong' => (int) $row['tong_thanh_toan'],
                'trang_thai' => strtolower((string) $row['trang_thai']),
                'created_at' => (string) $row['ngay_tao'],
            ],
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    private function activeFridayPromotion(DateTimeImmutable $now): array
    {
        $weekday = (int) $now->format('N');
        $configuredFriday = max(
            1,
            min(7, (int) ($this->businessConfig['promotion']['friday_iso_weekday'] ?? 5))
        );
        $statement = $this->pdo->prepare(
            "SELECT ten_chuong_trinh
             FROM khuyen_mai
             WHERE loai = ? AND trang_thai = 1
               AND ngay_bat_dau <= ? AND ngay_ket_thuc >= ?
               AND (lich_chay_thu IS NULL OR lich_chay_thu = ?)
             ORDER BY ngay_bat_dau DESC, id DESC
             LIMIT 1"
        );
        $timestamp = $now->format('Y-m-d H:i:s');
        $statement->execute(['THU_SAU', $timestamp, $timestamp, $configuredFriday]);
        $name = $statement->fetchColumn();
        return [
            'ten' => is_string($name) ? $name : null,
            'dang_chay' => $name !== false && $weekday === $configuredFriday,
        ];
    }

    private function parseRange(array $query, array &$errors): array
    {
        $now = new DateTimeImmutable('today', $this->timezone);
        $to = $this->parseQueryDate($query, 'to', $errors);
        $from = $this->parseQueryDate($query, 'from', $errors);
        $to ??= $now;
        $from ??= $to->modify('-29 days');
        if ($from > $to) {
            $errors['from'] = 'from không được lớn hơn to';
        } elseif ((int) $from->diff($to)->format('%a') + 1 > 366) {
            $errors['to'] = 'Khoảng ngày không được vượt quá 366 ngày';
        }
        return $this->makeRange($from->format('Y-m-d'), $to->format('Y-m-d'));
    }

    private function parseQueryDate(array $query, string $field, array &$errors): ?DateTimeImmutable
    {
        if (!array_key_exists($field, $query)) {
            return null;
        }
        $value = $query[$field];
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $errors[$field] = "$field phải theo định dạng YYYY-MM-DD";
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->timezone);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            $errors[$field] = "$field phải là ngày hợp lệ theo định dạng YYYY-MM-DD";
            return null;
        }
        return $date;
    }

    private function integerQueryValue(mixed $value, string $field, array &$errors): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^\d+$/', $value)) {
            return (int) $value;
        }
        $errors[$field] = "$field phải là số nguyên";
        return null;
    }

    private function throwIfInvalid(array $errors): void
    {
        if ($errors !== []) {
            throw new AdminStatisticsException(422, 'Tham số thống kê không hợp lệ', $errors);
        }
    }

    private function makeRange(string $from, string $to): array
    {
        $toDate = new DateTimeImmutable($to . ' 00:00:00', $this->timezone);
        return [
            'from' => $from,
            'to' => $to,
            'start' => $from . ' 00:00:00',
            'end' => $toDate->modify('+1 day')->format('Y-m-d H:i:s'),
        ];
    }

    private function daysBetween(string $from, string $to): array
    {
        $days = [];
        $current = new DateTimeImmutable($from, $this->timezone);
        $last = new DateTimeImmutable($to, $this->timezone);
        while ($current <= $last) {
            $days[] = $current->format('Y-m-d');
            $current = $current->modify('+1 day');
        }
        return $days;
    }

    private function monthsBetween(string $from, string $to): array
    {
        $months = [];
        $current = (new DateTimeImmutable($from, $this->timezone))->modify('first day of this month');
        $last = (new DateTimeImmutable($to, $this->timezone))->modify('first day of this month');
        while ($current <= $last) {
            $months[] = $current->format('Y-m');
            $current = $current->modify('first day of next month');
        }
        return $months;
    }

    private function nearExpiryDays(): int
    {
        return max(1, (int) ($this->businessConfig['promotion']['near_expiry_days'] ?? 10));
    }

    private function lowStockDefault(): int
    {
        return max(0, (int) ($this->businessConfig['stock']['low_stock_threshold_default'] ?? 10));
    }
}

final class AdminStatisticsException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        string $message,
        public readonly array $errors = []
    ) {
        parent::__construct($message);
    }
}
