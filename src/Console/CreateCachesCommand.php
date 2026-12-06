<?php

declare(strict_types=1);

namespace Infinispan\Laravel\Console;

use Illuminate\Console\Command;
use Infinispan\Client;

/**
 * Creates the Infinispan caches the cache store, its locks and the
 * session driver use, so the server's configuration needs no editing.
 * Caches that exist are left as they are.
 */
class CreateCachesCommand extends Command
{
    protected $signature = 'infinispan:caches
        {--volatile : Do not keep the caches in the server configuration, so a restart removes them}';

    protected $description = 'Create the Infinispan caches this application uses, if they are missing';

    public function handle(Client $client): int
    {
        $config = $this->laravel['config'];
        $names = array_values(array_unique(array_filter([
            $config->get('infinispan.cache'),
            $config->get('infinispan.lock_cache'),
            $config->get('infinispan.session_cache'),
        ])));

        $admin = $client->admin();
        $existing = $admin->cacheNames();
        foreach ($names as $name) {
            if (in_array($name, $existing, true)) {
                $this->line("<comment>exists</comment>  $name");

                continue;
            }
            $admin->getOrCreateCache(
                $name,
                configuration: $config->get('infinispan.cache_configuration'),
                volatile: (bool) $this->option('volatile'),
            );
            $this->line("<info>created</info> $name");
        }

        return self::SUCCESS;
    }
}
