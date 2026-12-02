<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Serving;

use VeraTag\Concrete\Domain\Enums\LanguageMode;

final class LanguageResolver
{
    /** @param array<string, array<string, string>> $available */
    public function choose(array $available, array $visitorLanguages, string $fallback, LanguageMode $mode, string $pageLanguage): ?string
    {
        $usable = static function (string $language) use ($available): ?string {
            foreach ($available as $candidate => $slots) {
                if (strtolower($candidate) === strtolower($language) && self::slotsUsable($slots)) {
                    return $candidate;
                }
            }
            return null;
        };
        $selectedFallback = $usable($fallback);
        if ($selectedFallback === null) {
            return null;
        }
        $candidates = $mode === LanguageMode::SERVER_PREFERRED ? [$pageLanguage] : $visitorLanguages;
        foreach ($candidates as $candidate) {
            if (!is_string($candidate) || $candidate === '') {
                continue;
            }
            $base = strtok(str_replace('_', '-', $candidate), '-');
            foreach ([$candidate, $base] as $language) {
                if (!is_string($language)) {
                    continue;
                }
                $matched = $usable($language);
                if ($matched !== null) {
                    return $matched;
                }
            }
        }
        return $selectedFallback;
    }

    /** @param array<string, string> $slots */
    private static function slotsUsable(array $slots): bool
    {
        foreach (['disclosure_acronym','disclosure_label','disclosure_message'] as $key) {
            if (!is_string($slots[$key] ?? null) || trim($slots[$key]) === '') {
                return false;
            }
        }
        return true;
    }

    /** @return list<string> */
    public function visitors(?string $header): array
    {
        if ($header === null || strlen($header) > 2048) {
            return [];
        }
        $ranked = [];
        foreach (explode(',', $header) as $i => $part) {
            if (!preg_match('/^\s*([a-zA-Z]{2,8}(?:-[a-zA-Z0-9]{2,8})*)(?:\s*;\s*q\s*=\s*(0(?:\.\d{1,3})?|1(?:\.0{1,3})?))?\s*$/D', $part, $match)) {
                continue;
            }
            $quality = isset($match[2]) ? (float) $match[2] : 1.0;
            if ($quality > 0) {
                $ranked[] = ['language' => strtolower($match[1]), 'quality' => $quality, 'order' => $i];
            }
        }
        usort($ranked, static fn (array $a, array $b): int => ($b['quality'] <=> $a['quality']) ?: ($a['order'] <=> $b['order']));
        return array_values(array_unique(array_column($ranked, 'language')));
    }
}
