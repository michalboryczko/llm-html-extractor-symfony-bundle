<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Unit\Client;

use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientResponse;
use PHPUnit\Framework\TestCase;

class LlmClientResponseTest extends TestCase
{
    public function testResponseCreationWithRawResponseAndExtraction(): void
    {
        $raw = ['model' => 'jinaai/readerlm-v2', 'choices' => []];
        $extraction = '{"title": "Test"}';

        $response = new LlmClientResponse($raw, $extraction);

        $this->assertSame($raw, $response->getRaw());
        $this->assertSame($extraction, $response->getExtraction());
    }

    public function testGetRawReturnsCorrectArray(): void
    {
        $raw = [
            'model' => 'test-model',
            'choices' => [
                ['message' => ['content' => 'test']],
            ],
            'usage' => ['tokens' => 100],
        ];

        $response = new LlmClientResponse($raw, '{}');

        $this->assertSame($raw, $response->getRaw());
        $this->assertIsArray($response->getRaw());
        $this->assertArrayHasKey('model', $response->getRaw());
        $this->assertArrayHasKey('choices', $response->getRaw());
    }

    public function testGetExtractionReturnsCorrectString(): void
    {
        $extraction = '{"title": "Test Article", "author": "John Doe"}';
        $response = new LlmClientResponse([], $extraction);

        $this->assertSame($extraction, $response->getExtraction());
        $this->assertIsString($response->getExtraction());
    }

    public function testGetExtractionAsArrayWithValidJson(): void
    {
        $extraction = '{"title": "Test", "count": 42}';
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertSame('Test', $result['title']);
        $this->assertSame(42, $result['count']);
    }

    public function testGetExtractionAsArrayWithJsonInMarkdownCodeFences(): void
    {
        $extraction = "```json\n{\"title\": \"Test\", \"value\": 123}\n```";
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertSame('Test', $result['title']);
        $this->assertSame(123, $result['value']);
    }

    public function testGetExtractionAsArrayWithJsonInPlainCodeFences(): void
    {
        $extraction = "```\n{\"key\": \"value\"}\n```";
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertSame('value', $result['key']);
    }

    public function testGetExtractionAsArrayWithInvalidJsonReturnsFalse(): void
    {
        $extraction = '{invalid json}';
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertFalse($result);
    }

    public function testGetExtractionAsArrayWithUtf8BomRemoval(): void
    {
        $extraction = "\xEF\xBB\xBF".'{"title": "Test"}';
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertSame('Test', $result['title']);
    }

    public function testGetExtractionAsArrayWithWrappedJson(): void
    {
        $extraction = 'Here is the extracted data: {"title": "Article", "author": "Jane"} - end of data';
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertSame('Article', $result['title']);
        $this->assertSame('Jane', $result['author']);
    }

    public function testGetExtractionAsArrayWithNullExtraction(): void
    {
        $response = new LlmClientResponse([], '');

        $result = $response->getExtractionAsArray();

        $this->assertFalse($result);
    }

    public function testGetExtractionAsArrayWithEmptyExtraction(): void
    {
        $response = new LlmClientResponse([], '');

        $result = $response->getExtractionAsArray();

        $this->assertFalse($result);
    }

    public function testGetExtractionAsArrayWithWhitespaceOnly(): void
    {
        $response = new LlmClientResponse([], '   ');

        $result = $response->getExtractionAsArray();

        $this->assertFalse($result);
    }

    public function testGetExtractionAsArrayWithNestedJson(): void
    {
        $extraction = '{"user": {"name": "John", "age": 30}, "items": [1, 2, 3]}';
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertArrayHasKey('user', $result);
        $this->assertArrayHasKey('items', $result);
        $this->assertSame('John', $result['user']['name']);
        $this->assertSame(30, $result['user']['age']);
        $this->assertSame([1, 2, 3], $result['items']);
    }

    public function testGetExtractionAsArrayWithLeadingTrailingWhitespace(): void
    {
        $extraction = "  \n  {\"title\": \"Test\"}  \n  ";
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertSame('Test', $result['title']);
    }

    public function testGetExtractionAsArrayWithUnicodeCharacters(): void
    {
        $extraction = '{"title": "世界", "emoji": "🌍"}';
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertSame('世界', $result['title']);
        $this->assertSame('🌍', $result['emoji']);
    }

    public function testGetExtractionAsArrayWithEscapedCharacters(): void
    {
        $extraction = '{"text": "Line 1\\nLine 2\\tTabbed", "quote": "He said \\"Hello\\""}';
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertStringContainsString("\n", $result['text']);
        $this->assertStringContainsString("\t", $result['text']);
        $this->assertStringContainsString('"', $result['quote']);
    }

    public function testGetExtractionAsArrayWithEmptyObject(): void
    {
        $extraction = '{}';
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    public function testGetExtractionAsArrayWithMarkdownAndExtraText(): void
    {
        $extraction = "Here's the result:\n```json\n{\"status\": \"success\"}\n```\nThat's all!";
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertSame('success', $result['status']);
    }

    public function testReadonlyProperties(): void
    {
        $response = new LlmClientResponse(['test' => 'data'], '{"test": true}');

        $reflection = new \ReflectionClass($response);
        $this->assertTrue($reflection->getProperty('rawResponse')->isReadOnly());
        $this->assertTrue($reflection->getProperty('extraction')->isReadOnly());
    }

    public function testGetExtractionAsArrayWithBooleanAndNullValues(): void
    {
        $extraction = '{"active": true, "disabled": false, "value": null}';
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertTrue($result['active']);
        $this->assertFalse($result['disabled']);
        $this->assertNull($result['value']);
    }

    public function testGetExtractionAsArrayWithNumericValues(): void
    {
        $extraction = '{"integer": 42, "float": 3.14, "negative": -10, "scientific": 1.5e3}';
        $response = new LlmClientResponse([], $extraction);

        $result = $response->getExtractionAsArray();

        $this->assertIsArray($result);
        $this->assertSame(42, $result['integer']);
        $this->assertSame(3.14, $result['float']);
        $this->assertSame(-10, $result['negative']);
        $this->assertSame(1500.0, $result['scientific']);
    }
}
