<?php

declare(strict_types=1);

namespace Astrel\Sdk\Config;

/**
 * The declared value type of an aspect, used to drive type-safe accessors.
 */
enum AspectType: string
{
    case Boolean = 'boolean';
    case String = 'string';
    case Number = 'number';
    case Json = 'json';

    /**
     * Whether a resolved PHP value is compatible with this declared type.
     */
    public function accepts(mixed $value): bool
    {
        return match ($this) {
            self::Boolean => is_bool($value),
            self::String => is_string($value),
            self::Number => is_int($value) || is_float($value),
            self::Json => is_array($value),
        };
    }
}
