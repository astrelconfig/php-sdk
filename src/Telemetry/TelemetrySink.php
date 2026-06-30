<?php

declare(strict_types=1);

namespace Astrel\Sdk\Telemetry;

/**
 * Receives exposure events.
 *
 * Implementations must be non-blocking on the evaluation hot path and must
 * never throw: under backpressure they drop events rather than block or crash
 * the host. {@see flush()} is called on client shutdown to drain any buffer.
 */
interface TelemetrySink
{
    public function record(ExposureEvent $event): void;

    public function flush(): void;
}
