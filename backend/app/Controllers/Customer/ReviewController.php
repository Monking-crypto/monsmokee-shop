<?php
declare(strict_types=1);

namespace App\Controllers\Customer;

use App\Services\ReviewException;
use App\Services\ReviewService;
use Logger;
use Request;
use Response;
use Session;
use Throwable;

final class ReviewController
{
    public function __construct(private ReviewService $service)
    {
    }

    public function index(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->publicIndex(
                $this->positiveId($params['id'] ?? null, 'PRODUCT_NOT_FOUND'),
                $request->query
            ),
            'Đánh giá sản phẩm'
        );
    }

    public function create(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->create(
                (int) Session::get('user_id'),
                $this->positiveId($params['id'] ?? null, 'PRODUCT_NOT_FOUND'),
                $request->all()
            ),
            'Gửi đánh giá thành công',
            201
        );
    }

    public function updateMine(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->updateMine(
                (int) Session::get('user_id'),
                $this->positiveId($params['id'] ?? null, 'PRODUCT_NOT_FOUND'),
                $request->all()
            ),
            'Đã cập nhật đánh giá'
        );
    }

    public function deleteMine(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->deleteMine(
                (int) Session::get('user_id'),
                $this->positiveId($params['id'] ?? null, 'PRODUCT_NOT_FOUND')
            ),
            'Đã xóa đánh giá'
        );
    }

    private function respond(callable $action, string $successMessage, int $successStatus = 200): void
    {
        try {
            Response::success($successMessage, $action(), $successStatus);
        } catch (ReviewException $error) {
            Response::error($error->getMessage(), $error->httpStatus, $error->errors);
        } catch (Throwable $error) {
            Logger::error('Customer review operation failed: ' . $error::class);
            Response::error('Không thể xử lý đánh giá lúc này', 500);
        }
    }

    private function positiveId(mixed $value, string $code): int
    {
        if ((is_string($value) && ctype_digit($value) || is_int($value)) && (int) $value > 0) {
            return (int) $value;
        }
        throw new ReviewException(404, 'Không tìm thấy sản phẩm', ['code' => $code]);
    }
}
