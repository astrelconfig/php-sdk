<?php

declare(strict_types=1);

namespace Astrel\Sdk\Telemetry;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Batches events in memory and flushes them in groups to a user-supplied
 * flusher (e.g. an HTTP POST to the exposure ingestion endpoint). Flushes
 * automatically once the buffer reaches the batch size, and on client
 * shutdown.
 *
 * A failing flusher never propagates: the batch is dropped and logged, honouring
 * the "drop telemetry under backpressure, never block evaluation" rule.
 */
final class BufferedTelemetrySink implements TelemetrySink
{
    /** @var callable(list<ExposureEvent>): void */
    private $flusher;

    /** @var list<ExposureEvent> */
    private array $buffer = [];

    private LoggerInterface $logger;

    /**
     * @param callable(list<ExposureEvent>): void $flusher  receives a batch to deliver
     * @param positive-int                        $batchSize flush threshold
     * @param positive-int                        $maxBuffer hard cap; oldest events are dropped beyond this
     */
    public function __construct(
        callable $flusher,
        private readonly int $batchSize = 50,
        private readonly int $maxBuffer = 1000,
        ?LoggerInterface $logger = null,
    ) {
        $this->flusher = $flusher;
        $this->logger = $logger ?? new NullLogger();
    }

    public function record(ExposureEvent $event): void
    {
        $this->buffer[] = $event;

        if (count($this->buffer) > $this->maxBuffer) {
            // Backpressure: drop the oldest event rather than grow unbounded.
            array_shift($this->buffer);
            $this->logger->debug('Astrel: telemetry buffer full, dropping oldest event');
        }

        if (count($this->buffer) >= $this->batchSize) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        if ($this->buffer === []) {
            return;
        }

        $batch = $this->buffer;
        $this->buffer = [];

        try {
            ($this->flusher)($batch);
        } catch (\Throwable $e) {
            $this->logger->warning('Astrel: telemetry flush failed, dropping batch', [
                'count' => count($batch),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return list<ExposureEvent>
     */
    public function pending(): array
    {
        return $this->buffer;
    }
}
