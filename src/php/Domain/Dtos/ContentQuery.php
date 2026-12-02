<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Domain\Dtos;

use VeraTag\Concrete\Contract\ApiError;

final readonly class ContentQuery
{
    public function __construct(
        public int $pageNumber,
        public int $pageSize,
        public string $searchText,
        public array $contentTypes,
        public array $disclosureTypes,
        public array $pageUrls,
        public array $issueImpacts,
        public ?bool $isDisclosed,
        public string $sortBy,
        public string $sortDir
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromQuery(array $data): self
    {
        $page = self::positive($data['pageNumber'] ?? '1', 100000, 'pageNumber');
        $size = self::positive($data['pageSize'] ?? '15', 100, 'pageSize');
        $search = $data['searchText'] ?? '';
        if (!is_string($search) || mb_strlen($search) > 200) {
            throw new ApiError('veratag_invalid_query', 'Invalid search text.', 400);
        }
        $disclosed = null;
        if (isset($data['isDisclosed'])) {
            if (!in_array($data['isDisclosed'], ['true', 'false', '1', '0', true, false], true)) {
                throw new ApiError('veratag_invalid_query', 'Invalid isDisclosed filter.', 400);
            }
            $disclosed = in_array($data['isDisclosed'], ['true', '1', true], true);
        }
        $by = $data['sortBy'] ?? 'ADDED_ORDER';
        $dir = $data['sortDir'] ?? 'desc';
        if (
            !is_string($by) || !in_array($by, ['ADDED_ORDER','PAGE_URL','CONTENT_TYPE','DISCLOSURE_TYPE'], true)
            || !is_string($dir) || !in_array($dir, ['asc','desc'], true)
        ) {
            throw new ApiError('veratag_invalid_query', 'Unsupported sort order.', 400);
        }
        return new self($page, $size, $search, self::strings($data['contentType'] ?? []), self::strings($data['disclosureType'] ?? []), self::strings($data['pageUrl'] ?? []), self::strings($data['issueImpact'] ?? []), $disclosed, $by, $dir);
    }

    public static function positive(mixed $raw, int $max, string $name): int
    {
        if (!is_string($raw) && !is_int($raw)) {
            throw new ApiError('veratag_invalid_query', 'Invalid ' . $name . '.', 400);
        }
        $value = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);
        if (!is_int($value)) {
            throw new ApiError('veratag_invalid_query', 'Invalid ' . $name . '.', 400);
        }
        return $value;
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        if (is_string($value)) {
            $value = $value === '' ? [] : [$value];
        }
        if (!is_array($value) || count($value) > 200) {
            throw new ApiError('veratag_invalid_query', 'Expected a filter list.', 400);
        }
        foreach ($value as $item) {
            if (!is_string($item) || mb_strlen($item) > 2048) {
                throw new ApiError('veratag_invalid_query', 'Invalid filter value.', 400);
            }
        }
        return array_values($value);
    }
}
