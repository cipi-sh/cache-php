<?php

declare(strict_types=1);

namespace Cipi\Cache;

/** Cipi could not be reached, or refused the purge. */
final class PurgeFailed extends \RuntimeException
{
    public function __construct(string $message, public readonly ?Result $result = null)
    {
        parent::__construct($message);
    }
}
