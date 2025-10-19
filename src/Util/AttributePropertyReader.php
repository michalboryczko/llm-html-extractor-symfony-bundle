<?php

namespace LlmHtmlExtractor\SymfonyBundle\Util;

final readonly class AttributePropertyReader implements AttributePropertyReaderInterface
{
    /**
     * @template T of object
     *
     * @param class-string    $className
     * @param class-string<T> $attributeClass
     *
     * @return array<string, non-empty-list<T>>
     */
    public function getAllPropertiesWithAttribute(string $className, string $attributeClass): array
    {
        $reflection = new \ReflectionClass($className);
        $result = [];

        foreach ($reflection->getProperties() as $property) {
            $attributes = $property->getAttributes($attributeClass);
            if (!empty($attributes)) {
                $result[$property->getName()] = array_map(
                    fn ($attr) => $attr->newInstance(),
                    $attributes
                );
            }
        }

        return $result;
    }

    /**
     * @param class-string $className
     * @param class-string $attributeClass
     */
    public function hasPropertyAttribute(string $className, string $propertyName, string $attributeClass): bool
    {
        try {
            $reflectionClass = new \ReflectionClass($className);
            if (!$reflectionClass->hasProperty($propertyName)) {
                return false;
            }

            $reflectionProperty = $reflectionClass->getProperty($propertyName);
            $attributes = $reflectionProperty->getAttributes($attributeClass);

            return count($attributes) > 0;
        } catch (\ReflectionException $e) {
            return false;
        }
    }
}
