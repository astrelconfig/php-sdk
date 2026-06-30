<?php

declare(strict_types=1);

namespace Astrel\Sdk\Evaluation;

use Astrel\Sdk\Config\Config;
use Astrel\Sdk\Exception\UnknownAspectException;

/**
 * The pure, in-memory resolution pipeline. No I/O, no locks, deterministic:
 * the same config and inputs always yield the same result.
 *
 * Fixed order (non-configurable):
 *   1. Triggers — first active trigger that names the aspect wins (global).
 *   2. Lottery  — if the aspect has buckets, the algorithm is supported and a
 *      non-empty identifier was supplied.
 *   3. Default  — the aspect's base value.
 */
final class Evaluator
{
    /**
     * @throws UnknownAspectException if the slug is not defined in the config
     */
    public function resolve(Config $config, string $slug, ?string $identifier): Details
    {
        $aspect = $config->aspect($slug);
        if ($aspect === null) {
            throw new UnknownAspectException($slug);
        }

        // 1. Triggers (global overrides, identifier-independent).
        foreach ($config->triggers as $trigger) {
            if ($trigger->overrides($slug)) {
                return new Details(
                    $trigger->aspects[$slug],
                    $aspect->type,
                    ResolutionLayer::Trigger,
                    triggerSlug: $trigger->slug,
                );
            }
        }

        // 2. Lottery (deterministic rollout). Skipped when the algorithm is
        //    unsupported or no identifier is supplied.
        if (
            $aspect->lottery !== null
            && $config->lottery->supported
            && $identifier !== null
            && $identifier !== ''
        ) {
            $lottery = new Lottery($config->lottery);
            $point = $lottery->point($identifier, $slug);
            $selection = $lottery->select($aspect->lottery, $point);
            if ($selection !== null) {
                [$index, $value] = $selection;

                return new Details($value, $aspect->type, ResolutionLayer::Lottery, bucket: $index);
            }
        }

        // 3. Default.
        return new Details($aspect->default, $aspect->type, ResolutionLayer::Default);
    }
}
