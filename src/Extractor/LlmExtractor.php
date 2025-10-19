<?php

namespace LlmHtmlExtractor\SymfonyBundle\Extractor;

use LlmHtmlExtractor\SymfonyBundle\Attribute\AsLlmExtractableProperty;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientInterface;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmMessage;
use LlmHtmlExtractor\SymfonyBundle\Factory\LlmExtractionPromptFactoryInterface;
use LlmHtmlExtractor\SymfonyBundle\Util\AttributePropertyReaderInterface;

class LlmExtractor implements FromHtmlExtractorInterface
{
    public function __construct(
        private LlmClientInterface $client,
        private LlmExtractionPromptFactoryInterface $promptFactory,
        private AttributePropertyReaderInterface $attributePropertyReader,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function extract(string $html, array $context = []): mixed
    {
        $class = $context['schema_class'] ?? null;
        if (empty($class)) {
            throw new \InvalidArgumentException('For LlmExtractor you must provide schema_class in context');
        }
        $property = $context['property'] ?? null;
        if (empty($property)) {
            throw new \InvalidArgumentException('For LlmExtractor you must provide property in context');
        }

        $prompt = $this->promptFactory->create($html, $class);
        $response = $this->client->generate(
            [
                new LlmMessage(
                    'user',
                    $prompt
                ),
            ],
            ['max_tokens' => $context['max_tokens'] ?? 64000, 'temperature' => $context['temperature'] ?? 0.0]
        );

        $data = $response->getExtractionAsArray();
        if (!$data) {
            $extraction = $response->getExtraction();
            $jsonError = json_last_error_msg();

            throw new \RuntimeException(sprintf('Failed to decode JSON from LLM response. JSON Error: %s. Extraction content (first 500 chars): %s', $jsonError, mb_substr($extraction, 0, 500)));
        }

        // FIXME: return not null but default value for property type
        return $data[$property] ?? null;
    }

    /**
     * @param class-string $class
     */
    public function supports(string $class, string $property): bool
    {
        return $this->attributePropertyReader->hasPropertyAttribute(
            $class,
            $property,
            AsLlmExtractableProperty::class
        );
    }
}
