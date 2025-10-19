<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Unit\DependencyInjection\Compiler;

use LlmHtmlExtractor\SymfonyBundle\Client\CacheableLlmClient;
use LlmHtmlExtractor\SymfonyBundle\Client\JinaReaderLlmClient;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientInterface;
use LlmHtmlExtractor\SymfonyBundle\Client\LoggingLlmClient;
use LlmHtmlExtractor\SymfonyBundle\DependencyInjection\Compiler\LlmClientCompilerPass;
use LlmHtmlExtractor\SymfonyBundle\Factory\JinaReaderLlmResponseFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

class LlmClientCompilerPassTest extends TestCase
{
    private LlmClientCompilerPass $compilerPass;
    private ContainerBuilder $container;

    protected function setUp(): void
    {
        $this->compilerPass = new LlmClientCompilerPass();
        $this->container = new ContainerBuilder();
    }

    public function testCreatesJinaReaderLlmClientWhenClientIsJinaReader(): void
    {
        $this->setDefaultParameters('jina_reader');

        $this->compilerPass->process($this->container);

        $this->assertTrue($this->container->hasDefinition(JinaReaderLlmClient::class));
        $definition = $this->container->getDefinition(JinaReaderLlmClient::class);
        $this->assertSame(JinaReaderLlmClient::class, $definition->getClass());
    }

    public function testCreatesHttpClientServiceForJinaReader(): void
    {
        $this->setDefaultParameters('jina_reader');

        $this->compilerPass->process($this->container);

        $this->assertTrue($this->container->hasDefinition('llm_html_extractor.jina_reader.http_client'));
        $httpClientDef = $this->container->getDefinition('llm_html_extractor.jina_reader.http_client');
        $this->assertSame('Symfony\Contracts\HttpClient\HttpClientInterface', $httpClientDef->getClass());
    }

    public function testHttpClientCreationWithServiceId(): void
    {
        $this->container->setParameter('llm_html_extractor.client', 'jina_reader');
        $this->container->setParameter('llm_html_extractor.logs.enabled', false);
        $this->container->setParameter('llm_html_extractor.cache.enabled', false);
        $this->container->setParameter('llm_html_extractor.jina_reader.http_client', [
            'service_id' => 'my_custom_http_client',
        ]);
        $this->container->setParameter('llm_html_extractor.jina_reader.model', 'jinaai/readerlm-v2');
        $this->container->setParameter('llm_html_extractor.jina_reader.default_temperature', 0.0);
        $this->container->setParameter('llm_html_extractor.jina_reader.default_max_tokens', 64000);

        // Define the custom HTTP client
        $customHttpClientDef = new Definition('Symfony\Contracts\HttpClient\HttpClientInterface');
        $this->container->setDefinition('my_custom_http_client', $customHttpClientDef);

        // Define the response factory
        $responseFactoryDef = new Definition(JinaReaderLlmResponseFactory::class);
        $this->container->setDefinition(JinaReaderLlmResponseFactory::class, $responseFactoryDef);

        $this->compilerPass->process($this->container);

        // Should NOT create the default HTTP client
        $this->assertFalse($this->container->hasDefinition('llm_html_extractor.jina_reader.http_client'));

        // Should use the custom service_id in JinaReaderLlmClient
        $jinaClientDef = $this->container->getDefinition(JinaReaderLlmClient::class);
        $args = $jinaClientDef->getArguments();
        $this->assertInstanceOf(Reference::class, $args[0]);
        $this->assertSame('my_custom_http_client', (string) $args[0]);
    }

