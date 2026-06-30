<?php

declare(strict_types=1);

namespace Astrel\Sdk\Clock;

/**
 * A controllable clock for tests and deterministic scheduling.
 */
final class FrozenClock implements Clock
{
    public function __construct(private int $timestamp = 0)
    {
    }

    public function now(): \DateTimeImmutable
    {
        return (new \DateTimeImmutable())->setTimestamp($this->timestamp);
    }

    public function timestamp(): int
    {
        return $this->timestamp;
    }

    public function advance(int $seconds): void
    {
        $this->timestamp += $seconds;
    }

    public function set(int $timestamp): void
    {
        $this->timestamp = $timestamp;
    }
}
