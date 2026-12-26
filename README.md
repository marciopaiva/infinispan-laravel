<div align="center">

<img src="https://raw.githubusercontent.com/marciopaiva/infinispan-hotrod-rs/main/docs/assets/logo.svg" width="96" alt="">

# infinispan-laravel

**[Infinispan](https://infinispan.org) and Red Hat Data Grid cache, locks and sessions for Laravel.**

[![CI](https://img.shields.io/github/actions/workflow/status/marciopaiva/infinispan-laravel/ci.yml?branch=main&style=flat-square&label=CI)](https://github.com/marciopaiva/infinispan-laravel/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/marciopaiva/infinispan-laravel?style=flat-square&label=packagist&color=6366f1)](https://packagist.org/packages/marciopaiva/infinispan-laravel)
[![Laravel](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-laravel/illuminate%2Fsupport?style=flat-square&label=Laravel&color=0ea5e9)](https://packagist.org/packages/marciopaiva/infinispan-laravel)
[![PHP](https://img.shields.io/packagist/dependency-v/marciopaiva/infinispan-laravel/php?style=flat-square&label=PHP&color=0ea5e9)](https://packagist.org/packages/marciopaiva/infinispan-laravel)

[Quick start](#quick-start) · [Configuration](#configuration) · [Features](#features) · [Octane](#laravel-octane) · [Coming from Redis](docs/coming-from-redis.md) · [Changelog](CHANGELOG.md)

</div>

- **Cache, atomic locks and sessions** through Laravel's own APIs: no code to change
- **Persistent connections**: a PHP-FPM worker connects once and reuses the connection
- **Cluster aware**: sends each key to the node that owns it
- **Works with Octane** on FrankenPHP, RoadRunner and Swoole

This is a community package, pre-1.0 and tested on Linux.

## Quick start

**1. Install** the extension with [PIE](https://github.com/php/pie) 1.6 or newer, then the package

```shell
pie install marciopaiva/infinispan-php
composer require marciopaiva/infinispan-laravel
```

**2. Start a server.** Skip this step if you already have one.

```shell
docker run -d --name infinispan -p 11222:11222 \
  -e USER=admin -e PASS=secret docker.io/infinispan/server:16.3
```

**3. Select the drivers** in `.env`

```ini
CACHE_STORE=infinispan
SESSION_DRIVER=infinispan

INFINISPAN_SERVERS=127.0.0.1:11222
INFINISPAN_USERNAME=admin
INFINISPAN_PASSWORD=secret
# Only for a server in a local container
INFINISPAN_INTELLIGENCE=basic
```

**4. Create the caches**

```shell
php artisan infinispan:caches
```

Laravel's `Cache`, `Cache::lock()` and sessions now use Infinispan.

> [!NOTE]
> `infinispan:caches` needs a user with the admin permission. It creates only the caches that are missing, and `--volatile` makes them disappear when the server restarts. You can also define them on the server.

## Configuration

<details>
<summary><b>All environment variables</b></summary>

| Variable | Default | Meaning |
|---|---|---|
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
| `INFINISPAN_INTELLIGENCE` | the client's | `basic` sends every request to `INFINISPAN_SERVERS`; for a server in a local container. Needs version 0.8 of the extension. |
| `INFINISPAN_CACHE` | `laravel-cache` | The cache the cache store uses. |
| `INFINISPAN_LOCK_CACHE` | `laravel-locks` | The cache atomic locks live in. |
| `INFINISPAN_SESSION_CACHE` | `laravel-sessions` | The cache the session driver uses. |
| `INFINISPAN_CACHE_CONFIGURATION` | a distributed cache | What `infinispan:caches` creates missing caches with. |

</details>

To change more than the environment allows, publish the configuration file:

```shell
php artisan vendor:publish --tag=infinispan-config
```

More stores can share the connection. Add them in `config/cache.php`:

```php
'stores' => [
    'reports' => [
        'driver' => 'infinispan',
        'cache' => 'reports',           // default: INFINISPAN_CACHE
        'lock_cache' => 'laravel-locks', // default: INFINISPAN_LOCK_CACHE
        'prefix' => 'reports:',         // default: cache.prefix
    ],
],
```

## Features

| Feature | Behavior |
|---|---|
| Cache store | Everything Laravel's `Cache` offers, including `serializable_classes` |
| `Cache::add` | Atomic on the server |
| `increment`, `decrement`, `touch` | Atomic across processes and nodes, and keep the expiry. After 32 lost races in a row, an increment throws `Infinispan\Laravel\ContentionException`. |
| `Cache::lock` | Only the current owner can release or refresh it, even after it expires |
| Sessions | One entry each. The server removes expired ones. |

> [!WARNING]
> `Cache::flush()` empties the whole Infinispan cache, whatever the prefix. Give each application its own.

Set no default lifespan on the lock cache: a lock taken for 0 seconds, meant to last until released, would expire with it. In the main cache, a default lifespan also applies to `Cache::forever`.

## Laravel Octane

| Server | Connections | Notes |
|---|---|---|
| FrankenPHP | One set for each PHP thread | Needs a build that loads extensions, such as the `dunglas/frankenphp` image. The binary `octane:install` downloads cannot. |
| RoadRunner | One set for each worker | |
| Swoole | One set for each worker | A call to Infinispan pauses every coroutine of the worker |

Nothing needs resetting between requests. CI runs a new application on each server.

## Without Laravel

[infinispan-psr](https://github.com/marciopaiva/infinispan-psr) has PSR-16 and PSR-6 caches and a session handler for plain PHP. This package already installs it. `Infinispan\Laravel\SimpleCache` is now a deprecated alias of its `Infinispan\Psr\SimpleCache`.

## Development

```shell
composer install
vendor/bin/phpunit --testsuite unit    # Needs the extension

ci/infinispan/setup.sh                 # Tests against a real server, in Docker
INFINISPAN_LIVE=1 INFINISPAN_USERNAME=testuser INFINISPAN_PASSWORD=testpass \
  vendor/bin/phpunit --testsuite live
ci/infinispan/teardown.sh
```

`INFINISPAN_VERSION` picks the server image, 15.1 by default.

## Help

Ask questions in the [Discussions](https://github.com/marciopaiva/infinispan-hotrod-rs/discussions), shared by every Infinispan package here, and report bugs as [issues](https://github.com/marciopaiva/infinispan-laravel/issues).

## License

[MIT](LICENSE-MIT) or [Apache-2.0](LICENSE-APACHE), at your option.
