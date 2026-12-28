<?php

declare(strict_types=1);

namespace SwooleBundle\Observability\Tests\Sentry;

use PHPUnit\Framework\TestCase;
use Sentry\HttpClient\HttpClientInterface;
use Sentry\HttpClient\Request;
use Sentry\HttpClient\Response;
use Sentry\Options;
use Swoole\Coroutine;
use SwooleBundle\Observability\Sentry\BackgroundHttpClient;

final class BackgroundHttpClientTest extends TestCase
{
    /** @var list<string> */
    private array $delivered = [];

    public function testTheCallerDoesNotWaitForSentry(): void
    {
        $client = new BackgroundHttpClient($this->sentry(static function (): Response {
            Coroutine::sleep(0.2);

            return new Response(200, [], '');
        }));
        $waited = 0.0;

        Coroutine\run(function () use ($client, &$waited): void {
            $start = microtime(true);
            foreach (['a', 'b', 'c'] as $body) {
                self::assertTrue($this->send($client, $body)->isSuccess());
            }
            $waited = microtime(true) - $start;
        });

        self::assertLessThan(0.1, $waited);
        self::assertSame(['a', 'b', 'c'], $this->delivered);
    }

    public function testAnOutageDropsEventsInsteadOfPilingThemUp(): void
    {
        $client = new BackgroundHttpClient(
            $this->sentry(static function (): Response {
                Coroutine::sleep(0.01);

                return new Response(0, [], 'cURL Error (28) Resolving timed out');
            }),
            maxPending: 3,
            maxSenders: 2,
        );
        $accepted = [];

        Coroutine\run(function () use ($client, &$accepted): void {
            foreach (range(1, 8) as $number) {
                if ($this->send($client, (string) $number)->hasError()) {
                    continue;
                }

                $accepted[] = (string) $number;
            }
        });

        // Two being sent, three waiting, the rest refused.
        self::assertSame(['1', '2', '3', '4', '5'], $accepted);
        self::assertSame($accepted, $this->delivered);
    }

    public function testRateLimitsReachTheSdkOnce(): void
    {
        $client = new BackgroundHttpClient($this->sentry(fn(): Response => (
            $this->delivered === ['a'] ? new Response(429, ['Retry-After' => ['60']], '') : new Response(200, [], '')
        )));
        $statuses = [];

        Coroutine\run(function () use ($client, &$statuses): void {
            foreach (['a', 'b', 'c'] as $body) {
                $statuses[] = $this->send($client, $body)->getStatusCode();
                Coroutine::sleep(0.001);
            }
        });

        self::assertContains(429, $statuses);
        self::assertCount(1, array_keys($statuses, 429, true));
    }

    public function testAFailingClientDoesNotStopLaterEvents(): void
    {
        $client = new BackgroundHttpClient($this->sentry(fn(): Response => (
            $this->delivered === ['a'] ? throw new \RuntimeException('boom') : new Response(200, [], '')
        )));

        Coroutine\run(function () use ($client): void {
            $this->send($client, 'a');
            $this->send($client, 'b');
        });

        self::assertSame(['a', 'b'], $this->delivered);
    }

    public function testOutsideACoroutineItSendsImmediately(): void
    {
        $response = new Response(200, [], '');
        $client = new BackgroundHttpClient($this->sentry(static fn(): Response => $response));

        self::assertSame($response, $this->send($client, 'a'));
        self::assertSame(['a'], $this->delivered);
    }

    private function send(BackgroundHttpClient $client, string $body): Response
    {
        $request = new Request();
        $request->setStringBody($body);

        return $client->sendRequest($request, new Options());
    }

    /**
     * @param \Closure(): Response $respond
     */
    private function sentry(\Closure $respond): HttpClientInterface
    {
        $client = self::createStub(HttpClientInterface::class);
        $client
            ->method('sendRequest')
            ->willReturnCallback(function (Request $request) use ($respond): Response {
                $this->delivered[] = (string) $request->getStringBody();

                return $respond();
            });

        return $client;
    }
}
