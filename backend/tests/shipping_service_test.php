<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/Services/ShippingService.php';

use App\Services\ShippingService;

$pdo = new PDO('sqlite::memory:');
$pdo->exec(
    'CREATE TABLE khu_vuc_giao_hang (
        id INTEGER PRIMARY KEY,
        tinh TEXT NOT NULL,
        quan_huyen TEXT NOT NULL,
        phuong_xa TEXT NOT NULL,
        khoang_cach_km REAL NOT NULL,
        ho_tro INTEGER NOT NULL
    )'
);
$pdo->exec(
    "INSERT INTO khu_vuc_giao_hang VALUES
        (1, 'Quảng Bình', 'TP. Đồng Hới', 'Phường Phú Hải', 0.0, 1),
        (2, 'Quảng Bình', 'TP. Đồng Hới', 'Mốc 2.5 km', 2.5, 1),
        (3, 'Quảng Bình', 'TP. Đồng Hới', 'Mốc 2.6 km', 2.6, 1),
        (4, 'Quảng Bình', 'TP. Đồng Hới', 'Mốc 6.0 km', 6.0, 1),
        (5, 'Quảng Bình', 'TP. Đồng Hới', 'Mốc 6.1 km', 6.1, 1),
        (6, 'Quảng Bình', 'TP. Đồng Hới', 'Khu vực tắt', 2.0, 0)"
);
$service = new ShippingService($pdo, [
    'shipping' => [
        'cod_min_order' => 50000,
        'delivery_min_order' => 50000,
        'free_ship_min_order' => 150000,
        'free_ship_max_km' => 2.5,
        'fee_default' => 15000,
        'max_service_km' => 6.0,
    ],
    'service_area' => [
        'province' => 'Quảng Bình',
        'district' => 'TP. Đồng Hới',
    ],
]);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$quote = $service->quote(1, 50000);
$assert(
    $quote['giao_duoc'] && $quote['phi_ship_tam_tinh'] === 0
        && $quote['mien_phi'] && $quote['khoang_cach_km'] === 0.0,
    'Phú Hải at 0 km must have free delivery'
);

$quote = $service->quote(2, 50000);
$assert(
    $quote['giao_duoc'] && $quote['phi_ship_tam_tinh'] === 0 && $quote['mien_phi'],
    'Exactly 2.5 km must have free delivery'
);

$quote = $service->quote(3, 50000);
$assert(
    $quote['giao_duoc'] && $quote['phi_ship_tam_tinh'] === 15000
        && !$quote['mien_phi'] && $quote['cho_phep_cod'],
    '50,000 VND at 2.6 km must have standard fee and allow COD'
);

$quote = $service->quote(3, 49999);
$assert(
    !$quote['giao_duoc'] && !$quote['cho_phep_cod'],
    'Below-minimum order at 2.6 km must not be delivered'
);

$quote = $service->quote(3, 149999);
$assert(
    $quote['phi_ship_tam_tinh'] === 15000 && !$quote['mien_phi'],
    '149,999 VND beyond the free radius must have standard fee'
);

$quote = $service->quote(3, 150000);
$assert(
    $quote['phi_ship_tam_tinh'] === 0 && $quote['mien_phi'],
    '150,000 VND must be free at 2.6 km'
);

$quote = $service->quote(4, 50000);
$assert(
    $quote['giao_duoc'] && $quote['phi_ship_tam_tinh'] === 15000,
    'Delivery at exactly 6.0 km must be allowed with the standard fee'
);

$quote = $service->quote(4, 150000);
$assert(
    $quote['giao_duoc'] && $quote['phi_ship_tam_tinh'] === 0 && $quote['mien_phi'],
    'At least 150,000 VND must be free at the service-distance limit'
);

$quote = $service->quote(5, 150000);
$assert(!$quote['giao_duoc'], 'Distance beyond the service radius must not be delivered');

$quote = $service->quote(6, 50000);
$assert(!$quote['giao_duoc'], 'An inactive area must not be delivered');
echo "ShippingService tests passed: PhuHai-0km=free, 2.5km=free, 2.6km-50k/149999=15000, 2.6km-150k=free, 6.0km-50k=15000/150k=free, 6.1km=denied, inactive=denied\n";
