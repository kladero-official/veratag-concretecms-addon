<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Domain\Dtos;

final readonly class PreparedDisclosureDto
{
    public function __construct(public array $payload, public array $renderScripts)
    {
    }

    public function hasContent(): bool
    {
        return isset($this->payload['contentRecords']) && $this->payload['contentRecords'] !== [];
    }
}
