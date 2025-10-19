<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Unit\Client;

use LlmHtmlExtractor\SymfonyBundle\Client\CacheableLlmClient;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientInterface;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientResponse;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmMessage;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class CacheableLlmClientTest extends TestCase
{
    private LlmClientInterface&MockObject $innerClient;
    private CacheInterface&MockObject $cache;
    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->innerClient = $this->createMock(LlmClientInterface::class);
        $this->cache = $this->createMock(CacheInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function testCacheHitReturnsCachedResponseWithoutCallingInnerClient(): void
    {
        $message = new LlmMessage('user', 'Test');
        $cachedResponse = new LlmClientResponse(['test' => 'data'], '{"result": "cached"}');

        $this->innerClient->expects($this->never())->method('generate');

        $this->cache->expects($this->once())
            ->method('get')
            ->willReturnCallback(function ($key, $callback) use ($cachedResponse) {
                return serialize($cachedResponse);
            });

        $client = new CacheableLlmClient($this->innerClient, $this->cache);
        $result = $client->generate([$message]);

        $this->assertSame('{"result": "cached"}', $result->getExtraction());
    }

    public function testCacheMissCallsInnerClientAndCachesResult(): void
    {
        $item = $this->createMock(ItemInterface::class);
        $message = new LlmMessage('user', 'Test');
        $response = new LlmClientResponse(['test' => 'data'], '{"result": "fresh"}');

        $this->innerClient->expects($this->once())
            ->method('generate')
            ->with([$message], [])
            ->willReturn($response);

        $this->cache->expects($this->once())
            ->method('get')
            ->willReturnCallback(function ($key, $callback) use ($item) {
                return $callback($item);
            });

        $item->expects($this->once())
            ->method('expiresAfter')
            ->with(36000);

        $client = new CacheableLlmClient($this->innerClient, $this->cache);
        $client->generate([$message]);
    }

    public function testCacheKeyGenerationFromMessagesAndOptions(): void
    {
        $response = new LlmClientResponse([], '{}');
        $messages = [new LlmMessage('user', 'Test')];
        $options = ['temperature' => 0.5];
        $expectedKey = md5(serialize($messages).serialize($options));

        $this->cache->expects($this->once())
            ->method('get')
            ->with($expectedKey)
            ->willReturn(serialize($response));

        $client = new CacheableLlmClient($this->innerClient, $this->cache);
        $client->generate($messages, $options);
    }

    public function testTtlIsSetCorrectlyOnCacheItems(): void
    {
        $item = $this->createMock(ItemInterface::class);
        $response = new LlmClientResponse([], '{}');

        $this->innerClient->method('generate')->willReturn($response);

        $this->cache->expects($this->once())
            ->method('get')
            ->willReturnCallback(function ($key, $callback) use ($item) {
                return $callback($item);
            });

        $customTtl = 7200;
        $item->expects($this->once())
            ->method('expiresAfter')
            ->with($customTtl);

        $client = new CacheableLlmClient($this->innerClient, $this->cache, $customTtl);
        $client->generate([new LlmMessage('user', 'Test')]);
    }

    public function testLoggerLogsCacheHit(): void
    {
        $response = new LlmClientResponse([], '{}');
        $message = new LlmMessage('user', 'Test');
        $cacheKey = md5(serialize([$message]).serialize([]));

        $this->cache->method('get')->willReturn(serialize($response));

        $this->logger->expects($this->once())
            ->method('info')
            ->with('LLM response fetched from cache', ['cache_key' => $cacheKey]);

        $client = new CacheableLlmClient($this->innerClient, $this->cache, 3600, $this->logger);
        $client->generate([$message]);
    }

    public function testLoggerLogsCacheMiss(): void
    {
        $item = $this->createMock(ItemInterface::class);
        $response = new LlmClientResponse([], '{}');
        $message = new LlmMessage('user', 'Test');
        $cacheKey = md5(serialize([$message]).serialize([]));

        $this->innerClient->method('generate')->willReturn($response);

        $this->cache->method('get')->willReturnCallback(function ($key, $callback) use ($item) {
            return $callback($item);
        });

        $this->logger->expects($this->once())
            ->method('info')
            ->with('LLM response generated by client', ['cache_key' => $cacheKey]);

        $client = new CacheableLlmClient($this->innerClient, $this->cache, 3600, $this->logger);
        $client->generate([$message]);
    }

    public function testWorksWithoutLogger(): void
    {
        $response = new LlmClientResponse([], '{}');

        $this->cache->method('get')->willReturn(serialize($response));

        $client = new CacheableLlmClient($this->innerClient, $this->cache, 3600, null);
        $result = $client->generate([new LlmMessage('user', 'Test')]);

        $this->assertSame('{}', $result->getExtraction());
    }

    public function testSerializationDeserializationOfResponse(): void
    {
        $item = $this->createMock(ItemInterface::class);
        $originalResponse = new LlmClientResponse(
            ['model' => 'test', 'usage' => ['tokens' => 100]],
            '{"title": "Test Article"}'
        );

        $this->innerClient->method('generate')->willReturn($originalResponse);

        $serializedResponse = null;
        $this->cache->method('get')->willReturnCallback(function ($key, $callback) use ($item, &$serializedResponse) {
            $serializedResponse = $callback($item);

            return $serializedResponse;
        });

        $client = new CacheableLlmClient($this->innerClient, $this->cache);
        $client->generate([new LlmMessage('user', 'Test')]);

        $this->assertIsString($serializedResponse);
    }

    public function testDifferentMessagesProduceDifferentCacheKeys(): void
    {
        $response = new LlmClientResponse([], '{}');
        $messages1 = [new LlmMessage('user', 'First message')];
        $messages2 = [new LlmMessage('user', 'Second message')];

        $key1 = md5(serialize($messages1).serialize([]));
        $key2 = md5(serialize($messages2).serialize([]));

        $this->assertNotEquals($key1, $key2);

        $this->cache->expects($this->exactly(2))
            ->method('get')
            ->willReturn(serialize($response));

        $client = new CacheableLlmClient($this->innerClient, $this->cache);
        $client->generate($messages1);
        $client->generate($messages2);
    }

    public function testDifferentOptionsProduceDifferentCacheKeys(): void
    {
        $response = new LlmClientResponse([], '{}');
        $messages = [new LlmMessage('user', 'Test')];
        $options1 = ['temperature' => 0.5];
        $options2 = ['temperature' => 0.7];

        $key1 = md5(serialize($messages).serialize($options1));
        $key2 = md5(serialize($messages).serialize($options2));

        $this->assertNotEquals($key1, $key2);

        $this->cache->expects($this->exactly(2))
            ->method('get')
            ->willReturn(serialize($response));

        // Client cannot be in setUp as tests use different TTL/logger configurations
        $client = new CacheableLlmClient($this->innerClient, $this->cache);
        $client->generate($messages, $options1);
        $client->generate($messages, $options2);
    }
}
