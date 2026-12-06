<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Store;
use Infinispan\Cache;
use ValueError;

/**
 * A Laravel cache store on an Infinispan cache, with atomic locks kept in
 * a second cache.
 *
 * Increments, decrements and touch are compare-and-swap loops over
 * Infinispan's versioned operations, so they are atomic across every
 * process that writes the key, and keep the value's expiry.
 */
class InfinispanStore implements LockProvider, Store
{
    private readonly ValueCodec $codec;

    /**
     * @param  array<int, class-string>|bool  $serializableClasses  The
     *         classes a cached object may be, as Laravel's
     *         cache.serializable_classes option; true allows any class.
     */
    public function __construct(
        private readonly Cache $cache,
        private readonly Cache $locks,
        private readonly string $prefix = '',
        array|bool $serializableClasses = true,
    ) {
        $this->codec = new ValueCodec($serializableClasses);
    }

    public function get($key): mixed
    {
        $stored = $this->cache->get($this->prefix.$key);

        return $stored === null ? null : $this->codec->decode($stored);
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<string, mixed>
     */
    public function many(array $keys): array
    {
        $prefixed = array_map(fn ($key) => $this->prefix.$key, $keys);
        try {
            $found = $this->cache->getMultiple($prefixed);
        } catch (ValueError) {
            // getMultiple needs UTF-8 keys, since they become array keys.
            $found = [];
            foreach ($prefixed as $key) {
                $found[$key] = $this->cache->get($key);
            }
        }

        $result = [];
        foreach ($keys as $i => $key) {
            $stored = $found[$prefixed[$i]] ?? null;
            $result[$key] = $stored === null ? null : $this->codec->decode($stored);
        }

        return $result;
    }

    public function put($key, $value, $seconds): bool
    {
        $this->cache->put($this->prefix.$key, $this->codec->encode($value), self::ttl($seconds));

        return true;
    }

    /**
     * Stores $value only if $key has no value, atomically on the server.
     * Laravel's Cache::add uses this when the store has it; without it,
     * add would be a get followed by a put.
     */
    public function add($key, $value, $seconds): bool
    {
        return $this->cache->putIfAbsent($this->prefix.$key, $this->codec->encode($value), self::ttl($seconds));
    }

    /** @param  array<string, mixed>  $values */
    public function putMany(array $values, $seconds): bool
    {
        $encoded = [];
        foreach ($values as $key => $value) {
            $encoded[$this->prefix.$key] = $this->codec->encode($value);
        }
        $this->cache->putMultiple($encoded, self::ttl($seconds));

        return true;
    }

    /**
     * Adds $value to the number stored under $key, atomically. A missing
     * key starts from 0, as in Redis. Returns the new value, or false when
     * the stored value is not a number.
     */
    public function increment($key, $value = 1): int|float|bool
    {
        $result = CompareAndSwap::apply($this->cache, $this->prefix.$key, function (?array $entry) use ($value) {
            if ($entry === null) {
                return [$this->codec->encode($value), 0];
            }
            if (! is_numeric($entry['value'])) {
                return Result::skipped();
            }

            return [$this->codec->encode($entry['value'] + $value), $entry['ttl']];
        });

        return $result->written ? $result->value + 0 : false;
    }

    public function decrement($key, $value = 1): int|float|bool
    {
        return $this->increment($key, -$value);
    }

    /**
     * Stores $value with no expiry of its own. The cache's default
     * lifespan, if it has one, still applies.
     */
    public function forever($key, $value): bool
    {
        return $this->put($key, $value, 0);
    }

    /** Sets a new expiry on an existing value. Returns false if there is none. */
    public function touch($key, $seconds): bool
    {
        if ($seconds <= 0) {
            return $this->forget($key);
        }

        return CompareAndSwap::apply($this->cache, $this->prefix.$key, function (?array $entry) use ($seconds) {
            return $entry === null ? Result::skipped() : [$entry['value'], (int) $seconds];
        })->written;
    }

    public function forget($key): bool
    {
        $this->cache->remove($this->prefix.$key);

        return true;
    }

    /** Removes every entry of the cache, including other applications' if they share it. */
    public function flush(): bool
    {
        $this->cache->clear();

        return true;
    }

    public function getPrefix(): string
    {
        return $this->prefix;
    }

    public function lock($name, $seconds = 0, $owner = null): InfinispanLock
    {
        return new InfinispanLock($this->locks, $this->prefix.$name, (int) $seconds, $owner);
    }

    public function restoreLock($name, $owner): InfinispanLock
    {
        return $this->lock($name, 0, $owner);
    }

    /** The cache values are stored in. */
    public function cache(): Cache
    {
        return $this->cache;
    }

    /** Laravel passes whole seconds; 0 or less here means the cache's default. */
    private static function ttl(int|float $seconds): int
    {
        return max(0, (int) ceil($seconds));
    }
}
