<?php

namespace LlmHtmlExtractor\SymfonyBundle\Client;

final readonly class LlmClientResponse implements LlmClientResponseInterface
{
    /**
     * @param array<string, mixed> $rawResponse
     */
    public function __construct(
        private array $rawResponse,
        private string $extraction,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getRaw(): array
    {
        return $this->rawResponse;
    }

    public function getExtraction(): string
    {
        return $this->extraction;
    }

    /**
     * @return array<string, mixed>|false
     */
    public function getExtractionAsArray(): array|false
    {
        $content = $this->extraction;

        // Try to decode as-is first
        $decoded = json_decode($content, true);
        if (JSON_ERROR_NONE === json_last_error() && is_array($decoded)) {
            return $decoded;
        }

        // Try to clean up common issues
        // Remove any leading/trailing whitespace
        $content = trim($content);

        // Remove BOM if present
        $cleaned = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $content = is_string($cleaned) ? $cleaned : $content;

        // Try to extract JSON if wrapped in markdown or other text
        if (preg_match('/```(?:json)?\s*\n(.*?)\n```/s', $content, $matches)) {
            $content = trim($matches[1]);
        } elseif (preg_match('/(\{.*\})/s', $content, $matches)) {
            $content = trim($matches[1]);
        }

        // Try decoding again
        $decoded = json_decode($content, true);
        if (JSON_ERROR_NONE === json_last_error() && is_array($decoded)) {
            return $decoded;
        }

        return false;
    }
}
