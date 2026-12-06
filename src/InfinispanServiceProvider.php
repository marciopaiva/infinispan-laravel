<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Session\SessionManager;
use Illuminate\Support\ServiceProvider;
use Infinispan\Client;
use Infinispan\Laravel\Console\CreateCachesCommand;

/**
 * Registers the "infinispan" cache store and session driver.
 *
 * The client connects on first use, not at boot, and the extension keeps
 * its connection for the life of the PHP process: a PHP-FPM worker or an
 * Octane server connects once.
 */
class InfinispanServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/infinispan.php', 'infinispan');

        $this->app->singleton(Client::class, function (Application $app) {
            return new Client(ClientOptions::fromConfig($app['config']['infinispan']));
        });

        // A store named "infinispan" works with CACHE_STORE=infinispan
        // without editing config/cache.php.
        $this->app['config']->set(
            'cache.stores.infinispan',
            $this->app['config']->get('cache.stores.infinispan', ['driver' => 'infinispan']),
        );
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/infinispan.php' => $this->app->configPath('infinispan.php'),
        ], 'infinispan-config');

        if ($this->app->runningInConsole()) {
            $this->commands([CreateCachesCommand::class]);
        }

        $this->callAfterResolving('cache', fn (CacheManager $cache) => $cache->extend('infinispan', function (Application $app, array $config) {
            $client = $app->make(Client::class);
            $settings = $app['config'];
            $store = new InfinispanStore(
                $client->cache($config['cache'] ?? $settings->get('infinispan.cache')),
                $client->cache($config['lock_cache'] ?? $settings->get('infinispan.lock_cache')),
                (string) ($config['prefix'] ?? $settings->get('cache.prefix', '')),
                $config['serializable_classes'] ?? $settings->get('cache.serializable_classes') ?? true,
            );

            /** @var CacheManager $this */
            return $this->repository($store, $config);
        }));

        $this->callAfterResolving('session', fn (SessionManager $session) => $session->extend('infinispan', function (Application $app) {
            $settings = $app['config'];

            return new InfinispanSessionHandler(
                $app->make(Client::class)->cache($settings->get('infinispan.session_cache')),
                (int) $settings->get('session.lifetime', 120),
            );
        }));
    }
}
