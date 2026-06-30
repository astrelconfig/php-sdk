<?php

declare(strict_types=1);

namespace Astrel\Sdk\Telemetry;

/**
 * Hands each event to a user-supplied callback. The simplest way to wire
 * exposures into your own logging or analytics pipeline.
 */
final class CallbackTelemetrySink implements TelemetrySink
{
    /** @var callable(ExposureEvent): void */
    private $callback;

    /**
     * @param callable(ExposureEvent): void $callback
     */
    public function __construct(callable $callback)
    {
        $this->callback = $callback;
    }

    public function record(ExposureEvent $event): void
    {
        ($this->callback)($event);
    }

    public function flush(): void
    {
    }
}
