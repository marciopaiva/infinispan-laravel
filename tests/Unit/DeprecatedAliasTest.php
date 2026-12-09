<?php

declare(strict_types=1);

namespace Infinispan\Laravel\Tests\Unit;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** The PSR-16 cache moved to marciopaiva/infinispan-psr; its old names still work. */
final class DeprecatedAliasTest extends TestCase
{
    #[RunInSeparateProcess]
    public function test_the_old_names_are_the_psr_package_classes_and_warn(): void
    {
        $this->expectUserDeprecationMessage(
            'Infinispan\Laravel\SimpleCache is deprecated since 0.3; use Infinispan\Psr\SimpleCache from marciopaiva/infinispan-psr.',
        );

        $this->assertSame(
            \Infinispan\Psr\SimpleCache::class,
            (new \ReflectionClass(\Infinispan\Laravel\SimpleCache::class))->getName(),
        );

        // Loading the cache loads the exception's old name too, so a catch
        // block that names it matches what the cache throws.
        try {
            throw new \Infinispan\Psr\InvalidArgumentException('bad key');
        } catch (\Infinispan\Laravel\InvalidArgumentException $e) {
            $this->assertSame('bad key', $e->getMessage());
        }
    }
}
