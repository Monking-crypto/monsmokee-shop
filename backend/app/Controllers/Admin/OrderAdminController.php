<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\OrderAdminException;
use App\Services\OrderAdminService;
use Logger;
use Request;
use Response;
use Session;
use Throwable;

final class OrderAdminController
{
    public function __construct(private OrderAdminService $service)
    {
    }

    public function index(Request $request, array $params = []): void
    {
        $this->respond(fn(): array => $this->service->index($request->query), 'Danh sách đơn hàng');
    }

    public function show(Request $request, array $params = []): void
    {
        $orderId = $this->orderId($params['id'] ?? null);
        $this->respond(fn(): array => $this->service->show($orderId), 'Chi tiết đơn hàng');
    }

    public function summary(Request $request, array $params = []): void
    {
        $this->respond(fn(): array => $this->service->summary(), 'Tổng quan đơn hàng');
    }

    public function confirm(Request $request, array $params = []): void
    {
        $orderId = $this->orderId($params['id'] ?? null);
        $adminId = (int) Session::get('user_id');
        $this->respond(fn(): array => $this->service->confirm($orderId, $adminId), 'Đã xác nhận đơn hàng');
    }

    public function complete(Request $request, array $params = []): void
    {
        $orderId = $this->orderId($params['id'] ?? null);
        $adminId = (int) Session::get('user_id');
        $this->respond(fn(): array => $this->service->complete($orderId, $adminId), 'Đã hoàn tất đơn hàng');
    }

    public function cancel(Request $request, array $params = []): void
    {
        $orderId = $this->orderId($params['id'] ?? null);
        $input = $request->all();
        $reason = $input['ly_do'] ?? null;
        $adminId = (int) Session::get('user_id');
        $this->respond(
            fn(): array => $this->service->cancel(
                $orderId,
                is_string($reason) ? $reason : '',
                $adminId
            ),
            'Đã hủy đơn hàng'
        );
    }

    private function respond(callable $action, string $successMessage): void
    {
        try {
            Response::success($successMessage, $action());
        } catch (OrderAdminException $error) {
            Response::error($error->getMessage(), $error->httpStatus, $error->errors);
        } catch (Throwable $error) {
            Logger::error('Admin order operation failed: ' . $error::class);
            Response::error('Không thể xử lý đơn hàng lúc này', 500);
        }
    }

    private function orderId(mixed $value): int
    {
        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }
        if (is_int($value) && $value > 0) {
            return $value;
        }
        throw new OrderAdminException(404, 'Không tìm thấy đơn hàng', ['code' => 'ORDER_NOT_FOUND']);
    }
}
