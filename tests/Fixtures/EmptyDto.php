<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Fixtures;

class EmptyDto
{
    public function __construct(
        public string $title = '',
        public string $description = '',
    ) {
    }
}
