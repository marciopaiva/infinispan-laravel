<?php

declare(strict_types=1);

namespace Infinispan\Laravel\Tests\Live;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Infinispan\Client;

final class LockTest extends LiveTestCase
{
    public function test_only_one_owner_holds_a_lock(): void
    {
        $name = self::key('lock');
        $first = Cache::lock($name, 60);
        $second = Cache::lock($name, 60);

        $this->assertTrue($first->acquire());
        $this->assertFalse($second->acquire());
        $this->assertTrue($this->locked($name));
        $this->assertTrue($first->isOwnedByCurrentProcess());

        $this->assertFalse($second->release(), 'a lock is released only by its owner');
        $this->assertTrue($first->release());
        $this->assertFalse($this->locked($name));
        $this->assertTrue($second->acquire());
        $second->release();
    }

    public function test_get_runs_the_callback_and_releases(): void
    {
        $name = self::key('lock-callback');
        $this->assertSame('done', Cache::lock($name, 60)->get(fn () => 'done'));
        $this->assertFalse($this->locked($name));
    }

    public function test_block_gives_up_after_the_wait(): void
    {
        $name = self::key('lock-block');
        $held = Cache::lock($name, 60);
        $held->acquire();

        try {
            Cache::lock($name, 60)->block(1);
            $this->fail('block should have timed out');
        } catch (LockTimeoutException) {
            $this->addToAssertionCount(1);
        } finally {
            $held->release();
        }
    }

    public function test_a_restored_lock_releases_across_processes(): void
    {
        $name = self::key('lock-restore');
        $lock = Cache::lock($name, 60);
        $lock->acquire();

        $this->assertTrue(Cache::restoreLock($name, $lock->owner())->release());
        $this->assertFalse($this->locked($name));
    }

    public function test_force_release_ignores_the_owner(): void
    {
        $name = self::key('lock-force');
        Cache::lock($name, 60)->acquire();
        Cache::lock($name)->forceRelease();

        $this->assertFalse($this->locked($name));
    }

    public function test_an_expired_lock_taken_by_someone_else_is_not_released_by_its_former_owner(): void
    {
        $name = self::key('lock-expired');
        $former = Cache::lock($name, 1);
        $this->assertTrue($former->acquire());

        sleep(2);
        $current = Cache::lock($name, 60);
        $this->assertTrue($current->acquire());

        $this->assertFalse($former->release());
        $this->assertFalse($former->refresh());
        $this->assertTrue($current->isOwnedByCurrentProcess());
        $current->release();
    }

    public function test_refresh_extends_a_held_lock(): void
    {
        $name = self::key('lock-refresh');
        $lock = Cache::lock($name, 1);
        $lock->acquire();

        $this->assertTrue($lock->refresh(60));
        sleep(2);
        $this->assertTrue($lock->isOwnedByCurrentProcess());
        $lock->release();
    }

    /** Lock::isLocked() is Laravel 13 only, so read the lock cache. */
    private function locked(string $name): bool
    {
        return $this->app->make(Client::class)->cache('laravel-locks')->containsKey($name);
    }
}
