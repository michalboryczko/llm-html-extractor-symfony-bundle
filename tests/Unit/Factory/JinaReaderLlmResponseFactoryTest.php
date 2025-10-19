<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Unit\Factory;

use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientException;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientResponse;
use LlmHtmlExtractor\SymfonyBundle\Factory\JinaReaderLlmResponseFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\ResponseInterface;

class JinaReaderLlmResponseFactoryTest extends TestCase
{
    private JinaReaderLlmResponseFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new JinaReaderLlmResponseFactory();
    }

    public function testCreatesLlmClientResponseFromHttpResponse(): void
    {
        $responseData = [
            'choices' => [
                [
                    'message' => [
                        'content' => '{"title": "Test"}',
                    ],
                ],
            ],
            'usage' => ['total_tokens' => 100],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertInstanceOf(LlmClientResponse::class, $result);
    }

    public function testExtractsContentFromChoicesArray(): void
    {
        $responseData = [
            'choices' => [
                [
                    'message' => [
                        'content' => '{"title": "Article Title", "author": "John Doe"}',
                    ],
                ],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame('{"title": "Article Title", "author": "John Doe"}', $result->getExtraction());
    }

    public function testExtractsJsonFromMarkdownJsonCodeBlock(): void
    {
        $content = "Here is the extracted data:\n```json\n{\"title\": \"Test Article\"}\n```\nThat's all.";
        $responseData = [
            'choices' => [
                ['message' => ['content' => $content]],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame('{"title": "Test Article"}', $result->getExtraction());
    }

    public function testExtractsJsonFromGenericCodeBlock(): void
    {
        $content = "Here is the result:\n```\n{\"author\": \"Jane Smith\"}\n```";
        $responseData = [
            'choices' => [
                ['message' => ['content' => $content]],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame('{"author": "Jane Smith"}', $result->getExtraction());
    }

    public function testExtractsJsonFromPlainText(): void
    {
        $content = 'Some text before {"title": "Plain JSON", "count": 42} some text after';
        $responseData = [
            'choices' => [
                ['message' => ['content' => $content]],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame('{"title": "Plain JSON", "count": 42}', $result->getExtraction());
    }

    public function testHandlesResponseWithNoContent(): void
    {
        $responseData = [
            'choices' => [
                ['message' => ['content' => '']],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame('', $result->getExtraction());
    }

    public function testHandlesResponseWithMissingChoices(): void
    {
        $responseData = ['usage' => ['total_tokens' => 50]];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame('', $result->getExtraction());
    }

    public function testHandlesResponseWithMissingContent(): void
    {
        $responseData = [
            'choices' => [
                ['message' => []],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame('', $result->getExtraction());
    }

    public function testThrowsExceptionWhenHttpResponseToArrayFails(): void
    {
        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willThrowException(new \RuntimeException('HTTP error'));

        $this->expectException(LlmClientException::class);
        $this->expectExceptionMessage('JinaReader LLM response error: HTTP error');

        $this->factory->create($httpResponse);
    }

    public function testExtractsJsonArrayFromText(): void
    {
        $content = '[{"title": "First"}, {"title": "Second"}]';
        $responseData = [
            'choices' => [
                ['message' => ['content' => $content]],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame('[{"title": "First"}, {"title": "Second"}]', $result->getExtraction());
    }

    public function testExtractsJsonArrayFromCodeBlock(): void
    {
        $content = "```json\n[\n  {\"id\": 1},\n  {\"id\": 2}\n]\n```";
        $responseData = [
            'choices' => [
                ['message' => ['content' => $content]],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame("[\n  {\"id\": 1},\n  {\"id\": 2}\n]", $result->getExtraction());
    }

    public function testGenericCodeBlockWithNonJsonIsIgnored(): void
    {
        $content = "```\nThis is not JSON\n```\nBut this is: {\"valid\": \"json\"}";
        $responseData = [
            'choices' => [
                ['message' => ['content' => $content]],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        // Should skip the non-JSON code block and find the JSON in plain text
        $this->assertSame('{"valid": "json"}', $result->getExtraction());
    }

    public function testReturnsOriginalTextWhenNoJsonFound(): void
    {
        $content = 'This is just plain text without any JSON structure.';
        $responseData = [
            'choices' => [
                ['message' => ['content' => $content]],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame('This is just plain text without any JSON structure.', $result->getExtraction());
    }

    public function testTrimsWhitespaceFromExtractedJson(): void
    {
        $content = "```json\n  \n  {\"title\": \"Test\"}  \n  \n```";
        $responseData = [
            'choices' => [
                ['message' => ['content' => $content]],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame('{"title": "Test"}', $result->getExtraction());
    }

    public function testPreservesRawDataInResponse(): void
    {
        $responseData = [
            'choices' => [
                ['message' => ['content' => '{"title": "Test"}']],
            ],
            'usage' => ['total_tokens' => 123],
            'model' => 'jinaai/readerlm-v2',
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($responseData);

        $result = $this->factory->create($httpResponse);

        $this->assertSame($responseData, $result->getRaw());
    }
}
