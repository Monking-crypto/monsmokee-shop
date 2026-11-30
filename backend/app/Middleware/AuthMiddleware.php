<?php
declare(strict_types=1);

namespace App\Middleware;

use Request;
use Response;
use Session;
use PDO;

/**
 * Yêu cầu request có user_id và vai trò trong session.
 */
final class AuthMiddleware
{
    public static function isAuthenticated(): bool
    {
        $userId = Session::get('user_id');
        $role = Session::get('user_role');

        return is_numeric($userId)
            && (int) $userId > 0
            && is_string($role)
            && $role !== '';
    }

    public static function handle(Request $request, ?PDO $pdo = null): bool
    {
        if (!self::isAuthenticated()) {
            Response::error('Vui lòng đăng nhập để tiếp tục', 401);
            return false;
        }

        if (Session::get('user_role') !== 'Customer' || !$pdo instanceof PDO) {
            return true;
        }

        $query = $pdo->prepare(
            'SELECT u.trang_thai, v.ten_vai_tro
             FROM nguoi_dung u
             JOIN vai_tro v ON v.id = u.vai_tro_id
             WHERE u.id = ?
             LIMIT 1'
        );
        $query->execute([(int) Session::get('user_id')]);
        $user = $query->fetch(PDO::FETCH_ASSOC);
        if ($user !== false && $user['ten_vai_tro'] === 'Customer' && (int) $user['trang_thai'] === 1) {
            return true;
        }

        Session::destroy();
        if ($user !== false && $user['ten_vai_tro'] === 'Customer') {
            Response::error('Tài khoản khách hàng đã bị khóa', 401, ['code' => 'ACCOUNT_LOCKED']);
        } else {
            Response::error('Phiên đăng nhập không hợp lệ', 401, ['code' => 'SESSION_EXPIRED']);
        }
        return false;
    }
}
