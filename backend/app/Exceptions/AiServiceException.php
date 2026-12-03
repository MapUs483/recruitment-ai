<?php
namespace App\Exceptions;

use RuntimeException;
use Throwable;

/** AI Service không dùng được (mất kết nối, quá thời gian, lỗi hoặc trả dữ liệu không hợp lệ). */
class AiServiceException extends RuntimeException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
