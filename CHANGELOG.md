# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Initial release of the Astrel PHP SDK.
- Fail-safe evaluation API: `getBoolean`, `getString`, `getNumber`, `getJson`, `getDetails`.
- Deterministic `sha256_mod10000` lottery, conformant with the Astrel SDK guide golden vectors.
- Resolution pipeline: Trigger → Lottery → Default.
- Conditional config fetching over PSR-18 with `ETag` / `If-None-Match` support and exponential backoff with jitter.
- Last-known-good persistence via pluggable `ConfigStore` (in-memory, file, null).
- Exposure telemetry via pluggable `TelemetrySink` (null, callback, buffered/batched).
- Strict, schema-faithful config validation (schema version 1).
