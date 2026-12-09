# Coming from Redis

Most Laravel applications that try Infinispan use Redis today. This page
maps each Redis setting to its Infinispan counterpart, and says plainly
what has none.

## Settings

| With Redis | With Infinispan |
| --- | --- |
| `CACHE_STORE=redis` | `CACHE_STORE=infinispan` |
| `SESSION_DRIVER=redis` | `SESSION_DRIVER=infinispan` |
| `REDIS_HOST`, `REDIS_PORT` | `INFINISPAN_SERVERS=host:port`, several separated by commas |
| `REDIS_USERNAME`, `REDIS_PASSWORD` | `INFINISPAN_USERNAME`, `INFINISPAN_PASSWORD` |
| `REDIS_CACHE_DB`, `REDIS_DB` | A cache per purpose: `INFINISPAN_CACHE`, `INFINISPAN_SESSION_CACHE`, `INFINISPAN_LOCK_CACHE` |
| `REDIS_PREFIX`, `CACHE_PREFIX` | `CACHE_PREFIX` works as before; a cache of its own separates applications better |
| `phpredis` or `predis` | The `infinispan` PHP extension, installed with `pie install marciopaiva/infinispan-php` |

Run `php artisan infinispan:caches` once to create the caches, the way
you would create Redis databases or a cluster.

## What works the same

- **`Cache::get`, `put`, `remember`, `forever`, `forget`, `many`,
  `putMany`.** Values are serialized as with Redis; integers and floats
  are stored as text so increments work on them.
- **`Cache::add`** is atomic on the server, as `SET NX` is.
- **`Cache::increment` and `decrement`** are atomic across every process
  and server node, and a missing key starts from 0, as `INCRBY` does.
- **`Cache::lock()`**, with `get`, `block`, `release`, `restoreLock` and
  `forceRelease`. A former owner whose lock expired cannot release the
  lock someone else holds now.
- **Sessions.** One entry per session, expiring after `session.lifetime`.
- **`RateLimiter` and `throttle` middleware**, which use the cache
  store's `add` and `increment`.

## What differs

- **Cache tags.** `Cache::tags()` is not supported: the store does not
  implement Laravel's tagging. Group entries in a store of their own,
  with its own Infinispan cache, and flush that store instead of a tag:

  ```php
  // config/cache.php
  'stores' => [
      'reports' => ['driver' => 'infinispan', 'cache' => 'reports'],
  ],

  Cache::store('reports')->put($key, $value, 600);
  Cache::store('reports')->flush();   // clears the reports cache only
  ```

- **`Cache::flush`** clears the whole Infinispan cache, not only the
  keys with the application's prefix. Give each application a cache of
  its own.
- **The `Redis` facade** has no counterpart. For the data structures it
  reaches, use the extension directly, through the client the package
  registers, `$client = app(Infinispan\Client::class)`, and
  `$cache = $client->cache('name')` for one of its caches:

  | Redis | Infinispan |
  | --- | --- |
  | `INCR` on a key used as a counter | `$client->counters()->strong('orders')->incrementAndGet()`, or a weak counter when exact reads do not matter |
  | `SADD`, `SMEMBERS` (a set per key) | `$client->multimap('name')`: `put`, `get`, `removeValue` |
  | `RPUSH`, `LRANGE` (a list per key) | `$client->multimap('name', duplicates: true)`, which keeps repeated values but not their order |
  | `MULTI` / `EXEC` | `$cache->transaction(fn ($tx) => ...)`, optimistic and checked on commit |
  | Keyspace notifications | `$cache->listen()`, in a long-running worker |
  | `SCAN` | `$cache->iterate()` |

  Sorted sets, streams, pub/sub channels, geo and HyperLogLog have no
  counterpart.
- **Queues, broadcasting and Horizon** need Redis, or another driver
  Laravel ships. The package provides no queue or broadcast driver.

## Expiration, eviction and memory limits

Redis takes these from `redis.conf` (`maxmemory`,
`maxmemory-policy`). Infinispan takes them from each cache's
configuration on the server, never from the client.

- **Expiration per entry** works as with Redis: the TTL you pass to
  `put` or `remember`.
- **A default expiration** for entries stored without one, and an
  **eviction limit**, go in the configuration `infinispan:caches`
  creates the caches with:

  ```dotenv
  INFINISPAN_CACHE_CONFIGURATION='<distributed-cache><encoding media-type="application/octet-stream"/><memory max-count="100000" when-full="REMOVE"/><expiration max-idle="3600000"/></distributed-cache>'
  ```

  `max-count` caps the number of entries and `max-size="200MB"` caps
  their memory; `when-full="REMOVE"` evicts, like an `allkeys-*` policy.
  `max-idle` is in milliseconds. Keep the lock cache without expiration
  or eviction: create it with the default configuration, or by hand, so
  a lock never disappears while it is held.

## Operations

- **Clustering is built in.** Start more Infinispan nodes with the same
  cluster configuration and they form one cluster. There is no Sentinel
  and no Cluster mode to set up. List one or more nodes in
  `INFINISPAN_SERVERS`; the client discovers the others and sends each
  key to the node that owns it.
- **Replicas.** A distributed cache keeps two copies of every entry by
  default (`owners="2"`), so losing a node loses no data.
- **Persistence** is a cache store in the cache's configuration, such as
  a file store or a database, in place of RDB or AOF.
- **Connections.** The extension keeps its connections for the life of
  the PHP process: a PHP-FPM worker or an Octane worker connects once.
