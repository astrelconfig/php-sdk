<?php

declare(strict_types=1);

namespace Astrel\Sdk\Tests\Support;

/**
 * Shared config payloads for tests, including the "new-checkout" aspect used by
 * the golden vectors from the Astrel SDK guide.
 */
final class Fixtures
{
    /**
     * @return array<string, mixed>
     */
    public static function newCheckout(): array
    {
        return [
            'schema_version' => 1,
            'published_at' => '2026-06-13T00:00:00Z',
            'lottery' => [
                'algorithm' => 'sha256_mod10000',
                'seed_format' => '{identifier}:{aspect_slug}',
            ],
            'aspects' => [
                'new-checkout' => [
                    'type' => 'boolean',
                    'default' => false,
                    'lottery' => [
                        'buckets' => [
                            ['value' => false, 'weight' => 5000],
                            ['value' => true, 'weight' => 5000],
                        ],
                    ],
                ],
                // Backend-pinned: forced value lives in "default", lottery omitted.
                'force-checkout' => [
                    'type' => 'boolean',
                    'default' => true,
                    'overridden' => true,
                ],
                'greeting' => [
                    'type' => 'string',
                    'default' => 'hello',
                ],
                'max-items' => [
                    'type' => 'number',
                    'default' => 10,
                ],
                'theme' => [
                    'type' => 'json',
                    'default' => ['color' => 'blue', 'dense' => false],
                ],
            ],
        ];
    }
}
