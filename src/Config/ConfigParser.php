<?php

declare(strict_types=1);

namespace Astrel\Sdk\Config;

use Astrel\Sdk\Exception\ConfigValidationException;

/**
 * Parses and validates a raw decoded payload into an immutable {@see Config}.
 *
 * Validation mirrors the published JSON Schema
 * (https://schema.astrel.io/v1/astrel-config.schema.json) closely enough to
 * guarantee safe evaluation. A payload that fails validation is rejected whole:
 * the caller keeps its last-known-good config and never partially applies an
 * invalid one.
 *
 * The one deliberate exception to "reject on anything unexpected" is an
 * unrecognised lottery algorithm: per the SDK guide's error table that
 * degrades gracefully (lottery is disabled, evaluation falls through to the
 * default) rather than rejecting an otherwise valid config.
 */
final class ConfigParser
{
    /** The highest schema major version this SDK understands. */
    public const SUPPORTED_SCHEMA_VERSION = 1;

    private const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    private const KNOWN_ALGORITHMS = [LotterySettings::DEFAULT_ALGORITHM];

    /**
     * @param array<mixed> $payload decoded JSON (associative)
     *
     * @throws ConfigValidationException
     */
    public function parse(array $payload): Config
    {
        $version = $this->requireInt($payload, 'schema_version');
        if ($version > self::SUPPORTED_SCHEMA_VERSION) {
            throw new ConfigValidationException(sprintf(
                'Unsupported schema_version %d; this SDK supports up to %d',
                $version,
                self::SUPPORTED_SCHEMA_VERSION,
            ));
        }
        if ($version < 1) {
            throw new ConfigValidationException('schema_version must be >= 1');
        }

        $publishedAt = $this->requireString($payload, 'published_at');

        if (!array_key_exists('aspects', $payload) || !$this->isObject($payload['aspects'])) {
            throw new ConfigValidationException('"aspects" must be an object');
        }

        $settings = $this->parseLotterySettings($payload['lottery'] ?? null);
        $triggers = $this->parseTriggers($payload['triggers'] ?? []);

        $aspects = [];
        /** @var array<string, mixed> $rawAspects */
        $rawAspects = $payload['aspects'];
        foreach ($rawAspects as $slug => $raw) {
            $aspects[(string) $slug] = $this->parseAspect((string) $slug, $raw);
        }

        return new Config($version, $publishedAt, $settings, $triggers, $aspects);
    }

    private function parseLotterySettings(mixed $raw): LotterySettings
    {
        if ($raw === null) {
            return LotterySettings::default();
        }
        if (!$this->isObject($raw)) {
            throw new ConfigValidationException('"lottery" must be an object');
        }
        /** @var array<string, mixed> $raw */
        $algorithm = $this->requireString($raw, 'algorithm', 'lottery.algorithm');
        $seedFormat = $this->requireString($raw, 'seed_format', 'lottery.seed_format');

        $supported = in_array($algorithm, self::KNOWN_ALGORITHMS, true);

        return new LotterySettings($algorithm, $seedFormat, $supported);
    }

    /**
     * @param mixed $raw
     *
     * @return list<Trigger>
     */
    private function parseTriggers(mixed $raw): array
    {
        if ($raw === []) {
            return [];
        }
        if (!is_array($raw) || $this->isObject($raw)) {
            throw new ConfigValidationException('"triggers" must be an array');
        }

        $triggers = [];
        foreach ($raw as $index => $item) {
            if (!$this->isObject($item)) {
                throw new ConfigValidationException(sprintf('triggers[%d] must be an object', $index));
            }
            /** @var array<string, mixed> $item */
            $slug = $this->requireString($item, 'slug', "triggers[$index].slug");
            if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
                throw new ConfigValidationException(sprintf('triggers[%d].slug "%s" is not a valid slug', $index, $slug));
            }
            if (!array_key_exists('active', $item) || !is_bool($item['active'])) {
                throw new ConfigValidationException(sprintf('triggers[%d].active must be a boolean', $index));
            }
            if (!array_key_exists('aspects', $item) || !$this->isObject($item['aspects'])) {
                throw new ConfigValidationException(sprintf('triggers[%d].aspects must be an object', $index));
            }
            /** @var array<string, mixed> $aspects */
            $aspects = $item['aspects'];

            $triggers[] = new Trigger($slug, $item['active'], $aspects);
        }

