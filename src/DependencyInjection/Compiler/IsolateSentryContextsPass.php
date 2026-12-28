<?php

declare(strict_types=1);

namespace SwooleBundle\Observability\DependencyInjection\Compiler;

use Sentry\SentryBundle\EventListener\RuntimeContextListener;
use Sentry\State\HubInterface;
use SwooleBundle\Observability\Sentry\CoroutineRuntimeContextStorage;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers the coroutine-local Sentry context storage as soon as the container creates the hub.
 *
 * The SDK requires the storage to be in place before the first context starts. SentryBundle starts
 * contexts in RuntimeContextListener, which depends on the hub, so the hub's configurator always runs
 * earlier. The bundle's own hub definition is extended rather than redefined, because redefining it
 * would drop the client binding.
 */
final class IsolateSentryContextsPass implements CompilerPassInterface
{
    public const string ENABLED_PARAMETER = 'swoole_bundle_observability.sentry.isolate_contexts';

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        if (
            ! $container->hasParameter(self::ENABLED_PARAMETER)
            || $container->getParameter(self::ENABLED_PARAMETER) !== true
            // SentryBundle may be enabled in some environments only.
            || ! $container->hasDefinition(RuntimeContextListener::class)
        ) {
            return;
        }

        $hub = $container->findDefinition(HubInterface::class);
        if ($hub->getConfigurator() === null) {
            $hub->setConfigurator([new Reference(CoroutineRuntimeContextStorage::class), 'register']);
        }
    }
}
