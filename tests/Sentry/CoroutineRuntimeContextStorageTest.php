<?php

declare(strict_types=1);

namespace SwooleBundle\Observability\Tests\Sentry;

use PHPUnit\Framework\Attributes\DataProvider;
use Sentry\SentrySdk;
use Sentry\State\Scope;
use Swoole\Coroutine;
use SwooleBundle\Observability\Tests\Support\SentryTestCase;

use function Sentry\captureMessage;
use function Sentry\configureScope;

final class CoroutineRuntimeContextStorageTest extends SentryTestCase
{
    /** @return iterable<string, array{float}> */
    public static function healthCheckDurations(): iterable
    {
        yield 'health check outlives the page' => [0.06];
        yield 'health check ends before the page' => [0.005];
    }

    #[DataProvider('healthCheckDurations')]
    public function testOverlappingRequestsKeepTheirOwnContext(float $healthCheckDuration): void
    {
        Coroutine\run(function () use ($healthCheckDuration): void {
            Coroutine::create(fn () => $this->handle('page', 0.03));
            Coroutine::create(fn () => $this->handle('health', $healthCheckDuration));
        });

        self::assertSame(['route' => 'page'], $this->event('page failed')->getTags());
        self::assertSame(['route' => 'health'], $this->event('health failed')->getTags());
    }

    public function testNothingIsLeftBehindForWorkOutsideARequest(): void
    {
        Coroutine\run(fn () => $this->handle('page', 0.001));

        captureMessage('job failed');

        self::assertSame([], $this->event('job failed')->getTags());
    }

    public function testContextsOutsideACoroutineStillStartAndEnd(): void
    {
        SentrySdk::startContext();
        self::assertSame(SentrySdk::getCurrentRuntimeContext(), $this->contexts->get());

        SentrySdk::endContext();
        self::assertNull($this->contexts->get());
    }

    private function handle(string $route, float $duration): void
    {
        SentrySdk::startContext();
        configureScope(static function (Scope $scope) use ($route): void {
            $scope->setTag('route', $route);
        });
        Coroutine::sleep($duration);
        captureMessage("$route failed");
        SentrySdk::endContext();
    }
}
