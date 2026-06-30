<?php

declare(strict_types=1);

namespace Astrel\Sdk;

use Astrel\Sdk\Evaluation\Details;

/**
 * The public evaluation surface of the Astrel SDK.
 *
 * Contract: the accessor methods (get*) MUST NEVER throw into, block, or crash
 * the host application. On any error — not ready, unknown slug, type mismatch,
 * internal failure — they return the caller's fallback.
 */
interface ClientInterface
{
    public function isReady(): bool;

    /**
     * Force a conditional fetch now (subject to the backoff window).
     *
     * @return bool true if the fetch reached the server (200 or 304); false if
     *              it was skipped, failed, or returned an invalid payload. Never
     *              throws.
     */
    public function refresh(): bool;

    public function getBoolean(string $slug, ?string $identifier = null, bool $fallback = false): bool;

    public function getString(string $slug, ?string $identifier = null, string $fallback = ''): string;

    public function getNumber(string $slug, ?string $identifier = null, int|float $fallback = 0): int|float;

    /**
     * @param array<mixed> $fallback
     *
     * @return array<mixed>
     */
    public function getJson(string $slug, ?string $identifier = null, array $fallback = []): array;

    /**
     * Resolve an aspect and explain the decision. On a miss (not ready / unknown
     * slug) returns {@see Details::miss()} rather than throwing.
     */
    public function getDetails(string $slug, ?string $identifier = null): Details;

    /**
     * Stop cleanly and flush any buffered telemetry.
     */
    public function shutdown(): void;
}
