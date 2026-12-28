<?php

declare(strict_types=1);

namespace SwooleBundle\Observability\Sentry;

use Sentry\SentrySdk;
use Sentry\State\RuntimeContext;
use Sentry\State\RuntimeContextStorageInterface;
use Swoole\Coroutine;
use Swoole\Coroutine\Context;

/**
 * Keeps Sentry's per-request context (hub, scope, trace, buffered metrics) in the coroutine handling
 * the request.
 *
 * Without a registered storage the SDK keeps "the current context" in one process-wide slot, which is
 * only correct when a worker handles one request at a time. Swoole overlaps them: a health check arriving
 * while another request waits on I/O joins that request's context, overwrites its route and trace, and
 * discards the context when it ends.
 *
 * Swoole frees the coroutine's context together with the coroutine, so nothing outlives a request that
 * never reached kernel.terminate.
 */
final class CoroutineRuntimeContextStorage implements RuntimeContextStorageInterface
{
    /** For code running outside any coroutine (console commands), where executions never overlap. */
    private ?RuntimeContext $processContext = null;

    /** Used as the configurator of the Sentry hub service, see IsolateSentryContextsPass. */
    public function register(): void
    {
        SentrySdk::setRuntimeContextStorage($this);
    }

    #[\Override]
    public function get(): ?RuntimeContext
    {
        $coroutine = self::coroutineContext();
        if ($coroutine === null) {
            return $this->processContext;
        }

        $context = $coroutine[self::class] ?? null;

        return $context instanceof RuntimeContext ? $context : null;
    }

    #[\Override]
    public function set(RuntimeContext $runtimeContext): void
    {
        $coroutine = self::coroutineContext();
        if ($coroutine === null) {
            $this->processContext = $runtimeContext;

            return;
        }

        $coroutine[self::class] = $runtimeContext;
    }

    #[\Override]
    public function remove(): ?RuntimeContext
    {
        $context = $this->get();

        $coroutine = self::coroutineContext();
        if ($coroutine === null) {
            $this->processContext = null;

            return $context;
        }

        unset($coroutine[self::class]);

        return $context;
    }

    /** @return Context|null null outside a coroutine */
    private static function coroutineContext(): ?Context
    {
        $context = Coroutine::getContext();

        return $context instanceof Context ? $context : null;
    }
}
