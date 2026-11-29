<?php
declare(strict_types=1);

require dirname(__DIR__) . '/core/Request.php';
require dirname(__DIR__) . '/core/Response.php';
require dirname(__DIR__) . '/core/Env.php';
require dirname(__DIR__) . '/app/Services/ShippingService.php';
require dirname(__DIR__) . '/app/Services/StoreHotline.php';
require dirname(__DIR__) . '/app/Controllers/Customer/LocationController.php';

use App\Controllers\Customer\LocationController;
use App\Services\ShippingService;
use App\Services\StoreHotline;

$pdo = new PDO('sqlite::memory:');
$hotlineFromEnvironment = getenv('STORE_HOTLINE');
$temporaryEnvFile = tempnam(sys_get_temp_dir(), 'store-info-env-');
if ($temporaryEnvFile === false) {
    throw new RuntimeException('Could not create temporary environment file.');
}
try {
    $envValue = $hotlineFromEnvironment === false ? '' : $hotlineFromEnvironment;
    if (file_put_contents($temporaryEnvFile, 'STORE_HOTLINE=' . $envValue . PHP_EOL) === false) {
        throw new RuntimeException('Could not write temporary environment file.');
    }
    Env::load($temporaryEnvFile);
    $business = require dirname(__DIR__) . '/config/business.php';
} finally {
    if (is_file($temporaryEnvFile)) {
        unlink($temporaryEnvFile);
    }
}
$controller = new LocationController($pdo, new ShippingService($pdo, $business), $business);

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/store-info';
$_SERVER['SCRIPT_NAME'] = '/index.php';
http_response_code(200);
ob_start();
$controller->storeInfo(new Request());
$response = json_decode((string) ob_get_clean(), true);
$data = $response['data'] ?? [];

$expectedWindows = [
    ['gio_bat_dau' => '07:00', 'gio_ket_thuc' => '12:00'],
    ['gio_bat_dau' => '13:00', 'gio_ket_thuc' => '21:30'],
];
$expectedHotline = StoreHotline::normalize(
    $hotlineFromEnvironment === false ? null : $hotlineFromEnvironment
);

if (
    http_response_code() !== 200
    || ($response['success'] ?? false) !== true
    || ($data['dia_chi'] ?? null) !== '423 Quang Trung, Phường Phú Hải, TP. Đồng Hới'
    || ($data['gio_mo_cua'] ?? null) !== '07:00'
    || ($data['gio_dong_cua'] ?? null) !== '21:30'
    || ($data['ngay_hoat_dong'] ?? null) !== 'Thứ 2 đến Chủ nhật'
    || ($data['khung_gio_nhan_click_collect'] ?? null) !== $expectedWindows
    || ($data['hotline'] ?? null) !== $expectedHotline
    || StoreHotline::normalize('not-a-phone') !== null
    || StoreHotline::normalize('++invalid') !== null
    || StoreHotline::normalize(str_repeat('1', 7)) !== null
    || StoreHotline::normalize(str_repeat('1', 16)) !== null
    || (
        is_string($hotlineFromEnvironment)
        && StoreHotline::normalize($hotlineFromEnvironment . ' ext') !== $expectedHotline
    )
    || (
        is_string($hotlineFromEnvironment)
        && StoreHotline::normalize('+' . $hotlineFromEnvironment) !== '+' . $expectedHotline
    )
) {
    throw new RuntimeException('Store-info response does not match the confirmed store schedule.');
}

$business['store']['phone'] = StoreHotline::normalize('invalid');
$invalidHotlineController = new LocationController(
    $pdo,
    new ShippingService($pdo, $business),
    $business
);
http_response_code(200);
ob_start();
$invalidHotlineController->storeInfo(new Request());
$invalidHotlineResponse = json_decode((string) ob_get_clean(), true);
$invalidHotlineData = $invalidHotlineResponse['data'] ?? [];
if (
    !array_key_exists('hotline', $invalidHotlineData)
    || $invalidHotlineData['hotline'] !== null
) {
    throw new RuntimeException('Invalid hotline must be returned as null.');
}

echo "Store-info tests passed: valid/missing/invalid hotline handling, schedule and pickup windows=200\n";
