<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Contract;

final class ApiError extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $userMessage,
        public readonly int $httpStatus,
        ?\Throwable $previous = null
    ) {
        parent::__construct($userMessage, 0, $previous);
    }

    /** @return array{code: string, message: string, data: array{status: int}} */
    public function toResponse(): array
    {
        return ['code' => $this->errorCode, 'message' => $this->getMessage(), 'data' => ['status' => $this->httpStatus]];
    }
}
