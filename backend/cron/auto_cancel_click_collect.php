<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/scripts/auto_cancel_click_collect.php';
