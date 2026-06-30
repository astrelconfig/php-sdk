<?php

declare(strict_types=1);

namespace Astrel\Sdk\Telemetry;

use Astrel\Sdk\Evaluation\Details;
use Astrel\Sdk\Evaluation\ResolutionLayer;

/**
 * Emitted once per successful evaluation to record which value a caller was
 * exposed to and how it was decided.
 *
 * The wire format of the ingestion endpoint is not yet finalised by the Astrel
 * platform, so this object carries the spec's minimum required fields and a
 * stable {@see toArray()} representation that sinks may serialise as they wish.
 */
final class ExposureEvent
{
    public function __construct(
        public readonly string $aspect,
        public readonly mixed $value,
        public readonly ResolutionLayer $via,
        public readonly string $identifier,
        public readonly \DateTimeImmutable $timestamp,
        public readonly ?string $triggerSlug = null,
        public readonly ?int $bucketIndex = null,
    ) {
    }

    public static function fromDetails(Details $details, string $aspect, ?string $identifier, \DateTimeImmutable $timestamp): self
    {
        return new self(
            aspect: $aspect,
            value: $details->value,
            via: $details->via,
            identifier: $identifier ?? '',
            timestamp: $timestamp,
            triggerSlug: $details->triggerSlug,
            bucketIndex: $details->bucket,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = [
            'aspect' => $this->aspect,
            'value' => $this->value,
            'via' => $this->via->value,
            'identifier' => $this->identifier,
            'timestamp' => $this->timestamp->format(\DateTimeInterface::RFC3339),
        ];
        if ($this->triggerSlug !== null) {
            $out['trigger_slug'] = $this->triggerSlug;
        }
        if ($this->bucketIndex !== null) {
            $out['bucket_index'] = $this->bucketIndex;
        }

        return $out;
    }
}
