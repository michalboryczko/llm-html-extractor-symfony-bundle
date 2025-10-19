<?php

namespace LlmHtmlExtractor\SymfonyBundle\DependencyInjection\Compiler;

use LlmHtmlExtractor\SymfonyBundle\Client\CacheableLlmClient;
use LlmHtmlExtractor\SymfonyBundle\Client\JinaReaderLlmClient;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientInterface;
use LlmHtmlExtractor\SymfonyBundle\Client\LoggingLlmClient;
use LlmHtmlExtractor\SymfonyBundle\Factory\JinaReaderLlmResponseFactory;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

class LlmClientCompilerPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        /** @var string $client */
        $client = $container->getParameter('llm_html_extractor.client');
        /** @var bool $logsEnabled */
        $logsEnabled = $container->getParameter('llm_html_extractor.logs.enabled');
        /** @var bool $cacheEnabled */
        $cacheEnabled = $container->getParameter('llm_html_extractor.cache.enabled');

        if ('jina_reader' === $client) {
            $baseClientId = JinaReaderLlmClient::class;
            if (!$container->hasDefinition($baseClientId)) {
                /** @var array<string, mixed> $httpClientConfig */
                $httpClientConfig = $container->getParameter('llm_html_extractor.jina_reader.http_client');

                $httpClientServiceId = $this->createJinaHttpClient($container, $httpClientConfig);

                $jinaClientDefinition = new Definition(JinaReaderLlmClient::class);
                $jinaClientDefinition->setArguments([
                    new Reference($httpClientServiceId),
                    new Reference(JinaReaderLlmResponseFactory::class),
                    $container->getParameter('llm_html_extractor.jina_reader.model'),
                    $container->getParameter('llm_html_extractor.jina_reader.default_temperature'),
                    $container->getParameter('llm_html_extractor.jina_reader.default_max_tokens'),
                ]);
                $container->setDefinition($baseClientId, $jinaClientDefinition);
            }
        } else {
            $baseClientId = $client;

            if (!$container->hasDefinition($baseClientId) && !$container->hasAlias($baseClientId)) {
                throw new \RuntimeException(sprintf('LLM client service "%s" does not exist. Either use "jina_reader" or provide a valid service ID.', $baseClientId));
            }

            $definition = $container->findDefinition($baseClientId);
            $class = $definition->getClass();

            if ($class && !is_subclass_of($class, LlmClientInterface::class) && LlmClientInterface::class !== $class) {
                throw new \RuntimeException(sprintf('LLM client service "%s" (class: %s) must implement %s', $baseClientId, $class, LlmClientInterface::class));
            }
        }
        if ($logsEnabled) {
            /** @var string $logger */
            $logger = $container->getParameter('llm_html_extractor.logs.logger');
            $loggingId = 'llm_html_extractor.client.logging';
            $loggingDefinition = new Definition(LoggingLlmClient::class);
            $loggingDefinition->setArguments([
                new Reference($baseClientId),
                new Reference($logger),
            ]);
            $container->setDefinition($loggingId, $loggingDefinition);
            $baseClientId = $loggingId;
        }

        if ($cacheEnabled) {
            /** @var string $cachePool */
            $cachePool = $container->getParameter('llm_html_extractor.cache.pool');
            /** @var int $cacheTtl */
            $cacheTtl = $container->getParameter('llm_html_extractor.cache.ttl');
            $cacheableId = 'llm_html_extractor.client.cacheable';
            $cacheDefinition = new Definition(CacheableLlmClient::class);
            $cacheDefinition->setArguments([
                new Reference($baseClientId),
                new Reference($cachePool),
                $cacheTtl,
                $logsEnabled ? new Reference($logger) : null,
            ]);
            $container->setDefinition($cacheableId, $cacheDefinition);
            $baseClientId = $cacheableId;
        }

        $container->setAlias(LlmClientInterface::class, $baseClientId)->setPublic(false);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createJinaHttpClient(ContainerBuilder $container, array $config): string
    {
        if (!empty($config['service_id'])) {
            /** @var string $serviceId */
            $serviceId = $config['service_id'];

            return $serviceId;
        }

        $httpClientId = 'llm_html_extractor.jina_reader.http_client';
        $httpClientDefinition = new Definition('Symfony\Contracts\HttpClient\HttpClientInterface');
        $httpClientDefinition->setFactory([new Reference('http_client'), 'withOptions']);
        $options = [
            'base_uri' => $config['base_uri'],
            'timeout' => $config['timeout'] ?? 600,
            'headers' => $config['headers'] ?? [],
        ];
        if (!empty($config['api_key'])) {
            $options['headers']['Authorization'] = 'Bearer '.$config['api_key'];
        }
        $httpClientDefinition->setArguments([$options]);
        $container->setDefinition($httpClientId, $httpClientDefinition);

        return $httpClientId;
    }
}
