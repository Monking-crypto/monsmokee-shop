<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\AdminStatisticsException;
use App\Services\AdminStatisticsService;
use Logger;
use Request;
use Response;
use Throwable;

final class StatisticsController
{
    public function __construct(private AdminStatisticsService $service)
    {
    }

    public function revenue(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->revenue($request->query),
            'Thống kê doanh thu'
        );
    }

    public function topProducts(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->topProducts($request->query),
            'Sản phẩm bán chạy'
        );
    }

    public function orders(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->orders($request->query),
            'Thống kê đơn hàng'
        );
    }

    public function inventory(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->inventory(),
            'Thống kê tồn kho'
        );
    }

    public function customers(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->customers($request->query),
            'Thống kê khách hàng'
        );
    }

    private function respond(callable $action, string $successMessage): void
    {
        try {
            Response::success($successMessage, $action());
        } catch (AdminStatisticsException $error) {
            Response::error($error->getMessage(), $error->httpStatus, $error->errors);
        } catch (Throwable $error) {
            Logger::error('Admin statistics query failed: ' . $error::class);
            Response::error('Không thể tải thống kê lúc này', 500);
        }
    }
}
