<?php

namespace LlmHtmlExtractor\SymfonyBundle\Factory;

use LlmHtmlExtractor\SymfonyBundle\Model\LlmExtractionJsonSchema;

interface LlmExtractionJsonSchemaFactoryInterface
{
    /**
     * @param class-string $className
     */
    public function createJsonSchemaForClass(string $className): LlmExtractionJsonSchema;
}
