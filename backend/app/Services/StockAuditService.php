<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class StockAuditService
{
    public static function report(PDO $pdo, string $today): array
    {
        $query = $pdo->prepare(
            'SELECT s.id, s.ten_san_pham, s.so_luong_ton AS ton_cot,
                    COALESCE(available_stock.so_luong_ton, 0) AS so_luong_kha_dung,
                    COALESCE(stock_lot_summary.so_luong_het_han, 0) AS so_luong_het_han,
                    COALESCE(stock_lot_summary.so_lo, 0) AS so_lo,
                    (
                        SELECT COUNT(*)
                        FROM lo_hang raw_batch
                        WHERE raw_batch.san_pham_id = s.id
                    ) AS tong_so_lo,
                    (
                        SELECT COUNT(*)
                        FROM lo_hang positive_batch
                        WHERE positive_batch.san_pham_id = s.id
                          AND positive_batch.so_luong_con > 0
                    ) AS tong_lo_con_ton
             FROM san_pham s
             ' . StockQuery::availableJoin('s') . '
             ' . StockQuery::lotSummaryJoin('s') . '
             ORDER BY s.id'
        );
        $query->execute([$today, $today]);
        $rows = array_map(static fn(array $row): array => [
            'id' => (int) $row['id'],
            'ten_san_pham' => (string) $row['ten_san_pham'],
            'ton_cot' => (int) $row['ton_cot'],
            'so_luong_kha_dung' => (int) $row['so_luong_kha_dung'],
            'so_luong_het_han' => (int) $row['so_luong_het_han'],
            'so_lo' => (int) $row['so_lo'],
            'tong_so_lo' => (int) $row['tong_so_lo'],
            'tong_lo_con_ton' => (int) $row['tong_lo_con_ton'],
        ], $query->fetchAll(PDO::FETCH_ASSOC));

        $report = [
            'cot_ton_lech_ton_kha_dung' => [
                'goi_y' => 'Dùng Điều chỉnh tồn hoặc kiểm tra lại các lô; không sửa trực tiếp cột tồn.',
                'san_pham' => [],
            ],
            'ton_cot_duong_khong_co_lo' => [
                'goi_y' => 'Kiểm tra phiếu/lô tồn đầu kỳ; chỉ nhập bù sau khi đối chiếu dữ liệu thực tế.',
                'san_pham' => [],
            ],
            'chi_co_lo_het_han' => [
                'goi_y' => 'Cách ly và xử lý lô hết hạn theo quy trình; không tính vào tồn bán được.',
                'san_pham' => [],
            ],
        ];

        foreach ($rows as $row) {
            if ($row['ton_cot'] !== $row['so_luong_kha_dung']) {
                $report['cot_ton_lech_ton_kha_dung']['san_pham'][] = $row;
            }
            if ($row['ton_cot'] > 0 && $row['tong_so_lo'] === 0) {
                $report['ton_cot_duong_khong_co_lo']['san_pham'][] = $row;
            }
            if (
                $row['so_lo'] > 0
                && $row['tong_lo_con_ton'] === $row['so_lo']
                && $row['so_luong_het_han'] > 0
                && $row['so_luong_kha_dung'] === 0
            ) {
                $report['chi_co_lo_het_han']['san_pham'][] = $row;
            }
        }

        return $report;
    }
}
