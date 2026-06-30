# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Initial release of the Astrel PHP SDK.
- Fail-safe evaluation API: `getBoolean`, `getString`, `getNumber`, `getJson`, `getDetails`.
- Deterministic `sha256_mod10000` lottery, conformant with the Astrel SDK guide golden vectors.
- Resolution pipeline: Override → Lottery → Default. Overrides are pinned
  server-side (via the per-aspect `overridden` marker); there is no client-side
  targeting/trigger layer in schema v1.
- Anonymous config fetching from the public CDN over PSR-18, with `ETag` /
  `If-None-Match` support and exponential backoff with jitter on failure.
- Polling staleness check (`isStale()`) with configurable interval and ±jitter
  (`pollJitter`) to avoid synchronised refreshes across processes.
- Last-known-good persistence via pluggable `ConfigStore` (in-memory, file, null).
- Exposure telemetry via pluggable `TelemetrySink` (null, callback, buffered/batched).
- Strict, schema-faithful config validation (schema version 1).
