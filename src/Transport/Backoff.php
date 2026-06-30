<?php

declare(strict_types=1);

namespace Astrel\Sdk\Transport;

use Astrel\Sdk\Clock\Clock;

/**
 * Exponential backoff with jitter, gating how soon a failed fetch may be
 * retried. Successful fetches reset it; while backing off, refresh() is a no-op
 * and the last-known-good config keeps serving.
 */
final class Backoff
{
    private int $attempts = 0;
    private int $nextAllowedAt = 0;

    public function __construct(
        private readonly Clock $clock,
        private readonly int $baseSeconds = 1,
        private readonly int $maxSeconds = 300,
    ) {
    }

    public function ready(): bool
    {
        return $this->clock->timestamp() >= $this->nextAllowedAt;
    }

    public function recordFailure(): void
    {
        $this->attempts++;
        $exp = min($this->maxSeconds, $this->baseSeconds * (2 ** ($this->attempts - 1)));
        $jitter = random_int(0, max(1, (int) ($exp * 0.2)));
        $this->nextAllowedAt = $this->clock->timestamp() + (int) $exp + $jitter;
    }

    public function reset(): void
    {
        $this->attempts = 0;
        $this->nextAllowedAt = 0;
    }

    public function attempts(): int
    {
        return $this->attempts;
    }
}
