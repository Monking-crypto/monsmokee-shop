<?php
declare(strict_types=1);

/**
 * Trả JSON theo một envelope duy nhất.
 */
final class Response
{
    private static array $afterResponseCallbacks = [];
    private static bool $shutdownHandlerRegistered = false;

    public static function json(
        bool $success,
        string $message,
        mixed $data = null,
        array|object|null $errors = null,
        int $status = 200
    ): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        $json = json_encode([
            'success' => $success,
            'message' => $message,
            'data' => $data,
            'errors' => $errors,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (self::$afterResponseCallbacks !== []) {
            if (function_exists('apache_setenv')) {
                apache_setenv('no-gzip', '1');
            }
            ini_set('zlib.output_compression', '0');
            ignore_user_abort(true);
            header('Connection: close');
            header('Content-Length: ' . strlen($json));
        }
        echo $json;
    }

    public static function success(string $message = 'Thành công', mixed $data = null, int $status = 200): void
    {
        self::json(true, $message, $data, null, $status);
    }

    public static function error(string $message, int $status = 400, array|object|null $errors = null): void
    {
        self::json(false, $message, null, $errors, $status);
    }

    public static function notImplemented(string $message = 'Tính năng đang được phát triển'): void
    {
        self::error($message, 501);
    }

    public static function afterResponse(callable $callback): void
    {
        self::$afterResponseCallbacks[] = $callback;
        if (!self::$shutdownHandlerRegistered) {
            register_shutdown_function([self::class, 'finishResponseAndRunCallbacks']);
            self::$shutdownHandlerRegistered = true;
        }
    }

    public static function finishResponseAndRunCallbacks(): void
    {
        if (self::$afterResponseCallbacks === []) {
            return;
        }

        ignore_user_abort(true);
        if (!headers_sent()) {
            header('Connection: close');
            if (ob_get_level() === 1) {
                $body = ob_get_contents();
                if (is_string($body)) {
                    header('Content-Length: ' . strlen($body));
                }
            }
        }
        while (ob_get_level() > 0) {
            if (!@ob_end_flush()) {
                break;
            }
        }
        flush();
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $callbacks = self::$afterResponseCallbacks;
        self::$afterResponseCallbacks = [];
        foreach ($callbacks as $callback) {
            try {
                $callback();
            } catch (Throwable) {
                if (class_exists('Logger')) {
                    Logger::error('Post-response operation failed');
                }
            }
        }
    }
}
