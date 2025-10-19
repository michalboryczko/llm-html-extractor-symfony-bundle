<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Integration;

use LlmHtmlExtractor\SymfonyBundle\Client\JinaReaderLlmClient;
use LlmHtmlExtractor\SymfonyBundle\Exception\ExtractionException;
use LlmHtmlExtractor\SymfonyBundle\Extractor\ExtractionHandler;
use LlmHtmlExtractor\SymfonyBundle\Extractor\FromHtmlExtractorInterface;
use LlmHtmlExtractor\SymfonyBundle\Extractor\LlmExtractor;
use LlmHtmlExtractor\SymfonyBundle\Factory\JinaReaderJsonExtractionPromptFactory;
use LlmHtmlExtractor\SymfonyBundle\Factory\JinaReaderLlmResponseFactory;
use LlmHtmlExtractor\SymfonyBundle\Factory\LlmExtractionJsonSchemaFactory;
use LlmHtmlExtractor\SymfonyBundle\Tests\Fixtures\TestArticle;
use LlmHtmlExtractor\SymfonyBundle\Util\AttributePropertyReader;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class ExtractionFlowTest extends TestCase
{
    private HttpClientInterface&MockObject $httpClient;
    private Serializer $serializer;
    private PropertyInfoExtractor $propertyInfoExtractor;

    protected function setUp(): void
    {
        $this->httpClient = $this->createMock(HttpClientInterface::class);

        // Create real property info extractor
        $reflectionExtractor = new ReflectionExtractor();
        $this->propertyInfoExtractor = new PropertyInfoExtractor(
            [$reflectionExtractor],
            [$reflectionExtractor],
            [],
            [$reflectionExtractor],
            [$reflectionExtractor]
        );

        // Create real serializer with all necessary normalizers
        $this->serializer = new Serializer(
            [
                new DateTimeNormalizer(),
                new BackedEnumNormalizer(),
                new ArrayDenormalizer(),
                new ObjectNormalizer(null, null, null, $this->propertyInfoExtractor),
            ],
            [new JsonEncoder()]
        );
    }

    public function testFullExtractionFromHtmlToDto(): void
    {
        $html = file_get_contents(__DIR__.'/../Fixtures/sample-article.html');
        $this->assertIsString($html);

        // Mock HTTP response with LLM extraction result
        $llmResponse = [
            'choices' => [
                [
                    'message' => [
                        'content' => json_encode([
                            'title' => 'Understanding LLM-Based HTML Extraction',
                            'author' => 'John Doe',
                            'publishedAt' => '2024-01-15',
                            'content' => 'Large Language Models (LLMs) have revolutionized the way we extract structured data from HTML documents.',
                            'tags' => ['AI', 'Machine Learning', 'Web Scraping'],
                        ]),
                    ],
                ],
            ],
            'usage' => ['total_tokens' => 500],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($llmResponse);
        $this->httpClient->method('request')->willReturn($httpResponse);

        // Build the full extraction stack with real implementations
        $responseFactory = new JinaReaderLlmResponseFactory();
        $client = new JinaReaderLlmClient(
            $this->httpClient,
            $responseFactory,
            'jinaai/readerlm-v2',
            0.0,
            64000
        );

        $attributePropertyReader = new AttributePropertyReader();
        $schemaFactory = new LlmExtractionJsonSchemaFactory(
            $this->propertyInfoExtractor,
            $attributePropertyReader
        );

        $promptFactory = new JinaReaderJsonExtractionPromptFactory($schemaFactory);

        $llmExtractor = new LlmExtractor($client, $promptFactory, $attributePropertyReader);

        $extractionHandler = new ExtractionHandler(
            $this->serializer,
            $this->propertyInfoExtractor,
            [$llmExtractor]
        );

        // Execute the full extraction flow
        $result = $extractionHandler->handle(TestArticle::class, $html);

        // Verify the result
        $this->assertInstanceOf(TestArticle::class, $result);
        $this->assertSame('Understanding LLM-Based HTML Extraction', $result->title);
        $this->assertSame('John Doe', $result->author);
        $this->assertSame('2024-01-15', $result->publishedAt);
        $this->assertStringContainsString('Large Language Models', $result->content);
        $this->assertSame(['AI', 'Machine Learning', 'Web Scraping'], $result->tags);
    }

    public function testFullExtractionWithCustomExtractor(): void
    {
        $html = '<html><body><h1>Custom Title</h1><p class="custom-content">Custom Content</p></body></html>';

        // Create a custom extractor that extracts based on CSS selectors
        $customExtractor = new class implements FromHtmlExtractorInterface {
            public function supports(string $class, string $property): bool
            {
                return 'customProperty' === $property;
            }

            public function extract(string $html, array $context = []): mixed
            {
                // Simple extraction using DOMDocument
                $dom = new \DOMDocument();
                @$dom->loadHTML($html);
                $xpath = new \DOMXPath($dom);

                if ('customProperty' === $context['property']) {
                    $nodes = $xpath->query('//p[@class="custom-content"]');
                    if (false === $nodes || 0 === $nodes->length) {
                        return null;
                    }
                    $node = $nodes->item(0);

                    return null !== $node ? $node->textContent : null;
                }

                return null;
            }
        };

        // Create a simple DTO for this test
        $customDto = new class {
            public function __construct(
                public ?string $customProperty = null,
            ) {
            }
        };
        $customDtoClass = get_class($customDto);

        $extractionHandler = new ExtractionHandler(
            $this->serializer,
            $this->propertyInfoExtractor,
            [$customExtractor]
        );

        $result = $extractionHandler->handle($customDtoClass, $html);

        $this->assertSame('Custom Content', $result->customProperty);
    }

    public function testFullExtractionWithMultipleExtractors(): void
    {
        $html = file_get_contents(__DIR__.'/../Fixtures/sample-article.html');
        $this->assertIsString($html);

        // Mock HTTP response
        $llmResponse = [
            'choices' => [
                [
                    'message' => [
                        'content' => json_encode([
                            'title' => 'Understanding LLM-Based HTML Extraction',
                            'author' => 'John Doe',
                            'publishedAt' => '2024-01-15',
                            'content' => 'LLM content',
                            'tags' => ['AI', 'ML'],
                        ]),
                    ],
                ],
            ],
            'usage' => ['total_tokens' => 500],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($llmResponse);
        $this->httpClient->method('request')->willReturn($httpResponse);

        // Build stack
        $responseFactory = new JinaReaderLlmResponseFactory();
        $client = new JinaReaderLlmClient($this->httpClient, $responseFactory);

        $attributePropertyReader = new AttributePropertyReader();
        $schemaFactory = new LlmExtractionJsonSchemaFactory(
            $this->propertyInfoExtractor,
            $attributePropertyReader
        );
        $promptFactory = new JinaReaderJsonExtractionPromptFactory($schemaFactory);

        $llmExtractor = new LlmExtractor($client, $promptFactory, $attributePropertyReader);

        // Create a custom extractor with lower priority (will be checked after LlmExtractor)
        $customExtractor = $this->createMock(FromHtmlExtractorInterface::class);
        $customExtractor->expects($this->never())->method('extract'); // Should never be called since LlmExtractor supports all properties

        $extractionHandler = new ExtractionHandler(
            $this->serializer,
            $this->propertyInfoExtractor,
            [$llmExtractor, $customExtractor]
        );

        $result = $extractionHandler->handle(TestArticle::class, $html);

        $this->assertInstanceOf(TestArticle::class, $result);
        $this->assertSame('Understanding LLM-Based HTML Extraction', $result->title);
    }

    public function testErrorHandlingThroughFullStack(): void
    {
        $html = '<html><body>Test</body></html>';

        // Mock HTTP client to throw an exception
        $this->httpClient->method('request')
            ->willThrowException(new \RuntimeException('HTTP request failed'));

        $responseFactory = new JinaReaderLlmResponseFactory();
        $client = new JinaReaderLlmClient($this->httpClient, $responseFactory);

        $attributePropertyReader = new AttributePropertyReader();
        $schemaFactory = new LlmExtractionJsonSchemaFactory(
            $this->propertyInfoExtractor,
            $attributePropertyReader
        );
        $promptFactory = new JinaReaderJsonExtractionPromptFactory($schemaFactory);

        $llmExtractor = new LlmExtractor($client, $promptFactory, $attributePropertyReader);

        $extractionHandler = new ExtractionHandler(
            $this->serializer,
            $this->propertyInfoExtractor,
            [$llmExtractor]
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('HTTP request failed');

        $extractionHandler->handle(TestArticle::class, $html);
    }

    public function testDenormalizationErrorHandling(): void
    {
        $html = '<html><body>Test</body></html>';

        // Mock HTTP response with invalid data that will fail denormalization
        $llmResponse = [
            'choices' => [
                [
                    'message' => [
                        'content' => json_encode([
                            'title' => 'Valid Title',
                            // Missing required fields: author, publishedAt, content
                        ]),
                    ],
                ],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($llmResponse);
        $this->httpClient->method('request')->willReturn($httpResponse);

        $responseFactory = new JinaReaderLlmResponseFactory();
        $client = new JinaReaderLlmClient($this->httpClient, $responseFactory);

        $attributePropertyReader = new AttributePropertyReader();
        $schemaFactory = new LlmExtractionJsonSchemaFactory(
            $this->propertyInfoExtractor,
            $attributePropertyReader
        );
        $promptFactory = new JinaReaderJsonExtractionPromptFactory($schemaFactory);

        $llmExtractor = new LlmExtractor($client, $promptFactory, $attributePropertyReader);

        $extractionHandler = new ExtractionHandler(
            $this->serializer,
            $this->propertyInfoExtractor,
            [$llmExtractor]
        );

        $this->expectException(ExtractionException::class);
        $this->expectExceptionMessage('Failed to denormalize extracted values');

        $extractionHandler->handle(TestArticle::class, $html);
    }

    public function testInvalidJsonResponseErrorHandling(): void
    {
        $html = '<html><body>Test</body></html>';

        // Mock HTTP response with invalid JSON
        $llmResponse = [
            'choices' => [
                [
                    'message' => [
                        'content' => 'This is not valid JSON at all',
                    ],
                ],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($llmResponse);
        $this->httpClient->method('request')->willReturn($httpResponse);

        $responseFactory = new JinaReaderLlmResponseFactory();
        $client = new JinaReaderLlmClient($this->httpClient, $responseFactory);

        $attributePropertyReader = new AttributePropertyReader();
        $schemaFactory = new LlmExtractionJsonSchemaFactory(
            $this->propertyInfoExtractor,
            $attributePropertyReader
        );
        $promptFactory = new JinaReaderJsonExtractionPromptFactory($schemaFactory);

        $llmExtractor = new LlmExtractor($client, $promptFactory, $attributePropertyReader);

        $extractionHandler = new ExtractionHandler(
            $this->serializer,
            $this->propertyInfoExtractor,
            [$llmExtractor]
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to decode JSON from LLM response');

        $extractionHandler->handle(TestArticle::class, $html);
    }

    public function testExtractionWithPartialDataThrowsExceptionForMissingNonNullableProperty(): void
    {
        $html = '<html><body>Partial content</body></html>';

        // Mock HTTP response with partial data (tags property missing)
        // Since tags is typed as 'array' (not nullable), this should fail denormalization
        $llmResponse = [
            'choices' => [
                [
                    'message' => [
                        'content' => json_encode([
                            'title' => 'Partial Title',
                            'author' => 'Partial Author',
                            'publishedAt' => '2024-01-01',
                            'content' => 'Partial Content',
                            // tags is missing - will cause denormalization error since it's non-nullable
                        ]),
                    ],
                ],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($llmResponse);
        $this->httpClient->method('request')->willReturn($httpResponse);

        $responseFactory = new JinaReaderLlmResponseFactory();
        $client = new JinaReaderLlmClient($this->httpClient, $responseFactory);

        $attributePropertyReader = new AttributePropertyReader();
        $schemaFactory = new LlmExtractionJsonSchemaFactory(
            $this->propertyInfoExtractor,
            $attributePropertyReader
        );
        $promptFactory = new JinaReaderJsonExtractionPromptFactory($schemaFactory);

        $llmExtractor = new LlmExtractor($client, $promptFactory, $attributePropertyReader);

        $extractionHandler = new ExtractionHandler(
            $this->serializer,
            $this->propertyInfoExtractor,
            [$llmExtractor]
        );

        $this->expectException(ExtractionException::class);
        $this->expectExceptionMessage('Failed to denormalize extracted values');

        $extractionHandler->handle(TestArticle::class, $html);
    }

    public function testExtractionWithAllDataIncludingDefaultValues(): void
    {
        $html = '<html><body>Complete content</body></html>';

        // Mock HTTP response with all properties including tags
        $llmResponse = [
            'choices' => [
                [
                    'message' => [
                        'content' => json_encode([
                            'title' => 'Complete Title',
                            'author' => 'Complete Author',
                            'publishedAt' => '2024-01-01',
                            'content' => 'Complete Content',
                            'tags' => [], // Empty array provided
                        ]),
                    ],
                ],
            ],
        ];

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('toArray')->willReturn($llmResponse);
        $this->httpClient->method('request')->willReturn($httpResponse);

        $responseFactory = new JinaReaderLlmResponseFactory();
        $client = new JinaReaderLlmClient($this->httpClient, $responseFactory);

        $attributePropertyReader = new AttributePropertyReader();
        $schemaFactory = new LlmExtractionJsonSchemaFactory(
            $this->propertyInfoExtractor,
            $attributePropertyReader
        );
        $promptFactory = new JinaReaderJsonExtractionPromptFactory($schemaFactory);

        $llmExtractor = new LlmExtractor($client, $promptFactory, $attributePropertyReader);

        $extractionHandler = new ExtractionHandler(
            $this->serializer,
            $this->propertyInfoExtractor,
            [$llmExtractor]
        );

        $result = $extractionHandler->handle(TestArticle::class, $html);

        $this->assertInstanceOf(TestArticle::class, $result);
        $this->assertSame('Complete Title', $result->title);
        $this->assertSame('Complete Author', $result->author);
        $this->assertSame([], $result->tags);
    }
}
