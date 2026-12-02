<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Bootstrap;

use Concrete\Core\Entity\Site\SiteTree;
use Concrete\Core\Page\Page;
use Symfony\Component\HttpFoundation\Request;
use VeraTag\Concrete\Domain\Dtos\PageContext;

final readonly class OutputListener
{
    public function __construct(private ServiceFactory $services, private Request $request)
    {
    }

    public function transform(string $html): string
    {
        $request = $this->request;
        if ($request->getMethod() !== 'GET' || str_contains($request->getPathInfo(), '/dashboard/')) {
            return $html;
        }
        if (str_contains($request->headers->get('Accept', ''), 'application/json') || $request->isXmlHttpRequest()) {
            return $html;
        }
        if (!str_contains(strtolower($html), '</head>') || !str_contains(strtolower($html), '</body>')) {
            return $html;
        }
        $page = Page::getCurrentPage();
        if (!$page instanceof Page || $page->isError() || $page->isSystemPage()) {
            return $html;
        }
        $tree = $page->getSiteTreeObject();
        $localeEntity = $tree instanceof SiteTree ? $tree->getLocale() : null;
        $locale = $localeEntity === null ? '' : $localeEntity->getLocale();
        $context = new PageContext($request->getSchemeAndHttpHost() . $request->getRequestUri(), $locale);
        $prepared = $this->services->disclosureComposer()->forPage($context, $request->headers->get('Accept-Language'));
        return $this->services->frontend()->inject($html, $prepared);
    }
}
