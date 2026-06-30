<?php

declare(strict_types=1);

namespace Astrel\Sdk\Storage;

/**
 * Persistence for the last-known-good config.
 *
 * In PHP's typically request-scoped runtime, a shared store (e.g. a file or
 * cache) lets one request's successful fetch serve every subsequent request,
 * and lets the SDK serve config on cold start with no network.
 *
 * Implementations must never throw: a failure to load/save degrades to "no
 * stored config" and is logged, never propagated into the host.
 */
interface ConfigStore
{
    public function load(): ?StoredConfig;

    public function save(StoredConfig $config): void;
}
