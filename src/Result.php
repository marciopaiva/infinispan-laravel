<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

/**
 * The outcome of a CompareAndSwap: either the value it wrote, or that it
 * stopped without writing.
 *
 * @internal
 */
final class Result
{
    private function __construct(public readonly bool $written, public readonly ?string $value)
    {
    }

    public static function written(string $value): self
    {
        return new self(true, $value);
    }

    public static function skipped(): self
    {
        return new self(false, null);
    }
}
