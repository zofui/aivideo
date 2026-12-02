<?php

declare(strict_types=1);

namespace App\Exception;

use App\Common\StatusCode;
use RuntimeException;

/**
 * 携带上游错误码与重置时间，供 API Key 故障转移判断。
 */
class UpstreamApiException extends RuntimeException
{
    public function __construct(
        string $message,
        private int $httpStatus = 0,
        private string $apiErrorCode = '',
        private string $resetTime = ''
    ) {
        parent::__construct($message, StatusCode::ERROR);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getApiErrorCode(): string
    {
        return $this->apiErrorCode;
    }

    public function getResetTime(): string
    {
        return $this->resetTime;
    }
}
