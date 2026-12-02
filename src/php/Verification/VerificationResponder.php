<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Verification;

use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Persistence\SettingsRepository;

final readonly class VerificationResponder
{
    public function __construct(private SettingsRepository $settings)
    {
    }

    public function state(string $baseUrl): array
    {
        $token = $this->settings->get('verification_token');
        return ['verificationFile' => ['exists' => $token !== null, 'token' => $token ?? '', 'url' => $token === null ? '' : rtrim($baseUrl, '/') . '/.well-known/veratag-verify-' . $token . '.txt']];
    }

    public function configure(string $token, string $baseUrl): array
    {
        if ($token === '' || strlen($token) > 255 || !preg_match('/^[a-zA-Z0-9_-]+$/D', $token)) {
            throw new ApiError('veratag_invalid_verification_token', 'Token must contain only ASCII letters, digits, underscores or dashes.', 400);
        }
        $current = $this->settings->get('verification_token');
        if ($current !== null && $current !== $token) {
            throw new ApiError('veratag_verification_exists', 'Remove the existing verification token first.', 409);
        }
        $this->settings->set('verification_token', $token);
        return $this->state($baseUrl);
    }

    public function remove(string $baseUrl): array
    {
        $this->settings->delete('verification_token');
        return $this->state($baseUrl);
    }

    public function serve(string $pathToken): string
    {
        $actual = $this->settings->get('verification_token');
        if ($actual === null || !hash_equals($actual, $pathToken)) {
            throw new ApiError('veratag_verification_not_found', 'Verification token not found.', 404);
        }
        return $actual;
    }
}
