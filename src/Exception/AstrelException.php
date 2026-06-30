<?php

declare(strict_types=1);

namespace Astrel\Sdk\Exception;

/**
 * Base type for every exception thrown by the SDK.
 *
 * Note: evaluation accessors (getBoolean/getString/...) never throw these into
 * the host application. They surface only from explicit lifecycle calls or are
 * caught internally and degraded to a fallback / last-known-good config.
 */
class AstrelException extends \RuntimeException
{
}
