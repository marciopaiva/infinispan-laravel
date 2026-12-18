# infinispan-laravel

[![CI](https://github.com/marciopaiva/infinispan-laravel/actions/workflows/ci.yml/badge.svg)](https://github.com/marciopaiva/infinispan-laravel/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/marciopaiva/infinispan-laravel.svg)](https://packagist.org/packages/marciopaiva/infinispan-laravel)
[![Downloads](https://img.shields.io/packagist/dt/marciopaiva/infinispan-laravel.svg)](https://packagist.org/packages/marciopaiva/infinispan-laravel)
[![PHP](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-laravel/php.svg)](https://packagist.org/packages/marciopaiva/infinispan-laravel)
[![ext-infinispan](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-laravel/ext-infinispan.svg?label=ext-infinispan)](https://packagist.org/packages/marciopaiva/infinispan-laravel)
[![Laravel](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-laravel/illuminate%2Fsupport.svg?label=Laravel)](https://packagist.org/packages/marciopaiva/infinispan-laravel)
[![License](https://img.shields.io/badge/license-MIT%20OR%20Apache--2.0-blue.svg)](#license)

A Laravel cache store, atomic locks and session driver for
[Infinispan](https://infinispan.org) and Red Hat Data Grid. It talks Hot
Rod, Infinispan's binary protocol, through the [`infinispan` PHP
extension](https://github.com/marciopaiva/infinispan-hotrod-rs/tree/main/php-ext),
which keeps its connections for the life of the PHP process: a PHP-FPM
worker connects once and reuses them for every request. On thread-safe
PHP, such as FrankenPHP, each PHP thread does the same.

**Status: early, pre-1.0.** Laravel 12 and 13, PHP 8.2 to 8.5, Linux, with
the `infinispan` extension in the versions the `ext-infinispan` badge
shows.

Moving from Redis? [Coming from Redis](docs/coming-from-redis.md) maps
each Redis setting to its Infinispan counterpart and lists what has none.

## Install

The extension comes first. [PIE](https://github.com/php/pie) 1.6 or newer
installs a prebuilt binary (x86_64 and arm64, glibc 2.28+ or musl):

```sh
pie install marciopaiva/infinispan-php
```

Then the package. Laravel discovers its service provider:

```sh
composer require marciopaiva/infinispan-laravel
```

The server needs the caches the drivers use, `laravel-cache`,
`laravel-locks` and `laravel-sessions` by default. Once the connection
is configured (below), create the missing ones:

```sh
php artisan infinispan:caches
```

It creates each missing cache as a distributed cache, or with the
configuration in `INFINISPAN_CACHE_CONFIGURATION` (XML, JSON or YAML),
and leaves existing ones alone. `--volatile` keeps them out of the
server's configuration, so a restart removes them. The user needs the
server's admin permission. Caches can also be defined in the server's
own configuration instead. A cache with no default lifespan keeps
`Cache::forever` values forever; with one, that lifespan applies.

## Configure

Point the drivers at the server in `.env`:

```dotenv
CACHE_STORE=infinispan
SESSION_DRIVER=infinispan

INFINISPAN_SERVERS=127.0.0.1:11222
INFINISPAN_USERNAME=admin
INFINISPAN_PASSWORD=secret
```

| Variable | Default | Meaning |
| --- | --- | --- |
| `INFINISPAN_SERVERS` | `127.0.0.1:11222` | Seed servers as `host:port`, separated by commas. The client discovers the rest of a cluster and routes each key to the node that owns it. |
| `INFINISPAN_USERNAME` | not set | Without it, the client does not authenticate, unless the mechanism is `EXTERNAL`. |
| `INFINISPAN_PASSWORD` | not set | Required when a username is set. |
| `INFINISPAN_SASL_MECHANISM` | `SCRAM-SHA-512` | `SCRAM-SHA-512`, `SCRAM-SHA-256`, `DIGEST-SHA-256`, `PLAIN` or `EXTERNAL`. `SCRAM-SHA-256` and `EXTERNAL` need version 0.10.1 or later of the extension. Use `PLAIN` only over TLS. `EXTERNAL` takes no username: it authenticates with `INFINISPAN_TLS_CERT` and `INFINISPAN_TLS_KEY`. |
| `INFINISPAN_TLS` | `false` | Connect over TLS. |
| `INFINISPAN_TLS_SERVER_NAME` | the first server's host | The name the server certificate must carry. |
| `INFINISPAN_TLS_CA` | not set | A PEM file with the CA certificates to trust. Without it, the operating system's trust store is used. |
| `INFINISPAN_TLS_CERT`, `INFINISPAN_TLS_KEY` | not set | A client certificate and its key, for mutual TLS. |
| `INFINISPAN_TIMEOUT` | `5` | Seconds allowed for connecting and for each operation. |
| `INFINISPAN_MAX_RETRIES` | the client's | How often a failed operation is retried on another node. |
| `INFINISPAN_INTELLIGENCE` | the client's | `basic` sends every request to `INFINISPAN_SERVERS`; see below. Needs version 0.8 of the extension. |
| `INFINISPAN_CACHE` | `laravel-cache` | The cache the cache store uses. |
| `INFINISPAN_LOCK_CACHE` | `laravel-locks` | The cache atomic locks live in. |
| `INFINISPAN_SESSION_CACHE` | `laravel-sessions` | The cache the session driver uses. |
| `INFINISPAN_CACHE_CONFIGURATION` | a distributed cache | What `infinispan:caches` creates missing caches with. |

With the server in a container under Docker Desktop on macOS or Windows,
Podman without root, or WSL, set `INFINISPAN_INTELLIGENCE=basic`. The
server announces the container's own address, which the application
cannot reach, and without `basic` some operations wait for the timeout.
The [extension's guide](https://marciopaiva.github.io/infinispan-php/#_basic_intelligence)
explains why.

To change more than the environment allows, publish the configuration:

```sh
php artisan vendor:publish --tag=infinispan-config
```

The package declares a store named `infinispan`. More stores can share the
connection with other caches or prefixes in `config/cache.php`:

```php
'stores' => [
    'reports' => [
        'driver' => 'infinispan',
        'cache' => 'reports',          // default: INFINISPAN_CACHE
        'lock_cache' => 'laravel-locks', // default: INFINISPAN_LOCK_CACHE
        'prefix' => 'reports:',        // default: cache.prefix
    ],
],
```

## What it does

- **Cache store.** Everything Laravel's `Cache` offers. Values are
  serialized, except integers and floats, which are stored as text so
  that increments work on them. `serializable_classes` (Laravel's
  `cache.serializable_classes`, or per store) limits which classes a
  cached object may be.
- **`Cache::add`** is one `putIfAbsent`, atomic on the server.
- **Atomic increments.** `increment`, `decrement` and `touch` read the
  value with its version and write only if nobody wrote in between,
  retrying with a short random backoff. They are atomic across every
  process and server node, and keep the value's expiry. A missing key
  starts from 0, as in Redis. After 32 lost races in a row an increment
  throws `Infinispan\Laravel\ContentionException`.
- **Atomic locks.** `Cache::lock()` acquires with `putIfAbsent`. Release
  and refresh check the owner and write only if the lock entry is
  unchanged, so a former owner whose lock expired never releases or
  extends the lock someone else holds now. `restoreLock`, `block` and
  `forceRelease` work as usual. Give the lock cache no default lifespan
  or expiration: a lock taken for 0 seconds, meant to last until it is
  released, gets the cache's default lifespan instead.
- **Sessions.** One entry per session, expiring after `session.lifetime`.
  The server removes expired sessions, so garbage collection does nothing.
- **`flush`** clears the whole Infinispan cache, so give each application
  a cache of its own rather than only a prefix.

## Laravel Octane

The package works under [Octane](https://laravel.com/docs/octane) with
FrankenPHP, RoadRunner and Swoole, and CI runs a fresh application on
each of them. Octane keeps workers alive between requests, and the
extension keeps its connections with them: each worker connects once,
on its first request, and nothing needs resetting between requests.

- **FrankenPHP** runs thread-safe PHP, which the extension supports
  from 0.6. Use a FrankenPHP that loads PHP extensions, such as the
  `dunglas/frankenphp` Docker image, and install the extension in it
  with `pie install marciopaiva/infinispan-php`. The static binary
  `octane:install` downloads embeds its own PHP and cannot load it.
  Each PHP thread keeps its own connections.
- **RoadRunner** and **Swoole** run non-thread-safe PHP, with one set of
  connections per worker process.

Calls to Infinispan are synchronous: a worker waits for the server's
answer before it goes on. Under Swoole that pauses every coroutine of
the worker, so keep Infinispan calls out of code that relies on
coroutines running side by side.

## PSR-16 and PSR-6, without Laravel

The PSR-16 cache that lived here, `Infinispan\Laravel\SimpleCache`, moved
to [`marciopaiva/infinispan-psr`](https://github.com/marciopaiva/infinispan-psr),
with a PSR-6 pool and a plain PHP session handler, none of which need
Laravel. This package depends on it, so `Infinispan\Psr\SimpleCache` is
already installed here. The old name still works as a deprecated alias
and goes away in the next minor version.

## Tests

Unit tests need the extension but no server:

```sh
composer install
vendor/bin/phpunit --testsuite unit
```

Live tests need Docker for the server:

```sh
ci/infinispan/setup.sh
INFINISPAN_LIVE=1 INFINISPAN_USERNAME=testuser INFINISPAN_PASSWORD=testpass \
  vendor/bin/phpunit --testsuite live
ci/infinispan/teardown.sh
```

`INFINISPAN_VERSION` picks the server image, 15.1 by default.

## Questions and bug reports

Ask questions in the
[Discussions](https://github.com/marciopaiva/infinispan-hotrod-rs/discussions)
of the source repository, shared by every Infinispan package here.
Report bugs in this package as [issues](https://github.com/marciopaiva/infinispan-laravel/issues).

## License

Licensed under either of [Apache License, Version 2.0](LICENSE-APACHE) or
[MIT license](LICENSE-MIT), at your option.
