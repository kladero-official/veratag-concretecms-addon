<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Serving;

use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Contract\JsonEncoder;
use VeraTag\Concrete\Domain\Dtos\PreparedDisclosureDto;
use VeraTag\Concrete\Sync\RenderService;

final readonly class HtmlInjector
{
    public function __construct(private RenderService $render)
    {
    }

    public function inject(string $html, PreparedDisclosureDto $prepared): string
    {
        if (!$prepared->hasContent()) {
            return $html;
        }
        if (preg_match('/\bid\s*=\s*([\"\'])disclosure-data\1/i', $html)) {
            return $html;
        }
        if (!preg_match('~</head>~i', $html) || !preg_match('~</body>~i', $html)) {
            throw new ApiError('veratag_invalid_page_html', 'Page template lacks the required head or body closing tag.', 500);
        }
        $payload = '<script type="application/json" id="disclosure-data">' . JsonEncoder::encode($prepared->payload) . '</script>';
        $headResult = preg_replace('~</head>~i', $payload . "\n</head>", $html, 1);
        if (!is_string($headResult)) {
            throw new ApiError('veratag_html_injection_failed', 'Could not insert disclosure data in page head.', 500);
        }
        $scripts = '';
        foreach ($prepared->renderScripts as $file) {
            $url = $this->render->publicUrl($file['fileName'], $file['version']);
            $scripts .= '<script src="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" defer></script>' . "\n";
        }
        $bodyResult = preg_replace('~</body>~i', $scripts . '</body>', $headResult, 1);
        if (!is_string($bodyResult)) {
            throw new ApiError('veratag_html_injection_failed', 'Could not insert renderer scripts.', 500);
        }
        return $bodyResult;
    }
}
