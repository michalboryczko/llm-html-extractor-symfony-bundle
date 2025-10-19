<?php

namespace LlmHtmlExtractor\SymfonyBundle\Util;

interface AttributePropertyReaderInterface
{
    /**
     * @template T of object
     *
     * @param class-string    $className
     * @param class-string<T> $attributeClass
     *
     * @return array<string, non-empty-list<T>>
     */
    public function getAllPropertiesWithAttribute(string $className, string $attributeClass): array;

    /**
     * @param class-string $className
     * @param class-string $attributeClass
     */
    public function hasPropertyAttribute(string $className, string $propertyName, string $attributeClass): bool;
}
