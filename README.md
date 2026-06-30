# Astrel PHP SDK

Official **framework-agnostic** PHP SDK for [Astrel](https://astrel.io) remote
configuration.

This is the core PHP package (`astrel/php-sdk`), with no framework dependencies.
Framework integrations build on top of it — a Laravel package (`astrel/laravel`)
is planned and will wrap this client with config, a facade, and auto-discovery.

Deterministic, **fail-safe** flag evaluation that never throws into your
application. Resolution follows the fixed Astrel pipeline:

> **Override → Lottery → Default**

Conformant with the [Astrel SDK guide](https://github.com/astrelconfig/sdk-guide)
(including the golden lottery vectors) and validated against the published
[config schema](https://github.com/astrelconfig/schema), schema version `1`.

[![CI](https://github.com/astrelconfig/php-sdk/actions/workflows/ci.yml/badge.svg)](https://github.com/astrelconfig/php-sdk/actions)

---

## Requirements

- PHP 8.2+
- A [PSR-18](https://www.php-fig.org/psr/psr-18/) HTTP client and
  [PSR-17](https://www.php-fig.org/psr/psr-17/) factories. Any implementation
  works; they are auto-discovered. If you don't already have one:

  ```bash
  composer require guzzlehttp/guzzle
  ```

## Installation

```bash
composer require astrel/php-sdk
```

## Quick start

```php
use Astrel\Sdk\Astrel;
use Astrel\Sdk\Options;

// Endpoint pattern: https://cdn.astrel.io/{teamSlug}/{projectId}/{environment}.json
$client = Astrel::init(new Options(
    endpoint: 'https://cdn.astrel.io/slashequip/VckB6Of34b/production.json',
));

// Type-safe accessors. The last argument is the fallback returned if anything
// goes wrong (not loaded yet, unknown flag, type mismatch, ...).
$enabled = $client->getBoolean('new-checkout', identifier: $userId, fallback: false);
$theme   = $client->getString('button-theme', $userId, 'classic');
$limit   = $client->getNumber('rate-limit', $userId, 100);
$config  = $client->getJson('layout', $userId, []);
```

`Astrel::init($options)` is equivalent to `new Client($options)` — use whichever
reads better.

## The evaluation contract

The accessors **never throw, block, or crash your application.** On any of the
following they return the fallback you passed:

| Situation | Result |
|---|---|
| Config not loaded yet | fallback |
| Unknown aspect slug | fallback |
| Declared type ≠ accessor type | fallback |
| Internal error | fallback |

Evaluation is **pure and in-memory** — no network I/O happens on the hot path.
Config is only fetched by `refresh()` (and optionally once on construction).

## Identifiers

The `identifier` is the opaque value you bucket on (e.g. a user id). It is:

- **Optional** — omit it and the lottery layer is skipped (overrides still apply,
  then the default).
- **Case-sensitive** — `"User-1"` ≠ `"user-1"`.
- **Not normalised** — passed to the hash exactly as given.

```php
// No identifier: overrides + default only.
$client->getBoolean('maintenance-banner');
```

## Explaining a decision

`getDetails()` tells you *why* a value was chosen:

```php
$d = $client->getDetails('new-checkout', $userId);

$d->value;        // resolved value
$d->type;         // AspectType enum
$d->via;          // ResolutionLayer::Override | Lottery | Default
$d->bucket;       // lottery bucket index (when via === Lottery)
```

> **Overrides** are pinned server-side: when the backend forces an aspect, the
> SDK resolves it via the `Override` layer (ahead of any lottery), reported as
> `override` in `getDetails()` and telemetry. There is no client-side targeting,
> allowlist, or cohort layer in schema v1.

## Fetching & refreshing

PHP is usually request-scoped, so the SDK separates *fetching* from *evaluating*:

- **`fetchOnInit`** (default `true`) fetches once when the client is built.
- **`refresh()`** performs a conditional `GET` (using `ETag` / `If-None-Match`).
  It returns `true` when it reaches the server (HTTP `200` or `304`), `false`
  when it is skipped, fails, or the payload is invalid. It **never throws**.
- **`isStale()`** reports whether the (jittered) `pollInterval` has elapsed since
  the last fetch — handy to guard a per-request refresh.

Per the SDK guide, the poll interval has a small random **jitter** applied
(`pollJitter`, default ±20%) so that many processes sharing the same interval
don't all refresh in lockstep (thundering herd). The jittered interval is fixed
once per client instance.

Recommended patterns:

```php
// Long-running worker: refresh on a schedule.
while (true) {
    $client->refresh();
    sleep(60);
}
```

```php
// Request-scoped app with a shared file cache: a single refresh serves many
// requests, and config is available on cold start with no network.
use Astrel\Sdk\Storage\FileConfigStore;

$client = Astrel::init(new Options(
    endpoint: $endpoint,
    fetchOnInit: false,
    store:    new FileConfigStore('/var/cache/astrel/config.json'),
));

if ($client->isStale()) {
    $client->refresh(); // conditional GET; cheap when nothing changed
}
```

On any fetch failure the SDK applies **exponential backoff with jitter** and
keeps serving the last-known-good config.

## Persistence (last-known-good)

A `ConfigStore` holds the last valid config so it survives restarts and is
available offline. Built-in implementations:

- `InMemoryConfigStore` *(default)* — process lifetime only.
- `FileConfigStore` — atomic JSON file; good as a cross-request cache.
- `NullConfigStore` — persist nothing.

Implement `ConfigStore` to back it with Redis, APCu, a database, etc.

## Telemetry (exposure events)

The client can emit one exposure event per evaluation. Sinks must be
non-blocking and are never allowed to break evaluation.

```php
use Astrel\Sdk\Telemetry\BufferedTelemetrySink;
use Astrel\Sdk\Telemetry\ExposureEvent;

$telemetry = new BufferedTelemetrySink(
    flusher: function (array $events): void {
        // POST $events to your collector. Each event has ->toArray().
    },
    batchSize: 50,
);

$client = Astrel::init(new Options(
    endpoint: $endpoint,
    telemetry: $telemetry,
));

// ... later, on shutdown, the buffer is flushed:
$client->shutdown();
```

Other sinks: `NullTelemetrySink` (default), `CallbackTelemetrySink`. Set
`telemetryEnabled: false` to disable emission entirely (privacy / offline).

## The lottery

Deterministic and identical across every Astrel SDK:

```
seed   = "{identifier}:{aspect_slug}"
digest = SHA-256(UTF-8 seed)
point  = uint32_big_endian(digest[0..4]) mod 10000   // 0..9999
```

Buckets own half-open cumulative intervals (weights are basis points summing to
10000). For `[5000, 5000]`: bucket 0 owns `[0, 5000)`, bucket 1 owns
`[5000, 10000)`. Given the same config and identifier, the result is always the
same.

## Configuration options

All `Options` fields (only `endpoint` is required):

| Option | Default | Description |
|---|---|---|
| `endpoint` | — | HTTPS CDN URL of the published config (`https://cdn.astrel.io/{teamSlug}/{projectId}/{environment}.json`) |
| `pollInterval` | `60` | Seconds before config is considered stale |
| `pollJitter` | `0.2` | Random spread applied to `pollInterval` (`0.2` = ±20%); `0` disables |
| `fetchOnInit` | `true` | Fetch synchronously on construction |
| `backoffBaseSeconds` | `1` | Initial retry delay after a failed fetch |
| `backoffMaxSeconds` | `300` | Maximum retry delay |
| `telemetryEnabled` | `true` | Emit exposure events |
| `clock` | `SystemClock` | Time source (swap for tests) |
| `logger` | `NullLogger` | PSR-3 logger |
| `store` | `InMemoryConfigStore` | Last-known-good persistence |
| `telemetry` | `NullTelemetrySink` | Exposure sink |
| `httpClient` | auto-discovered | PSR-18 client |
| `requestFactory` | auto-discovered | PSR-17 request factory |

> **No authentication:** config is published to a public CDN and fetched
> anonymously. There is no SDK key or auth header — point `endpoint` at the CDN
> URL for your environment and you're done.

## Development

```bash
composer install
composer test     # PHPUnit (includes the golden conformance vectors)
composer stan     # PHPStan, level 6
composer cs       # php-cs-fixer (dry run)
```

## License

MIT — see [LICENSE](LICENSE).
