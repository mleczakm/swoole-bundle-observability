<?php

declare(strict_types=1);

namespace SwooleBundle\Observability\Tests\Support;

use PHPUnit\Framework\TestCase;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\Options;
use Sentry\SentrySdk;
use SwooleBundle\Observability\Sentry\CoroutineRuntimeContextStorage;

abstract class SentryTestCase extends TestCase
{
    protected RecordingSentryTransport $transport;
    protected CoroutineRuntimeContextStorage $contexts;

    protected function setUp(): void
    {
        $this->transport = new RecordingSentryTransport();
        $this->contexts = new CoroutineRuntimeContextStorage();

        $options = new Options(['dsn' => 'http://key@localhost/1', 'default_integrations' => false]);
        SentrySdk::init()->bindClient((new ClientBuilder($options))->setTransport($this->transport)->getClient());
        $this->contexts->register();
    }

    protected function tearDown(): void
    {
        SentrySdk::setRuntimeContextStorage(null);
        SentrySdk::init();
    }

    protected function event(string $message): Event
    {
        foreach ($this->transport->events as $event) {
            if ($event->getMessage() === $message) {
                return $event;
            }
        }

        self::fail("No Sentry event was sent for \"{$message}\".");
    }

    /** @return list<list<string>> the metric names of each event sent */
    protected function sentMetrics(): array
    {
        $sent = [];
        foreach ($this->transport->events as $event) {
            $names = array_map(static fn ($metric): string => $metric->getName(), array_values($event->getMetrics()));
            if ($names !== []) {
                $sent[] = $names;
            }
        }

        return $sent;
    }
}
