<?php
namespace App\Exceptions;

use RuntimeException;
use Throwable;

/** Lỗi nghiệp vụ khi phân tích CV: tự render thành JSON với mã HTTP phù hợp. */
class CvParseException extends RuntimeException
{
    public function __construct(
        string $message,
        private int $statusCode = 422,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function render()
    {
        return response()->json(['message' => $this->getMessage()], $this->statusCode);
    }

    /** Lỗi đã được chủ động xử lý, không cần ghi log lỗi hệ thống. */
    public function report(): bool
    {
        return false;
    }
}
