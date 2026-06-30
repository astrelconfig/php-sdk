<?php

declare(strict_types=1);

namespace Astrel\Sdk\Storage;

/**
 * Keeps the last-known-good config for the lifetime of the process only.
 * The default store; survives nothing across requests.
 */
final class InMemoryConfigStore implements ConfigStore
{
    private ?StoredConfig $config;

    public function __construct(?StoredConfig $config = null)
    {
        $this->config = $config;
    }

    public function load(): ?StoredConfig
    {
        return $this->config;
    }

    public function save(StoredConfig $config): void
    {
        $this->config = $config;
    }
}
