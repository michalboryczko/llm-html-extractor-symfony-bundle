<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Unit\Extractor;

use LlmHtmlExtractor\SymfonyBundle\Attribute\AsLlmExtractableProperty;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientInterface;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientResponse;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmMessage;
use LlmHtmlExtractor\SymfonyBundle\Extractor\LlmExtractor;
use LlmHtmlExtractor\SymfonyBundle\Factory\LlmExtractionPromptFactoryInterface;
use LlmHtmlExtractor\SymfonyBundle\Util\AttributePropertyReaderInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class LlmExtractorTest extends TestCase
{
    private LlmClientInterface&MockObject $client;
    private LlmExtractionPromptFactoryInterface&MockObject $promptFactory;
    private AttributePropertyReaderInterface&MockObject $attributePropertyReader;
    private LlmExtractor $extractor;

    protected function setUp(): void
    {
        $this->client = $this->createMock(LlmClientInterface::class);
        $this->promptFactory = $this->createMock(LlmExtractionPromptFactoryInterface::class);
        $this->attributePropertyReader = $this->createMock(AttributePropertyReaderInterface::class);
        $this->extractor = new LlmExtractor(
            $this->client,
            $this->promptFactory,
            $this->attributePropertyReader
        );
    }

    public function testSupportsReturnsTrueForPropertiesWithAttribute(): void
    {
        $class = 'App\DTO\TestArticle';
        $property = 'title';

        $this->attributePropertyReader->expects($this->once())
            ->method('hasPropertyAttribute')
            ->with($class, $property, AsLlmExtractableProperty::class)
            ->willReturn(true);

        $this->assertTrue($this->extractor->supports($class, $property));
    }

    public function testSupportsReturnsFalseForPropertiesWithoutAttribute(): void
    {
        $class = 'App\DTO\TestArticle';
        $property = 'someOtherProperty';

        $this->attributePropertyReader->expects($this->once())
            ->method('hasPropertyAttribute')
            ->with($class, $property, AsLlmExtractableProperty::class)
            ->willReturn(false);

        $this->assertFalse($this->extractor->supports($class, $property));
    }

    public function testExtractFullHappyPath(): void
    {
        $html = '<html><body><h1>Test Article</h1></body></html>';
        $class = 'App\DTO\TestArticle';
        $property = 'title';
        $context = ['schema_class' => $class, 'property' => $property];

        $prompt = 'Extract the following data from HTML...';
        $this->promptFactory->expects($this->once())
            ->method('create')
            ->with($html, $class)
            ->willReturn($prompt);

        $responseData = ['model' => 'jinaai/readerlm-v2', 'usage' => ['tokens' => 100]];
        $extractionJson = '{"title": "Test Article", "author": "John Doe"}';
        $response = new LlmClientResponse($responseData, $extractionJson);

        $this->client->expects($this->once())
            ->method('generate')
            ->with(
                $this->callback(function ($messages) use ($prompt) {
                    return 1 === count($messages)
                        && $messages[0] instanceof LlmMessage
                        && 'user' === $messages[0]->role
                        && $messages[0]->content === $prompt;
                }),
                ['max_tokens' => 64000, 'temperature' => 0.0]
            )
            ->willReturn($response);

        $result = $this->extractor->extract($html, $context);

        $this->assertSame('Test Article', $result);
    }

    public function testExtractUsesCustomMaxTokensFromContext(): void
    {
        $html = '<html><body>Content</body></html>';
        $class = 'App\DTO\TestArticle';
        $property = 'content';
        $context = [
            'schema_class' => $class,
            'property' => $property,
            'max_tokens' => 8000,
            'temperature' => 0.5,
        ];

        $this->promptFactory->method('create')->willReturn('Prompt');

        $responseData = ['model' => 'test'];
        $extractionJson = '{"content": "Test Content"}';
        $response = new LlmClientResponse($responseData, $extractionJson);

        $this->client->expects($this->once())
            ->method('generate')
            ->with(
                $this->anything(),
                ['max_tokens' => 8000, 'temperature' => 0.5]
            )
            ->willReturn($response);

        $this->extractor->extract($html, $context);
    }

    public function testExtractThrowsExceptionOnInvalidJsonResponse(): void
    {
        $html = '<html><body>Test</body></html>';
        $class = 'App\DTO\TestArticle';
        $property = 'title';
        $context = ['schema_class' => $class, 'property' => $property];

        $this->promptFactory->method('create')->willReturn('Prompt');

        $responseData = ['model' => 'test'];
        $invalidJson = 'This is not valid JSON';
        $response = new LlmClientResponse($responseData, $invalidJson);

        $this->client->method('generate')->willReturn($response);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to decode JSON from LLM response');

        $this->extractor->extract($html, $context);
    }

    public function testExtractReturnsNullIfPropertyNotInResponse(): void
    {
        $html = '<html><body>Test</body></html>';
        $class = 'App\DTO\TestArticle';
        $property = 'missingProperty';
        $context = ['schema_class' => $class, 'property' => $property];

        $this->promptFactory->method('create')->willReturn('Prompt');

        $responseData = ['model' => 'test'];
        $extractionJson = '{"title": "Test", "author": "John"}';
        $response = new LlmClientResponse($responseData, $extractionJson);

        $this->client->method('generate')->willReturn($response);

        $result = $this->extractor->extract($html, $context);

        $this->assertNull($result);
    }

    public function testExtractThrowsExceptionWhenSchemaClassNotProvided(): void
    {
        $html = '<html><body>Test</body></html>';
        $context = ['property' => 'title'];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('For LlmExtractor you must provide schema_class in context');

        $this->extractor->extract($html, $context);
    }

    public function testExtractThrowsExceptionWhenPropertyNotProvided(): void
    {
        $html = '<html><body>Test</body></html>';
        $context = ['schema_class' => 'App\DTO\TestArticle'];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('For LlmExtractor you must provide property in context');

        $this->extractor->extract($html, $context);
    }

    public function testExtractThrowsExceptionWhenSchemaClassIsEmpty(): void
    {
        $html = '<html><body>Test</body></html>';
        $context = ['schema_class' => '', 'property' => 'title'];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('For LlmExtractor you must provide schema_class in context');

        $this->extractor->extract($html, $context);
    }

    public function testExtractThrowsExceptionWhenPropertyIsEmpty(): void
    {
        $html = '<html><body>Test</body></html>';
        $context = ['schema_class' => 'App\DTO\TestArticle', 'property' => ''];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('For LlmExtractor you must provide property in context');

        $this->extractor->extract($html, $context);
    }
}
