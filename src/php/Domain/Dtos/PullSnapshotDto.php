<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Domain\Dtos;

use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Domain\Enums\LanguageMode;
use VeraTag\Concrete\Domain\Enums\SupportedDisclosureLanguage;

final readonly class PullSnapshotDto
{
    private function __construct(
        public array $channel,
        public array $configurations,
        public array $placements,
        public array $templates,
        public array $pages
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromJsonObject(array $data): self
    {
        $channel = self::object($data['channelDetails'] ?? null, 'channelDetails');
        self::requiredText($channel, 'displayName');
        self::object($channel['paths'] ?? null, 'channelDetails.paths');
        if (
            isset($channel['visitorPreferredDisclosureLanguageMode'])
            && LanguageMode::tryFrom(self::requiredText($channel, 'visitorPreferredDisclosureLanguageMode')) === null
        ) {
            throw self::invalid('Unsupported channel language mode.');
        }
        if (
            isset($channel['visitorFallbackDisclosureLanguageBcp47'])
            && SupportedDisclosureLanguage::tryFrom(self::requiredText($channel, 'visitorFallbackDisclosureLanguageBcp47')) === null
        ) {
            throw self::invalid('Unsupported channel fallback language.');
        }
        if (isset($channel['pushApiStatus'])) {
            self::object($channel['pushApiStatus'], 'channelDetails.pushApiStatus');
        }
        $configurations = self::dictionary($data['configurations'] ?? null, 'configurations');
        $placements = self::dictionary($data['placements'] ?? null, 'placements');
        $templates = self::dictionary($data['textTemplates'] ?? null, 'textTemplates');
        $pages = self::list($data['pages'] ?? null, 'pages');
        foreach ($configurations as $entry) {
            self::validateDictionaryEntry('configuration', $entry);
        }
        foreach ($placements as $entry) {
            self::validateDictionaryEntry('placement', $entry);
        }
        foreach ($templates as $entry) {
            self::validateDictionaryEntry('template', $entry);
        }
        foreach ($pages as $page) {
            $page = self::object($page, 'page');
            self::pageUrl($page['pageUrl'] ?? null);
            foreach (self::list($page['content'] ?? null, 'page.content') as $item) {
                self::validateContentItem(self::object($item, 'content'));
            }
        }
        return new self($channel, $configurations, $placements, $templates, $pages);
    }

    /** @param array<string, mixed> $item */
    public static function validateContentItem(array $item): void
    {
        foreach (['contentId', 'contentType', 'contentHtmlTag'] as $key) {
            self::requiredText($item, $key);
        }
        if (!array_key_exists('contentDisplay', $item)) {
            throw self::invalid('Content display is missing.');
        }
        if (
            array_key_exists('shouldBeDisclosed', $item) && $item['shouldBeDisclosed'] !== null
            && !is_bool($item['shouldBeDisclosed'])
        ) {
            throw self::invalid('Content disclosure flag must be a boolean or null.');
        }
        foreach (['disclosureType', 'configurationRef'] as $key) {
            if (isset($item[$key]) && !is_string($item[$key])) {
                throw self::invalid('Invalid optional content reference.');
            }
        }
        self::issues($item['issues'] ?? null);
    }

    /** @param array<string, mixed> $entry */
    public static function validateDictionaryEntry(string $kind, array $entry): void
    {
        self::requiredText($entry, 'name');
        self::issues($entry['issues'] ?? null);
        if ($kind === 'configuration') {
            foreach (self::list($entry['placementRefs'] ?? null, 'placementRefs') as $ref) {
                if (!is_string($ref) || trim($ref) === '') {
                    throw self::invalid('Invalid placement reference.');
                }
            }
            foreach (self::dictionary($entry['slots'] ?? null, 'slots') as $byLanguage) {
                foreach (self::dictionary($byLanguage, 'slot translations') as $language => $slot) {
                    if (SupportedDisclosureLanguage::tryFrom($language) === null) {
                        throw self::invalid('Unsupported disclosure language.');
                    }
                    $slot = self::object($slot, 'slot value');
                    $custom = $slot['custom'] ?? null;
                    $template = $slot['templateRef'] ?? null;
                    if (
                        ($custom !== null && !is_string($custom)) || ($template !== null && !is_string($template))
                        || ($custom === null && $template === null)
                    ) {
                        throw self::invalid('Slot value requires a text or template reference.');
                    }
                }
            }
        } elseif ($kind === 'placement') {
            $schema = self::object($entry['schema'] ?? null, 'placement schema');
            self::requiredText($schema, 'schemaName');
            self::requiredText($schema, 'schemaVersion');
            $script = self::object($entry['renderScript'] ?? null, 'renderer');
            self::requiredText($script, 'fileName');
            self::requiredText($script, 'scriptReleaseVersion');
            self::object($entry['rawParams'] ?? null, 'placement parameters');
            foreach (self::dictionary($entry['slotBindings'] ?? null, 'slotBindings') as $path => $slot) {
                if (
                    !preg_match('/^[a-zA-Z_][\\w]*(?:\\.[a-zA-Z_][\\w]*)*$/D', $path)
                    || !is_string($slot) || trim($slot) === ''
                ) {
                    throw self::invalid('Invalid placement slot binding.');
                }
            }
        } elseif ($kind === 'template') {
            foreach (self::dictionary($entry['texts'] ?? null, 'template texts') as $language => $text) {
                if (SupportedDisclosureLanguage::tryFrom($language) === null || !is_string($text)) {
                    throw self::invalid('Invalid template language or text.');
                }
            }
        } else {
            throw self::invalid('Unknown dictionary type.');
        }
    }

    /** Validate a page identity at the JSON-to-domain boundary. */
    public static function pageUrl(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '' || strlen($value) > 2048) {
            throw self::invalid('Invalid page URL.');
        }
        if (str_starts_with($value, '/') && !str_starts_with($value, '//')) {
            return $value;
        }
        $parts = parse_url($value);
        if (
            !is_array($parts) || !in_array($parts['scheme'] ?? null, ['https', 'http'], true)
            || !is_string($parts['host'] ?? null) || $parts['host'] === ''
        ) {
            throw self::invalid('Invalid page URL.');
        }
        return $value;
    }

    public function contentCount(): int
    {
        $count = 0;
        foreach ($this->pages as $page) {
            $count += count($page['content']);
        }
        return $count;
    }

    public function toArray(): array
    {
        return [
            'channelDetails' => $this->channel,
            'configurations' => $this->configurations === [] ? new \stdClass() : $this->configurations,
            'placements' => $this->placements === [] ? new \stdClass() : $this->placements,
            'textTemplates' => $this->templates === [] ? new \stdClass() : $this->templates,
            'pages' => $this->pages,
        ];
    }

    /** A boundary-only conversion from JSON object to its validated property map. */
    public static function object(mixed $value, string $field): array
    {
        if ($value instanceof \stdClass) {
            return get_object_vars($value);
        }
        if (!is_array($value) || array_is_list($value)) {
            throw self::invalid('Expected JSON object for ' . $field . '.');
        }
        return $value;
    }

    /** A boundary-only conversion of a ref-keyed JSON object. */
    public static function dictionary(mixed $value, string $field): array
    {
        $items = self::object($value, $field);
        foreach ($items as $reference => $entry) {
            if (!is_string($reference) || trim($reference) === '' || $entry === null) {
                throw self::invalid('Invalid dictionary entry in ' . $field . '.');
            }
        }
        return $items;
    }

    /** Accept only an actual JSON array, including the empty array. */
    private static function list(mixed $value, string $field): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw self::invalid('Expected list for ' . $field . '.');
        }
        return $value;
    }

    /** @param array<string, mixed> $data */
    private static function requiredText(array $data, string $field): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw self::invalid('Missing or invalid ' . $field . '.');
        }
        return $value;
    }

    /** Validate the backend's issue records before any persistence side effects. */
    private static function issues(mixed $value): void
    {
        foreach (self::list($value, 'issues') as $issue) {
            $issue = self::object($issue, 'issue');
            foreach (['reason', 'impact', 'message'] as $field) {
                self::requiredText($issue, $field);
            }
            if (isset($issue['id']) && !is_int($issue['id'])) {
                throw self::invalid('Invalid issue id.');
            }
            if (isset($issue['detectedAt']) && !is_string($issue['detectedAt'])) {
                throw self::invalid('Invalid issue detection instant.');
            }
        }
    }

    private static function invalid(string $message): ApiError
    {
        return new ApiError('veratag_invalid_snapshot', $message, 502);
    }
}
