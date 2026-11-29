<?php
declare(strict_types=1);

namespace App\Controllers\Customer;

use App\Services\CustomerOrderException;
use App\Services\CustomerOrderService;
use Logger;
use Request;
use Response;
use Session;
use Throwable;

final class CustomerOrderController
{
    public function __construct(private CustomerOrderService $service)
    {
    }

    public function index(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->index((int) Session::get('user_id'), $request->query),
            'Danh sách đơn hàng của bạn'
        );
    }

    public function show(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->show(
                (int) Session::get('user_id'),
                $this->orderId($params['id'] ?? null)
            ),
            'Chi tiết đơn hàng'
        );
    }

    public function cancel(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->cancel(
                (int) Session::get('user_id'),
                $this->orderId($params['id'] ?? null),
                $request->input('ly_do')
            ),
            'Đã hủy đơn hàng'
        );
    }

    private function respond(callable $action, string $successMessage): void
    {
        try {
            Response::success($successMessage, $action());
        } catch (CustomerOrderException $error) {
            Response::error($error->getMessage(), $error->httpStatus, $error->errors);
        } catch (Throwable $error) {
            Logger::error('Customer order operation failed: ' . $error::class);
            Response::error('Không thể xử lý đơn hàng lúc này', 500);
        }
    }

    private function orderId(mixed $value): int
    {
        if ((is_string($value) && ctype_digit($value) || is_int($value)) && (int) $value > 0) {
            return (int) $value;
        }
        throw new CustomerOrderException(404, 'Không tìm thấy đơn hàng', [
            'code' => 'ORDER_NOT_FOUND',
        ]);
    }
}
