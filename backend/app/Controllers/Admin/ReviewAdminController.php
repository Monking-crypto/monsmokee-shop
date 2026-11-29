<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Services\ReviewException;
use App\Services\ReviewService;
use Logger;
use Request;
use Response;
use Throwable;

final class ReviewAdminController
{
    public function __construct(private ReviewService $service)
    {
    }

    public function index(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->adminIndex($request->query),
            'Danh sách đánh giá'
        );
    }

    public function setVisibility(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->setVisibility(
                $this->reviewId($params['id'] ?? null),
                $request->input('trang_thai_hien_thi')
            ),
            'Đã cập nhật trạng thái đánh giá'
        );
    }

    public function delete(Request $request, array $params = []): void
    {
        $this->respond(
            fn(): array => $this->service->deleteAdmin($this->reviewId($params['id'] ?? null)),
            'Đã xóa đánh giá'
        );
    }

    private function respond(callable $action, string $successMessage): void
    {
        try {
            Response::success($successMessage, $action());
        } catch (ReviewException $error) {
            Response::error($error->getMessage(), $error->httpStatus, $error->errors);
        } catch (Throwable $error) {
            Logger::error('Admin review operation failed: ' . $error::class);
            Response::error('Không thể xử lý đánh giá lúc này', 500);
        }
    }

    private function reviewId(mixed $value): int
    {
        if ((is_string($value) && ctype_digit($value) || is_int($value)) && (int) $value > 0) {
            return (int) $value;
        }
        throw new ReviewException(404, 'Không tìm thấy đánh giá', [
            'code' => 'REVIEW_NOT_FOUND',
        ]);
    }
}
