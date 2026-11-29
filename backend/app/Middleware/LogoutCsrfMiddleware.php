<?php
declare(strict_types=1);

namespace App\Middleware;

use CsrfMiddleware;
use Request;
use Session;

final class LogoutCsrfMiddleware
{
    public static function handle(Request $request): bool
    {
        if (!Session::hasLogoutState()) {
            return true;
        }

        return CsrfMiddleware::handle($request);
    }
}
