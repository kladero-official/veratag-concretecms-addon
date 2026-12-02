<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Domain\Enums;

enum PullStatusSource: string
{
    case LOCAL_INTEGRATION = 'local-integration';
    case REMOTE_BACKEND = 'remote-backend-response';
    case REMOTE_HTTP = 'remote-http-protocol';
}
