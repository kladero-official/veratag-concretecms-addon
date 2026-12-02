<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Bootstrap;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use VeraTag\Concrete\Admin\AdminApiController;
use VeraTag\Concrete\Contract\ApiError;

final readonly class PublicRoutes
{
    public function __construct(private ServiceFactory $services)
    {
    }

    public function push(Request $request): Response
    {
        $received = $this->services->push()->receive($request->getContent(), $request->headers->get('Authorization', ''));
        return new JsonResponse($received['body'], $received['status'], ['Cache-Control' => 'no-store']);
    }

    public function verify(Request $request, string $token): Response
    {
        try {
            $body = $this->services->verify()->serve($token);
            return new Response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        } catch (ApiError $error) {
            return new Response('', $error->httpStatus, ['Cache-Control' => 'no-store']);
        }
    }

    public function renderer(Request $request, string $fileName): Response
    {
        try {
            $version = $request->query->get('v');
            if (!is_string($version)) {
                throw new ApiError('veratag_invalid_renderer', 'Renderer version is required.', 400);
            }
            return $this->services->renderer()->readOnlyResponse($fileName, $version);
        } catch (ApiError $error) {
            return new Response('', $error->httpStatus, ['Cache-Control' => 'no-store']);
        }
    }
}
