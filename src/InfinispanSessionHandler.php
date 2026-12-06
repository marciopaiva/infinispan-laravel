<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

use Infinispan\Cache;
use SessionHandlerInterface;

/**
 * Laravel sessions in an Infinispan cache. Each session is one entry,
 * keyed by its ID, that expires after the session lifetime; the server
 * removes expired sessions, so garbage collection has nothing to do.
 */
class InfinispanSessionHandler implements SessionHandlerInterface
{
    public function __construct(private readonly Cache $cache, private readonly int $minutes)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string
    {
        return $this->cache->get($id) ?? '';
    }

    public function write(string $id, string $data): bool
    {
        $this->cache->put($id, $data, max(1, $this->minutes * 60));

        return true;
    }

    public function destroy(string $id): bool
    {
        $this->cache->remove($id);

        return true;
    }

    public function gc(int $max_lifetime): int
    {
        return 0;
    }
}
