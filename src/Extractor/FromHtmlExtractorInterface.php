<?php

namespace LlmHtmlExtractor\SymfonyBundle\Extractor;

interface FromHtmlExtractorInterface
{
    /**
     * @param array<string, mixed> $context
     */
    public function extract(string $html, array $context = []): mixed;

    public function supports(string $class, string $property): bool;
}
