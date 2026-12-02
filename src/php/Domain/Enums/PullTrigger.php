<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Domain\Enums;

enum PullTrigger: string
{
    case SCHEDULED = 'scheduled';
    case MANUAL = 'manual';
    case KEY_CHANGED = 'key_changed';
}
