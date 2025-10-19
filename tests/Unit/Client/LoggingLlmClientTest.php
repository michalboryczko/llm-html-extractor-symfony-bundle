<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Unit\Client;

use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientInterface;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientResponse;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmMessage;
use LlmHtmlExtractor\SymfonyBundle\Client\LoggingLlmClient;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class LoggingLlmClientTest extends TestCase
{
    private LlmClientInterface&MockObject $innerClient;
    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->innerClient = $this->createMock(LlmClientInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function testLogsRequestAndResponseWithCorrectData(): void
    {
        $rawData = ['model' => 'jinaai/readerlm-v2', 'usage' => ['tokens' => 100]];
        $response = new LlmClientResponse($rawData, '{"result": "test"}');

        $messages = [
            new LlmMessage('system', 'You are helpful'),
            new LlmMessage('user', 'Extract data'),
        ];
        $options = ['temperature' => 0.7];

        $this->innerClient->expects($this->once())
            ->method('generate')
            ->with($messages, $options)
            ->willReturn($response);

        $this->logger->expects($this->exactly(2))
            ->method('info');

        $this->logger->expects($this->exactly(2))
            ->method('debug')
            ->willReturnCallback(function ($msg, $context) use ($options, $rawData) {
                if ('LLM request started' === $msg) {
                    $this->assertArrayHasKey('messages', $context);
                    $this->assertCount(2, $context['messages']);
                    $this->assertSame('system', $context['messages'][0]['role']);
                    $this->assertSame('You are helpful', $context['messages'][0]['content']);
                    $this->assertSame($options, $context['options']);
                } elseif ('LLM Response: generated successfully' === $msg) {
                    $this->assertSame($rawData, $context);
                }

                return null;
            });

        $client = new LoggingLlmClient($this->innerClient, $this->logger);
        $result = $client->generate($messages, $options);

        $this->assertSame($response, $result);
    }

    public function testReturnsResponseFromInnerClientWithoutModification(): void
    {
        $expectedResponse = new LlmClientResponse(
            ['model' => 'test', 'usage' => ['tokens' => 100]],
            '{"title": "Test"}'
        );

        $this->innerClient->expects($this->once())
            ->method('generate')
            ->willReturn($expectedResponse);

        $client = new LoggingLlmClient($this->innerClient, $this->logger);
        $result = $client->generate([new LlmMessage('user', 'Test')]);

        $this->assertSame($expectedResponse, $result);
        $this->assertSame('{"title": "Test"}', $result->getExtraction());
        $this->assertArrayHasKey('model', $result->getRaw());
    }
}
