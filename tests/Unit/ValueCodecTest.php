<?php

declare(strict_types=1);

namespace Infinispan\Laravel\Tests\Unit;

use Infinispan\Laravel\ValueCodec;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ValueCodecTest extends TestCase
{
    public function test_numbers_are_stored_as_plain_text_so_they_can_be_incremented(): void
    {
        $codec = new ValueCodec();
        $this->assertSame('42', $codec->encode(42));
        $this->assertSame('-7', $codec->encode(-7));
        $this->assertSame('1.5', $codec->encode(1.5));
        $this->assertSame(42, $codec->decode('42'));
        $this->assertSame(1.5, $codec->decode('1.5'));
    }

    public function test_a_value_written_by_someone_else_reads_as_null_without_a_warning(): void
    {
        // As Laravel's error handler does: any warning becomes an exception.
        set_error_handler(static function (int $level, string $message): never {
            throw new \ErrorException($message, 0, $level);
        });
        try {
            $codec = new ValueCodec();
            $this->assertNull($codec->decode('hello'));
            $this->assertNull($codec->decode('a:1:{'));
            $this->assertFalse($codec->decode(serialize(false)));
        } finally {
            restore_error_handler();
        }
    }

    /** @return iterable<string, array{mixed}> */
    public static function values(): iterable
    {
        yield 'string' => ['hello'];
        yield 'numeric string' => ['42'];
        yield 'empty string' => [''];
        yield 'null' => [null];
        yield 'false' => [false];
        yield 'true' => [true];
        yield 'int' => [PHP_INT_MAX];
        yield 'float' => [0.1];
        yield 'infinity' => [INF];
        yield 'array' => [['a' => 1, 'b' => [2, 3]]];
    }

    #[DataProvider('values')]
    public function test_values_round_trip_with_their_type(mixed $value): void
    {
        $codec = new ValueCodec();
        $this->assertSame($value, $codec->decode($codec->encode($value)));
    }

    public function test_a_numeric_string_is_not_mistaken_for_a_number(): void
    {
        $codec = new ValueCodec();
        $this->assertFalse(is_numeric($codec->encode('42')));
    }

    public function test_objects_respect_the_allowed_classes(): void
    {
        $object = new stdClass();
        $object->name = 'x';
        $stored = (new ValueCodec())->encode($object);

        $this->assertEquals($object, (new ValueCodec(true))->decode($stored));
        $this->assertEquals($object, (new ValueCodec([stdClass::class]))->decode($stored));
        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, (new ValueCodec(false))->decode($stored));
    }
}
