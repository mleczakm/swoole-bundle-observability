# Swoole Bundle Observability

Reusable runtime telemetry for Symfony applications hosted by Swoole. The bundle reads the
container PID namespace through `/proc`, exposes health checks, and provides a Sentry Trace
Metrics recorder suitable for HTTP workers, task workers, schedulers, and CLI commands.

## Installation

```bash
composer require mleczakm/swoole-bundle-observability
```

Register `SwooleBundle\Observability\SwooleBundleObservabilityBundle` in `config/bundles.php`.

## Configuration

```yaml
# config/packages/swoole_bundle_observability.yaml
swoole_bundle_observability:
  health_checks: true
  max_processes: 20
  max_rss_mib: 1536 # 0 reports memory without failing
  http_url: https://connectivitycheck.gstatic.com/generate_204
  sentry:
    isolate_contexts: true
    max_pending: 200
    max_senders: 10
```

When `macpaw/symfony-health-check-bundle` is installed, add these public services to its
`health_checks` list:

```yaml
- { id: SwooleBundle\Observability\HealthCheck\ProcessCountHealthCheck }
- { id: SwooleBundle\Observability\HealthCheck\MemoryUsageHealthCheck }
- { id: SwooleBundle\Observability\HealthCheck\HttpClientHealthCheck }
```

The checks report process count, total and largest-process RSS, open file descriptors, the
soft FD limit, and TCP in-use/orphan/TIME_WAIT/allocated counters. They read only `/proc`
and never shell out.

## Sentry metrics

Inject `SwooleBundle\Observability\Metrics\MetricsRecorderInterface` and call `count()` or
`distribution()`. It uses Sentry's current Trace Metrics API.

Metrics recorded while handling a request are buffered in that request's Sentry context and sent
together when the context ends. This needs `sentry/sentry-symfony` and `isolate_contexts`.
Everywhere else (task workers, schedulers, CLI commands) no context would ever flush them, so each
metric is sent right away.

```php
$metrics->distribution('runtime.memory.rss_total', $snapshot->totalRssBytes(), [], Sentry\Unit::byte());
```

Use `ProcResourceUsageProbe::capture()` for scheduled samples and structured logs. The bundle
does not impose a scheduler: applications choose their own interval and transport.

## Sentry in coroutines

**Separate contexts.** Without help the SDK keeps "the current context" in one slot per process, so
requests that overlap in a worker overwrite each other's route, user and trace. With
`sentry/sentry-symfony` installed, the bundle keeps each context in the coroutine of its request.
Set `isolate_contexts: false` to turn this off; the bundle also stays out of the way when the
`Sentry\State\HubInterface` service already has a configurator.

**Background delivery.** The SDK sends synchronously: when Sentry is slow or unreachable, requests
wait for it and hold their coroutine slots. Point the SDK at the bundled client to send from
separate coroutines instead:

```yaml
# config/packages/sentry.yaml
sentry:
  options:
    http_client: SwooleBundle\Observability\Sentry\BackgroundHttpClient
```

At most `max_senders` calls run at once per worker and at most `max_pending` payloads wait. The rest
are dropped, as are payloads still waiting when the worker stops. Outside a coroutine (CLI commands,
shutdown functions) sending stays synchronous.

## Operational guidance

Choose thresholds above normal worker overlap and below the host/container limit. The defaults
match a Swoole master, manager, one HTTP worker, and two task workers. Pair failing `/health`
responses with Docker autoheal or an orchestrator restart policy. TCP and FD values are
diagnostic only; RSS and process count determine health.

## Development

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse src tests --level=max
```

## License

MIT
