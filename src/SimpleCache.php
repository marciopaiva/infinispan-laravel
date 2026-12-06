<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

use DateInterval;
use DateTimeImmutable;
use Infinispan\Cache;
use Psr\SimpleCache\CacheInterface;

/**
 * A PSR-16 cache on an Infinispan cache. It needs only the extension and
 * psr/simple-cache, not Laravel.
 *
 * Values are serialized, so any serializable value round-trips, null and
 * false included. A null TTL uses the Infinispan cache's own default
 * lifespan. Connection and server failures throw the extension's
 * exceptions, which are not PSR-16 exceptions.
 */
class SimpleCache implements CacheInterface
{
    private const RESERVED = '{}()/\\@:';

    /**
     * @param  string  $prefix  Prepended to every key, so applications can
     *         share one Infinispan cache. clear() still clears all of it.
     * @param  array<int, class-string>|bool  $allowedClasses  The classes
     *         a cached object may be; true allows any class.
     */
    public function __construct(
        private readonly Cache $cache,
        private readonly string $prefix = '',
        private readonly array|bool $allowedClasses = true,
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $stored = $this->cache->get($this->key($key));

        return $stored === null ? $default : $this->decode($stored, $default);
    }

    public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
    {
        $seconds = self::seconds($ttl);
        if ($seconds !== null && $seconds <= 0) {
            return $this->delete($key);
        }
        $this->cache->put($this->key($key), serialize($value), $seconds ?? 0);

        return true;
    }

    public function delete(string $key): bool
    {
        $this->cache->remove($this->key($key));

        return true;
    }

    /** Removes every entry of the Infinispan cache, whatever its prefix. */
    public function clear(): bool
    {
        $this->cache->clear();

        return true;
    }

    /**
     * @param  iterable<string>  $keys
     * @return iterable<string, mixed>
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $keys = self::strings($keys);
        $prefixed = array_map($this->key(...), $keys);
        $found = $prefixed === [] ? [] : $this->fetch($prefixed);

        $result = [];
        foreach ($keys as $i => $key) {
            $stored = $found[$prefixed[$i]] ?? null;
            $result[$key] = $stored === null ? $default : $this->decode($stored, $default);
        }

        return $result;
    }

    /** @param  iterable<string, mixed>  $values */
    public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
    {
        $encoded = [];
        foreach ($values as $key => $value) {
            $encoded[$this->key(is_int($key) ? (string) $key : $key)] = serialize($value);
        }
        $seconds = self::seconds($ttl);
        if ($seconds !== null && $seconds <= 0) {
            foreach (array_keys($encoded) as $key) {
                $this->cache->remove((string) $key);
            }

            return true;
        }
        if ($encoded !== []) {
            $this->cache->putMultiple($encoded, $seconds ?? 0);
        }

        return true;
    }

    /** @param  iterable<string>  $keys */
    public function deleteMultiple(iterable $keys): bool
    {
        foreach (array_map($this->key(...), self::strings($keys)) as $key) {
            $this->cache->remove($key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return $this->cache->containsKey($this->key($key));
    }

    private function key(mixed $key): string
    {
        if (! is_string($key)) {
            throw new InvalidArgumentException('a cache key must be a string, got '.get_debug_type($key));
        }
        if ($key === '' || strpbrk($key, self::RESERVED) !== false) {
            throw new InvalidArgumentException(sprintf(
                'cache key "%s" is empty or holds one of the reserved characters %s',
                $key,
                self::RESERVED,
            ));
        }

        return $this->prefix.$key;
    }

    private function decode(string $stored, mixed $default): mixed
    {
        // A value this class did not write, such as a raw string another
        // client stored, reads as a miss. A stored null is a hit, so the
        // check is on the raw text, not the result.
        if ($stored === serialize(null)) {
            return null;
        }

        return ValueCodec::unserialize($stored, $this->allowedClasses) ?? $default;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, ?string>
     */
    private function fetch(array $keys): array
    {
        try {
            return $this->cache->getMultiple($keys);
        } catch (\ValueError) {
            $found = [];
            foreach ($keys as $key) {
                $found[$key] = $this->cache->get($key);
            }

            return $found;
        }
    }

    /**
     * @param  iterable<mixed>  $keys
     * @return list<mixed>
     */
    private static function strings(iterable $keys): array
    {
        $list = [];
        foreach ($keys as $key) {
            $list[] = $key;
        }

        return $list;
    }

    /** Whole seconds from now, rounded up, or null for no TTL. */
    private static function seconds(null|int|DateInterval $ttl): ?int
    {
        if ($ttl === null || is_int($ttl)) {
            return $ttl;
        }
        $now = new DateTimeImmutable();

        return (int) ceil((float) $now->add($ttl)->format('U.u') - (float) $now->format('U.u'));
    }
}
