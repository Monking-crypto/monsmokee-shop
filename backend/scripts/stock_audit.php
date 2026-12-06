<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$backendRoot = dirname(__DIR__);
require_once $backendRoot . '/core/Env.php';
require_once $backendRoot . '/core/Database.php';
require_once $backendRoot . '/core/Logger.php';
require_once $backendRoot . '/app/Services/StockQuery.php';
require_once $backendRoot . '/app/Services/StockAuditService.php';

$arguments = array_slice($argv, 1);
if (array_diff($arguments, ['--json']) !== [] || count($arguments) > 1) {
    fwrite(STDERR, "Usage: php backend/scripts/stock_audit.php [--json]\n");
    exit(2);
}

try {
    $databaseConfig = require $backendRoot . '/config/database.php';
    $pdo = Database::connection($databaseConfig);
    $report = App\Services\StockAuditService::report(
        $pdo,
        App\Services\StockQuery::today()
    );

    if (in_array('--json', $arguments, true)) {
        fwrite(STDOUT, json_encode(
            $report,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        ) . PHP_EOL);
        exit(0);
    }

    foreach ($report as $group => $details) {
        fwrite(STDOUT, strtoupper($group) . ' (' . count($details['san_pham']) . ")\n");
        fwrite(STDOUT, 'Gợi ý: ' . $details['goi_y'] . "\n");
        foreach ($details['san_pham'] as $product) {
            fwrite(
                STDOUT,
                '- #' . $product['id'] . ' ' . $product['ten_san_pham']
                    . ' | cột=' . $product['ton_cot']
                    . ' | khả dụng=' . $product['so_luong_kha_dung']
                    . ' | hết hạn=' . $product['so_luong_het_han']
                    . ' | lô hợp lệ=' . $product['so_lo'] . "\n"
            );
        }
    }
} catch (Throwable $error) {
    Logger::error('Stock audit failed: ' . $error::class);
    fwrite(STDERR, "Không thể chạy kiểm tra tồn kho.\n");
    exit(1);
}
