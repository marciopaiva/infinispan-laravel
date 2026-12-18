# Changelog

All notable changes to `marciopaiva/infinispan-laravel` are documented
here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and versioning
follows [Semantic Versioning](https://semver.org/).


## [Unreleased]

## [0.4.3] - 2026-12-17

### Added

- `EXTERNAL` as the SASL mechanism, without a user name: the client
  authenticates with the TLS client certificate. It needs version 0.10.1
  or later of the extension, which also adds `SCRAM-SHA-256`.

### Changed

- Test against version 0.10.1 of the extension in CI.

## [0.4.2] - 2026-12-13

### Changed

- Accept version 0.10 of the infinispan extension, which adds
  `Cache::continuousQuery` and `Client::protoSchemaErrors`, and test
  against it in CI.

## [0.4.1] - 2026-12-13

### Changed

- Accept version 0.9 of the infinispan extension, which adds
  `Infinispan\ProtoStream`, and test against it in CI.

## [0.4.0] - 2026-12-12

### Added

- `INFINISPAN_INTELLIGENCE`, passed to the extension's `intelligence`
  option. `basic` keeps the client to `INFINISPAN_SERVERS`, for a server
  in a container whose announced address the application cannot reach.
  Needs version 0.8 of the extension.

## [0.3.2] - 2026-12-12

### Changed

- Accept version 0.8 of the infinispan extension, which adds an
  `intelligence` option, and test against it in CI.

## [0.3.1] - 2026-12-11

### Changed

- Accept version 0.7 of the infinispan extension, which adds a `uri`
  option, and test against it in CI.

## [0.3.0] - 2026-12-09

### Changed

- The PSR-16 cache moved to `marciopaiva/infinispan-psr`, which this
  package now requires, with the value encoding it shares with the cache
  store. `Infinispan\Laravel\SimpleCache` and
  `Infinispan\Laravel\InvalidArgumentException` stay as deprecated
  aliases of `Infinispan\Psr\SimpleCache` and
  `Infinispan\Psr\InvalidArgumentException` until the next minor version
  (#10).

### Fixed

- `Cache::putMany` stored a key that is not valid UTF-8 under another
  key, through the extension's `putMultiple`, so `get` with the original
  key missed. Such keys are written one by one now.

### Added

- A guide for applications that use Redis today,
  `docs/coming-from-redis.md` (#11).

## [0.2.3] - 2026-12-09

### Added

- CI runs a fresh application under Laravel Octane with FrankenPHP,
  RoadRunner and Swoole, and the README has an Octane section (#12).

### Changed

- Accepts the `infinispan` extension 0.6, which adds thread-safe PHP
  (FrankenPHP), and CI tests against it.

## [0.2.2] - 2026-12-06

### Fixed

- Reading a value this package did not write, such as a raw string
  another client stored, threw an `ErrorException` under Laravel's error
  handler. It reads as a miss now, as documented.

### Changed

- The README says the lock cache must have no default lifespan, since a
  lock taken for 0 seconds would get it.

## [0.2.1] - 2026-12-06

### Changed

- Accepts the `infinispan` extension 0.5, and CI tests against it.

## [0.2.0] - 2026-12-06

### Added

- `php artisan infinispan:caches`, which creates the caches the store,
  locks and sessions use when they are missing, with the configuration
  in `INFINISPAN_CACHE_CONFIGURATION`.

### Changed

- Requires the `infinispan` extension 0.3 or 0.4, for its administration
  API.

## [0.1.0] - 2026-12-06

### Added

- The `infinispan` cache store, with atomic increments, decrements and
  `touch` that keep the value's expiry, and atomic locks that only their
  owner can release or refresh.
- The `infinispan` session driver.
- `Infinispan\Laravel\SimpleCache`, a PSR-16 cache that does not need
  Laravel.
- Laravel 12 and 13, on PHP 8.2 to 8.5, with the `infinispan`
  extension 0.2. Laravel 11 is out of support, and Composer refuses
  every 11.x release for its open security advisories.

[Unreleased]: https://github.com/marciopaiva/infinispan-laravel/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/marciopaiva/infinispan-laravel/releases/tag/v0.1.0
