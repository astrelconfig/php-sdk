<?php

declare(strict_types=1);

namespace Astrel\Sdk;

/**
 * Thin facade matching the spec's `init(options)` entry point.
 *
 *     $client = Astrel::init(new Options(
 *         endpoint: 'https://cdn.astrel.io/slashequip/VckB6Of34b/production.json',
 *     ));
 *
 * Equivalent to `new Client($options)`; provided for parity with the other
 * Astrel SDKs.
 */
final class Astrel
{
    public static function init(Options $options): Client
    {
        return new Client($options);
    }

    public static function version(): string
    {
        return Client::VERSION;
    }
}
