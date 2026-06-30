<?php

declare(strict_types=1);

namespace Astrel\Sdk;

use Astrel\Sdk\Config\AspectType;
use Astrel\Sdk\Config\Config;
use Astrel\Sdk\Config\ConfigParser;
use Astrel\Sdk\Evaluation\Details;
use Astrel\Sdk\Evaluation\Evaluator;
use Astrel\Sdk\Evaluation\ResolutionLayer;
use Astrel\Sdk\Exception\ConfigValidationException;
use Astrel\Sdk\Exception\TransportException;
use Astrel\Sdk\Exception\UnknownAspectException;
use Astrel\Sdk\Storage\StoredConfig;
use Astrel\Sdk\Telemetry\ExposureEvent;
use Astrel\Sdk\Transport\Backoff;
use Astrel\Sdk\Transport\ConfigFetcher;
use Astrel\Sdk\Transport\FetchStatus;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface as HttpClient;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Log\LoggerInterface;

/**
 * The main entry point. Holds an immutable, atomically-swapped config snapshot
 * and resolves aspects against it.
 *
 * Lifecycle and threading model in PHP:
 *  - Evaluation is pure and in-memory — no I/O on the hot path.
 *  - Config is fetched only by {@see refresh()} (and optionally once on
 *    construction). In request-scoped deployments, pair a shared
 *    {@see \Astrel\Sdk\Storage\ConfigStore} with a periodic refresh (cron,
 *    queue worker, or a staleness-guarded refresh per request) so a single
 *    fetch serves many requests.
 *  - The "atomic swap" is a single property assignment; in-flight evaluations
 *    see either the whole old config or the whole new one.
 */
final class Client implements ClientInterface
{
    public const VERSION = '0.1.0';

    private readonly Evaluator $evaluator;
    private readonly ConfigParser $parser;
    private readonly LoggerInterface $logger;
    private readonly Backoff $backoff;

    private ?Config $config = null;
    private ?string $etag = null;
    private int $lastFetchAt = 0;
    private bool $shutdown = false;
    private ?ConfigFetcher $fetcher = null;

    /**
     * Poll interval with a stable, per-instance random jitter applied, so that
     * many processes sharing the same interval don't all refresh in lockstep
     * (thundering herd). Computed once at construction.
     */
    private readonly int $effectivePollInterval;

    public function __construct(private readonly Options $options)
    {
        $this->evaluator = new Evaluator();
        $this->parser = new ConfigParser();
        $this->logger = $options->logger;
        $this->backoff = new Backoff($options->clock, $options->backoffBaseSeconds, $options->backoffMaxSeconds);
        $this->effectivePollInterval = $this->jitteredPollInterval();

        $this->bootstrapFromStore();

        if ($options->fetchOnInit) {
            $this->refresh();
        }
    }

    public function isReady(): bool
    {
        return $this->config !== null;
    }

    /**
     * Seconds since the last successful (or cached) fetch exceeds the configured
     * poll interval. Use this to guard a per-request refresh.
     */
    public function isStale(): bool
    {
        if ($this->lastFetchAt === 0) {
            return true;
        }

        return ($this->options->clock->timestamp() - $this->lastFetchAt) >= $this->effectivePollInterval;
    }

    /**
     * The configured poll interval with ±(pollJitter) random spread applied.
     */
    private function jitteredPollInterval(): int
    {
        $interval = $this->options->pollInterval;
        if ($this->options->pollJitter <= 0.0 || $interval <= 0) {
            return $interval;
        }

        $spread = (int) round($interval * $this->options->pollJitter);
        if ($spread <= 0) {
            return $interval;
        }

        return max(0, $interval + random_int(-$spread, $spread));
    }

