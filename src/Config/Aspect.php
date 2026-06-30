<?php

declare(strict_types=1);

namespace Astrel\Sdk\Config;

/**
 * A single configurable aspect (a "flag"): its declared type, base value and an
 * optional lottery rollout.
 */
final class Aspect
{
    public function __construct(
        public readonly AspectType $type,
        public readonly mixed $default,
        public readonly ?LotteryConfig $lottery = null,
    ) {
    }
}
