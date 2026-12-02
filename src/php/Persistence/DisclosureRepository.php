<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Persistence;

use Concrete\Core\Database\Connection\Connection;
use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Contract\JsonDecoder;
use VeraTag\Concrete\Contract\JsonEncoder;
use VeraTag\Concrete\Domain\Dtos\ContentQuery;
use VeraTag\Concrete\Domain\Dtos\PageContext;
use VeraTag\Concrete\Domain\Dtos\PullSnapshotDto;

final readonly class DisclosureRepository
{
    public function __construct(private Connection $db, private JsonDecoder $json)
    {
    }

    public function replaceSnapshot(PullSnapshotDto $snapshot): int
    {
        $this->db->beginTransaction();
        try {
            $this->db->executeStatement('DELETE FROM VeratagDisclosures');
            $this->db->executeStatement('DELETE FROM VeratagDictionaries');
            $this->storeDictionary('channel', $snapshot->channel);
            foreach (['configuration' => $snapshot->configurations, 'placement' => $snapshot->placements, 'template' => $snapshot->templates] as $kind => $entries) {
                foreach ($entries as $ref => $entry) {
                    $this->storeDictionary($kind . ':' . $ref, $entry);
                }
            }
            foreach ($snapshot->pages as $page) {
                foreach ($page['content'] as $item) {
                    $this->saveContent($page['pageUrl'], $item);
                }
            }
            $this->db->commit();
            return $snapshot->contentCount();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function storeDictionary(string $key, array $data): void
    {
        $this->db->executeStatement('DELETE FROM VeratagDictionaries WHERE dictionaryKey = ?', [$key]);
        $this->db->insert('VeratagDictionaries', ['dictionaryKey' => $key, 'dataJson' => JsonEncoder::encode($data)]);
    }

    public function removeDictionary(string $key): void
    {
        $this->db->executeStatement('DELETE FROM VeratagDictionaries WHERE dictionaryKey = ?', [$key]);
    }

    public function loadDictionary(string $key): ?array
    {
        $value = $this->db->fetchOne('SELECT dataJson FROM VeratagDictionaries WHERE dictionaryKey = ?', [$key]);
        return $value === false ? null : $this->json->decodeObject($value);
    }

    public function saveContent(string $pageUrl, array $item): void
    {
        if (!is_string($item['contentId'] ?? null) || $item['contentId'] === '') {
            throw new ApiError('veratag_invalid_content', 'Content requires an identifier.', 400);
        }
        PullSnapshotDto::pageUrl($pageUrl);
        if (strlen($item['contentId']) > 2048) {
            throw new ApiError('veratag_invalid_content', 'Content requires a valid page URL and identifier.', 400);
        }
        $key = hash('sha256', $pageUrl . "\0" . $item['contentId']);
        $currentOrder = $this->db->fetchOne('SELECT addedOrder FROM VeratagDisclosures WHERE recordKey = ?', [$key]);
        $nextOrder = $currentOrder === false
            ? (int) $this->db->fetchOne('SELECT COALESCE(MAX(addedOrder), 0) + 1 FROM VeratagDisclosures')
            : (int) $currentOrder;
        $this->db->executeStatement('DELETE FROM VeratagDisclosures WHERE recordKey = ?', [$key]);
        $this->db->insert('VeratagDisclosures', [
            'recordKey' => $key, 'pageUrl' => $pageUrl, 'addedOrder' => $nextOrder,
            'contentJson' => JsonEncoder::encode($item),
        ]);
    }

    /** @return ?array<string, mixed> */
    public function findContent(string $pageUrl, string $contentId): ?array
    {
        $key = hash('sha256', $pageUrl . "\0" . $contentId);
        $json = $this->db->fetchOne('SELECT contentJson FROM VeratagDisclosures WHERE recordKey = ?', [$key]);
        return is_string($json) ? $this->json->decodeObject($json) : null;
    }

    public function removeContent(string $pageUrl, string $contentId): void
    {
        $this->db->executeStatement('DELETE FROM VeratagDisclosures WHERE recordKey = ?', [hash('sha256', $pageUrl . "\0" . $contentId)]);
    }

    /** @return list<array<string, mixed>> */
    public function findForPage(PageContext $page): array
    {
        $found = [];
        foreach ($page->candidateUrls() as $url) {
            foreach ($this->db->fetchAllAssociative('SELECT contentJson FROM VeratagDisclosures WHERE pageUrl = ?', [$url]) as $row) {
                $found[] = $this->json->decodeObject($row['contentJson']);
            }
        }
        return $found;
    }

    public function count(): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM VeratagDisclosures');
    }

    /** @return list<array<string, mixed>> */
    public function allContent(): array
    {
        $rows = $this->db->fetchAllAssociative('SELECT recordKey, pageUrl, addedOrder, contentJson FROM VeratagDisclosures ORDER BY addedOrder ASC, recordKey ASC');
        $items = [];
        foreach ($rows as $row) {
            $item = $this->json->decodeObject($row['contentJson']);
            $item['id'] = $row['recordKey'];
            $item['addedOrder'] = (int) $row['addedOrder'];
            $item['pageUrl'] = $row['pageUrl'];
            $items[] = $item;
        }
        return $items;
    }

    public function search(ContentQuery $query): array
    {
        $overview = [];
        foreach ($this->allContent() as $item) {
            $configRef = $item['configurationRef'] ?? null;
            if (is_string($configRef) && trim($configRef) !== '') {
                $configuration = $this->loadDictionary('configuration:' . $configRef);
                $item['configurationName'] = is_array($configuration) ? ($configuration['name'] ?? null) : null;
                $item['issues'] = array_merge($item['issues'], $this->configurationIssues($configuration));
            } else {
                $item['configurationName'] = null;
            }
            $overview[] = $item;
        }
        $content = array_values(array_filter($overview, static function (array $item) use ($query): bool {
            if ($query->contentTypes !== [] && !in_array($item['contentType'] ?? '', $query->contentTypes, true)) {
                return false;
            }
            if ($query->disclosureTypes !== [] && !in_array($item['disclosureType'] ?? '', $query->disclosureTypes, true)) {
                return false;
            }
            if ($query->pageUrls !== [] && !in_array($item['pageUrl'] ?? '', $query->pageUrls, true)) {
                return false;
            }
            if ($query->isDisclosed !== null && (isset($item['configurationRef']) ? ($item['shouldBeDisclosed'] ?? false) : null) !== $query->isDisclosed) {
                return false;
            }
            if ($query->issueImpacts !== []) {
                $impacts = array_column($item['issues'] ?? [], 'impact');
                if (array_intersect($query->issueImpacts, $impacts) === []) {
                    return false;
                }
            }
            if ($query->searchText !== '') {
                $haystack = JsonEncoder::encode($item);
                if (mb_stripos($haystack, $query->searchText) === false) {
                    return false;
                }
            }
            return true;
        }));
        $sortField = match ($query->sortBy) {
            'PAGE_URL' => 'pageUrl',
            'CONTENT_TYPE' => 'contentType',
            'DISCLOSURE_TYPE' => 'disclosureType',
            'ADDED_ORDER' => 'addedOrder',
        };
        usort($content, static function (array $a, array $b) use ($sortField, $query): int {
            $compare = ($a[$sortField] ?? '') <=> ($b[$sortField] ?? '');
            return $query->sortDir === 'asc' ? $compare : -$compare;
        });
        $total = count($content);
        $pages = (int) ceil($total / $query->pageSize);
        $offset = ($query->pageNumber - 1) * $query->pageSize;
        $entries = array_map(static function (array $item): array {
            return [
                'id' => $item['contentId'],
                'pageUrl' => $item['pageUrl'],
                'contentType' => $item['contentType'],
                'contentHtmlTag' => $item['contentHtmlTag'],
                'contentDisplay' => $item['contentDisplay'],
                'disclosureType' => $item['disclosureType'] ?? null,
                'configurationRef' => $item['configurationRef'] ?? null,
                'configurationName' => $item['configurationName'],
                'isDisclosed' => isset($item['configurationRef']) ? ($item['shouldBeDisclosed'] ?? false) : null,
                'issues' => $item['issues'],
            ];
        }, array_slice($content, $offset, $query->pageSize));
        return [
            'content' => $entries,
            'totalPages' => $pages,
            'totalElements' => $total,
            'pageNumber' => $query->pageNumber - 1,
            'pageSize' => $query->pageSize,
            'first' => $query->pageNumber === 1,
            'last' => $query->pageNumber >= $pages,
            'numberOfElements' => count($entries),
            'empty' => $entries === [],
        ];
    }

    /** Issues from the selected configuration, placements and text templates remain current after incremental updates. */
    private function configurationIssues(?array $configuration): array
    {
        if ($configuration === null) {
            return [];
        }
        $issues = $configuration['issues'] ?? [];
        if (!is_array($issues) || !array_is_list($issues)) {
            throw new ApiError('veratag_invalid_issues', 'Stored configuration issues are invalid.', 500);
        }
        foreach ($configuration['placementRefs'] ?? [] as $reference) {
            if (!is_string($reference)) {
                throw new ApiError('veratag_invalid_placement_ref', 'Stored placement reference is invalid.', 500);
            }
            $placement = $this->loadDictionary('placement:' . $reference);
            if ($placement !== null) {
                $issues = array_merge($issues, $placement['issues'] ?? []);
            }
        }
        $templateReferences = [];
        foreach ($configuration['slots'] ?? [] as $translations) {
            foreach ($translations as $definition) {
                if (is_string($definition['templateRef'] ?? null)) {
                    $templateReferences[$definition['templateRef']] = true;
                }
            }
        }
        foreach (array_keys($templateReferences) as $reference) {
            $template = $this->loadDictionary('template:' . $reference);
            if ($template !== null) {
                $issues = array_merge($issues, $template['issues'] ?? []);
            }
        }
        return $issues;
    }

    public function pageUrlOptions(): array
    {
        $options = [];
        foreach ($this->db->fetchAllAssociative('SELECT pageUrl, COUNT(*) AS total FROM VeratagDisclosures GROUP BY pageUrl ORDER BY pageUrl') as $row) {
            $options[] = ['pageUrl' => $row['pageUrl'], 'contentCount' => (int) $row['total']];
        }
        return ['pageUrls' => $options];
    }

    public function snapshot(): array
    {
        $maps = ['configurations' => [], 'placements' => [], 'textTemplates' => []];
        foreach ($this->db->fetchAllAssociative('SELECT dictionaryKey, dataJson FROM VeratagDictionaries') as $row) {
            foreach (['configuration:' => 'configurations', 'placement:' => 'placements', 'template:' => 'textTemplates'] as $prefix => $kind) {
                if (str_starts_with($row['dictionaryKey'], $prefix)) {
                    $maps[$kind][substr($row['dictionaryKey'], strlen($prefix))] = $this->json->decodeObject($row['dataJson']);
                }
            }
        }
        $pages = [];
        foreach ($this->allContent() as $item) {
            $url = $item['pageUrl'];
            unset($item['pageUrl'], $item['id'], $item['addedOrder']);
            $pages[$url][] = $item;
        }
        $resultPages = [];
        foreach ($pages as $url => $items) {
            $resultPages[] = ['pageUrl' => $url, 'content' => $items];
        }
        return [
            'channelDetails' => $this->loadDictionary('channel') ?? ['displayName' => '', 'paths' => new \stdClass(), 'pushApiStatus' => new \stdClass()],
            'configurations' => $maps['configurations'] === [] ? new \stdClass() : $maps['configurations'],
            'placements' => $maps['placements'] === [] ? new \stdClass() : $maps['placements'],
            'textTemplates' => $maps['textTemplates'] === [] ? new \stdClass() : $maps['textTemplates'],
            'pages' => $resultPages,
        ];
    }

    public function reset(): void
    {
        $this->db->executeStatement('DELETE FROM VeratagDisclosures');
        $this->db->executeStatement('DELETE FROM VeratagDictionaries');
    }
}
