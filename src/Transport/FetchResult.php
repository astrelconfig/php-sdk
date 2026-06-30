<?php

declare(strict_types=1);

namespace Astrel\Sdk\Transport;

/**
 * Outcome of a conditional config fetch. Transport failures are not represented
 * here — they surface as {@see \Astrel\Sdk\Exception\TransportException}.
 */
final class FetchResult
{
    /**
     * @param array<mixed>|null $payload decoded JSON when status is Updated
     */
    private function __construct(
        public readonly FetchStatus $status,
        public readonly ?array $payload,
        public readonly ?string $etag,
    ) {
    }

    /**
     * @param array<mixed> $payload
     */
    public static function updated(array $payload, ?string $etag): self
    {
        return new self(FetchStatus::Updated, $payload, $etag);
    }

    public static function notModified(): self
    {
        return new self(FetchStatus::NotModified, null, null);
    }
}
