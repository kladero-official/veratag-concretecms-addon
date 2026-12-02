<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Push;

use VeraTag\Concrete\Backend\BackendErrorDescriber;
use VeraTag\Concrete\Backend\BackendHttpClient;
use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Contract\JsonDecoder;
use VeraTag\Concrete\Domain\Dtos\BackendRequestDto;
use VeraTag\Concrete\Persistence\SettingsRepository;

final readonly class PushConfigurationService
{
    public function __construct(
        private BackendHttpClient $backend,
        private BackendErrorDescriber $errors,
        private JsonDecoder $decoder,
        private SettingsRepository $settings
    ) {
    }

    public function status(string $receiverUrl): array
    {
        $key = $this->settings->getPullApiKey();
        if ($key === null) {
            return $this->emptyStatus($receiverUrl);
        }
        return $this->remote('GET', '/cms-integrations/push-api', null, $receiverUrl);
    }

    public function configure(string $receiverUrl): array
    {
        $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $status = $this->remote('PUT', '/cms-integrations/push-api', ['endpointUrl' => $receiverUrl, 'secret' => $secret], $receiverUrl);
        $this->settings->savePushSecret($secret);
        $this->settings->set('push_enabled', $status['enabled'] ? '1' : '0');
        return $status;
    }

    public function setEnabled(bool $enabled, string $receiverUrl): array
    {
        if ($this->settings->getPushSecret() === null) {
            throw new ApiError('veratag_push_not_configured', 'Configure push synchronization first.', 409);
        }
        $status = $this->remote('PATCH', '/cms-integrations/push-api/enabled', ['enabled' => $enabled], $receiverUrl);
        $this->settings->set('push_enabled', $status['enabled'] ? '1' : '0');
        return $status;
    }

    public function remove(string $receiverUrl): array
    {
        if ($this->settings->getPullApiKey() !== null) {
            $this->remote('DELETE', '/cms-integrations/push-api', null, $receiverUrl);
        }
        $this->settings->delete('push_secret');
        $this->settings->delete('push_enabled');
        return $this->emptyStatus($receiverUrl);
    }

    private function remote(string $method, string $path, ?array $body, string $receiverUrl): array
    {
        $key = $this->settings->getPullApiKey();
        if ($key === null) {
            throw new ApiError('veratag_missing_pull_key', 'Save the connection API key first.', 400);
        }
        $response = $this->backend->send(new BackendRequestDto($method, $path, $key, $body));
        if (!$response->successful()) {
            $httpStatus = $response->status >= 400 && $response->status < 600 ? $response->status : 502;
            throw new ApiError('veratag_push_remote_failure', $this->errors->describe($response), $httpStatus);
        }
        if ($method === 'DELETE' && trim($response->body) === '') {
            return $this->emptyStatus($receiverUrl);
        }
        $data = $this->decoder->decodeObject($response->body);
        foreach (['configured','enabled','hasCredential'] as $required) {
            if (!is_bool($data[$required] ?? null)) {
                throw new ApiError('veratag_push_remote_invalid', 'Backend push status has an invalid field.', 502);
            }
        }
        $status = $this->optionalText($data, 'lastPushAttemptStatus');
        if ($status !== null && !in_array($status, ['SUCCESS', 'FAILURE'], true)) {
            throw new ApiError('veratag_push_remote_invalid', 'Backend push outcome is invalid.', 502);
        }
        return [
            'configured' => $data['configured'],
            'enabled' => $data['enabled'],
            'endpointUrl' => $this->optionalText($data, 'endpointUrl'),
            'hasCredential' => $data['hasCredential'],
            'secretStub' => $this->optionalText($data, 'secretStub'),
            'lastPushAttemptAt' => $this->optionalText($data, 'lastPushAttemptAt'),
            'lastPushAttemptStatus' => $status,
            'lastPushAttemptStatusMessage' => $this->optionalText($data, 'lastPushAttemptStatusMessage'),
            'lastSuccessfulPushAt' => $this->optionalText($data, 'lastSuccessfulPushAt'),
            'lastSuccessfulPushMessage' => $this->optionalText($data, 'lastSuccessfulPushMessage'),
            'receivingUrl' => $receiverUrl,
        ];
    }

    /** Decode nullable metadata only at the authenticated backend JSON boundary. */
    private function optionalText(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new ApiError('veratag_push_remote_invalid', 'Backend push field ' . $key . ' is invalid.', 502);
        }
        return trim($value) === '' ? null : trim($value);
    }

    private function emptyStatus(string $url): array
    {
        return [
            'configured' => false, 'enabled' => false, 'endpointUrl' => null,
            'hasCredential' => false, 'secretStub' => null,
            'lastPushAttemptAt' => null, 'lastPushAttemptStatus' => null,
            'lastPushAttemptStatusMessage' => null, 'lastSuccessfulPushAt' => null,
            'lastSuccessfulPushMessage' => null, 'receivingUrl' => $url,
        ];
    }
}
