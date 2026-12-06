<?php

declare(strict_types=1);

namespace Infinispan\Laravel\Tests\Live;

use Infinispan\Laravel\InfinispanServiceProvider;
use Orchestra\Testbench\TestCase;

/**
 * Tests against a real server, started by ci/infinispan/setup.sh. They
 * run only with INFINISPAN_LIVE=1, and read the connection from the same
 * INFINISPAN_* variables an application uses.
 */
abstract class LiveTestCase extends TestCase
{
    protected function setUp(): void
    {
        if (! getenv('INFINISPAN_LIVE')) {
            $this->markTestSkipped('set INFINISPAN_LIVE=1 with a server running (ci/infinispan/setup.sh)');
        }
        parent::setUp();
    }

    protected function getPackageProviders($app): array
    {
        return [InfinispanServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'infinispan');
        $app['config']->set('cache.prefix', '');
        $app['config']->set('cache.stores.infinispan-flush', ['driver' => 'infinispan', 'cache' => 'laravel-flush-test']);
        $app['config']->set('session.driver', 'infinispan');
    }

    /** A key no other test, or earlier run, uses. */
    protected static function key(string $name): string
    {
        return $name.'-'.bin2hex(random_bytes(6));
    }
}
