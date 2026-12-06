<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

/** A PSR-16 key that is not a string, is empty, or holds a reserved character. */
final class InvalidArgumentException extends \InvalidArgumentException implements \Psr\SimpleCache\InvalidArgumentException
{
}
