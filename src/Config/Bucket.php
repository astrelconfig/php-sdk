<?php

declare(strict_types=1);

namespace Astrel\Sdk\Config;

/**
 * A single weighted lottery outcome. Weights are expressed in basis points and,
 * across a bucket set, sum to 10000.
 */
final class Bucket
{
    public function __construct(
        public readonly mixed $value,
        public readonly int $weight,
    ) {
    }
}
