# Changelog

All notable changes to `sandermuller/laravel-go-bridge` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## v0.1.0 - 2026-12-02

<!-- verified-sha: 1916c9b49244e1a675b50868be16d0d130056486 -->
### Added

- Added `GoBridge::dispatch()`, which queues a job for a Laravel Go worker in payload format 1 (`go.laravel.com` v0.1.x).
- Added a Redis transport for phpredis and Predis, and an SQS transport.
- The Redis transport refuses a connection that prefixes keys, or whose prefix it cannot read.
- The SQS transport refuses to send a job to the SQS connection's default queue, which PHP workers read.
- Added the `GoCallbackReceived` event, fired for each callback a Go app sends.
- Added the `go-callbacks` queue driver on the database or SQS, with a `go_callbacks` table migration.
- Callback messages always run as `GoCallback`: they cannot name another class, and nothing is unserialized.
- Invalid callbacks fail with an exception that names the problem, never the message's values.
- Callback messages are limited to 1 MiB, and `maxTries` is clamped to 1–10.
- SQS overflow is refused on the `go-callbacks` driver.

**Full Changelog**: https://github.com/SanderMuller/laravel-go-bridge/commits/v0.1.0
