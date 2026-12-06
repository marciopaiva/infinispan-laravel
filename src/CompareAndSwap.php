<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

use Infinispan\Cache;

/**
 * Read-modify-write on one key with Infinispan's versioned operations:
 * read the value and its version, compute the new value, and write it
 * only if nobody wrote in between. A lost race backs off briefly, with
 * jitter, and tries again.
 *
 * @internal
 */
final class CompareAndSwap
{
    public const MAX_ATTEMPTS = 32;

    /**
     * Applies $change to the value of $key until a write wins.
     *
     * $change receives the current entry, as Cache::getWithVersion returns
     * it, or null when the key has no value. It returns the new value and
     * its TTL as [string, int], or a Result to stop without writing.
     * Writing to a missing key uses putIfAbsent, so a concurrent first
     * write is a lost race too.
     *
     * @param  callable(array{value: string, version: int, ttl: int}|null): (array{0: string, 1: int}|Result)  $change
     */
    public static function apply(Cache $cache, string $key, callable $change): Result
    {
        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $entry = $cache->getWithVersion($key);
            $next = $change($entry);
            if ($next instanceof Result) {
                return $next;
            }
            [$value, $ttl] = $next;

            $written = $entry === null
                ? $cache->putIfAbsent($key, $value, $ttl)
                : $cache->replaceWithVersion($key, $value, $entry['version'], $ttl);
            if ($written) {
                return Result::written($value);
            }

            self::backoff($attempt);
        }

        throw new ContentionException(sprintf(
            'gave up updating "%s" after %d attempts lost to concurrent writes',
            $key,
            self::MAX_ATTEMPTS,
        ));
    }

    /** Sleeps 1 ms to 64 ms, growing with the attempt, at random within that bound. */
    private static function backoff(int $attempt): void
    {
        $ceiling = 1 << min($attempt, 6);
        usleep(random_int(1, $ceiling) * 1000);
    }
}
