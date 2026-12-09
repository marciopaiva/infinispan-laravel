<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

// Moved to marciopaiva/infinispan-psr with the PSR-16 cache. This name
// stays for one minor version as an alias of
// Infinispan\Psr\InvalidArgumentException.
class_alias(\Infinispan\Psr\InvalidArgumentException::class, InvalidArgumentException::class);

if (false) {
    /** @deprecated since 0.3, use \Infinispan\Psr\InvalidArgumentException */
    final class InvalidArgumentException extends \Infinispan\Psr\InvalidArgumentException
    {
    }
}
