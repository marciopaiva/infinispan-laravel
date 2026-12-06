<?php

// Increments one key a number of times, as a separate process, for
// CacheStoreTest's contention test.

declare(strict_types=1);

require __DIR__.'/../../vendor/autoload.php';

use Infinispan\Client;
use Infinispan\Laravel\ClientOptions;
use Infinispan\Laravel\InfinispanStore;

[, $key, $times] = $argv;
$client = new Client(ClientOptions::fromConfig([
    'servers' => getenv('INFINISPAN_SERVERS') ?: '127.0.0.1:11222',
    'username' => getenv('INFINISPAN_USERNAME') ?: null,
    'password' => getenv('INFINISPAN_PASSWORD') ?: null,
]));
$store = new InfinispanStore($client->cache('laravel-cache'), $client->cache('laravel-locks'));

for ($i = 0; $i < (int) $times; $i++) {
    if ($store->increment($key) === false) {
        fwrite(STDERR, "increment returned false\n");
        exit(1);
    }
}
