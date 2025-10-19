<?php

namespace LlmHtmlExtractor\SymfonyBundle\Factory;

interface LlmExtractionPromptFactoryInterface
{
    public function create(string $html, string $class): string;
}
