<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Unit\Extractor;

use LlmHtmlExtractor\SymfonyBundle\Exception\ExtractionException;
use LlmHtmlExtractor\SymfonyBundle\Extractor\ExtractionHandler;
use LlmHtmlExtractor\SymfonyBundle\Extractor\FromHtmlExtractorInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyInfo\PropertyInfoExtractorInterface;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

class ExtractionHandlerTest extends TestCase
{
    private DenormalizerInterface&MockObject $denormalizer;
    private PropertyInfoExtractorInterface&MockObject $propertyInfoExtractor;
    private ExtractionHandler $handler;

    protected function setUp(): void
    {
        $this->denormalizer = $this->createMock(DenormalizerInterface::class);
        $this->propertyInfoExtractor = $this->createMock(PropertyInfoExtractorInterface::class);
    }

    public function testHandleExtractsAllPropertiesFromHtml(): void
    {
        $class = 'App\DTO\TestArticle';
        $html = '<html><body><h1>Test</h1></body></html>';

        $this->propertyInfoExtractor->expects($this->once())
            ->method('getProperties')
            ->with($class)
            ->willReturn(['title', 'author', 'content']);

        $extractor = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor->method('supports')->willReturn(true);
        $extractor->method('extract')
            ->willReturnCallback(function ($html, $context) {
                return match ($context['property']) {
                    'title' => 'Test Title',
                    'author' => 'John Doe',
                    'content' => 'Test Content',
                    default => null,
                };
            });

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$extractor]
        );

        $expectedObject = new \stdClass();
        $this->denormalizer->expects($this->once())
            ->method('denormalize')
            ->with(
                ['title' => 'Test Title', 'author' => 'John Doe', 'content' => 'Test Content'],
                $class,
                'array',
                ['html_extraction_handler' => true]
            )
            ->willReturn($expectedObject);

        $result = $this->handler->handle($class, $html);

        $this->assertSame($expectedObject, $result);
    }

    public function testHandleReturnsDenormalizedObject(): void
    {
        $class = 'App\DTO\TestArticle';
        $html = '<html><body>Content</body></html>';

        $this->propertyInfoExtractor->method('getProperties')->willReturn(['title']);

        $extractor = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor->method('supports')->willReturn(true);
        $extractor->method('extract')->willReturn('Extracted Title');

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$extractor]
        );

        $expectedObject = new \stdClass();
        $expectedObject->title = 'Extracted Title';

        $this->denormalizer->method('denormalize')->willReturn($expectedObject);

        $result = $this->handler->handle($class, $html);

        $this->assertInstanceOf(\stdClass::class, $result);
        $this->assertSame($expectedObject, $result);
    }

    public function testHandleUsesPropertyInfoExtractorToGetProperties(): void
    {
        $class = 'App\DTO\TestArticle';
        $html = '<html><body>Content</body></html>';

        $this->propertyInfoExtractor->expects($this->once())
            ->method('getProperties')
            ->with($class)
            ->willReturn(['title', 'content']);

        $extractor = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor->method('supports')->willReturn(true);
        $extractor->method('extract')->willReturn('value');

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$extractor]
        );

        $this->denormalizer->method('denormalize')->willReturn(new \stdClass());

        $this->handler->handle($class, $html);
    }

    public function testHandleIteratesThroughExtractors(): void
    {
        $class = 'App\DTO\TestArticle';
        $html = '<html><body>Content</body></html>';

        $this->propertyInfoExtractor->method('getProperties')->willReturn(['title']);

        $extractor1 = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor1->expects($this->once())
            ->method('supports')
            ->with($class, 'title')
            ->willReturn(false);
        $extractor1->expects($this->never())->method('extract');

        $extractor2 = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor2->expects($this->once())
            ->method('supports')
            ->with($class, 'title')
            ->willReturn(true);
        $extractor2->expects($this->once())
            ->method('extract')
            ->willReturn('Extracted by extractor2');

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$extractor1, $extractor2]
        );

        $this->denormalizer->method('denormalize')->willReturn(new \stdClass());

        $this->handler->handle($class, $html);
    }

    public function testHandleUsesFirstSupportingExtractorForEachProperty(): void
    {
        $class = 'App\DTO\TestArticle';
        $html = '<html><body>Content</body></html>';

        $this->propertyInfoExtractor->method('getProperties')->willReturn(['title']);

        $extractor1 = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor1->method('supports')->willReturn(true);
        $extractor1->expects($this->once())
            ->method('extract')
            ->willReturn('Extracted by first');

        $extractor2 = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor2->expects($this->never())->method('supports');
        $extractor2->expects($this->never())->method('extract');

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$extractor1, $extractor2]
        );

        $this->denormalizer->expects($this->once())
            ->method('denormalize')
            ->with(
                ['title' => 'Extracted by first'],
                $this->anything(),
                $this->anything(),
                $this->anything()
            )
            ->willReturn(new \stdClass());

        $this->handler->handle($class, $html);
    }

    public function testHandlePassesContextToExtractors(): void
    {
        $class = 'App\DTO\TestArticle';
        $html = '<html><body>Content</body></html>';
        $context = ['custom_key' => 'custom_value', 'max_tokens' => 8000];

        $this->propertyInfoExtractor->method('getProperties')->willReturn(['title']);

        $extractor = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor->method('supports')->willReturn(true);
        $extractor->expects($this->once())
            ->method('extract')
            ->with(
                $html,
                $this->callback(function ($passedContext) use ($class) {
                    return $passedContext['schema_class'] === $class
                        && 'title' === $passedContext['property']
                        && 'custom_value' === $passedContext['custom_key']
                        && 8000 === $passedContext['max_tokens'];
                })
            )
            ->willReturn('value');

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$extractor]
        );

        $this->denormalizer->method('denormalize')->willReturn(new \stdClass());

        $this->handler->handle($class, $html, $context);
    }

    public function testHandleThrowsExtractionExceptionOnDenormalizationFailure(): void
    {
        $class = 'App\DTO\TestArticle';
        $html = '<html><body>Content</body></html>';

        $this->propertyInfoExtractor->method('getProperties')->willReturn(['title']);

        $extractor = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor->method('supports')->willReturn(true);
        $extractor->method('extract')->willReturn('value');

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$extractor]
        );

        $denormalizerException = new NotNormalizableValueException('Invalid value');
        $this->denormalizer->method('denormalize')->willThrowException($denormalizerException);

        $this->expectException(ExtractionException::class);
        $this->expectExceptionMessage('Failed to denormalize extracted values into class "App\DTO\TestArticle"');

        $this->handler->handle($class, $html);
    }

    public function testHandleWrapsDenormalizerExceptions(): void
    {
        $class = 'App\DTO\TestArticle';
        $html = '<html><body>Content</body></html>';

        $this->propertyInfoExtractor->method('getProperties')->willReturn(['title']);

        $extractor = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor->method('supports')->willReturn(true);
        $extractor->method('extract')->willReturn('value');

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$extractor]
        );

        $originalException = new NotNormalizableValueException('Original error');
        $this->denormalizer->method('denormalize')->willThrowException($originalException);

        try {
            $this->handler->handle($class, $html);
            $this->fail('Expected ExtractionException to be thrown');
        } catch (ExtractionException $e) {
            $this->assertSame($originalException, $e->getPrevious());
            $this->assertStringContainsString('Original error', $e->getMessage());
        }
    }

    public function testHandleWithNoProperties(): void
    {
        $class = 'App\DTO\EmptyDTO';
        $html = '<html><body>Content</body></html>';

        $this->propertyInfoExtractor->method('getProperties')->willReturn([]);

        $extractor = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor->expects($this->never())->method('supports');
        $extractor->expects($this->never())->method('extract');

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$extractor]
        );

        $expectedObject = new \stdClass();
        $this->denormalizer->expects($this->once())
            ->method('denormalize')
            ->with([], $class, 'array', ['html_extraction_handler' => true])
            ->willReturn($expectedObject);

        $result = $this->handler->handle($class, $html);

        $this->assertSame($expectedObject, $result);
    }

    public function testHandleWithNullPropertiesFromPropertyInfoExtractor(): void
    {
        $class = 'App\DTO\UnknownDTO';
        $html = '<html><body>Content</body></html>';

        $this->propertyInfoExtractor->method('getProperties')->willReturn(null);

        $extractor = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor->expects($this->never())->method('supports');
        $extractor->expects($this->never())->method('extract');

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$extractor]
        );

        $expectedObject = new \stdClass();
        $this->denormalizer->method('denormalize')->willReturn($expectedObject);

        $result = $this->handler->handle($class, $html);

        $this->assertSame($expectedObject, $result);
    }

    public function testHandleWithCustomExtractors(): void
    {
        $class = 'App\DTO\TestArticle';
        $html = '<html><body>Content</body></html>';

        $this->propertyInfoExtractor->method('getProperties')->willReturn(['customProperty']);

        $customExtractor = $this->createMock(FromHtmlExtractorInterface::class);
        $customExtractor->expects($this->once())
            ->method('supports')
            ->with($class, 'customProperty')
            ->willReturn(true);
        $customExtractor->expects($this->once())
            ->method('extract')
            ->with($html, ['schema_class' => $class, 'property' => 'customProperty'])
            ->willReturn('custom extracted value');

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$customExtractor]
        );

        $expectedObject = new \stdClass();
        $this->denormalizer->expects($this->once())
            ->method('denormalize')
            ->with(
                ['customProperty' => 'custom extracted value'],
                $class,
                'array',
                ['html_extraction_handler' => true]
            )
            ->willReturn($expectedObject);

        $result = $this->handler->handle($class, $html);

        $this->assertSame($expectedObject, $result);
    }

    public function testHandleWithPropertyThatNoExtractorSupports(): void
    {
        $class = 'App\DTO\TestArticle';
        $html = '<html><body>Content</body></html>';

        $this->propertyInfoExtractor->method('getProperties')->willReturn(['unsupportedProperty']);

        $extractor = $this->createMock(FromHtmlExtractorInterface::class);
        $extractor->expects($this->once())
            ->method('supports')
            ->with($class, 'unsupportedProperty')
            ->willReturn(false);
        $extractor->expects($this->never())->method('extract');

        $this->handler = new ExtractionHandler(
            $this->denormalizer,
            $this->propertyInfoExtractor,
            [$extractor]
        );

        $expectedObject = new \stdClass();
        $this->denormalizer->expects($this->once())
            ->method('denormalize')
            ->with(
                [], // Property not extracted because no extractor supports it
                $class,
                'array',
                ['html_extraction_handler' => true]
            )
            ->willReturn($expectedObject);

        $result = $this->handler->handle($class, $html);

        $this->assertSame($expectedObject, $result);
    }
}
