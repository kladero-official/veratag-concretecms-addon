<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Backend;

use Concrete\Core\Http\Client\Client;
use GuzzleHttp\Exception\GuzzleException;
use VeraTag\Concrete\Bootstrap\GeneratedBuildConfig;
use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Contract\JsonEncoder;
use VeraTag\Concrete\Domain\Dtos\BackendRequestDto;
use VeraTag\Concrete\Domain\Dtos\BackendResponseDto;
use VeraTag\Concrete\Persistence\SettingsRepository;

final readonly class BackendHttpClient
{
    public function __construct(private Client $http, private SettingsRepository $settings)
    {
    }

    public function send(BackendRequestDto $request): BackendResponseDto
    {
        $opts = [
            'http_errors' => false,
            'allow_redirects' => false,
            'timeout' => $request->timeout,
            'headers' => [
                'Authorization' => 'Bearer ' . $request->apiKey,
                'Accept' => 'application/json',
                'X-Cms-Plugin-Channel-Type' => 'channel:type:cms:concretecms',
                'X-Cms-Plugin-Version' => GeneratedBuildConfig::VERSION,
            ],
        ];
        if ($request->body !== null) {
            $opts['headers']['Content-Type'] = 'application/json';
            $opts['body'] = JsonEncoder::encode($request->body);
        }
        try {
            $response = $this->http->request($request->method, $request->url(), $opts);
        } catch (GuzzleException $error) {
            throw new ApiError('veratag_backend_unavailable', 'The vera[tag] backend could not be reached.', 502, $error);
        }
        $body = $response->getBody();
        if ($body->getSize() !== null && $body->getSize() > 1048577) {
            throw new ApiError('veratag_backend_response_too_large', 'The backend response exceeded the allowed size.', 502);
        }
        $text = $body->getContents();
        if (strlen($text) > 1048577) {
            throw new ApiError('veratag_backend_response_too_large', 'The backend response exceeded the allowed size.', 502);
        }
        return new BackendResponseDto($response->getStatusCode(), $response->getReasonPhrase(), $text);
    }
}
