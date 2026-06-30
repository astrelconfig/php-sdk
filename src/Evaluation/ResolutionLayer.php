<?php

declare(strict_types=1);

namespace Astrel\Sdk\Evaluation;

/**
 * The layer of the resolution pipeline that decided a value.
 *
 * Order is fixed and non-configurable: Trigger → Lottery → Default.
 */
enum ResolutionLayer: string
{
    case Trigger = 'trigger';
    case Lottery = 'lottery';
    case Default = 'default';
}
