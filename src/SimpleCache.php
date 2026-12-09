<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

// The PSR-16 cache moved to marciopaiva/infinispan-psr, which needs no
// Laravel. This name stays for one minor version as an alias of
// Infinispan\Psr\SimpleCache, with the same behavior.
@trigger_error(
    'Infinispan\Laravel\SimpleCache is deprecated since 0.3; use Infinispan\Psr\SimpleCache from marciopaiva/infinispan-psr.',
    E_USER_DEPRECATED,
);

// The exception it throws keeps its old name too. A catch block does not
// autoload, so load that alias here, with the class that throws it.
class_exists(InvalidArgumentException::class);

class_alias(\Infinispan\Psr\SimpleCache::class, SimpleCache::class);

if (false) {
    /** @deprecated since 0.3, use \Infinispan\Psr\SimpleCache */
    class SimpleCache extends \Infinispan\Psr\SimpleCache
    {
    }
}
