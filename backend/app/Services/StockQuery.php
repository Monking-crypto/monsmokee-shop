<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class StockQuery
{
    public static function availableLotConditions(string $batchAlias = 'b'): string
    {
        return $batchAlias . '.so_luong_con > 0
            AND (' . $batchAlias . '.han_su_dung IS NULL OR ' . $batchAlias . '.han_su_dung >= ?)
            AND (
                ' . $batchAlias . '.chi_tiet_phieu_nhap_id IS NULL
                OR EXISTS (
                    SELECT 1
                    FROM chi_tiet_phieu_nhap stock_detail
                    JOIN phieu_nhap_kho stock_receipt
                      ON stock_receipt.id = stock_detail.phieu_nhap_id
                    WHERE stock_detail.id = ' . $batchAlias . '.chi_tiet_phieu_nhap_id
                      AND stock_receipt.trang_thai = \'HOAN_THANH\'
                )
            )';
    }

    public static function availableJoin(string $productAlias = 's', string $stockAlias = 'available_stock'): string
    {
        return 'LEFT JOIN (
            SELECT stock_batch.san_pham_id, SUM(stock_batch.so_luong_con) AS so_luong_ton
            FROM lo_hang stock_batch
            WHERE ' . self::availableLotConditions('stock_batch') . '
            GROUP BY stock_batch.san_pham_id
        ) ' . $stockAlias . ' ON ' . $stockAlias . '.san_pham_id = ' . $productAlias . '.id';
    }

    public static function lotSummaryJoin(
        string $productAlias = 's',
        string $summaryAlias = 'stock_lot_summary'
    ): string {
        return 'LEFT JOIN (
            SELECT stock_batch.san_pham_id,
                   SUM(CASE
                       WHEN stock_batch.han_su_dung IS NOT NULL
                        AND stock_batch.han_su_dung < ?
                       THEN stock_batch.so_luong_con ELSE 0
                   END) AS so_luong_het_han,
                   COUNT(*) AS so_lo
            FROM lo_hang stock_batch
            WHERE stock_batch.so_luong_con > 0
              AND (
                  stock_batch.chi_tiet_phieu_nhap_id IS NULL
                  OR EXISTS (
                      SELECT 1
                      FROM chi_tiet_phieu_nhap stock_detail
                      JOIN phieu_nhap_kho stock_receipt
                        ON stock_receipt.id = stock_detail.phieu_nhap_id
                      WHERE stock_detail.id = stock_batch.chi_tiet_phieu_nhap_id
                        AND stock_receipt.trang_thai = \'HOAN_THANH\'
                  )
              )
            GROUP BY stock_batch.san_pham_id
        ) ' . $summaryAlias . ' ON ' . $summaryAlias . '.san_pham_id = ' . $productAlias . '.id';
    }

    public static function quantities(PDO $pdo, array $productIds, string $today): array
    {
        $productIds = array_values(array_unique(array_filter(
            array_map('intval', $productIds),
            static fn(int $id): bool => $id > 0
        )));
        if ($productIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($productIds), '?'));
        $query = $pdo->prepare(
            'SELECT stock_batch.san_pham_id, SUM(stock_batch.so_luong_con) AS so_luong_ton
             FROM lo_hang stock_batch
             WHERE ' . self::availableLotConditions('stock_batch') . '
               AND stock_batch.san_pham_id IN (' . $placeholders . ')
             GROUP BY stock_batch.san_pham_id'
        );
        $query->execute(array_merge([$today], $productIds));
        $quantities = array_fill_keys($productIds, 0);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $quantities[(int) $row['san_pham_id']] = (int) $row['so_luong_ton'];
        }
        return $quantities;
    }

    public static function quantity(PDO $pdo, int $productId, string $today): int
    {
        return self::quantities($pdo, [$productId], $today)[$productId] ?? 0;
    }

    public static function syncProductShadow(PDO $pdo, int $productId, string $today): int
    {
        $quantity = self::quantity($pdo, $productId, $today);
        $update = $pdo->prepare('UPDATE san_pham SET so_luong_ton = ? WHERE id = ?');
        $update->execute([$quantity, $productId]);
        return $quantity;
    }

    public static function today(DateTimeImmutable|DateTimeZone|null $time = null): string
    {
        if ($time instanceof DateTimeImmutable) {
            return $time->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d');
        }
        $time ??= new DateTimeZone('Asia/Ho_Chi_Minh');
        return (new DateTimeImmutable('now', $time))->format('Y-m-d');
    }
}
