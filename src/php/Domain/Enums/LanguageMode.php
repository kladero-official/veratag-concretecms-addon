<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Domain\Enums;

enum LanguageMode: string
{
    case VISITOR_PREFERRED = 'visitor_preferred';
    case SERVER_PREFERRED = 'server_preferred';
}
