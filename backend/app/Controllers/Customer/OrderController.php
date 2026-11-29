<?php
declare(strict_types=1);

namespace App\Controllers\Customer;

use App\Services\CheckoutException;
use App\Services\CheckoutService;
use DateTimeImmutable;
use DateTimeZone;
use Logger;
use Request;
use Response;
use Session;
use Throwable;

final class OrderController
{
    public function __construct(
        private CheckoutService $checkoutService,
        private DateTimeZone $timezone
    ) {
    }

    public function create(Request $request, array $params = []): void
    {
        $now = $this->requestTime($request);
        if ($now instanceof CheckoutException) {
            $this->respondException($now);
            return;
        }

        $idempotencyKey = $request->header('Idempotency-Key');
        if ($idempotencyKey !== null && !is_string($idempotencyKey)) {
            $this->respondException(new CheckoutException(422, 'Idempotency-Key không hợp lệ'));
            return;
        }

        try {
            $result = $this->checkoutService->createOrder(
                (int) Session::get('user_id'),
                $request->all(),
                $idempotencyKey,
                $now
            );
            Response::success(
                $result['idempotent'] ? 'Đơn hàng đã được tạo trước đó' : 'Đặt hàng thành công',
                [
                    'order' => $result['order'],
                    'idempotent' => $result['idempotent'],
                ],
                $result['idempotent'] ? 200 : 201
            );
        } catch (CheckoutException $error) {
            $this->respondException($error);
        } catch (Throwable $error) {
            Logger::error('Order creation failed: ' . $error::class);
            Response::error('Không thể đặt hàng lúc này', 500);
        }
    }

    private function requestTime(Request $request): DateTimeImmutable|CheckoutException
    {
        $nowValue = $request->query['now'] ?? null;
        if ($nowValue === null) {
            return new DateTimeImmutable('now', $this->timezone);
        }
        if (\Env::get('APP_ENV', 'production') !== 'development') {
            return new CheckoutException(422, 'Tham số now chỉ được dùng trong môi trường development');
        }
        if (
            !is_string($nowValue)
            || !preg_match('/^\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}:\d{2})?$/', $nowValue)
        ) {
            return new CheckoutException(422, 'Tham số now không hợp lệ', [
                'now' => 'Dùng YYYY-MM-DD hoặc YYYY-MM-DDTHH:mm:ss',
            ]);
        }
        try {
            return new DateTimeImmutable($nowValue, $this->timezone);
        } catch (\Exception) {
            return new CheckoutException(422, 'Tham số now không hợp lệ', [
                'now' => 'Dùng YYYY-MM-DD hoặc YYYY-MM-DDTHH:mm:ss',
            ]);
        }
    }

    private function respondException(CheckoutException $error): void
    {
        Response::json(
            false,
            $error->getMessage(),
            $error->data,
            $error->errors === [] ? null : $error->errors,
            $error->httpStatus
        );
    }
}
