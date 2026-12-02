<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/Services/StockQuery.php';

use App\Services\StockQuery;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(
    'CREATE TABLE san_pham (id INTEGER PRIMARY KEY, so_luong_ton INTEGER NOT NULL);
     CREATE TABLE phieu_nhap_kho (id INTEGER PRIMARY KEY, trang_thai TEXT NOT NULL);
     CREATE TABLE chi_tiet_phieu_nhap (id INTEGER PRIMARY KEY, phieu_nhap_id INTEGER NOT NULL);
     CREATE TABLE lo_hang (
         id INTEGER PRIMARY KEY,
         san_pham_id INTEGER NOT NULL,
         chi_tiet_phieu_nhap_id INTEGER NULL,
         han_su_dung TEXT NULL,
         so_luong_con INTEGER NOT NULL
     );
     INSERT INTO san_pham VALUES (1, 999), (2, 7), (3, 0);
     INSERT INTO phieu_nhap_kho VALUES (1, \'HOAN_THANH\'), (2, \'CHO_XU_LY\');
     INSERT INTO chi_tiet_phieu_nhap VALUES (1, 1), (2, 2);
     INSERT INTO lo_hang VALUES
         (1, 1, 1, \'2026-03-06\', 8),
         (2, 1, 1, \'2026-03-07\', 3),
         (3, 1, 1, \'2026-03-05\', 5),
         (4, 1, 2, \'2026-03-08\', 4),
         (5, 1, NULL, NULL, 2),
         (6, 2, 1, \'2026-03-05\', 7),
         (7, 3, 1, \'2026-03-08\', 0)'
);

$today = '2026-03-06';
$quantities = StockQuery::quantities($pdo, [1, 2, 3, 1, 0], $today);
if ($quantities !== [1 => 13, 2 => 0, 3 => 0]) {
    throw new RuntimeException('Available stock must sum only positive, unexpired lots from completed receipts.');
}
if ((int) $pdo->query('SELECT so_luong_ton FROM san_pham WHERE id = 1')->fetchColumn() !== 999) {
    throw new RuntimeException('Reading available stock must not trust or mutate the legacy product stock shadow.');
}

$ordered = $pdo->prepare(
    'SELECT b.id, b.so_luong_con
     FROM lo_hang b
     WHERE b.san_pham_id = ?
       AND ' . StockQuery::availableLotConditions('b') . '
     ORDER BY (b.han_su_dung IS NULL) ASC, b.han_su_dung ASC, b.id ASC'
);
$ordered->execute([1, $today]);
$fefo = $ordered->fetchAll(PDO::FETCH_KEY_PAIR);
if (array_map('intval', $fefo) !== [1 => 8, 2 => 3, 5 => 2]) {
    throw new RuntimeException('FEFO candidates must use the same available-lot predicate and expiry order.');
}

if (StockQuery::syncProductShadow($pdo, 1, $today) !== 13) {
    throw new RuntimeException('Synchronizing the legacy shadow must use available batch stock.');
}
if (StockQuery::syncProductShadow($pdo, 2, $today) !== 0) {
    throw new RuntimeException('Expired stock must not be copied into the available-stock shadow.');
}
$expiredQuantity = (int) $pdo->query(
    'SELECT SUM(so_luong_con) FROM lo_hang WHERE san_pham_id = 2'
)->fetchColumn();
if ($expiredQuantity !== 7) {
    throw new RuntimeException('Expired stock must remain in lots for Admin inventory reporting.');
}

echo "Stock consistency tests passed: shared availability, expiry, completed receipts, FEFO order, stale shadow, expired-lot retention\n";
