<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Sync;

use Concrete\Core\Database\Connection\Connection;
use VeraTag\Concrete\Backend\BackendErrorDescriber;
use VeraTag\Concrete\Backend\BackendHttpClient;
use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Contract\JsonDecoder;
use VeraTag\Concrete\Contract\JsonEncoder;
use VeraTag\Concrete\Domain\Dtos\BackendRequestDto;
use VeraTag\Concrete\Domain\Dtos\PullSnapshotDto;
use VeraTag\Concrete\Domain\Enums\PullTrigger;
use VeraTag\Concrete\Domain\Enums\PullStatusSource;
use VeraTag\Concrete\Persistence\DisclosureRepository;
use VeraTag\Concrete\Persistence\SettingsRepository;

final readonly class PullService
{
    public function __construct(
        private Connection $db,
        private SettingsRepository $settings,
        private DisclosureRepository $disclosures,
        private BackendHttpClient $backend,
        private BackendErrorDescriber $errors,
        private JsonDecoder $decoder,
        private RenderService $render
    ) {
    }

    public function nextDueAt(): ?\DateTimeImmutable
    {
        $time = $this->settings->get('next_due');
        return $time === null ? null : new \DateTimeImmutable($time);
    }

    public function status(): array
    {
        $json = $this->settings->get('last_pull_status');
        $last = $json === null ? [
            'ok' => false, 'httpResponseCode' => 0, 'httpStatusText' => '', 'message' => '',
            'receivedDisclosureEntryCount' => null, 'statusSource' => PullStatusSource::LOCAL_INTEGRATION->value, 'updated_at' => '',
        ] : $this->decoder->decodeObject($json);
        return [
            'entryCount' => $this->settings->get('entry_count') === null ? null : (int) $this->settings->get('entry_count'),
            'lastPullSynchronizationStatus' => $last,
            'nextPullSynchronizationAt' => $this->settings->get('next_due'),
            'storedContentCount' => $this->disclosures->count(),
            'storedContentSynchronizedAt' => $this->settings->get('last_synced_at'),
        ];
    }

    public function run(PullTrigger $trigger): array
    {
        $key = $this->settings->getPullApiKey();
        if ($key === null) {
            throw new ApiError('veratag_missing_pull_key', 'Save the connection API key before synchronizing.', 400);
        }
        $started = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($trigger === PullTrigger::SCHEDULED) {
            $this->db->beginTransaction();
            try {
                $due = $this->db->fetchOne("SELECT settingValue FROM VeratagSettings WHERE settingKey = 'next_due' FOR UPDATE");
                if (is_string($due) && new \DateTimeImmutable($due) > $started) {
                    $this->db->commit();
                    return array_merge($this->status(), ['ok' => true, 'message' => 'Not yet due.', 'batchId' => null]);
                }
                $this->settings->set('next_due', $started->modify('+2700 seconds')->format('c'));
                $this->db->commit();
            } catch (\Throwable $error) {
                $this->db->rollBack();
                throw $error;
            }
        } else {
            $this->settings->set('next_due', $started->modify('+2700 seconds')->format('c'));
        }
        $received = null;
        $httpStatus = 0;
        $httpText = '';
        $source = PullStatusSource::LOCAL_INTEGRATION;
        try {
            $response = $this->backend->send(new BackendRequestDto('GET', '/cms-integrations/pull-synchronization', $key));
            $httpStatus = $response->status;
            $httpText = $response->statusText;
            $source = PullStatusSource::REMOTE_HTTP;
            if (!$response->successful()) {
                throw new ApiError('veratag_pull_backend_error', $this->errors->describe($response), 502);
            }
            $source = PullStatusSource::REMOTE_BACKEND;
            $snapshot = PullSnapshotDto::fromJsonObject($this->decoder->decodeObject($response->body));
            $received = $snapshot->contentCount();
            $stored = $this->disclosures->replaceSnapshot($snapshot);
            // Renderer versions are synchronized after the snapshot transaction commits.
            // Individual download failures remain visible in the renderer status panel.
            $this->render->reconcileRequired();
            $this->settings->set('channel_display_name', $snapshot->channel['displayName']);
            $mode = $snapshot->channel['visitorPreferredDisclosureLanguageMode'] ?? null;
            $fallback = $snapshot->channel['visitorFallbackDisclosureLanguageBcp47'] ?? null;
            if (is_string($mode) && is_string($fallback)) {
                $this->settings->set('preferred_mode', $mode);
                $this->settings->set('fallback_language', $fallback);
                $this->settings->set('has_been_synced', '1');
            }
            $this->settings->set('ever_connected', '1');
            $this->settings->set('entry_count', (string) $received);
            $this->settings->set('last_synced_at', $started->format('c'));
            $batchId = (int) ($this->settings->get('batch_id') ?? '0') + 1;
            $this->settings->set('batch_id', (string) $batchId);
            $this->record(true, $httpStatus, $httpText, 'Synchronized ' . $stored . ' records.', $received, $source, $started);
            return array_merge($this->status(), ['ok' => true, 'message' => 'Synchronization completed.', 'batchId' => $batchId]);
        } catch (ApiError $error) {
            $this->record(false, $httpStatus, $httpText, $error->getMessage(), $received, $source, $started);
            return array_merge($this->status(), ['ok' => false, 'message' => $error->getMessage(), 'batchId' => null]);
        }
    }

    private function record(bool $ok, int $code, string $text, string $message, ?int $received, PullStatusSource $source, \DateTimeImmutable $when): void
    {
        $this->settings->set('last_pull_status', JsonEncoder::encode([
            'ok' => $ok,
            'httpResponseCode' => $code,
            'httpStatusText' => $text,
            'message' => $message,
            'receivedDisclosureEntryCount' => $received,
            'statusSource' => $source->value,
            'updated_at' => $when->format('c'),
        ]));
    }
}