        return $triggers;
    }

    private function parseAspect(string $slug, mixed $raw): Aspect
    {
        if (!$this->isObject($raw)) {
            throw new ConfigValidationException(sprintf('aspect "%s" must be an object', $slug));
        }
        /** @var array<string, mixed> $raw */
        $typeName = $this->requireString($raw, 'type', "aspects.$slug.type");
        $type = AspectType::tryFrom($typeName);
        if ($type === null) {
            throw new ConfigValidationException(sprintf('aspect "%s" has unknown type "%s"', $slug, $typeName));
        }
        if (!array_key_exists('default', $raw)) {
            throw new ConfigValidationException(sprintf('aspect "%s" is missing "default"', $slug));
        }

        $lottery = isset($raw['lottery']) ? $this->parseLotteryConfig($slug, $raw['lottery']) : null;

        return new Aspect($type, $raw['default'], $lottery);
    }

    private function parseLotteryConfig(string $slug, mixed $raw): LotteryConfig
    {
        if (!$this->isObject($raw)) {
            throw new ConfigValidationException(sprintf('aspects.%s.lottery must be an object', $slug));
        }
        /** @var array<string, mixed> $raw */
        if (!array_key_exists('buckets', $raw) || !is_array($raw['buckets']) || $this->isObject($raw['buckets'])) {
            throw new ConfigValidationException(sprintf('aspects.%s.lottery.buckets must be an array', $slug));
        }
        /** @var list<mixed> $rawBuckets */
        $rawBuckets = $raw['buckets'];
        if (count($rawBuckets) < 2) {
            throw new ConfigValidationException(sprintf('aspects.%s.lottery.buckets requires at least 2 buckets', $slug));
        }

        $buckets = [];
        $sum = 0;
        foreach ($rawBuckets as $i => $bucket) {
            if (!$this->isObject($bucket)) {
                throw new ConfigValidationException(sprintf('aspects.%s.lottery.buckets[%d] must be an object', $slug, $i));
            }
            /** @var array<string, mixed> $bucket */
            if (!array_key_exists('value', $bucket)) {
                throw new ConfigValidationException(sprintf('aspects.%s.lottery.buckets[%d] is missing "value"', $slug, $i));
            }
            if (!array_key_exists('weight', $bucket) || !is_int($bucket['weight'])) {
                throw new ConfigValidationException(sprintf('aspects.%s.lottery.buckets[%d].weight must be an integer', $slug, $i));
            }
            $weight = $bucket['weight'];
            if ($weight < 1 || $weight > 10000) {
                throw new ConfigValidationException(sprintf('aspects.%s.lottery.buckets[%d].weight must be between 1 and 10000', $slug, $i));
            }
            $sum += $weight;
            $buckets[] = new Bucket($bucket['value'], $weight);
        }

        if ($sum !== 10000) {
            throw new ConfigValidationException(sprintf(
                'aspects.%s.lottery bucket weights must sum to 10000, got %d',
                $slug,
                $sum,
            ));
        }

        return new LotteryConfig($buckets);
    }

    /**
     * @param array<mixed> $payload
     */
    private function requireInt(array $payload, string $key): int
    {
        if (!array_key_exists($key, $payload)) {
            throw new ConfigValidationException(sprintf('"%s" is required', $key));
        }
        if (!is_int($payload[$key])) {
            throw new ConfigValidationException(sprintf('"%s" must be an integer', $key));
        }

        return $payload[$key];
    }

    /**
     * @param array<mixed> $payload
     */
    private function requireString(array $payload, string $key, ?string $label = null): string
    {
        $label ??= $key;
        if (!array_key_exists($key, $payload)) {
            throw new ConfigValidationException(sprintf('"%s" is required', $label));
        }
        if (!is_string($payload[$key])) {
            throw new ConfigValidationException(sprintf('"%s" must be a string', $label));
        }

        return $payload[$key];
    }

    /**
     * A JSON object decodes to an associative (string-keyed) array. An empty
     * array is ambiguous; we treat it as a valid (empty) object.
     */
    private function isObject(mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }
        if ($value === []) {
            return true;
        }

        return array_keys($value) !== range(0, count($value) - 1);
    }
}
