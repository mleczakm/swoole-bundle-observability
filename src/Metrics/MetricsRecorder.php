<?php

declare(strict_types=1);

namespace SwooleBundle\Observability\Metrics;

use Sentry\State\RuntimeContextStorageInterface;
use Sentry\Unit;

use function Sentry\trace_metrics;

final readonly class MetricsRecorder implements MetricsRecorderInterface
{
    /**
     * @param RuntimeContextStorageInterface|null $contexts the storage registered in the SDK; without it every metric is sent right away
     */
    public function __construct(private ?RuntimeContextStorageInterface $contexts = null)
    {
    }

    #[\Override]
    public function count(string $name, int|float $value, array $attributes = []): void
    {
        trace_metrics()->count($name, $value, $attributes);
        $this->flushOutsideContext();
    }

    #[\Override]
    public function distribution(string $name, int|float $value, array $attributes = [], ?Unit $unit = null): void
    {
        trace_metrics()->distribution($name, $value, $attributes, $unit);
        $this->flushOutsideContext();
    }

    /**
     * A context flushes its own metrics, all at once, when it ends. Task workers, schedulers and commands
     * have none, and nothing else would flush there.
     */
    private function flushOutsideContext(): void
    {
        if ($this->contexts?->get() === null) {
            trace_metrics()->flush();
        }
    }
}
