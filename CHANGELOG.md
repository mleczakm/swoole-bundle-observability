# Changelog

## 0.2.0 - 2026-12-29

- Send the metrics of a request together when its Sentry context ends, instead of making one
  synchronous call per metric before the response goes out. Outside a request each metric is still
  sent right away.
- Keep the Sentry context of each request in its own coroutine when `sentry/sentry-symfony` is
  installed (`sentry.isolate_contexts`).
- Add `BackgroundHttpClient`, which sends to Sentry without making requests wait.
- Require `ext-swoole` and `sentry/sentry` 4.32 or newer.

## 0.1.4 - 2026-09-09

- Limit Composer distribution archives to runtime and user-facing files.
- Normalize line endings for source and package metadata.

## 0.1.0 - 2026-09-08

- Add `/proc` process, RSS, file-descriptor, and TCP telemetry.
- Add process-count, memory-usage, and external HTTP health checks.
- Add an immediately flushed Sentry Trace Metrics recorder.
- Add configurable health thresholds through a Symfony bundle extension.
