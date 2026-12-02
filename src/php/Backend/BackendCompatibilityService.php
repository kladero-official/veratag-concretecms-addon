<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Backend;

use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Domain\Dtos\BackendRequestDto;
use VeraTag\Concrete\Persistence\SettingsRepository;

final readonly class BackendCompatibilityService
{
    public function __construct(
        private BackendHttpClient $http,
        private BackendErrorDescriber $errors,
        private SettingsRepository $settings
    ) {
    }

    /** @return array{status: string, message: ?string} */
    public function check(): array
    {
        $key = $this->settings->getPullApiKey();
        if ($key === null) {
            return ['status' => 'ok', 'message' => null];
        }
        $response = $this->http->send(new BackendRequestDto('GET', '/cms-integrations/push-api', $key));
        $body = json_decode($response->body, false);
        if ($body instanceof \stdClass) {
            $status = $body->status ?? null;
            $message = $body->message ?? null;
            if ($status === 'CMS_PLUGIN_UPDATE_REQUIRED' || $status === 'CMS_PLUGIN_DISABLED') {
                return [
                    'status' => $status === 'CMS_PLUGIN_UPDATE_REQUIRED' ? 'update_required' : 'disabled',
                    'message' => is_string($message) && trim($message) !== ''
                        ? trim($message)
                        : ($status === 'CMS_PLUGIN_UPDATE_REQUIRED'
                            ? 'This package release is no longer supported. Please update.'
                            : 'This integration is currently disabled on the vera[tag] platform.'),
                ];
            }
        }
        if (!$response->successful()) {
            throw new ApiError('veratag_compatibility_unavailable', $this->errors->describe($response), 502);
        }
        if (!$body instanceof \stdClass) {
            throw new ApiError('veratag_compatibility_invalid_response', 'Invalid backend compatibility response.', 502);
        }
        return ['status' => 'ok', 'message' => null];
    }
}
