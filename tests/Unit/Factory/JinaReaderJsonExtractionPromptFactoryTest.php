<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Unit\Factory;

use LlmHtmlExtractor\SymfonyBundle\Factory\JinaReaderJsonExtractionPromptFactory;
use LlmHtmlExtractor\SymfonyBundle\Factory\LlmExtractionJsonSchemaFactoryInterface;
use LlmHtmlExtractor\SymfonyBundle\Model\LlmExtractionJsonSchema;
use LlmHtmlExtractor\SymfonyBundle\Model\LlmExtractionJsonSchemaProperty;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class JinaReaderJsonExtractionPromptFactoryTest extends TestCase
{
    private LlmExtractionJsonSchemaFactoryInterface&MockObject $schemaFactory;
    private JinaReaderJsonExtractionPromptFactory $factory;

    protected function setUp(): void
    {
        $this->schemaFactory = $this->createMock(LlmExtractionJsonSchemaFactoryInterface::class);
        $this->factory = new JinaReaderJsonExtractionPromptFactory($this->schemaFactory);
    }

    public function testCreatesPromptWithSchema(): void
    {
        $className = 'App\DTO\TestArticle';
        $html = '<html><body><h1>Test</h1></body></html>';

        $schema = new LlmExtractionJsonSchema();
        $schema->addProperty(new LlmExtractionJsonSchemaProperty('title', 'string', 'Extract title'));

        $this->schemaFactory->expects($this->once())
            ->method('createJsonSchemaForClass')
            ->with($className)
            ->willReturn($schema);

        $result = $this->factory->create($html, $className);

        $this->assertIsString($result);
        $this->assertStringContainsString('Extract the specified information', $result);
    }

    public function testPromptIncludesQueryInstruction(): void
    {
        $className = 'App\DTO\TestArticle';
        $html = '<html><body>Content</body></html>';

        $schema = new LlmExtractionJsonSchema();
        $this->schemaFactory->method('createJsonSchemaForClass')->willReturn($schema);

        $result = $this->factory->create($html, $className);

        $this->assertStringContainsString('Extract the specified information from the HTML', $result);
        $this->assertStringContainsString('structured JSON format', $result);
    }

    public function testPromptIncludesCleanedHtml(): void
    {
        $className = 'App\DTO\TestArticle';
        $html = '<html><body><h1>Article Title</h1><p>Content here</p></body></html>';

        $schema = new LlmExtractionJsonSchema();
        $this->schemaFactory->method('createJsonSchemaForClass')->willReturn($schema);

        $result = $this->factory->create($html, $className);

        $this->assertStringContainsString('Article Title', $result);
        $this->assertStringContainsString('Content here', $result);
    }

    public function testPromptIncludesJsonSchema(): void
    {
        $className = 'App\DTO\TestArticle';
        $html = '<html><body>Test</body></html>';

        $schema = new LlmExtractionJsonSchema();
        $schema->addProperty(new LlmExtractionJsonSchemaProperty('title', 'string', 'Extract title'));
        $schema->addProperty(new LlmExtractionJsonSchemaProperty('author', 'string', 'Extract author'));

        $this->schemaFactory->method('createJsonSchemaForClass')->willReturn($schema);

        $result = $this->factory->create($html, $className);

        $this->assertStringContainsString('"title"', $result);
        $this->assertStringContainsString('"author"', $result);
        $this->assertStringContainsString('"type"', $result);
        $this->assertStringContainsString('"description"', $result);
    }

    public function testHtmlCleaningRemovesAllTagsCorrectly(): void
    {
        $className = 'App\DTO\TestArticle';

        $html = '
            <html>
            <head>
                <meta charset="UTF-8">
                <link rel="stylesheet" href="style.css">
                <script>console.log("test");</script>
                <style>body { color: red; }</style>
            </head>
            <body>
                <!-- This is a comment -->
                <h1>Title</h1>
                <svg><circle cx="50" cy="50" r="40"/></svg>
                <img src="data:image/png;base64,iVBORw0KGgoAAAANS" alt="test">
            </body>
            </html>
        ';

        $schema = new LlmExtractionJsonSchema();
        $this->schemaFactory->method('createJsonSchemaForClass')->willReturn($schema);

        $result = $this->factory->create($html, $className);

        // Should contain the main content
        $this->assertStringContainsString('Title', $result);

        // Should NOT contain removed elements
        $this->assertStringNotContainsString('console.log', $result);
        $this->assertStringNotContainsString('color: red', $result);
        $this->assertStringNotContainsString('charset', $result);
        $this->assertStringNotContainsString('This is a comment', $result);
        $this->assertStringNotContainsString('stylesheet', $result);

        // SVG should be replaced with placeholder
        $this->assertStringContainsString('this is a placeholder', $result);

        // Base64 images should be replaced
        $this->assertStringNotContainsString('base64', $result);
        $this->assertStringContainsString('src="#"', $result);
    }
}
