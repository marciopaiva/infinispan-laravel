<?php

declare(strict_types=1);

namespace Infinispan\Laravel\Tests\Live;

use Infinispan\Client;

final class CreateCachesCommandTest extends LiveTestCase
{
    public function test_it_creates_the_missing_caches_and_leaves_the_others(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $this->app['config']->set('infinispan.cache', "laravel-cache-$suffix");
        $this->app['config']->set('infinispan.lock_cache', 'laravel-locks');
        $this->app['config']->set('infinispan.session_cache', "laravel-sessions-$suffix");
        $admin = $this->app->make(Client::class)->admin();

        try {
            $this->artisan('infinispan:caches', ['--volatile' => true])
                ->expectsOutputToContain("created laravel-cache-$suffix")
                ->expectsOutputToContain('exists  laravel-locks')
                ->expectsOutputToContain("created laravel-sessions-$suffix")
                ->assertSuccessful();

            $names = $admin->cacheNames();
            $this->assertContains("laravel-cache-$suffix", $names);
            $this->assertContains("laravel-sessions-$suffix", $names);

            $this->artisan('infinispan:caches')
                ->expectsOutputToContain("exists  laravel-cache-$suffix")
                ->assertSuccessful();

            $this->app['cache']->store('infinispan')->put('in-a-new-cache', 'works', 60);
            $this->assertSame('works', $this->app['cache']->store('infinispan')->get('in-a-new-cache'));
        } finally {
            $admin->removeCache("laravel-cache-$suffix");
            $admin->removeCache("laravel-sessions-$suffix");
        }
    }
}
