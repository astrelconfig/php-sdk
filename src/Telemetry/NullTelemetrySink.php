<?php

declare(strict_types=1);

namespace Astrel\Sdk\Telemetry;

/**
 * Discards all telemetry. The default sink; also the recommended choice for
 * privacy-sensitive or fully offline deployments.
 */
final class NullTelemetrySink implements TelemetrySink
{
    public function record(ExposureEvent $event): void
    {
    }

    public function flush(): void
    {
    }
}
