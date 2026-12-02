<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Domain\Dtos;

final readonly class BackendResponseDto
{
    public function __construct(public int $status, public string $statusText, public string $body)
    {
    }

    public function successful(): bool
    {
        return $this->status >= 200 && $this->status <= 299;
    }
}
