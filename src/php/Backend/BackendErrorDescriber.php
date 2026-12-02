<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Backend;

use VeraTag\Concrete\Domain\Dtos\BackendResponseDto;

final class BackendErrorDescriber
{
    public function describe(BackendResponseDto $response): string
    {
        $label = $response->status . ($response->statusText === '' ? '' : ' ' . $response->statusText);
        $decoded = json_decode($response->body);
        if ($decoded instanceof \stdClass && isset($decoded->message) && is_string($decoded->message) && trim($decoded->message) !== '') {
            return '(' . $label . ') - ' . trim($decoded->message);
        }
        $excerpt = mb_substr(trim(strip_tags($response->body)), 0, 200);
        return '(' . $label . ') - ' . ($excerpt === '' ? 'Backend request failed without details.' : $excerpt);
    }
}
