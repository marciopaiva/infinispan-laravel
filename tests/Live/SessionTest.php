<?php

declare(strict_types=1);

namespace Infinispan\Laravel\Tests\Live;

use Infinispan\Laravel\InfinispanSessionHandler;

final class SessionTest extends LiveTestCase
{
    public function test_a_session_survives_into_the_next_request(): void
    {
        $session = $this->app['session']->driver('infinispan');
        $this->assertInstanceOf(InfinispanSessionHandler::class, $session->getHandler());
        $session->start();
        $session->put('user', 'ada');
        $session->save();
        $id = $session->getId();

        $this->app['session']->forgetDrivers();
        $next = $this->app['session']->driver('infinispan');
        $next->setId($id);
        $next->start();

        $this->assertSame('ada', $next->get('user'));
    }

    public function test_the_handler_reads_writes_and_destroys(): void
    {
        $handler = $this->app['session']->driver('infinispan')->getHandler();
        $id = self::key('session');

        $this->assertSame('', $handler->read($id));
        $this->assertTrue($handler->write($id, 'payload'));
        $this->assertSame('payload', $handler->read($id));
        $this->assertTrue($handler->destroy($id));
        $this->assertSame('', $handler->read($id));
        $this->assertSame(0, $handler->gc(0));
    }

    public function test_sessions_expire_after_the_lifetime(): void
    {
        $this->app['config']->set('session.lifetime', 30);
        $this->app['session']->forgetDrivers();
        $handler = $this->app['session']->driver('infinispan')->getHandler();
        $id = self::key('session-ttl');
        $handler->write($id, 'payload');

        $client = $this->app->make(\Infinispan\Client::class);
        $ttl = $client->cache('laravel-sessions')->getWithVersion($id)['ttl'];
        $this->assertGreaterThan(1700, $ttl);
        $this->assertLessThanOrEqual(1800, $ttl);
        $handler->destroy($id);
    }
}
