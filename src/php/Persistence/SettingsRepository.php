<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Persistence;

use Concrete\Core\Database\Connection\Connection;
use VeraTag\Concrete\Contract\ApiError;

final readonly class SettingsRepository
{
    public function __construct(private Connection $db, private SecretVault $vault)
    {
    }

    public function get(string $key): ?string
    {
        $value = $this->db->fetchOne('SELECT settingValue FROM VeratagSettings WHERE settingKey = ?', [$key]);
        if ($value === false) {
            return null;
        }
        if (!is_string($value)) {
            throw new ApiError('veratag_invalid_settings', 'Stored setting has an invalid value.', 500);
        }
        return $value;
    }

    public function set(string $key, string $value): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]{0,99}$/D', $key)) {
            throw new ApiError('veratag_invalid_settings', 'Invalid setting identifier.', 500);
        }
        $this->db->executeStatement('DELETE FROM VeratagSettings WHERE settingKey = ?', [$key]);
        $this->db->insert('VeratagSettings', ['settingKey' => $key, 'settingValue' => $value]);
    }

    public function load(): array
    {
        return [
            'apiKey' => $this->getPullApiKey() === null ? '' : $this->maskedKey($this->getPullApiKey()),
            'channelDisplayName' => $this->get('channel_display_name') ?? '',
            'channelVisitorDisclosureLanguageSettings' => [
                'preferredMode' => $this->get('preferred_mode') ?? '',
                'fallbackLanguageBcp47' => $this->get('fallback_language') ?? '',
                'hasBeenSynced' => $this->get('has_been_synced') === '1',
            ],
            'hasConnectedSuccessfullyAtLeastOnce' => $this->get('ever_connected') === '1',
        ];
    }

    private function maskedKey(?string $value): string
    {
        if ($value === null) {
            return '';
        }
        return substr($value, 0, 4) . str_repeat('*', 8) . substr($value, -4);
    }

    public function savePullApiKey(string $key): void
    {
        if (trim($key) === '') {
            throw new ApiError('veratag_invalid_api_key', 'Connection API key cannot be blank.', 400);
        }
        $this->set('pull_key', $this->vault->seal($key));
        $this->set('next_due', gmdate('c'));
    }

    public function getPullApiKey(): ?string
    {
        $encrypted = $this->get('pull_key');
        return $encrypted === null ? null : $this->vault->open($encrypted);
    }

    public function getPushSecret(): ?string
    {
        $encrypted = $this->get('push_secret');
        return $encrypted === null ? null : $this->vault->open($encrypted);
    }

    public function savePushSecret(string $key): void
    {
        if (strlen($key) < 32) {
            throw new ApiError('veratag_invalid_secret', 'Push secret is too short.', 400);
        }
        $this->set('push_secret', $this->vault->seal($key));
    }

    public function delete(string $key): void
    {
        $this->db->executeStatement('DELETE FROM VeratagSettings WHERE settingKey = ?', [$key]);
    }

    public function reset(): void
    {
        $this->db->executeStatement('DELETE FROM VeratagSettings');
    }
}
