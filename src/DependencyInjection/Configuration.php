<?php

declare(strict_types=1);

namespace SwooleBundle\Observability\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('swoole_bundle_observability');
        $treeBuilder->getRootNode()
            ->children()
                ->booleanNode('health_checks')->defaultTrue()->end()
                ->integerNode('max_processes')->min(1)->defaultValue(20)->end()
                ->integerNode('max_rss_mib')->min(0)->defaultValue(1536)->end()
                ->scalarNode('http_url')->defaultValue('https://connectivitycheck.gstatic.com/generate_204')->cannotBeEmpty()->end()
                ->arrayNode('sentry')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('isolate_contexts')
                            ->info('Keep the Sentry context of each request in its own coroutine. Needs sentry/sentry-symfony.')
                            ->defaultTrue()
                        ->end()
                        ->integerNode('max_pending')
                            ->info('Payloads that may wait in BackgroundHttpClient before new ones are dropped.')
                            ->min(1)->defaultValue(200)
                        ->end()
                        ->integerNode('max_senders')
                            ->info('Calls to Sentry that BackgroundHttpClient may make at the same time, per worker.')
                            ->min(1)->defaultValue(10)
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