    public function testHttpClientCreationWithArrayConfig(): void
    {
        $this->container->setParameter('llm_html_extractor.client', 'jina_reader');
        $this->container->setParameter('llm_html_extractor.logs.enabled', false);
        $this->container->setParameter('llm_html_extractor.cache.enabled', false);
        $this->container->setParameter('llm_html_extractor.jina_reader.http_client', [
            'base_uri' => 'https://custom.api.com',
            'timeout' => 300,
            'headers' => ['X-Custom-Header' => 'value'],
        ]);
        $this->container->setParameter('llm_html_extractor.jina_reader.model', 'jinaai/readerlm-v2');
        $this->container->setParameter('llm_html_extractor.jina_reader.default_temperature', 0.0);
        $this->container->setParameter('llm_html_extractor.jina_reader.default_max_tokens', 64000);

        // Define http_client factory and response factory
        $httpClientFactoryDef = new Definition('Symfony\Contracts\HttpClient\HttpClientInterface');
        $this->container->setDefinition('http_client', $httpClientFactoryDef);

        $responseFactoryDef = new Definition(JinaReaderLlmResponseFactory::class);
        $this->container->setDefinition(JinaReaderLlmResponseFactory::class, $responseFactoryDef);

        $this->compilerPass->process($this->container);

        $httpClientDef = $this->container->getDefinition('llm_html_extractor.jina_reader.http_client');
        $this->assertNotNull($httpClientDef->getFactory());
        $factory = $httpClientDef->getFactory();
        $this->assertIsArray($factory);
        $this->assertInstanceOf(Reference::class, $factory[0]);
        $this->assertSame('http_client', (string) $factory[0]);
        $this->assertSame('withOptions', $factory[1]);

        $options = $httpClientDef->getArguments()[0];
        $this->assertSame('https://custom.api.com', $options['base_uri']);
        $this->assertSame(300, $options['timeout']);
        $this->assertArrayHasKey('X-Custom-Header', $options['headers']);
        $this->assertSame('value', $options['headers']['X-Custom-Header']);
    }

    public function testHttpClientIncludesApiKeyInAuthorizationHeader(): void
    {
        $this->container->setParameter('llm_html_extractor.client', 'jina_reader');
        $this->container->setParameter('llm_html_extractor.logs.enabled', false);
        $this->container->setParameter('llm_html_extractor.cache.enabled', false);
        $this->container->setParameter('llm_html_extractor.jina_reader.http_client', [
            'base_uri' => 'https://api.jina.ai',
            'api_key' => 'test_api_key_12345',
        ]);
        $this->container->setParameter('llm_html_extractor.jina_reader.model', 'jinaai/readerlm-v2');
        $this->container->setParameter('llm_html_extractor.jina_reader.default_temperature', 0.0);
        $this->container->setParameter('llm_html_extractor.jina_reader.default_max_tokens', 64000);

        $httpClientFactoryDef = new Definition('Symfony\Contracts\HttpClient\HttpClientInterface');
        $this->container->setDefinition('http_client', $httpClientFactoryDef);

        $responseFactoryDef = new Definition(JinaReaderLlmResponseFactory::class);
        $this->container->setDefinition(JinaReaderLlmResponseFactory::class, $responseFactoryDef);

        $this->compilerPass->process($this->container);

        $httpClientDef = $this->container->getDefinition('llm_html_extractor.jina_reader.http_client');
        $options = $httpClientDef->getArguments()[0];

        $this->assertArrayHasKey('headers', $options);
        $this->assertArrayHasKey('Authorization', $options['headers']);
        $this->assertSame('Bearer test_api_key_12345', $options['headers']['Authorization']);
    }

    public function testValidatesCustomClientExistsAndImplementsLlmClientInterface(): void
    {
        $this->container->setParameter('llm_html_extractor.client', 'my_custom_client');
        $this->container->setParameter('llm_html_extractor.logs.enabled', false);
        $this->container->setParameter('llm_html_extractor.cache.enabled', false);

        // Define a custom client that implements LlmClientInterface
        $customClientDef = new Definition(LlmClientInterface::class);
        $this->container->setDefinition('my_custom_client', $customClientDef);

        $this->compilerPass->process($this->container);

        $alias = $this->container->getAlias(LlmClientInterface::class);
        $this->assertSame('my_custom_client', (string) $alias);
    }

    public function testThrowsExceptionForNonExistentCustomClient(): void
    {
        $this->container->setParameter('llm_html_extractor.client', 'non_existent_client');
        $this->container->setParameter('llm_html_extractor.logs.enabled', false);
        $this->container->setParameter('llm_html_extractor.cache.enabled', false);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('LLM client service "non_existent_client" does not exist');

        $this->compilerPass->process($this->container);
    }

    public function testThrowsExceptionForCustomClientNotImplementingInterface(): void
    {
        $this->container->setParameter('llm_html_extractor.client', 'invalid_client');
        $this->container->setParameter('llm_html_extractor.logs.enabled', false);
        $this->container->setParameter('llm_html_extractor.cache.enabled', false);

        // Define a client that does NOT implement LlmClientInterface
        $invalidClientDef = new Definition(\stdClass::class);
        $this->container->setDefinition('invalid_client', $invalidClientDef);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('must implement');

        $this->compilerPass->process($this->container);
    }

