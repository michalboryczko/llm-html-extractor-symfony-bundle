<?php

namespace LlmHtmlExtractor\SymfonyBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('llm_html_extractor');
        $rootNode = $treeBuilder->getRootNode();

        $rootNode
            ->children()
                ->arrayNode('llm_client')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('client')->defaultValue('jina_reader')->end()
                        ->arrayNode('jina_reader')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('model')->defaultValue('jinaai/readerlm-v2')->end()
                                ->floatNode('default_temperature')->defaultValue(0.0)->end()
                                ->integerNode('default_max_tokens')->defaultValue(64000)->end()
                                ->arrayNode('http_client')
                                    ->info('Either a service ID (string) implementing HttpClientInterface, or an array of HTTP client configuration')
                                    ->beforeNormalization()
                                        ->ifString()
                                        ->then(fn ($v) => ['service_id' => $v])
                                    ->end()
                                    ->validate()
                                        ->ifTrue(fn ($v) => is_array($v) && isset($v['service_id']) && count($v) > 1)
                                        ->thenInvalid('When "service_id" is provided, no other http_client options are allowed')
                                    ->end()
                                    ->children()
                                        ->scalarNode('service_id')->defaultNull()->end()
                                        ->scalarNode('base_uri')->defaultValue('https://r.jina.ai')->end()
                                        ->scalarNode('api_key')->defaultNull()->end()
                                        ->integerNode('timeout')->defaultValue(600)->end()
                                        ->arrayNode('headers')
                                            ->scalarPrototype()->end()
                                        ->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()

                ->arrayNode('cache')
                    ->addDefaultsIfNotSet()
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('pool')->defaultValue('cache.app')->end()
                        ->integerNode('ttl')->defaultValue(36000)->end()
                        ->scalarNode('prefix')->defaultValue('llm_extractor_')->end()
                    ->end()
                ->end()

                ->arrayNode('logs')
                    ->addDefaultsIfNotSet()
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('logger')->defaultValue('logger')->end()
                    ->end()
                ->end()

            ->end();

        return $treeBuilder;
    }
}
