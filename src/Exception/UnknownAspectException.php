<?php

declare(strict_types=1);

namespace Astrel\Sdk\Exception;

/**
 * Raised internally by the evaluator when an aspect slug is not present in the
 * active config. The client catches it and returns the caller's fallback.
 */
final class UnknownAspectException extends AstrelException
{
    public function __construct(public readonly string $slug)
    {
        parent::__construct(sprintf('Unknown aspect "%s"', $slug));
    }
}
