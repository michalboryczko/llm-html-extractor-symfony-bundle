<?php

namespace LlmHtmlExtractor\SymfonyBundle\Model;

final readonly class LlmExtractionJsonSchemaProperty
{
    public function __construct(
        public string $name,
        public string $type,
        public string $description,
    ) {
    }
}
