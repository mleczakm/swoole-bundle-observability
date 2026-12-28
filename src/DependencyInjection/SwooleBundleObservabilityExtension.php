<?php

declare(strict_types=1);

namespace SwooleBundle\Observability\DependencyInjection;

use RuntimeException;
use Sentry\Client;
use Sentry\HttpClient\HttpClient;
use Sentry\SentryBundle\SentryBundle;
use SwooleBundle\Observability\DependencyInjection\Compiler\IsolateSentryContextsPass;
use SwooleBundle\Observability\HealthCheck\HttpClientHealthCheck;
use SwooleBundle\Observability\HealthCheck\MemoryUsageHealthCheck;
use SwooleBundle\Observability\HealthCheck\ProcessCountHealthCheck;
use SwooleBundle\Observability\Metrics\MetricsRecorder;
use SwooleBundle\Observability\Metrics\MetricsRecorderInterface;
use SwooleBundle\Observability\Sentry\BackgroundHttpClient;
use SwooleBundle\Observability\Sentry\CoroutineRuntimeContextStorage;
use SwooleBundle\Observability\System\ProcResourceUsageProbe;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use SymfonyHealthCheckBundle\Check\CheckInterface;

final class SwooleBundleObservabilityExtension extends Extension
{
    public function getAlias(): string
    {
        return 'swoole_bundle_observability';
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array{health_checks: bool, max_processes: int, max_rss_mib: int, http_url: string, sentry: array{isolate_contexts: bool, max_pending: int, max_senders: int}} $config */
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->register(ProcResourceUsageProbe::class)->setAutowired(true);
        $container->register(CoroutineRuntimeContextStorage::class);
        $container->register(MetricsRecorder::class)
            ->setArgument('$contexts', new Reference(CoroutineRuntimeContextStorage::class));
        $container->setAlias(MetricsRecorderInterface::class, MetricsRecorder::class);

        $container->setParameter(IsolateSentryContextsPass::ENABLED_PARAMETER, $config['sentry']['isolate_contexts']);
        // Used once the application names it in sentry.options.http_client.
        $container->register(BackgroundHttpClient::class)
            ->setArgument('$httpClient', new Definition(HttpClient::class, class_exists(SentryBundle::class)
                ? [SentryBundle::SDK_IDENTIFIER, SentryBundle::SDK_VERSION]
                : [Client::SDK_IDENTIFIER, Client::SDK_VERSION]))
            ->setArgument('$maxPending', $config['sentry']['max_pending'])
            ->setArgument('$maxSenders', $config['sentry']['max_senders']);

        if (! $config['health_checks']) {
            return;
        }

        if (! interface_exists(CheckInterface::class)) {
            throw new RuntimeException('Health checks require macpaw/symfony-health-check-bundle.');
        }

        $container->register(ProcessCountHealthCheck::class)
            ->setPublic(true)
            ->setArgument('$probe', new Reference(ProcResourceUsageProbe::class))
            ->setArgument('$maxProcesses', $config['max_processes']);
        $container->register(MemoryUsageHealthCheck::class)
            ->setPublic(true)
            ->setArgument('$probe', new Reference(ProcResourceUsageProbe::class))
            ->setArgument('$maxRssMib', $config['max_rss_mib']);
        $container->register(HttpClientHealthCheck::class)
            ->setPublic(true)
            ->setArgument('$httpClient', new Reference(HttpClientInterface::class, ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE))
            ->setArgument('$url', $config['http_url']);
    }
}
