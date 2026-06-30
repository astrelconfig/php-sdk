<?php

declare(strict_types=1);

namespace Astrel\Sdk\Config;

/**
 * A single configurable aspect (a "flag"): its declared type, base value and an
 * optional lottery rollout.
 *
 * When {@see $overridden} is true the backend has pinned this aspect to a forced
 * value: {@see $default} holds that value, {@see $lottery} is omitted, and the
 * evaluator returns it as the highest-priority "override" layer.
 */
final class Aspect
{
    public function __construct(
        public readonly AspectType $type,
        public readonly mixed $default,
        public readonly ?LotteryConfig $lottery = null,
        public readonly bool $overridden = false,
    ) {
    }
}
