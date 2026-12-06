<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

/**
 * How cache values become the strings Infinispan stores.
 *
 * Integers and finite floats are stored as their plain decimal text, so
 * an increment can do arithmetic on them; everything else goes through
 * serialize(). The two never collide: no serialize() output is numeric.
 *
 * @internal
 */
final class ValueCodec
{
    /**
     * @param  array<int, class-string>|bool  $allowedClasses  The classes
     *         unserialize() may build, as its allowed_classes option.
     */
    public function __construct(private readonly array|bool $allowedClasses = true)
    {
    }

    public function encode(mixed $value): string
    {
        if (is_int($value) || (is_float($value) && is_finite($value))) {
            return (string) $value;
        }

        return serialize($value);
    }

    public function decode(string $stored): mixed
    {
        if (is_numeric($stored)) {
            return $stored + 0;
        }

        return unserialize($stored, ['allowed_classes' => $this->allowedClasses]);
    }
}
