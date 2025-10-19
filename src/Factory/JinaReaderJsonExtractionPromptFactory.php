<?php

namespace LlmHtmlExtractor\SymfonyBundle\Factory;

final readonly class JinaReaderJsonExtractionPromptFactory implements LlmExtractionPromptFactoryInterface
{
    private const PROMPT_QUERY = 'Extract the specified information from the HTML and present it in a structured JSON format.';

    public function __construct(private LlmExtractionJsonSchemaFactoryInterface $llmExtractionJsonSchemaFactory)
    {
    }

    /**
     * @param class-string $class
     */
    public function create(string $html, string $class): string
    {
        $schema = $this->llmExtractionJsonSchemaFactory->createJsonSchemaForClass(
            $class,
        );

        return sprintf(
            "%s```html\\n%s\\n'```json\\n%s\\n```",
            self::PROMPT_QUERY,
            $this->cleanHtml($html),
            json_encode($schema->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    private function cleanHtml(string $html): string
    {
        $html = preg_replace('/<\s*script[^>]*>.*?<\s*\/\s*script\s*>/is', '', $html) ?? $html;
        $html = preg_replace('/<\s*style[^>]*>.*?<\s*\/\s*style\s*>/is', '', $html) ?? $html;
        $html = preg_replace('/<\s*meta[^>]*>/i', '', $html) ?? $html;
        $html = preg_replace('/<\s*!--.*?--\s*>/s', '', $html) ?? $html;
        $html = preg_replace('/<\s*link[^>]*>/i', '', $html) ?? $html;
        $html = preg_replace_callback(
            '/(<svg[^>]*>)(.*?)(<\/svg>)/is',
            function ($matches) {
                return $matches[1].'this is a placeholder'.$matches[3];
            },
            $html
        ) ?? $html;

        return preg_replace(
            '/<img[^>]+src="data:image\/[^;]+;base64,[^"]+"[^>]*>/i',
            '<img src="#"/>',
            $html
        ) ?? $html;
    }
}
