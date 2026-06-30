<?php

declare(strict_types=1);

namespace Astrel\Sdk\Exception;

/**
 * Thrown when configuration cannot be fetched (network error, non-2xx status,
 * malformed response, or no PSR-18 client available).
 *
 * The SDK catches this during refresh, applies backoff, and keeps serving the
 * last-known-good config.
 */
final class TransportException extends AstrelException
{
}