    public function refresh(): bool
    {
        if ($this->shutdown) {
            return false;
        }
        if (!$this->backoff->ready()) {
            $this->logger->debug('Astrel: refresh skipped, backing off');

            return false;
        }

        try {
            $result = $this->fetcher()->fetch($this->etag);
        } catch (TransportException $e) {
            $this->backoff->recordFailure();
            $this->logger->warning('Astrel: config fetch failed, keeping last-known-good', [
                'error' => $e->getMessage(),
                'attempt' => $this->backoff->attempts(),
            ]);

            return false;
        }

        // We reached the server; clear backoff regardless of payload validity.
        $this->backoff->reset();
        $this->lastFetchAt = $this->options->clock->timestamp();

        if ($result->status === FetchStatus::NotModified) {
            $this->logger->debug('Astrel: config not modified');

            return true;
        }

        /** @var array<mixed> $payload */
        $payload = $result->payload ?? [];

        try {
            $config = $this->parser->parse($payload);
        } catch (ConfigValidationException $e) {
            $this->logger->error('Astrel: rejecting invalid config, keeping last-known-good', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        // Atomic swap.
        $this->config = $config;
        $this->etag = $result->etag;

        $this->options->store->save(new StoredConfig($payload, $result->etag, $this->lastFetchAt));
        $this->logger->info('Astrel: config updated', ['published_at' => $config->publishedAt]);

        return true;
    }

    public function getBoolean(string $slug, ?string $identifier = null, bool $fallback = false): bool
    {
        $value = $this->evaluateTyped($slug, $identifier, AspectType::Boolean);

        return is_bool($value) ? $value : $fallback;
    }

    public function getString(string $slug, ?string $identifier = null, string $fallback = ''): string
    {
        $value = $this->evaluateTyped($slug, $identifier, AspectType::String);

        return is_string($value) ? $value : $fallback;
    }

    public function getNumber(string $slug, ?string $identifier = null, int|float $fallback = 0): int|float
    {
        $value = $this->evaluateTyped($slug, $identifier, AspectType::Number);

        return (is_int($value) || is_float($value)) ? $value : $fallback;
    }

    /**
     * @param array<mixed> $fallback
     *
     * @return array<mixed>
     */
    public function getJson(string $slug, ?string $identifier = null, array $fallback = []): array
    {
        $value = $this->evaluateTyped($slug, $identifier, AspectType::Json);

        return is_array($value) ? $value : $fallback;
    }

    public function getDetails(string $slug, ?string $identifier = null): Details
    {
        $details = $this->resolve($slug, $identifier);
        if ($details === null) {
            return Details::miss();
        }

        $this->emit($details, $slug, $identifier);

        return $details;
    }

    public function shutdown(): void
    {
        if ($this->shutdown) {
            return;
        }
        $this->shutdown = true;

        try {
            $this->options->telemetry->flush();
        } catch (\Throwable $e) {
            $this->logger->warning('Astrel: telemetry flush failed on shutdown', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Resolve and enforce the accessor's expected type. Returns the resolved
     * value on success (and emits telemetry), or null on any miss/mismatch so
     * the typed accessor can substitute its fallback.
     */
    private function evaluateTyped(string $slug, ?string $identifier, AspectType $expected): mixed
    {
        $details = $this->resolve($slug, $identifier);
        if ($details === null) {
            return null;
        }

        if ($details->type !== $expected) {
            $this->logger->warning('Astrel: type mismatch, returning fallback', [
                'aspect' => $slug,
                'expected' => $expected->value,
                'actual' => $details->type?->value,
            ]);

            return null;
        }

        if (!$expected->accepts($details->value)) {
            $this->logger->warning('Astrel: resolved value does not match declared type, returning fallback', [
                'aspect' => $slug,
                'type' => $expected->value,
            ]);

            return null;
        }

        $this->emit($details, $slug, $identifier);

        return $details->value;
    }

    /**
     * Run the evaluation pipeline, guaranteeing no exception escapes. Returns
     * null when not ready or the slug is unknown.
     */
    private function resolve(string $slug, ?string $identifier): ?Details
    {
        if ($this->config === null) {
            $this->logger->debug('Astrel: evaluated before config was ready, returning fallback', ['aspect' => $slug]);

            return null;
        }

        try {
            return $this->evaluator->resolve($this->config, $slug, $identifier);
        } catch (UnknownAspectException $e) {
            $this->logger->warning('Astrel: unknown aspect, returning fallback', ['aspect' => $slug]);

            return null;
        } catch (\Throwable $e) {
            $this->logger->error('Astrel: evaluation error, returning fallback', [
                'aspect' => $slug,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function emit(Details $details, string $slug, ?string $identifier): void
    {
        if (!$this->options->telemetryEnabled) {
            return;
        }

        try {
            $event = ExposureEvent::fromDetails($details, $slug, $identifier, $this->options->clock->now());
            $this->options->telemetry->record($event);
        } catch (\Throwable $e) {
            // Telemetry must never break evaluation.
            $this->logger->debug('Astrel: telemetry record failed', ['error' => $e->getMessage()]);
        }
    }

    private function bootstrapFromStore(): void
    {
        $stored = null;
        try {
            $stored = $this->options->store->load();
        } catch (\Throwable $e) {
            $this->logger->warning('Astrel: failed to load cached config', ['error' => $e->getMessage()]);
        }
        if ($stored === null) {
            return;
        }

        try {
            $this->config = $this->parser->parse($stored->payload);
            $this->etag = $stored->etag;
            $this->lastFetchAt = $stored->fetchedAt;
            $this->logger->debug('Astrel: loaded last-known-good config from store');
        } catch (ConfigValidationException $e) {
            $this->logger->warning('Astrel: cached config is invalid, ignoring', ['error' => $e->getMessage()]);
        }
    }

    private function fetcher(): ConfigFetcher
    {
        if ($this->fetcher !== null) {
            return $this->fetcher;
        }

        $http = $this->options->httpClient ?? $this->discoverHttpClient();
        $requestFactory = $this->options->requestFactory ?? $this->discoverRequestFactory();

        return $this->fetcher = new ConfigFetcher(
            endpoint: $this->options->endpoint,
            http: $http,
            requestFactory: $requestFactory,
            userAgent: 'astrel-php-sdk/' . self::VERSION,
        );
    }

    private function discoverHttpClient(): HttpClient
    {
        try {
            return Psr18ClientDiscovery::find();
        } catch (\Throwable $e) {
            throw new TransportException(
                'No PSR-18 HTTP client found. Install one (e.g. guzzlehttp/guzzle or symfony/http-client) '
                . 'or pass one via Options::$httpClient.',
                0,
                $e,
            );
        }
    }

    private function discoverRequestFactory(): RequestFactoryInterface
    {
        try {
            return Psr17FactoryDiscovery::findRequestFactory();
        } catch (\Throwable $e) {
            throw new TransportException(
                'No PSR-17 request factory found. Install one (e.g. guzzlehttp/psr7 or nyholm/psr7) '
                . 'or pass one via Options::$requestFactory.',
                0,
                $e,
            );
        }
    }
}
