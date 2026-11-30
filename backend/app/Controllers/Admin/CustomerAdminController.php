<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\CustomerAdminException;
use App\Services\CustomerAdminService;
use Logger;
use Request;
use Response;
use Session;
use Throwable;

final class CustomerAdminController
{
    public function __construct(private CustomerAdminService $service)
    {
    }

    public function index(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->index($request->query),
            'Danh sách khách hàng'
        );
    }

    public function show(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->show($this->customerId($params['id'] ?? null)),
            'Chi tiết khách hàng'
        );
    }

    public function lock(Request $request, array $params = []): void
    {
        $reason = $request->input('ly_do');
        if (!is_string($reason)) {
            Response::error(
                'Lý do khóa không hợp lệ',
                422,
                ['ly_do' => 'Vui lòng cung cấp lý do khóa tối đa 255 ký tự']
            );
            return;
        }

        $this->respond(
            function () use ($params, $reason): array {
                $customerId = $this->customerId($params['id'] ?? null);
                $result = $this->service->lock(
                    $customerId,
                    $reason,
                    (int) Session::get('user_id')
                );
                $this->audit('customer.lock', $customerId);
                return $result;
            },
            'Đã khóa tài khoản khách hàng'
        );
    }

    public function unlock(Request $request, array $params = []): void
    {
        $this->respond(
            function () use ($params): array {
                $customerId = $this->customerId($params['id'] ?? null);
                $result = $this->service->unlock(
                    $customerId,
                    (int) Session::get('user_id')
                );
                $this->audit('customer.unlock', $customerId);
                return $result;
            },
            'Đã mở khóa tài khoản khách hàng'
        );
    }

    private function respond(callable $action, string $successMessage): void
    {
        try {
            Response::success($successMessage, $action());
        } catch (CustomerAdminException $error) {
            Response::error($error->getMessage(), $error->httpStatus, $error->errors);
        } catch (Throwable $error) {
            Logger::error('Admin customer operation failed: ' . $error::class);
            Response::error('Không thể xử lý khách hàng lúc này', 500);
        }
    }

    private function customerId(mixed $value): int
    {
        if (
            (is_string($value) && ctype_digit($value) || is_int($value))
            && (int) $value > 0
        ) {
            return (int) $value;
        }
        throw new CustomerAdminException(
            404,
            'Không tìm thấy khách hàng',
            ['code' => 'CUSTOMER_NOT_FOUND']
        );
    }

    private function audit(string $action, int $customerId): void
    {
        Logger::write(
            'admin_audit.log',
            'admin_id=' . (int) Session::get('user_id')
                . ' action=' . $action
                . ' customer_id=' . $customerId
        );
    }
}
