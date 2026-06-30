<?php

declare(strict_types=1);

namespace Astrel\Sdk\Clock;

final class SystemClock implements Clock
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now');
    }

    public function timestamp(): int
    {
        return time();
    }
}
