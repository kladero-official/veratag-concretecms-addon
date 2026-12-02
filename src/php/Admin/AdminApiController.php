<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Admin;

use Concrete\Core\Application\Application;
use Concrete\Core\User\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use VeraTag\Concrete\Bootstrap\GeneratedBuildConfig;
use VeraTag\Concrete\Bootstrap\ServiceFactory;
use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Domain\Dtos\ContentQuery;
use VeraTag\Concrete\Domain\Dtos\BackendRequestDto;
use VeraTag\Concrete\Domain\Enums\LanguageMode;
use VeraTag\Concrete\Domain\Enums\PullTrigger;
use VeraTag\Concrete\Domain\Enums\SupportedDisclosureLanguage;

final readonly class AdminApiController
{
    public function __construct(private Application $app, private ServiceFactory $services)
    {
    }

    public function route(Request $request, string $endpoint): Response
    {
        try {
            $this->authorize($request);
            return new JsonResponse($this->dispatch($request, $endpoint), 200, ['Cache-Control' => 'no-store']);
        } catch (ApiError $error) {
            return new JsonResponse(['code' => $error->errorCode, 'message' => $error->getMessage(), 'data' => ['status' => $error->httpStatus]], $error->httpStatus, ['Cache-Control' => 'no-store']);
        }
    }

    private function authorize(Request $request): void
    {
        $user = new User();
        if (!$user->isRegistered() || !$user->isSuperUser()) {
            throw new ApiError('veratag_forbidden', 'Access denied.', 403);
        }
        if ($request->isMethodSafe()) {
            return;
        }
        $token = $this->app->make('token');
        $supplied = $request->headers->get('X-CCM-Token', '');
        if (!is_string($supplied) || !$token->validate('veratag-admin', $supplied)) {
            throw new ApiError('veratag_invalid_csrf', 'Invalid request token.', 403);
        }
    }

    /** @return array<string, mixed> */
    private function dispatch(Request $request, string $endpoint): array
    {
        $settings = $this->services->settings();
        $url = rtrim($request->getSchemeAndHttpHost(), '/') . '/veratag/v1/push-api/receive';
        $base = $request->getSchemeAndHttpHost();
        $method = $request->getMethod();
        if ($endpoint === 'settings' && $method === 'GET') {
            $current = $settings->load();
            $channel = $this->services->disclosures()->snapshot()['channelDetails'];
            $paths = $channel['paths'] ?? null;
            $dashboardPath = is_array($paths) && is_string($paths['channelDashboardPath'] ?? null) ? $paths['channelDashboardPath'] : '';
            $dashboardUrl = $dashboardPath === '' ? '' : rtrim(GeneratedBuildConfig::DASHBOARD_BASE_URL, '/') . $dashboardPath;
            $response = $current + [
                'channelDashboardUrl' => $dashboardUrl,
                'compatibility' => $this->services->compatibility()->check(),
                'lastPullSynchronizationStatus' => $this->services->pull()->status()['lastPullSynchronizationStatus'],
                'veratagDashboardBaseUrl' => GeneratedBuildConfig::DASHBOARD_BASE_URL,
                'hostSetup' => $this->services->host()->status(),
            ];
            return $response;
        }
        if ($endpoint === 'settings' && $method === 'POST') {
            $body = $this->readBody($request);
            if (isset($body['apiKey'])) {
                if (!is_string($body['apiKey'])) {
                    throw new ApiError('veratag_invalid_api_key', 'Invalid connection API key.', 400);
                }
                $settings->savePullApiKey($body['apiKey']);
                $this->services->pull()->run(PullTrigger::KEY_CHANGED);
            }
            return $this->dispatch($request->duplicate([], [], [], [], [], ['REQUEST_METHOD' => 'GET']), 'settings');
        }
        if ($endpoint === 'visitor-disclosure-language-settings' && $method === 'PUT') {
            $body = $this->readBody($request);
            if (!is_string($body['preferredMode'] ?? null) || !is_string($body['fallbackLanguageBcp47'] ?? null)) {
                throw new ApiError('veratag_invalid_language_settings', 'Language settings are required.', 400);
            }
            $mode = LanguageMode::tryFrom($body['preferredMode']);
            $language = SupportedDisclosureLanguage::tryFrom($body['fallbackLanguageBcp47']);
            if ($mode === null || $language === null) {
                throw new ApiError('veratag_invalid_language_settings', 'Unsupported language preferences.', 400);
            }
            $key = $settings->getPullApiKey();
            if ($key === null) {
                throw new ApiError('veratag_missing_pull_key', 'Connect a channel before changing language preferences.', 409);
            }
            $backendResponse = $this->services->backend()->send(new BackendRequestDto(
                'PUT',
                '/cms-integrations/visitor-disclosure-language-settings',
                $key,
                ['preferredMode' => $mode->value, 'fallbackLanguageBcp47' => $language->value]
            ));
            if (!$backendResponse->successful()) {
                throw new ApiError('veratag_language_update_failed', $this->services->errors()->describe($backendResponse), 502);
            }
            $accepted = $this->services->json()->decodeObject($backendResponse->body);
            $acceptedMode = is_string($accepted['preferredMode'] ?? null) ? LanguageMode::tryFrom($accepted['preferredMode']) : null;
            $acceptedLanguage = is_string($accepted['fallbackLanguageBcp47'] ?? null) ? SupportedDisclosureLanguage::tryFrom($accepted['fallbackLanguageBcp47']) : null;
            if ($acceptedMode === null || $acceptedLanguage === null) {
                throw new ApiError('veratag_invalid_language_response', 'The backend returned invalid language preferences.', 502);
            }
            $settings->set('preferred_mode', $acceptedMode->value);
            $settings->set('fallback_language', $acceptedLanguage->value);
            return ['preferredMode' => $acceptedMode->value, 'fallbackLanguageBcp47' => $acceptedLanguage->value, 'hasBeenSynced' => $settings->get('has_been_synced') === '1'];
        }
        if ($endpoint === 'host-setup' && $method === 'POST') {
            $this->readBody($request);
            return $this->services->host()->repairPackageOwned();
        }
        if ($endpoint === 'verification-file') {
            if ($method === 'GET') {
                return $this->services->verify()->state($base);
            }
            if ($method === 'POST') {
                $body = $this->readBody($request);
                if (!is_string($body['verificationFileToken'] ?? null)) {
                    throw new ApiError('veratag_invalid_verification_token', 'A verification token is required.', 400);
                }
                return $this->services->verify()->configure($body['verificationFileToken'], $base);
            }
            if ($method === 'DELETE') {
                return $this->services->verify()->remove($base);
            }
        }
        if ($endpoint === 'pull-synchronization/run' && $method === 'POST') {
            $this->readBody($request);
            return $this->services->pull()->run(PullTrigger::MANUAL);
        }
        if ($endpoint === 'pull-synchronization/status' && $method === 'GET') {
            return $this->services->pull()->status();
        }
        if ($endpoint === 'raw-disclosures' && $method === 'GET') {
            return $this->services->disclosures()->snapshot();
        }
        if ($endpoint === 'content-overview' && $method === 'GET') {
            return $this->services->disclosures()->search(ContentQuery::fromQuery($request->query->all()));
        }
        if ($endpoint === 'content-overview/page-urls' && $method === 'GET') {
            return $this->services->disclosures()->pageUrlOptions();
        }
        if ($endpoint === 'render-script-sync/status' && $method === 'GET') {
            return $this->services->renderer()->status();
        }
        if ($endpoint === 'render-script-sync/pull' && $method === 'POST') {
            $this->readBody($request);
            return $this->services->renderer()->reconcileRequired();
        }
        if ($endpoint === 'push-api') {
            if ($method === 'GET') {
                return $this->services->pushConfiguration()->status($url);
            }
            if ($method === 'PUT') {
                $this->readBody($request);
                return $this->services->pushConfiguration()->configure($url);
            }
            if ($method === 'DELETE') {
                return $this->services->pushConfiguration()->remove($url);
            }
        }
        if ($endpoint === 'push-api/enabled' && $method === 'PATCH') {
            $body = $this->readBody($request);
            if (!is_bool($body['enabled'] ?? null)) {
                throw new ApiError('veratag_invalid_push_mode', 'Enabled must be a boolean.', 400);
            }
            return $this->services->pushConfiguration()->setEnabled($body['enabled'], $url);
        }
        if ($endpoint === 'push-api/recent' && $method === 'GET') {
            $query = $request->query->all();
            return $this->services->pushRepository()->recent(ContentQuery::positive($query['pageNumber'] ?? '1', 100000, 'pageNumber'), ContentQuery::positive($query['pageSize'] ?? '5', 200, 'pageSize'));
        }
        if ($endpoint === 'unregister-from-channel' && $method === 'POST') {
            $this->readBody($request);
            return $this->services->reset()->unregisterFromChannel($url);
        }
        throw new ApiError('veratag_not_found', 'Unknown admin endpoint.', 404);
    }

    /** The incoming JSON request is untyped until its fields have been validated. */
    private function readBody(Request $request): array
    {
        if (strlen($request->getContent()) > 1048576) {
            throw new ApiError('veratag_payload_too_large', 'The request is too large.', 413);
        }
        return $this->services->json()->decodeObject($request->getContent());
    }
}
