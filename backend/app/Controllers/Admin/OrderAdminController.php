<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\OrderAdminException;
use App\Services\OrderAdminService;
use App\Services\OrderNotificationService;
use Logger;
use Request;
use Response;
use Session;
use Throwable;

final class OrderAdminController
{
    public function __construct(
        private OrderAdminService $service,
        private ?OrderNotificationService $notifications = null
    ) {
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
        $input = $request->all();
        $this->respond(function () use ($orderId, $adminId, $input): array {
            $result = $this->service->confirm($orderId, $adminId, $input);
            $this->notifyAfterResponse($orderId, OrderNotificationService::CONFIRMED);
            return $result;
        }, 'Đã xác nhận đơn hàng');
    }

    public function updateDeliveryWindow(Request $request, array $params = []): void
    {
        $orderId = $this->orderId($params['id'] ?? null);
        $adminId = (int) Session::get('user_id');
        $input = $request->all();
        $this->respond(function () use ($orderId, $adminId, $input): array {
            $result = $this->service->updateDeliveryWindow($orderId, $adminId, $input);
            $this->notifyAfterResponse($orderId, OrderNotificationService::DELIVERY_WINDOW_UPDATED);
            return $result;
        }, 'Đã cập nhật khung giờ giao hàng');
    }

    public function complete(Request $request, array $params = []): void
    {
        $orderId = $this->orderId($params['id'] ?? null);
        $adminId = (int) Session::get('user_id');
        $this->respond(function () use ($orderId, $adminId): array {
            $result = $this->service->complete($orderId, $adminId);
            $this->notifyAfterResponse($orderId, OrderNotificationService::COMPLETED);
            return $result;
        }, 'Đã hoàn tất đơn hàng');
    }

    public function cancel(Request $request, array $params = []): void
    {
        $orderId = $this->orderId($params['id'] ?? null);
        $input = $request->all();
        $reason = $input['ly_do'] ?? null;
        $adminId = (int) Session::get('user_id');
        $this->respond(
            function () use ($orderId, $reason, $adminId): array {
                $result = $this->service->cancel(
                    $orderId,
                    is_string($reason) ? $reason : '',
                    $adminId
                );
                $this->notifyAfterResponse($orderId, OrderNotificationService::STORE_CANCELLED);
                return $result;
            },
            'Đã hủy đơn hàng'
        );
    }

    private function notifyAfterResponse(int $orderId, string $event): void
    {
        if ($this->notifications === null) {
            return;
        }
        Response::afterResponse(fn(): mixed => $this->notifications->notify($orderId, $event));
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
