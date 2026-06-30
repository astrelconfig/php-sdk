<?php

declare(strict_types=1);

namespace Astrel\Sdk\Clock;

/**
 * Abstraction over "now" so backoff windows, staleness checks and telemetry
 * timestamps stay deterministic and testable.
 */
interface Clock
{
    public function now(): \DateTimeImmutable;

    /**
     * Current Unix timestamp in whole seconds.
     */
    public function timestamp(): int;
}
