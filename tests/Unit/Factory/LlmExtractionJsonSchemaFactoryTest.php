<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Unit\Factory;

use LlmHtmlExtractor\SymfonyBundle\Attribute\AsLlmExtractableProperty;
use LlmHtmlExtractor\SymfonyBundle\Factory\LlmExtractionJsonSchemaFactory;
use LlmHtmlExtractor\SymfonyBundle\Model\LlmExtractionJsonSchema;
use LlmHtmlExtractor\SymfonyBundle\Util\AttributePropertyReaderInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyTypeExtractorInterface;
use Symfony\Component\TypeInfo\Type\BuiltinType as Type;
use Symfony\Component\TypeInfo\TypeIdentifier;

class LlmExtractionJsonSchemaFactoryTest extends TestCase
{
    private PropertyTypeExtractorInterface&MockObject $propertyTypeExtractor;
    private AttributePropertyReaderInterface&MockObject $attributePropertyReader;
    private LlmExtractionJsonSchemaFactory $factory;

    protected function setUp(): void
    {
        $this->propertyTypeExtractor = $this->createMock(ReflectionExtractor::class);
        $this->attributePropertyReader = $this->createMock(AttributePropertyReaderInterface::class);
        $this->factory = new LlmExtractionJsonSchemaFactory(
            $this->propertyTypeExtractor,
            $this->attributePropertyReader
        );
    }

    public function testCreatesSchemaForClassWithLlmExtractablePropertyAttributes(): void
    {
        $className = 'App\DTO\TestArticle';

        $titleAttr = new AsLlmExtractableProperty('Extract the article title');
        $authorAttr = new AsLlmExtractableProperty('Extract the author name');

        $this->attributePropertyReader->expects($this->once())
            ->method('getAllPropertiesWithAttribute')
            ->with($className, AsLlmExtractableProperty::class)
            ->willReturn([
                'title' => [$titleAttr],
                'author' => [$authorAttr],
            ]);

        $this->propertyTypeExtractor->expects($this->exactly(2))
            ->method('getType')
            ->willReturnCallback(function ($class, $property) {
                return new Type(TypeIdentifier::STRING);
            });

        $schema = $this->factory->createJsonSchemaForClass($className);

        $this->assertInstanceOf(LlmExtractionJsonSchema::class, $schema);

        $result = $schema->toArray();
        $this->assertArrayHasKey('title', $result['properties']);
        $this->assertArrayHasKey('author', $result['properties']);
        $this->assertSame('string', $result['properties']['title']['type']);
        $this->assertSame('Extract the article title', $result['properties']['title']['description']);
        $this->assertSame('string', $result['properties']['author']['type']);
        $this->assertSame('Extract the author name', $result['properties']['author']['description']);
    }

    public function testExtractsPropertyNamesCorrectly(): void
    {
        $className = 'App\DTO\TestArticle';

        $this->attributePropertyReader->expects($this->once())
            ->method('getAllPropertiesWithAttribute')
            ->willReturn([
                'title' => [new AsLlmExtractableProperty('Title')],
                'content' => [new AsLlmExtractableProperty('Content')],
                'publishedAt' => [new AsLlmExtractableProperty('Date')],
            ]);

        $this->propertyTypeExtractor->method('getType')
            ->willReturn(new Type(TypeIdentifier::STRING));

        $schema = $this->factory->createJsonSchemaForClass($className);
        $result = $schema->toArray();

        $this->assertCount(3, $result['properties']);
        $this->assertArrayHasKey('title', $result['properties']);
        $this->assertArrayHasKey('content', $result['properties']);
        $this->assertArrayHasKey('publishedAt', $result['properties']);
    }

    public function testExtractsPropertyTypesCorrectly(): void
    {
        $className = 'App\DTO\TestArticle';

        $this->attributePropertyReader->expects($this->once())
            ->method('getAllPropertiesWithAttribute')
            ->willReturn([
                'title' => [new AsLlmExtractableProperty('Title')],
                'views' => [new AsLlmExtractableProperty('Views')],
            ]);

        $this->propertyTypeExtractor->expects($this->exactly(2))
            ->method('getType')
            ->willReturnCallback(function ($class, $property) {
                if ('title' === $property) {
                    return new Type(TypeIdentifier::STRING);
                }

                return new Type(TypeIdentifier::INT);
            });

        $schema = $this->factory->createJsonSchemaForClass($className);
        $result = $schema->toArray();

        $this->assertSame('string', $result['properties']['title']['type']);
        $this->assertSame('int', $result['properties']['views']['type']);
    }

    public function testExtractsPropertyDescriptionsFromAttributes(): void
    {
        $className = 'App\DTO\TestArticle';

        $this->attributePropertyReader->expects($this->once())
            ->method('getAllPropertiesWithAttribute')
            ->willReturn([
                'title' => [new AsLlmExtractableProperty('Extract the article title from the HTML')],
                'author' => [new AsLlmExtractableProperty('Extract the author name, look for by-line or author meta tag')],
            ]);

        $this->propertyTypeExtractor->method('getType')
            ->willReturn(new Type(TypeIdentifier::STRING));

        $schema = $this->factory->createJsonSchemaForClass($className);
        $result = $schema->toArray();

        $this->assertSame(
            'Extract the article title from the HTML',
            $result['properties']['title']['description']
        );
        $this->assertSame(
            'Extract the author name, look for by-line or author meta tag',
            $result['properties']['author']['description']
        );
    }

