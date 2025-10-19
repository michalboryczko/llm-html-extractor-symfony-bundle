<?php

namespace LlmHtmlExtractor\SymfonyBundle\Attribute;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
class AsLlmExtractableProperty
{
    public function __construct(
        public string $instruction,
    ) {
    }
}
