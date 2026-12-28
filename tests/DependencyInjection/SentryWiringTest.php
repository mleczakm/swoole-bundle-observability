<?php

declare(strict_types=1);

namespace SwooleBundle\Observability\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Sentry\SentryBundle\EventListener\RuntimeContextListener;
use Sentry\SentrySdk;
use Sentry\State\Hub;
use Sentry\State\HubInterface;
use SwooleBundle\Observability\Metrics\MetricsRecorderInterface;
use SwooleBundle\Observability\Sentry\BackgroundHttpClient;
use SwooleBundle\Observability\Sentry\CoroutineRuntimeContextStorage;
use SwooleBundle\Observability\SwooleBundleObservabilityBundle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class SentryWiringTest extends TestCase
{
    protected function tearDown(): void
    {
        SentrySdk::setRuntimeContextStorage(null);
        SentrySdk::init();
    }

    public function testCreatingTheHubRegistersTheStorageTheMetricsUse(): void
    {
        $container = $this->container();
        $container->compile();

        $container->get(HubInterface::class);
        SentrySdk::startContext();

        $storage = $container->get(CoroutineRuntimeContextStorage::class);
        self::assertInstanceOf(CoroutineRuntimeContextStorage::class, $storage);
        self::assertSame(SentrySdk::getCurrentRuntimeContext(), $storage->get());
        self::assertInstanceOf(MetricsRecorderInterface::class, $container->get(MetricsRecorderInterface::class));
        self::assertInstanceOf(BackgroundHttpClient::class, $container->get(BackgroundHttpClient::class));
    }

    public function testTheHubKeepsItsOwnDefinition(): void
    {
        $container = $this->container();
        $container->getDefinition(HubInterface::class)->addMethodCall('getClient');
        $container->compile();

        self::assertTrue($container->getDefinition(HubInterface::class)->hasMethodCall('getClient'));
    }

    public function testAnExistingConfiguratorIsLeftAlone(): void
    {
        $container = $this->container();
        $container->getDefinition(HubInterface::class)->setConfigurator('spl_object_id');
        $container->compile();

        self::assertSame('spl_object_id', $container->getDefinition(HubInterface::class)->getConfigurator());
    }

    public function testIsolationCanBeTurnedOff(): void
    {
        $container = $this->container(['sentry' => ['isolate_contexts' => false]]);
        $container->compile();

        self::assertNull($container->getDefinition(HubInterface::class)->getConfigurator());
    }

    public function testItWorksWithoutSentryBundle(): void
    {
        $container = $this->container();
        $container->removeDefinition(RuntimeContextListener::class);
        $container->compile();

        self::assertNull($container->getDefinition(HubInterface::class)->getConfigurator());
    }

    /** @param array<string, mixed> $config */
    private function container(array $config = []): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(HubInterface::class, Hub::class)->setPublic(true);
        $container->register(RuntimeContextListener::class);

        $bundle = new SwooleBundleObservabilityBundle();
        $extension = $bundle->getContainerExtension();
        self::assertNotNull($extension);
        $container->registerExtension($extension);
        $container->loadFromExtension($extension->getAlias(), ['health_checks' => false] + $config);
        $bundle->build($container);
        $container->addCompilerPass(new class() implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                foreach ([CoroutineRuntimeContextStorage::class, BackgroundHttpClient::class] as $id) {
                    $container->getDefinition($id)->setPublic(true);
                }
                $container->getAlias(MetricsRecorderInterface::class)->setPublic(true);
            }
        });

        return $container;
    }
}
