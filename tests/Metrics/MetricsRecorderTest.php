<?php

declare(strict_types=1);

namespace SwooleBundle\Observability\Tests\Metrics;

use Sentry\SentrySdk;
use Swoole\Coroutine;
use SwooleBundle\Observability\Metrics\MetricsRecorder;
use SwooleBundle\Observability\Tests\Support\SentryTestCase;

final class MetricsRecorderTest extends SentryTestCase
{
    public function testMetricsOfARequestAreSentTogetherWhenItEnds(): void
    {
        $metrics = new MetricsRecorder($this->contexts);
        $sentBeforeTheEnd = null;

        Coroutine\run(function () use ($metrics, &$sentBeforeTheEnd): void {
            SentrySdk::startContext();
            $metrics->count('requests.total', 1);
            $metrics->distribution('requests.duration_ms', 12.5);
            $sentBeforeTheEnd = $this->sentMetrics();
            SentrySdk::endContext();
        });

        self::assertSame([], $sentBeforeTheEnd);
        self::assertSame([['requests.total', 'requests.duration_ms']], $this->sentMetrics());
    }

    public function testOverlappingRequestsSendTheirOwnMetrics(): void
    {
        $metrics = new MetricsRecorder($this->contexts);
        $handle = static function (string $name, float $duration) use ($metrics): void {
            SentrySdk::startContext();
            $metrics->count("$name.started", 1);
            Coroutine::sleep($duration);
            $metrics->count("$name.finished", 1);
            SentrySdk::endContext();
        };

        Coroutine\run(static function () use ($handle): void {
            Coroutine::create($handle, 'slow', 0.03);
            Coroutine::create($handle, 'fast', 0.005);
        });

        self::assertSame([['fast.started', 'fast.finished'], ['slow.started', 'slow.finished']], $this->sentMetrics());
    }

    public function testMetricsOutsideARequestAreSentRightAway(): void
    {
        $metrics = new MetricsRecorder($this->contexts);

        $metrics->count('jobs.total', 1);
        self::assertSame([['jobs.total']], $this->sentMetrics());

        Coroutine\run(static fn () => $metrics->count('jobs.total', 1));
        self::assertSame([['jobs.total'], ['jobs.total']], $this->sentMetrics());
    }

    public function testWithoutAStorageEveryMetricIsSentRightAway(): void
    {
        SentrySdk::startContext();
        (new MetricsRecorder())->count('requests.total', 1);

        self::assertSame([['requests.total']], $this->sentMetrics());
    }
}
