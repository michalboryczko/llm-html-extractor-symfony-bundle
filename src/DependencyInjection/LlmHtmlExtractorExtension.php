<?php

namespace LlmHtmlExtractor\SymfonyBundle\DependencyInjection;

use Psr\Log\LoggerInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

class LlmHtmlExtractorExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__.'/../Resources/config'));
        $loader->load('services.yaml');

        $this->configureLlmClient($config['llm_client'], $container);
        $this->configureCache($config['cache'], $container);
        $this->configureLogs($config['logs'], $container);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function configureLlmClient(array $config, ContainerBuilder $container): void
    {
        $container->setParameter('llm_html_extractor.client', $config['client']);

        if ('jina_reader' === $config['client']) {
            $jinaConfig = $config['jina_reader'];
            $container->setParameter('llm_html_extractor.jina_reader.model', $jinaConfig['model']);
            $container->setParameter('llm_html_extractor.jina_reader.default_temperature', $jinaConfig['default_temperature']);
            $container->setParameter('llm_html_extractor.jina_reader.default_max_tokens', $jinaConfig['default_max_tokens']);
            $container->setParameter('llm_html_extractor.jina_reader.http_client', $jinaConfig['http_client']);
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    private function configureCache(array $config, ContainerBuilder $container): void
    {
        $container->setParameter('llm_html_extractor.cache.enabled', $config['enabled']);
        $container->setParameter('llm_html_extractor.cache.ttl', $config['ttl']);
        $container->setParameter('llm_html_extractor.cache.pool', $config['pool']);
        $container->setParameter('llm_html_extractor.cache.prefix', $config['prefix']);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function configureLogs(array $config, ContainerBuilder $container): void
    {
        $container->setParameter('llm_html_extractor.logs.enabled', $config['enabled']);
        $container->setParameter('llm_html_extractor.logs.logger', $config['logger'] ?? LoggerInterface::class);
    }
}
