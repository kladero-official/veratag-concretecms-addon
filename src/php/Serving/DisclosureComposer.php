<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Serving;

use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Domain\Dtos\PageContext;
use VeraTag\Concrete\Domain\Dtos\PreparedDisclosureDto;
use VeraTag\Concrete\Domain\Enums\LanguageMode;
use VeraTag\Concrete\Persistence\DisclosureRepository;
use VeraTag\Concrete\Persistence\SettingsRepository;

final readonly class DisclosureComposer
{
    public function __construct(
        private DisclosureRepository $disclosures,
        private SettingsRepository $settings,
        private LanguageResolver $languages
    ) {
    }

    public function forPage(PageContext $context, ?string $acceptLanguage): PreparedDisclosureDto
    {
        $items = $this->disclosures->findForPage($context);
        if ($items === []) {
            return new PreparedDisclosureDto([], []);
        }
        $mode = LanguageMode::tryFrom($this->settings->get('preferred_mode') ?? '');
        $fallback = $this->settings->get('fallback_language');
        if ($mode === null || $fallback === null || $fallback === '') {
            throw new ApiError('veratag_language_not_synced', 'Language settings have not yet been synchronized.', 503);
        }
        $records = [];
        $scripts = [];
        foreach ($items as $item) {
            if (($item['shouldBeDisclosed'] ?? null) !== true || !is_string($item['configurationRef'] ?? null)) {
                continue;
            }
            if (!is_string($item['disclosureType'] ?? null) || trim($item['disclosureType']) === '') {
                continue;
            }
            $config = $this->disclosures->loadDictionary('configuration:' . $item['configurationRef']);
            if ($config === null) {
                continue;
            }
            $slotsByLanguage = $this->resolvedSlots($config['slots'] ?? []);
            $language = $this->languages->choose($slotsByLanguage, $this->languages->visitors($acceptLanguage), $fallback, $mode, $context->serverLanguage());
            if ($language === null) {
                continue;
            }
            $slots = $slotsByLanguage[$language];
            $placements = [];
            foreach ($config['placementRefs'] ?? [] as $ref) {
                if (!is_string($ref)) {
                    throw new ApiError('veratag_invalid_placement_ref', 'Stored placement reference is invalid.', 500);
                }
                $placement = $this->disclosures->loadDictionary('placement:' . $ref);
                if ($placement === null) {
                    continue;
                }
                $params = $placement['rawParams'] ?? null;
                $bindings = $placement['slotBindings'] ?? null;
                $schema = $placement['schema'] ?? null;
                $renderer = $placement['renderScript'] ?? null;
                if (
                    (!is_array($params) && !$params instanceof \stdClass)
                    || (!is_array($bindings) && !$bindings instanceof \stdClass)
                    || !is_array($schema) || !is_array($renderer)
                ) {
                    throw new ApiError('veratag_invalid_placement', 'Stored placement configuration is invalid.', 500);
                }
                $resolved = $this->withSlots($params, $bindings, $slots);
                if ($resolved === null) {
                    continue;
                }
                if (!is_string($schema['schemaName'] ?? null) || !is_string($schema['schemaVersion'] ?? null)) {
                    throw new ApiError('veratag_invalid_placement', 'Stored placement schema is invalid.', 500);
                }
                $placements[] = [
                    'placementName' => $placement['name'],
                    'placementConfigSchema' => ['schemaName' => $schema['schemaName'], 'schemaVersion' => $schema['schemaVersion']],
                    'params' => $resolved,
                ];
                if (!is_string($renderer['fileName'] ?? null) || !is_string($renderer['scriptReleaseVersion'] ?? null)) {
                    throw new ApiError('veratag_invalid_renderer', 'Stored renderer identifier is invalid.', 500);
                }
                $scripts[$renderer['fileName']] = $renderer['scriptReleaseVersion'];
            }
            if ($placements === []) {
                continue;
            }
            $records[] = [
                'contentIdentification' => [
                    'contentId' => $item['contentId'],
                    'contentType' => $item['contentType'],
                    'contentHtmlTag' => $item['contentHtmlTag'],
                ],
                'disclosure' => [
                    'type' => $item['disclosureType'],
                    'disclosureInformation' => [
                        'disclosureAcronym' => trim($slots['disclosure_acronym']),
                        'disclosureLabel' => trim($slots['disclosure_label']),
                        'disclosureGeneralMessage' => trim($slots['disclosure_message']),
                        'disclosureLanguage' => $language,
                    ],
                    'disclosurePlacements' => $placements,
                ],
            ];
        }
        if ($records === []) {
            return new PreparedDisclosureDto([], []);
        }
        $required = [];
        foreach ($scripts as $name => $version) {
            $required[] = ['fileName' => $name, 'version' => $version];
        }
        return new PreparedDisclosureDto(['site' => $context->origin(), 'page' => $context->requestUrl(), 'contentRecords' => $records], $required);
    }

    /** @return array<string, array<string, string>> */
    private function resolvedSlots(array $definitions): array
    {
        $languages = [];
        foreach ($definitions as $slot => $translations) {
            if (!is_string($slot) || !is_array($translations)) {
                throw new ApiError('veratag_invalid_slots', 'Stored disclosure slots are invalid.', 500);
            }
            foreach ($translations as $lang => $entry) {
                if (!is_string($lang) || !is_array($entry)) {
                    throw new ApiError('veratag_invalid_slots', 'Stored disclosure translation is invalid.', 500);
                }
                $value = $entry['custom'] ?? null;
                if ($value === null && is_string($entry['templateRef'] ?? null)) {
                    $template = $this->disclosures->loadDictionary('template:' . $entry['templateRef']);
                    $value = $template['texts'][$lang] ?? null;
                }
                if (is_string($value) && trim($value) !== '') {
                    $languages[$lang][$slot] = $value;
                }
            }
        }
        return $languages;
    }

    /** Keep JSON object nodes as objects while substituting the renderer's slot paths. */
    private function withSlots(array|\stdClass $params, array|\stdClass $bindings, array $slots): array|\stdClass|null
    {
        foreach ($bindings as $path => $slot) {
            if (!is_string($path) || !preg_match('/^[a-zA-Z_][\w]*(?:\.[a-zA-Z_][\w]*)*$/D', $path) || !is_string($slot)) {
                throw new ApiError('veratag_invalid_placement', 'Invalid placement slot binding.', 500);
            }
            $value = $slots[$slot] ?? null;
            if (!is_string($value) || trim($value) === '') {
                return null;
            }
            $this->setSlotAtPath($params, explode('.', $path), $value);
        }
        return $params;
    }

    /** @param list<string> $segments */
    private function setSlotAtPath(array|\stdClass &$root, array $segments, string $value): void
    {
        $current = &$root;
        $leaf = array_pop($segments);
        if (!is_string($leaf)) {
            throw new ApiError('veratag_invalid_placement', 'Invalid placement slot path.', 500);
        }
        foreach ($segments as $segment) {
            if (is_array($current)) {
                if (!isset($current[$segment])) {
                    $current[$segment] = new \stdClass();
                }
                if (!is_array($current[$segment]) && !$current[$segment] instanceof \stdClass) {
                    throw new ApiError('veratag_invalid_placement', 'Placement slot path is not an object.', 500);
                }
                $current = &$current[$segment];
            } else {
                if (!isset($current->{$segment})) {
                    $current->{$segment} = new \stdClass();
                }
                if (!is_array($current->{$segment}) && !$current->{$segment} instanceof \stdClass) {
                    throw new ApiError('veratag_invalid_placement', 'Placement slot path is not an object.', 500);
                }
                $current = &$current->{$segment};
            }
        }
        if (is_array($current)) {
            $current[$leaf] = $value;
        } else {
            $current->{$leaf} = $value;
        }
    }
}
