<?php

declare(strict_types=1);

namespace Astrel\Sdk\Exception;

/**
 * Thrown when a fetched payload does not conform to the Astrel config schema.
 *
 * The SDK catches this during refresh and keeps the last-known-good config;
 * an invalid payload is never partially applied.
 */
final class ConfigValidationException extends AstrelException
{
}
