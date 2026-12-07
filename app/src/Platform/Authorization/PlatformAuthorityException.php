<?php
declare(strict_types=1);

namespace Architex\Platform\Authorization;

use RuntimeException;

final class PlatformAuthorityException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
