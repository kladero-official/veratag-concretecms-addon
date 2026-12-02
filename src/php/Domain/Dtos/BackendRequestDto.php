<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Domain\Dtos;

use VeraTag\Concrete\Bootstrap\GeneratedBuildConfig;
use VeraTag\Concrete\Contract\ApiError;

final readonly class BackendRequestDto
{
    public function __construct(
        public string $method,
        public string $path,
        public string $apiKey,
        public ?array $body = null,
        public int $timeout = 20
    ) {
        if (
            !in_array($method, ['GET','PUT','PATCH','DELETE','POST'], true)
            || !preg_match('~^/cms-integrations/(?:pull-synchronization|render-script|push-api(?:/enabled)?|visitor-disclosure-language-settings)(?:\?version=[A-Za-z0-9.%_-]+)?$~D', $path)
            || $apiKey === '' || $timeout < 1 || $timeout > 30
        ) {
            throw new ApiError('veratag_invalid_backend_request', 'Invalid backend request.', 500);
        }
    }

    public function url(): string
    {
        $base = GeneratedBuildConfig::BACKEND_BASE_URL;
        if (!str_starts_with($base, 'https://')) {
            throw new ApiError('veratag_invalid_backend_endpoint', 'Backend URL must use HTTPS.', 500);
        }
        return rtrim($base, '/') . $this->path;
    }
}
