<?php

declare(strict_types=1);

namespace Astrel\Sdk\Evaluation;

use Astrel\Sdk\Config\AspectType;

/**
 * The full result of resolving an aspect: the value plus an explanation of how
 * it was decided. Returned by {@see \Astrel\Sdk\Client::getDetails()}.
 */
final class Details
{
    public function __construct(
        public readonly mixed $value,
        public readonly ?AspectType $type,
        public readonly ResolutionLayer $via,
        public readonly ?int $bucket = null,
        public readonly ?string $triggerSlug = null,
    ) {
    }

    /**
     * A "miss": the aspect was unknown or no config was loaded. Reported as a
     * default-layer result with a null value so callers never get an exception.
     */
    public static function miss(): self
    {
        return new self(null, null, ResolutionLayer::Default);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = [
            'value' => $this->value,
            'type' => $this->type?->value,
            'via' => $this->via->value,
        ];
        if ($this->bucket !== null) {
            $out['bucket'] = $this->bucket;
        }
        if ($this->triggerSlug !== null) {
            $out['trigger_slug'] = $this->triggerSlug;
        }

        return $out;
    }
}