    public function testAppliesLoggingLlmClientWhenLogsEnabled(): void
    {
        $this->setDefaultParameters('jina_reader');
        $this->container->setParameter('llm_html_extractor.logs.enabled', true);
        $this->container->setParameter('llm_html_extractor.logs.logger', 'logger');

        // Define logger service
        $loggerDef = new Definition('Psr\Log\LoggerInterface');
        $this->container->setDefinition('logger', $loggerDef);

        $this->compilerPass->process($this->container);

        $this->assertTrue($this->container->hasDefinition('llm_html_extractor.client.logging'));
        $loggingDef = $this->container->getDefinition('llm_html_extractor.client.logging');
        $this->assertSame(LoggingLlmClient::class, $loggingDef->getClass());

        $args = $loggingDef->getArguments();
        $this->assertInstanceOf(Reference::class, $args[0]);
        $this->assertSame(JinaReaderLlmClient::class, (string) $args[0]);
        $this->assertInstanceOf(Reference::class, $args[1]);
        $this->assertSame('logger', (string) $args[1]);

        // Verify the alias points to logging client
        $alias = $this->container->getAlias(LlmClientInterface::class);
        $this->assertSame('llm_html_extractor.client.logging', (string) $alias);
    }

    public function testAppliesCacheableLlmClientWhenCacheEnabled(): void
    {
        $this->setDefaultParameters('jina_reader');
        $this->container->setParameter('llm_html_extractor.cache.enabled', true);
        $this->container->setParameter('llm_html_extractor.cache.pool', 'cache.app');
        $this->container->setParameter('llm_html_extractor.cache.ttl', 3600);

        // Define cache service
        $cacheDef = new Definition('Psr\Cache\CacheItemPoolInterface');
        $this->container->setDefinition('cache.app', $cacheDef);

        $this->compilerPass->process($this->container);

        $this->assertTrue($this->container->hasDefinition('llm_html_extractor.client.cacheable'));
        $cacheableDef = $this->container->getDefinition('llm_html_extractor.client.cacheable');
        $this->assertSame(CacheableLlmClient::class, $cacheableDef->getClass());

        $args = $cacheableDef->getArguments();
        $this->assertInstanceOf(Reference::class, $args[0]);
        $this->assertSame(JinaReaderLlmClient::class, (string) $args[0]);
        $this->assertInstanceOf(Reference::class, $args[1]);
        $this->assertSame('cache.app', (string) $args[1]);
        $this->assertSame(3600, $args[2]);

        // Verify the alias points to cacheable client
        $alias = $this->container->getAlias(LlmClientInterface::class);
        $this->assertSame('llm_html_extractor.client.cacheable', (string) $alias);
    }

    public function testAppliesBothLoggingAndCacheInCorrectOrder(): void
    {
        $this->setDefaultParameters('jina_reader');
        $this->container->setParameter('llm_html_extractor.logs.enabled', true);
        $this->container->setParameter('llm_html_extractor.logs.logger', 'logger');
        $this->container->setParameter('llm_html_extractor.cache.enabled', true);
        $this->container->setParameter('llm_html_extractor.cache.pool', 'cache.app');
        $this->container->setParameter('llm_html_extractor.cache.ttl', 3600);

        // Define logger and cache services
        $loggerDef = new Definition('Psr\Log\LoggerInterface');
        $this->container->setDefinition('logger', $loggerDef);
        $cacheDef = new Definition('Psr\Cache\CacheItemPoolInterface');
        $this->container->setDefinition('cache.app', $cacheDef);

        $this->compilerPass->process($this->container);

        // Verify logging wraps base client
        $loggingDef = $this->container->getDefinition('llm_html_extractor.client.logging');
        $loggingArgs = $loggingDef->getArguments();
        $this->assertSame(JinaReaderLlmClient::class, (string) $loggingArgs[0]);

        // Verify cache wraps logging client
        $cacheableDef = $this->container->getDefinition('llm_html_extractor.client.cacheable');
        $cacheableArgs = $cacheableDef->getArguments();
        $this->assertSame('llm_html_extractor.client.logging', (string) $cacheableArgs[0]);

        // Verify final alias points to cacheable (outermost decorator)
        $alias = $this->container->getAlias(LlmClientInterface::class);
        $this->assertSame('llm_html_extractor.client.cacheable', (string) $alias);
    }

