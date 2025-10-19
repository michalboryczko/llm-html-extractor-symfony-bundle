<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Fixtures;

use LlmHtmlExtractor\SymfonyBundle\Attribute\AsLlmExtractableProperty;

class TestArticle
{
    /** @param string[] $tags */
    public function __construct(
        #[AsLlmExtractableProperty('Extract the article title')]
        public string $title,
        #[AsLlmExtractableProperty('Extract the author name')]
        public string $author,
        #[AsLlmExtractableProperty('Extract publication date in YYYY-MM-DD format')]
        public string $publishedAt,
        #[AsLlmExtractableProperty('Extract the main article content')]
        public string $content,
        #[AsLlmExtractableProperty('Extract all tags as array')]
        public array $tags = [],
    ) {
    }
}
