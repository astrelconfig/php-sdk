<?php

declare(strict_types=1);

namespace Astrel\Sdk\Storage;

/**
 * A store that persists nothing. Useful for long-running processes that hold
 * config in memory for their whole lifetime.
 */
final class NullConfigStore implements ConfigStore
{
    public function load(): ?StoredConfig
    {
        return null;
    }

    public function save(StoredConfig $config): void
    {
    }
}
