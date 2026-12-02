<?php

declare(strict_types=1);

namespace Concrete\Package\Veratag\Controller\SinglePage\Dashboard\Veratag;

use Concrete\Core\Page\Controller\PageController;
use Concrete\Core\User\User;
use VeraTag\Concrete\Bootstrap\GeneratedBuildConfig;

final class Synchronization extends PageController
{
    public function view(): void
    {
        $user = new User();
        if (!$user->isRegistered() || !$user->isSuperUser()) {
            throw new \RuntimeException('Access denied.');
        }
        $this->set('veratagPage', "synchronization");
        $this->set('veratagToken', $this->app->make('token')->generate('veratag-admin'));
        $this->set('veratagUserName', $user->getUserName());
        $this->set('veratagDashboardBaseUrl', GeneratedBuildConfig::DASHBOARD_BASE_URL);
    }
}
