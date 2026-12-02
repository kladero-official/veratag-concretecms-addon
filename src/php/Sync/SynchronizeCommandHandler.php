<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Sync;

use Concrete\Core\Application\Application;
use VeraTag\Concrete\Admin\HostSetupService;
use VeraTag\Concrete\Bootstrap\ServiceFactory;
use VeraTag\Concrete\Domain\Enums\PullTrigger;

final readonly class SynchronizeCommandHandler
{
    public function __construct(private Application $app)
    {
    }

    public function __invoke(SynchronizeCommand $command): void
    {
        $services = new ServiceFactory($this->app);
        // The setup panel reads this to show that the scheduler and the task schedule really work.
        $services->settings()->set(HostSetupService::SCHEDULED_RUN_SETTING, (string) time());
        $services->pull()->run(PullTrigger::SCHEDULED);
    }
}
