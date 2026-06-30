<?php

declare(strict_types=1);

namespace Astrel\Sdk\Storage;

/**
 * The last-known-good config as persisted between processes/requests: the raw
 * (already-validated) payload plus the ETag and fetch time used for conditional
 * requests and staleness checks.
 */
final class StoredConfig
{
    /**
     * @param array<mixed> $payload
     */
    public function __construct(
        public readonly array $payload,
        public readonly ?string $etag,
        public readonly int $fetchedAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'payload' => $this->payload,
            'etag' => $this->etag,
            'fetched_at' => $this->fetchedAt,
        ];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        if (!isset($data['payload']) || !is_array($data['payload'])) {
            return null;
        }
        $etag = $data['etag'] ?? null;
        if ($etag !== null && !is_string($etag)) {
            $etag = null;
        }
        $fetchedAt = isset($data['fetched_at']) && is_int($data['fetched_at']) ? $data['fetched_at'] : 0;

        return new self($data['payload'], $etag, $fetchedAt);
    }
}
