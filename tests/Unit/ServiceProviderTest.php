<?php

declare(strict_types=1);

namespace Infinispan\Laravel\Tests\Unit;

use Infinispan\ConnectionException;
use Infinispan\Laravel\InfinispanServiceProvider;
use Orchestra\Testbench\TestCase;

/** Runs without a server: nothing connects until a driver is used. */
final class ServiceProviderTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [InfinispanServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('infinispan.servers', '127.0.0.1:1');
        $app['config']->set('infinispan.timeout', 1);
    }

    public function test_it_merges_its_config_and_declares_the_store(): void
    {
        $this->assertSame(['driver' => 'infinispan'], config('cache.stores.infinispan'));
        $this->assertSame('laravel-cache', config('infinispan.cache'));
        $this->assertSame('laravel-locks', config('infinispan.lock_cache'));
        $this->assertSame('laravel-sessions', config('infinispan.session_cache'));
    }

    public function test_the_cache_driver_is_registered_and_connects_on_first_use(): void
    {
        $this->expectException(ConnectionException::class);
        $this->app['cache']->store('infinispan');
    }

    public function test_the_session_driver_is_registered_and_connects_on_first_use(): void
    {
        $this->expectException(ConnectionException::class);
        $this->app['session']->driver('infinispan');
    }
}
