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

    /**
     * A value this package did not write, such as a raw string another
     * client stored, reads as null, which Laravel treats as a miss.
     */
    public function decode(string $stored): mixed
    {
        if (is_numeric($stored)) {
            return $stored + 0;
        }

        return self::unserialize($stored, $this->allowedClasses);
    }

    /**
     * unserialize() without its warning, which Laravel's error handler
     * would turn into an ErrorException. Returns null for anything that is
     * not serialize() output, and the value otherwise.
     *
     * @param  array<int, class-string>|bool  $allowedClasses
     */
    public static function unserialize(string $stored, array|bool $allowedClasses): mixed
    {
        set_error_handler(static fn (): bool => true);
        try {
            $value = unserialize($stored, ['allowed_classes' => $allowedClasses]);
        } finally {
            restore_error_handler();
        }

        return $value === false && $stored !== serialize(false) ? null : $value;
    }
}
