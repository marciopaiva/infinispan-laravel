<?php

declare(strict_types=1);

namespace Infinispan\Laravel;

use Illuminate\Cache\Lock;
use Infinispan\Cache;

/**
 * An atomic lock: an entry in the lock cache whose value is its owner.
 *
 * Acquiring is putIfAbsent. Releasing and refreshing check the owner and
 * write only if the entry still has the version that was read, so a lock
 * that expired and was taken by someone else is never released or
 * extended by its former owner.
 */
class InfinispanLock extends Lock
{
    public function __construct(private readonly Cache $locks, $name, $seconds, $owner = null)
    {
        parent::__construct($name, $seconds, $owner);
    }

    public function acquire(): bool
    {
        return $this->locks->putIfAbsent($this->name, $this->owner, max(0, (int) $this->seconds));
    }

    public function release(): bool
    {
        $entry = $this->locks->getWithVersion($this->name);
        if ($entry === null || $entry['value'] !== $this->owner) {
            return false;
        }

        return $this->locks->removeWithVersion($this->name, $entry['version']);
    }

    /** Extends the lock to $seconds from now, if this owner still holds it. */
    public function refresh($seconds = null): bool
    {
        $seconds = max(0, (int) ($seconds ?? $this->seconds));
        $entry = $this->locks->getWithVersion($this->name);
        if ($entry === null || $entry['value'] !== $this->owner) {
            return false;
        }

        return $this->locks->replaceWithVersion($this->name, $this->owner, $entry['version'], $seconds);
    }

    public function forceRelease(): void
    {
        $this->locks->remove($this->name);
    }

    protected function getCurrentOwner(): ?string
    {
        return $this->locks->get($this->name);
    }
}
