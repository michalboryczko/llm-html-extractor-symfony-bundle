<?php

namespace LlmHtmlExtractor\SymfonyBundle\Client;

interface LlmClientResponseInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getRaw(): array;

    public function getExtraction(): string;

    /**
     * @return array<string, mixed>|false
     */
    public function getExtractionAsArray(): array|false;
}
