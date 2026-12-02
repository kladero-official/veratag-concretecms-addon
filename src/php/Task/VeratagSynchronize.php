<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Task;

use Concrete\Core\Command\Task\Controller\AbstractController;
use Concrete\Core\Command\Task\Input\InputInterface;
use Concrete\Core\Command\Task\Runner\CommandTaskRunner;
use Concrete\Core\Command\Task\Runner\TaskRunnerInterface;
use Concrete\Core\Command\Task\TaskInterface;
use VeraTag\Concrete\Sync\SynchronizeCommand;

final class VeratagSynchronize extends AbstractController
{
    public function getName(): string
    {
        return 'vera[tag] synchronization';
    }

    public function getDescription(): string
    {
        return 'Synchronize due disclosure changes using the 45-minute interval.';
    }

    public function getTaskRunner(TaskInterface $task, InputInterface $input): TaskRunnerInterface
    {
        return new CommandTaskRunner($task, new SynchronizeCommand(), 'vera[tag] synchronization task completed.');
    }
}
