<?php

namespace LlmHtmlExtractor\SymfonyBundle\Factory;

use LlmHtmlExtractor\SymfonyBundle\Attribute\AsLlmExtractableProperty;
use LlmHtmlExtractor\SymfonyBundle\Model\LlmExtractionJsonSchema;
use LlmHtmlExtractor\SymfonyBundle\Model\LlmExtractionJsonSchemaProperty;
use LlmHtmlExtractor\SymfonyBundle\Util\AttributePropertyReaderInterface;
use Symfony\Component\PropertyInfo\PropertyTypeExtractorInterface;

final readonly class LlmExtractionJsonSchemaFactory implements LlmExtractionJsonSchemaFactoryInterface
{
    public function __construct(
        private PropertyTypeExtractorInterface $propertyTypeExtractor,
        private AttributePropertyReaderInterface $attributePropertyReader,
    ) {
    }

    /**
     * @param class-string $className
     */
    public function createJsonSchemaForClass(string $className): LlmExtractionJsonSchema
    {
        $schema = new LlmExtractionJsonSchema();
        $propertiesAttributes = $this->attributePropertyReader->getAllPropertiesWithAttribute(
            $className,
            AsLlmExtractableProperty::class
        );
        foreach ($propertiesAttributes as $name => $propertyAttributes) {
            if (count($propertyAttributes) > 1) {
                throw new \InvalidArgumentException('Multiple AsLlmExtractableProperty attributes found on property '.$name.' of class '.$className);
            }
            $schema->addProperty(
                new LlmExtractionJsonSchemaProperty(
                    $name,
                    (string) $this->propertyTypeExtractor->getType($className, $name),
                    $propertyAttributes[0]->instruction,
                )
            );
        }

        return $schema;
    }
}
