<?php

namespace LlmHtmlExtractor\SymfonyBundle\Extractor;

use LlmHtmlExtractor\SymfonyBundle\Exception\ExtractionException;
use Symfony\Component\PropertyInfo\PropertyInfoExtractorInterface;
use Symfony\Component\Serializer\Exception\ExceptionInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

final readonly class ExtractionHandler
{
    public function __construct(
        private DenormalizerInterface $denormalizer,
        private PropertyInfoExtractorInterface $propertyInfoExtractor,
        /** @var iterable<FromHtmlExtractorInterface> */
        private iterable $extractors,
    ) {
    }

    /**
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $context
     *
     * @return T
     *
     * @throws ExtractionException
     */
    public function handle(string $class, string $html, array $context = []): object
    {
        $properties = $this->propertyInfoExtractor->getProperties($class);
        $values = [];
        foreach ($properties ?? [] as $property) {
            foreach ($this->extractors as $extractor) {
                if (!$extractor->supports($class, $property)) {
                    continue;
                }
                $values[$property] = $extractor->extract($html, ['schema_class' => $class, 'property' => $property] + $context);

                break;
            }
        }

        try {
            return $this->denormalizer->denormalize(
                $values,
                $class,
                'array',
                ['html_extraction_handler' => true]
            );
        } catch (ExceptionInterface|\TypeError $exception) {
            throw new ExtractionException(sprintf('Failed to denormalize extracted values into class "%s": %s', $class, $exception->getMessage()), 0, $exception);
        }
    }
}
