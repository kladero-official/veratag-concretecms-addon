<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Push;

use Concrete\Core\Database\Connection\Connection;
use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Domain\Enums\PushInstruction;
use VeraTag\Concrete\Domain\Enums\LanguageMode;
use VeraTag\Concrete\Domain\Enums\SupportedDisclosureLanguage;
use VeraTag\Concrete\Domain\Dtos\PullSnapshotDto;
use VeraTag\Concrete\Persistence\DisclosureRepository;
use VeraTag\Concrete\Persistence\SettingsRepository;

final readonly class PushRepository
{
    public function __construct(private Connection $db, private DisclosureRepository $disclosures, private SettingsRepository $settings)
    {
    }

    public function apply(PushInstruction $instruction, array $data): void
    {
        if ($instruction === PushInstruction::CHANNEL_DELETE) {
            throw new ApiError('veratag_push_invalid_transaction', 'Channel removal must be performed by the reset service.', 500);
        }
        $this->db->beginTransaction();
        try {
            $this->applyDml($instruction, $data);
            $this->db->commit();
        } catch (ApiError $error) {
            $this->db->rollBack();
            if ($error->errorCode === 'veratag_invalid_snapshot') {
                throw new ApiError('veratag_push_invalid_data', $error->getMessage(), 400, $error);
            }
            throw $error;
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    private function applyDml(PushInstruction $instruction, array $data): void
    {
        foreach (['configurations' => 'configuration:', 'placements' => 'placement:', 'textTemplates' => 'template:'] as $key => $prefix) {
            if (isset($data[$key])) {
                foreach (PullSnapshotDto::dictionary($data[$key], $key) as $ref => $entry) {
                    $entry = PullSnapshotDto::object($entry, $key . ' entry');
                    $kind = match ($key) {
                        'configurations' => 'configuration',
                        'placements' => 'placement',
                        'textTemplates' => 'template',
                    };
                    PullSnapshotDto::validateDictionaryEntry($kind, $entry);
                    $this->disclosures->storeDictionary($prefix . $ref, $entry);
                }
            }
        }
        if ($instruction === PushInstruction::CHANNEL_UPSERT) {
            if (!is_string($data['displayName'] ?? null)) {
                throw new ApiError('veratag_push_invalid_data', 'Channel display name is required.', 400);
            }
            $channel = $this->disclosures->loadDictionary('channel') ?? ['paths' => []];
            $channel['displayName'] = $data['displayName'];
            $this->disclosures->storeDictionary('channel', $channel);
            $preferred = $data['visitorPreferredDisclosureLanguageMode'] ?? null;
            $fallback = $data['visitorFallbackDisclosureLanguageBcp47'] ?? null;
            if ($preferred !== null || $fallback !== null) {
                if (
                    !is_string($preferred) || !is_string($fallback)
                    || LanguageMode::tryFrom($preferred) === null
                    || SupportedDisclosureLanguage::tryFrom($fallback) === null
                ) {
                    throw new ApiError('veratag_push_invalid_data', 'Channel languages must use supported values.', 400);
                }
                $this->settings->set('preferred_mode', $preferred);
                $this->settings->set('fallback_language', $fallback);
            }
            return;
        }
        if ($instruction === PushInstruction::WEB_CONTENT_UPSERT) {
            $page = $this->required($data, 'pageUrl');
            if (!isset($data['content']) || !is_array($data['content'])) {
                throw new ApiError('veratag_push_invalid_data', 'Content item is required.', 400);
            }
            PullSnapshotDto::validateContentItem($data['content']);
            $previous = $this->disclosures->findContent($page, $data['content']['contentId']);
            $previousRef = is_array($previous) && is_string($previous['configurationRef'] ?? null)
                ? $previous['configurationRef'] : null;
            $this->disclosures->saveContent($page, $data['content']);
            if ($previousRef !== ($data['content']['configurationRef'] ?? null)) {
                $this->collectUnusedConfiguration($previousRef);
            }
        } elseif ($instruction === PushInstruction::WEB_CONTENT_DELETE) {
            $page = $this->required($data, 'pageUrl');
            $contentId = $this->required($data, 'contentId');
            $previous = $this->disclosures->findContent($page, $contentId);
            $previousRef = is_array($previous) && is_string($previous['configurationRef'] ?? null)
                ? $previous['configurationRef'] : null;
            $this->disclosures->removeContent($page, $contentId);
            $this->collectUnusedConfiguration($previousRef);
        } else {
            [$key, $member, $prefix] = match ($instruction) {
                PushInstruction::WEB_CONFIGURATION_UPSERT, PushInstruction::WEB_CONFIGURATION_DELETE => ['configurationRef','configuration','configuration:'],
                PushInstruction::WEB_PLACEMENT_UPSERT, PushInstruction::WEB_PLACEMENT_DELETE => ['placementRef','placement','placement:'],
                PushInstruction::WEB_TEXT_TEMPLATE_UPSERT, PushInstruction::WEB_TEXT_TEMPLATE_DELETE => ['textTemplateRef','textTemplate','template:'],
                default => throw new ApiError('veratag_push_invalid_data', 'Unsupported mutation.', 400),
            };
            $ref = $this->required($data, $key);
            $oldConfiguration = $member === 'configuration'
                ? $this->disclosures->loadDictionary($prefix . $ref) : null;
            if (str_ends_with($instruction->value, '_DELETE')) {
                $this->disclosures->removeDictionary($prefix . $ref);
            } else {
                if (!isset($data[$member])) {
                    throw new ApiError('veratag_push_invalid_data', 'Missing ' . $member . '.', 400);
                }
                $entry = PullSnapshotDto::object($data[$member], $member);
                PullSnapshotDto::validateDictionaryEntry(match ($member) {
                    'configuration' => 'configuration',
                    'placement' => 'placement',
                    'textTemplate' => 'template',
                }, $entry);
                $this->disclosures->storeDictionary($prefix . $ref, $entry);
            }
            if ($oldConfiguration !== null) {
                $this->collectUnreferencedResources($oldConfiguration);
            }
        }
    }

    private function collectUnusedConfiguration(?string $reference): void
    {
        if ($reference === null || trim($reference) === '') {
            return;
        }
        foreach ($this->disclosures->allContent() as $item) {
            if (($item['configurationRef'] ?? null) === $reference) {
                return;
            }
        }
        $configuration = $this->disclosures->loadDictionary('configuration:' . $reference);
        if ($configuration === null) {
            return;
        }
        $this->disclosures->removeDictionary('configuration:' . $reference);
        $this->collectUnreferencedResources($configuration);
    }

    /** Only prune resources detached by a specific mutation; never discard unrelated future dependencies. */
    private function collectUnreferencedResources(array $oldConfiguration): void
    {
        $snapshot = $this->disclosures->snapshot();
        $usedPlacements = [];
        $usedTemplates = [];
        foreach ($snapshot['configurations'] as $configuration) {
            if (!is_array($configuration)) {
                throw new ApiError('veratag_invalid_dictionary', 'Stored configuration is invalid.', 500);
            }
            foreach ($configuration['placementRefs'] ?? [] as $reference) {
                $usedPlacements[$reference] = true;
            }
            foreach ($this->templateRefs($configuration) as $reference) {
                $usedTemplates[$reference] = true;
            }
        }
        foreach ($oldConfiguration['placementRefs'] ?? [] as $reference) {
            if (is_string($reference) && !isset($usedPlacements[$reference])) {
                $this->disclosures->removeDictionary('placement:' . $reference);
            }
        }
        foreach ($this->templateRefs($oldConfiguration) as $reference) {
            if (!isset($usedTemplates[$reference])) {
                $this->disclosures->removeDictionary('template:' . $reference);
            }
        }
    }

    /** @return list<string> */
    private function templateRefs(array $configuration): array
    {
        $references = [];
        foreach ($configuration['slots'] ?? [] as $translations) {
            foreach ($translations as $definition) {
                if (is_array($definition) && is_string($definition['templateRef'] ?? null)) {
                    $references[$definition['templateRef']] = true;
                }
            }
        }
        return array_keys($references);
    }

    private function required(array $data, string $key): string
    {
        if (!is_string($data[$key] ?? null) || trim($data[$key]) === '') {
            throw new ApiError('veratag_push_invalid_data', 'Missing required ' . $key . '.', 400);
        }
        return trim($data[$key]);
    }

    public function appendReceipt(string $instruction, ?string $ref, bool $ok, ?string $error): void
    {
        $this->db->insert('VeratagPushReceipts', [
            'receivedAt' => gmdate('Y-m-d H:i:s'),
            'instruction' => $instruction,
            'referenceKey' => $ref,
            'success' => $ok ? 1 : 0,
            'errorText' => $error === null ? null : mb_substr($error, 0, 500),
        ]);
        $this->db->executeStatement('DELETE FROM VeratagPushReceipts WHERE receiptId NOT IN (SELECT recentId FROM (SELECT receiptId AS recentId FROM VeratagPushReceipts ORDER BY receiptId DESC LIMIT 200) AS recent)');
    }

    public function recent(int $page, int $size): array
    {
        $total = (int) $this->db->fetchOne('SELECT COUNT(*) FROM VeratagPushReceipts');
        $rows = $this->db->fetchAllAssociative('SELECT receiptId, receivedAt, instruction, referenceKey, success, errorText FROM VeratagPushReceipts ORDER BY receiptId DESC LIMIT ? OFFSET ?', [$size, ($page - 1) * $size], [\PDO::PARAM_INT, \PDO::PARAM_INT]);
        $items = [];
        foreach ($rows as $row) {
            $items[] = ['id' => (int) $row['receiptId'], 'receivedAt' => $row['receivedAt'], 'instruction' => $row['instruction'], 'ref' => $row['referenceKey'], 'appliedSuccessfully' => (int) $row['success'] === 1, 'errorMessage' => $row['errorText']];
        }
        return ['content' => $items, 'totalElements' => $total, 'totalPages' => (int) ceil($total / $size), 'pageNumber' => $page - 1, 'pageSize' => $size, 'first' => $page === 1, 'last' => $page * $size >= $total, 'numberOfElements' => count($items), 'empty' => $items === []];
    }

    public function reset(): void
    {
        $this->db->executeStatement('DELETE FROM VeratagPushReceipts');
    }
}