    public function testHandlesClassWithNoExtractableProperties(): void
    {
        $className = 'App\DTO\EmptyDTO';

        $this->attributePropertyReader->expects($this->once())
            ->method('getAllPropertiesWithAttribute')
            ->willReturn([]);

        $this->propertyTypeExtractor->expects($this->never())
            ->method('getType');

        $schema = $this->factory->createJsonSchemaForClass($className);
        $result = $schema->toArray();

        $this->assertSame(['type' => 'object', 'properties' => []], $result);
    }

    public function testHandlesMixedTypes(): void
    {
        $className = 'App\DTO\MixedTypesDTO';

        $this->attributePropertyReader->expects($this->once())
            ->method('getAllPropertiesWithAttribute')
            ->willReturn([
                'name' => [new AsLlmExtractableProperty('Name')],
                'count' => [new AsLlmExtractableProperty('Count')],
                'price' => [new AsLlmExtractableProperty('Price')],
                'active' => [new AsLlmExtractableProperty('Active')],
                'tags' => [new AsLlmExtractableProperty('Tags')],
            ]);

        $this->propertyTypeExtractor->expects($this->exactly(5))
            ->method('getType')
            ->willReturnCallback(function ($class, $property) {
                return match ($property) {
                    'name' => new Type(TypeIdentifier::STRING),
                    'count' => new Type(TypeIdentifier::INT),
                    'price' => new Type(TypeIdentifier::FLOAT),
                    'active' => new Type(TypeIdentifier::BOOL),
                    'tags' => new Type(TypeIdentifier::ARRAY),
                    default => new Type(TypeIdentifier::STRING),
                };
            });

        $schema = $this->factory->createJsonSchemaForClass($className);
        $result = $schema->toArray();

        $this->assertSame('string', $result['properties']['name']['type']);
        $this->assertSame('int', $result['properties']['count']['type']);
        $this->assertSame('float', $result['properties']['price']['type']);
        $this->assertSame('bool', $result['properties']['active']['type']);
        $this->assertSame('array', $result['properties']['tags']['type']);
    }

    public function testHandlesPromotedConstructorProperties(): void
    {
        $className = 'App\DTO\PromotedPropertiesDTO';

        $this->attributePropertyReader->expects($this->once())
            ->method('getAllPropertiesWithAttribute')
            ->willReturn([
                'title' => [new AsLlmExtractableProperty('Title')],
                'content' => [new AsLlmExtractableProperty('Content')],
            ]);

        $this->propertyTypeExtractor->method('getType')
            ->willReturn(new Type(TypeIdentifier::STRING));

        $schema = $this->factory->createJsonSchemaForClass($className);
        $result = $schema->toArray();

        $this->assertCount(2, $result['properties']);
        $this->assertArrayHasKey('title', $result['properties']);
        $this->assertArrayHasKey('content', $result['properties']);
    }

    public function testIntegrationWithPropertyTypeExtractor(): void
    {
        $className = 'App\DTO\TestArticle';

        $this->attributePropertyReader->expects($this->once())
            ->method('getAllPropertiesWithAttribute')
            ->willReturn([
                'title' => [new AsLlmExtractableProperty('Title')],
            ]);

        // Verify PropertyTypeExtractor is called with correct arguments
        $this->propertyTypeExtractor->expects($this->once())
            ->method('getType')
            ->with($className, 'title')
            ->willReturn(new Type(TypeIdentifier::STRING));

        $schema = $this->factory->createJsonSchemaForClass($className);
        $result = $schema->toArray();

        $this->assertSame('string', $result['properties']['title']['type']);
    }

    public function testIntegrationWithAttributePropertyReader(): void
    {
        $className = 'App\DTO\TestArticle';

        // Verify AttributePropertyReader is called with correct arguments
        $this->attributePropertyReader->expects($this->once())
            ->method('getAllPropertiesWithAttribute')
            ->with($className, AsLlmExtractableProperty::class)
            ->willReturn([
                'title' => [new AsLlmExtractableProperty('Title')],
            ]);

        $this->propertyTypeExtractor->method('getType')
            ->willReturn(new Type(TypeIdentifier::STRING));

        $schema = $this->factory->createJsonSchemaForClass($className);

        $this->assertInstanceOf(LlmExtractionJsonSchema::class, $schema);
    }

    public function testThrowsExceptionWhenMultipleAttributesOnSameProperty(): void
    {
        $className = 'App\DTO\InvalidDTO';

        $this->attributePropertyReader->expects($this->once())
            ->method('getAllPropertiesWithAttribute')
            ->willReturn([
                'title' => [
                    new AsLlmExtractableProperty('First instruction'),
                    new AsLlmExtractableProperty('Second instruction'),
                ],
            ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Multiple AsLlmExtractableProperty attributes found on property title');

        $this->factory->createJsonSchemaForClass($className);
    }
}
