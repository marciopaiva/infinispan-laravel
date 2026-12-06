<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

use RuntimeException;

/**
 * Thrown when a read-modify-write, such as an increment, kept losing to
 * concurrent writes to the same key and gave up.
 */
final class ContentionException extends RuntimeException
{
}
