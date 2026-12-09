<?php

declare(strict_types=1);

namespace Infinispan\Laravel\Tests\Live;

use Illuminate\Support\Facades\Cache;
use Infinispan\Laravel\InfinispanStore;
use stdClass;

final class CacheStoreTest extends LiveTestCase
{
    public function test_values_round_trip_with_their_type(): void
    {
        $key = self::key('roundtrip');
        $object = new stdClass();
        $object->list = [1, 2];

        foreach (['text', '42', 42, 1.5, true, false, ['a' => 1], $object] as $value) {
            Cache::put($key, $value, 60);
            $this->assertEquals($value, Cache::get($key));
            $this->assertSame(get_debug_type($value), get_debug_type(Cache::get($key)));
        }

        $this->assertNull(Cache::get(self::key('missing')));
        $this->assertSame('fallback', Cache::get(self::key('missing'), 'fallback'));
    }

    public function test_many_and_put_many(): void
    {
        [$a, $b, $c] = [self::key('a'), self::key('b'), self::key('missing')];
        Cache::putMany([$a => 1, $b => ['x']], 60);

        $this->assertSame([$a => 1, $b => ['x'], $c => null], Cache::many([$a, $b, $c]));
    }

    public function test_many_and_put_many_keep_keys_that_are_not_valid_utf8(): void
    {
        [$bytes, $plain] = [self::key("bytes\xff\xfe"), self::key('plain')];
        Cache::putMany([$bytes => 'b', $plain => 'p'], 60);

        $this->assertSame('b', Cache::get($bytes));
        $this->assertSame([$bytes => 'b', $plain => 'p'], Cache::many([$bytes, $plain]));
    }

    public function test_add_only_stores_a_missing_key(): void
    {
        $key = self::key('add');
        $this->assertTrue(Cache::add($key, 'first', 60));
        $this->assertFalse(Cache::add($key, 'second', 60));
        $this->assertSame('first', Cache::get($key));
    }

    public function test_concurrent_adds_have_one_winner(): void
    {
        $key = self::key('add-race');
        $store = $this->store();
        $this->assertTrue($store->add($key, 'mine', 60));
        $this->assertFalse($store->add($key, 'theirs', 60));
    }

    public function test_increment_and_decrement(): void
    {
        $key = self::key('counter');
        $this->assertSame(1, Cache::increment($key));
        $this->assertSame(11, Cache::increment($key, 10));
        $this->assertSame(8, Cache::decrement($key, 3));
        $this->assertSame(8, Cache::get($key));

        Cache::put($key, 'not a number', 60);
        $this->assertFalse(Cache::increment($key));
        $this->assertSame('not a number', Cache::get($key));
    }

    public function test_increment_keeps_the_expiry(): void
    {
        $key = self::key('counter-ttl');
        Cache::put($key, 5, 120);
        Cache::increment($key);

        $entry = $this->store()->cache()->getWithVersion($key);
        $this->assertSame('6', $entry['value']);
        $this->assertGreaterThan(100, $entry['ttl']);
        $this->assertLessThanOrEqual(120, $entry['ttl']);
    }

    public function test_concurrent_increments_from_separate_processes_are_not_lost(): void
    {
        $key = self::key('contended');
        $workers = 4;
        $each = 50;

        $processes = [];
        $outputs = [];
        for ($i = 0; $i < $workers; $i++) {
            $processes[] = proc_open(
                [PHP_BINARY, __DIR__.'/increment-worker.php', $key, (string) $each],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
            );
            $outputs[] = $pipes;
        }
        foreach ($processes as $i => $process) {
            $stderr = stream_get_contents($outputs[$i][2]);
            stream_get_contents($outputs[$i][1]);
            $this->assertSame(0, proc_close($process), "worker $i failed: $stderr");
        }

        $this->assertSame($workers * $each, Cache::get($key));
    }

    public function test_touch_sets_a_new_expiry_on_an_existing_value(): void
    {
        $key = self::key('touch');
        Cache::put($key, 'value', 30);

        $this->assertTrue($this->store()->touch($key, 600));
        $entry = $this->store()->cache()->getWithVersion($key);
        $this->assertSame('value', unserialize($entry['value']));
        $this->assertGreaterThan(500, $entry['ttl']);

        $this->assertFalse($this->store()->touch(self::key('missing'), 60));
    }

    public function test_values_expire(): void
    {
        $key = self::key('expiring');
        Cache::put($key, 'soon gone', 1);
        $this->assertSame('soon gone', Cache::get($key));

        sleep(2);
        $this->assertNull(Cache::get($key));
    }

    public function test_forever_forget_and_remember(): void
    {
        $key = self::key('forever');
        Cache::forever($key, 'kept');
        $this->assertSame(0, $this->store()->cache()->getWithVersion($key)['ttl']);

        $this->assertTrue(Cache::forget($key));
        $this->assertNull(Cache::get($key));

        $this->assertSame('computed', Cache::remember($key, 60, fn () => 'computed'));
        $this->assertSame('computed', Cache::remember($key, 60, fn () => 'not called'));
    }

    public function test_flush_clears_the_store_cache(): void
    {
        $store = Cache::store('infinispan-flush');
        $key = self::key('flushed');
        $store->put($key, 'value', 60);

        $this->assertTrue($store->flush());
        $this->assertNull($store->get($key));
    }

    public function test_the_prefix_separates_applications(): void
    {
        config()->set('cache.stores.app-a', ['driver' => 'infinispan', 'prefix' => 'a:']);
        config()->set('cache.stores.app-b', ['driver' => 'infinispan', 'prefix' => 'b:']);
        $key = self::key('shared-name');

        Cache::store('app-a')->put($key, 'from a', 60);
        $this->assertNull(Cache::store('app-b')->get($key));
        $this->assertSame('from a', Cache::store('app-a')->get($key));
        $this->assertSame('a:', Cache::store('app-a')->getPrefix());
    }

    public function test_serializable_classes_restricts_cached_objects(): void
    {
        config()->set('cache.stores.strict', ['driver' => 'infinispan', 'serializable_classes' => false]);
        $key = self::key('object');
        Cache::put($key, new stdClass(), 60);

        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, Cache::store('strict')->get($key));
    }

    private function store(): InfinispanStore
    {
        $store = Cache::store('infinispan')->getStore();
        $this->assertInstanceOf(InfinispanStore::class, $store);

        return $store;
    }
}
