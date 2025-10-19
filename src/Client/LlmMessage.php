<?php

namespace LlmHtmlExtractor\SymfonyBundle\Client;

final readonly class LlmMessage
{
    public function __construct(
        public string $role,
        public string $content,
    ) {
    }
}
