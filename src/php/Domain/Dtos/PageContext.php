<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Domain\Dtos;

final readonly class PageContext
{
    public function __construct(
        private string $pageUrl,
        private string $pageLanguage
    ) {
        if (!filter_var($pageUrl, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('Page URL is invalid.');
        }
    }

    public function origin(): string
    {
        $scheme = parse_url($this->pageUrl, PHP_URL_SCHEME);
        $host = parse_url($this->pageUrl, PHP_URL_HOST);
        $port = parse_url($this->pageUrl, PHP_URL_PORT);
        return $scheme . '://' . $host . ($port === null ? '' : ':' . $port);
    }

    public function requestUrl(): string
    {
        return $this->pageUrl;
    }

    /** @return list<string> */
    public function candidateUrls(): array
    {
        $base = strtok($this->pageUrl, '?#');
        if (!is_string($base)) {
            throw new \LogicException('Page URL has no base.');
        }
        $path = parse_url($base, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = '/';
        }
        $path = '/' . ltrim($path, '/');
        $origin = $this->origin();
        $pathVariants = $path === '/' ? ['/'] : [rtrim($path, '/'), rtrim($path, '/') . '/'];
        $candidates = [$base];
        foreach ($pathVariants as $candidate) {
            $candidates[] = $origin . $candidate;
            $candidates[] = $candidate;
        }
        // Stored addresses may carry non-ASCII characters that the request sends percent-encoded.
        return array_values(array_unique([...$candidates, ...array_map(rawurldecode(...), $candidates)]));
    }

    public function serverLanguage(): string
    {
        return $this->pageLanguage;
    }
}
