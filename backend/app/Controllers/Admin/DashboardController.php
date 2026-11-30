<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\AdminStatisticsException;
use App\Services\AdminStatisticsService;
use Logger;
use Request;
use Response;
use Throwable;

final class DashboardController
{
    public function __construct(private AdminStatisticsService $service)
    {
    }

    public function index(Request $request, array $params = []): void
    {
        try {
            Response::success('Tổng quan Dashboard', $this->service->dashboard());
        } catch (AdminStatisticsException $error) {
            Response::error($error->getMessage(), $error->httpStatus, $error->errors);
        } catch (Throwable $error) {
            Logger::error('Admin dashboard query failed: ' . $error::class);
            Response::error('Không thể tải Dashboard lúc này', 500);
        }
    }
}
