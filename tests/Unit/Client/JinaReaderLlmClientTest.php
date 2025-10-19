<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Unit\Client;

use LlmHtmlExtractor\SymfonyBundle\Client\JinaReaderLlmClient;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientException;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientResponseInterface;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmMessage;
use LlmHtmlExtractor\SymfonyBundle\Factory\LlmResponseFactoryInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class JinaReaderLlmClientTest extends TestCase
{
    private HttpClientInterface&MockObject $httpClient;
    private LlmResponseFactoryInterface&MockObject $responseFactory;

    protected function setUp(): void
    {
        $this->httpClient = $this->createMock(HttpClientInterface::class);
        $this->responseFactory = $this->createMock(LlmResponseFactoryInterface::class);
    }

    /**
     * @dataProvider validModelProvider
     */
    public function testClientConstructionWithValidModel(string $model): void
    {
        $client = new JinaReaderLlmClient($this->httpClient, $this->responseFactory, $model);

        $this->assertNotNull($client);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validModelProvider(): array
    {
        return [
            'readerlm-v2' => ['jinaai/readerlm-v2'],
            'readerlm-v1.5' => ['jinaai/readerlm-v1.5'],
        ];
    }

    /**
     * @dataProvider invalidModelProvider
     */
    public function testClientConstructionWithInvalidModelThrowsException(string $invalidModel): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Model .* is not supported/');

        new JinaReaderLlmClient($this->httpClient, $this->responseFactory, $invalidModel);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidModelProvider(): array
    {
        return [
            'gpt-4' => ['gpt-4'],
            'claude' => ['claude-3'],
            'invalid-model' => ['invalid/model'],
            'empty' => [''],
        ];
    }

    public function testGenerateWithSingleMessage(): void
    {
        $httpResponse = $this->createMock(ResponseInterface::class);
        $llmResponse = $this->createMock(LlmClientResponseInterface::class);
        $message = new LlmMessage('user', 'Test prompt');

        $this->httpClient->expects($this->once())
            ->method('request')
            ->with(
                'POST',
                'openai/v1/chat/completions',
                $this->callback(function ($options) {
                    $this->assertArrayHasKey('json', $options);
                    $this->assertSame('jinaai/readerlm-v2', $options['json']['model']);
                    $this->assertCount(1, $options['json']['messages']);
                    $this->assertSame('user', $options['json']['messages'][0]['role']);
                    $this->assertSame('Test prompt', $options['json']['messages'][0]['content']);

                    return true;
                })
            )
            ->willReturn($httpResponse);

        $this->responseFactory->expects($this->once())
            ->method('create')
            ->with($httpResponse)
            ->willReturn($llmResponse);

        // Client cannot be in setUp as tests use different constructor parameters
        $client = new JinaReaderLlmClient($this->httpClient, $this->responseFactory);
        $result = $client->generate([$message]);

        $this->assertSame($llmResponse, $result);
    }

    public function testGenerateWithMultipleMessages(): void
    {
        $httpResponse = $this->createMock(ResponseInterface::class);
        $llmResponse = $this->createMock(LlmClientResponseInterface::class);

        $messages = [
            new LlmMessage('system', 'You are a helpful assistant'),
            new LlmMessage('user', 'Extract data'),
            new LlmMessage('assistant', 'Sure, I can help'),
        ];

        $this->httpClient->expects($this->once())
            ->method('request')
            ->with(
                'POST',
                'openai/v1/chat/completions',
                $this->callback(function ($options) {
                    $this->assertCount(3, $options['json']['messages']);
                    $this->assertSame('system', $options['json']['messages'][0]['role']);
                    $this->assertSame('user', $options['json']['messages'][1]['role']);
                    $this->assertSame('assistant', $options['json']['messages'][2]['role']);

                    return true;
                })
            )
            ->willReturn($httpResponse);

        $this->responseFactory->expects($this->once())
            ->method('create')
            ->willReturn($llmResponse);

        $client = new JinaReaderLlmClient($this->httpClient, $this->responseFactory);
        $result = $client->generate($messages);

        $this->assertSame($llmResponse, $result);
    }

    public function testGenerateWithEmptyMessagesArrayThrowsException(): void
    {
        $client = new JinaReaderLlmClient($this->httpClient, $this->responseFactory);

        $this->expectException(LlmClientException::class);
        $this->expectExceptionMessage('Messages array cannot be empty');

        $client->generate([]);
    }

    public function testGenerateCallsHttpClientWithCorrectPayload(): void
    {
        $httpResponse = $this->createMock(ResponseInterface::class);
        $llmResponse = $this->createMock(LlmClientResponseInterface::class);
        $message = new LlmMessage('user', 'Extract this data');

        $this->httpClient->expects($this->once())
            ->method('request')
            ->with(
                'POST',
                'openai/v1/chat/completions',
                $this->callback(function ($options) {
                    $this->assertArrayHasKey('json', $options);
                    $json = $options['json'];
                    $this->assertArrayHasKey('model', $json);
                    $this->assertArrayHasKey('messages', $json);
                    $this->assertArrayHasKey('temperature', $json);
                    $this->assertArrayHasKey('max_tokens', $json);

                    return true;
                })
            )
            ->willReturn($httpResponse);

        $this->responseFactory->expects($this->once())
            ->method('create')
            ->willReturn($llmResponse);

        $client = new JinaReaderLlmClient($this->httpClient, $this->responseFactory);
        $client->generate([$message]);
    }

    public function testGenerateCallsResponseFactory(): void
    {
        $httpResponse = $this->createMock(ResponseInterface::class);
        $llmResponse = $this->createMock(LlmClientResponseInterface::class);
        $message = new LlmMessage('user', 'Test');

        $this->httpClient->method('request')->willReturn($httpResponse);

        $this->responseFactory->expects($this->once())
            ->method('create')
            ->with($this->identicalTo($httpResponse))
            ->willReturn($llmResponse);

        $client = new JinaReaderLlmClient($this->httpClient, $this->responseFactory);
        $client->generate([$message]);
    }

    public function testDefaultTemperatureAndMaxTokensAreUsed(): void
    {
        $httpResponse = $this->createMock(ResponseInterface::class);
        $llmResponse = $this->createMock(LlmClientResponseInterface::class);
        $message = new LlmMessage('user', 'Test');

        $this->httpClient->expects($this->once())
            ->method('request')
            ->with(
                'POST',
                'openai/v1/chat/completions',
                $this->callback(function ($options) {
                    $this->assertSame(0.0, $options['json']['temperature']);
                    $this->assertSame(64000, $options['json']['max_tokens']);

                    return true;
                })
            )
            ->willReturn($httpResponse);

        $this->responseFactory->method('create')->willReturn($llmResponse);

        $client = new JinaReaderLlmClient($this->httpClient, $this->responseFactory);
        $client->generate([$message]);
    }

    public function testOptionsOverrideDefaults(): void
    {
        $httpResponse = $this->createMock(ResponseInterface::class);
        $llmResponse = $this->createMock(LlmClientResponseInterface::class);
        $message = new LlmMessage('user', 'Test');

        $this->httpClient->expects($this->once())
            ->method('request')
            ->with(
                'POST',
                'openai/v1/chat/completions',
                $this->callback(function ($options) {
                    $this->assertSame(0.9, $options['json']['temperature']);
                    $this->assertSame(500, $options['json']['max_tokens']);

                    return true;
                })
            )
            ->willReturn($httpResponse);

        $this->responseFactory->method('create')->willReturn($llmResponse);

        $client = new JinaReaderLlmClient(
            $this->httpClient,
            $this->responseFactory,
            'jinaai/readerlm-v2',
            0.3,
            5000
        );

        $client->generate([$message], [
            'temperature' => 0.9,
            'max_tokens' => 500,
        ]);
    }
}
