<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Unit\Model;

use LlmHtmlExtractor\SymfonyBundle\Model\LlmExtractionJsonSchema;
use LlmHtmlExtractor\SymfonyBundle\Model\LlmExtractionJsonSchemaProperty;
use PHPUnit\Framework\TestCase;

class LlmExtractionJsonSchemaTest extends TestCase
{
    public function testToArrayWithMultipleProperties(): void
    {
        $schema = new LlmExtractionJsonSchema();

        $properties = [
            new LlmExtractionJsonSchemaProperty('title', 'string', 'The article title'),
            new LlmExtractionJsonSchemaProperty('author', 'string', 'The author name'),
            new LlmExtractionJsonSchemaProperty('views', 'integer', 'Number of views'),
        ];

        foreach ($properties as $property) {
            $schema->addProperty($property);
        }

        $result = $schema->toArray();

        $this->assertSame([
            'type' => 'object',
            'properties' => [
                'title' => [
                    'type' => 'string',
                    'description' => 'The article title',
                ],
                'author' => [
                    'type' => 'string',
                    'description' => 'The author name',
                ],
                'views' => [
                    'type' => 'integer',
                    'description' => 'Number of views',
                ],
            ],
        ], $result);
    }

    public function testEmptySchemaReturnsMinimalStructure(): void
    {
        $schema = new LlmExtractionJsonSchema();
        $result = $schema->toArray();

        $this->assertSame([
            'type' => 'object',
            'properties' => [],
        ], $result);
    }
}