    public function testSetsLlmClientInterfaceAlias(): void
    {
        $this->setDefaultParameters('jina_reader');

        $this->compilerPass->process($this->container);

        $this->assertTrue($this->container->hasAlias(LlmClientInterface::class));
        $alias = $this->container->getAlias(LlmClientInterface::class);
        $this->assertFalse($alias->isPublic());
    }

    public function testLoggerIsPassedToCacheableLlmClientWhenLogsEnabled(): void
    {
        $this->setDefaultParameters('jina_reader');
        $this->container->setParameter('llm_html_extractor.logs.enabled', true);
        $this->container->setParameter('llm_html_extractor.logs.logger', 'monolog.logger');
        $this->container->setParameter('llm_html_extractor.cache.enabled', true);
        $this->container->setParameter('llm_html_extractor.cache.pool', 'cache.app');
        $this->container->setParameter('llm_html_extractor.cache.ttl', 7200);

        // Define services
        $loggerDef = new Definition('Psr\Log\LoggerInterface');
        $this->container->setDefinition('monolog.logger', $loggerDef);
        $cacheDef = new Definition('Psr\Cache\CacheItemPoolInterface');
        $this->container->setDefinition('cache.app', $cacheDef);

        $this->compilerPass->process($this->container);

        $cacheableDef = $this->container->getDefinition('llm_html_extractor.client.cacheable');
        $args = $cacheableDef->getArguments();

        // Fourth argument should be the logger reference
        $this->assertInstanceOf(Reference::class, $args[3]);
        $this->assertSame('monolog.logger', (string) $args[3]);
    }

    public function testLoggerIsNullInCacheableLlmClientWhenLogsDisabled(): void
    {
        $this->setDefaultParameters('jina_reader');
        $this->container->setParameter('llm_html_extractor.logs.enabled', false);
        $this->container->setParameter('llm_html_extractor.cache.enabled', true);
        $this->container->setParameter('llm_html_extractor.cache.pool', 'cache.app');
        $this->container->setParameter('llm_html_extractor.cache.ttl', 3600);

        $cacheDef = new Definition('Psr\Cache\CacheItemPoolInterface');
        $this->container->setDefinition('cache.app', $cacheDef);

        $this->compilerPass->process($this->container);

        $cacheableDef = $this->container->getDefinition('llm_html_extractor.client.cacheable');
        $args = $cacheableDef->getArguments();

        // Fourth argument should be null when logging is disabled
        $this->assertNull($args[3]);
    }

    public function testDoesNotRecreateJinaClientIfAlreadyDefined(): void
    {
        $this->setDefaultParameters('jina_reader');

        // Pre-define the JinaReaderLlmClient
        $existingDef = new Definition(JinaReaderLlmClient::class);
        $existingDef->setArguments(['existing', 'arguments']);
        $this->container->setDefinition(JinaReaderLlmClient::class, $existingDef);

        $this->compilerPass->process($this->container);

        // Should not overwrite the existing definition
        $definition = $this->container->getDefinition(JinaReaderLlmClient::class);
        $args = $definition->getArguments();
        $this->assertSame('existing', $args[0]);
        $this->assertSame('arguments', $args[1]);
    }

    private function setDefaultParameters(string $client): void
    {
        $this->container->setParameter('llm_html_extractor.client', $client);
        $this->container->setParameter('llm_html_extractor.logs.enabled', false);
        $this->container->setParameter('llm_html_extractor.cache.enabled', false);

        if ('jina_reader' === $client) {
            $this->container->setParameter('llm_html_extractor.jina_reader.http_client', [
                'base_uri' => 'https://api.jina.ai',
                'timeout' => 600,
            ]);
            $this->container->setParameter('llm_html_extractor.jina_reader.model', 'jinaai/readerlm-v2');
            $this->container->setParameter('llm_html_extractor.jina_reader.default_temperature', 0.0);
            $this->container->setParameter('llm_html_extractor.jina_reader.default_max_tokens', 64000);

            // Define required services
            $httpClientFactoryDef = new Definition('Symfony\Contracts\HttpClient\HttpClientInterface');
            $this->container->setDefinition('http_client', $httpClientFactoryDef);

            $responseFactoryDef = new Definition(JinaReaderLlmResponseFactory::class);
            $this->container->setDefinition(JinaReaderLlmResponseFactory::class, $responseFactoryDef);
        }
    }
}
