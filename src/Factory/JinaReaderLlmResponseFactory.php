<?php

namespace LlmHtmlExtractor\SymfonyBundle\Factory;

use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientException;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientResponse;
use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientResponseInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final readonly class JinaReaderLlmResponseFactory implements LlmResponseFactoryInterface
{
    public function create(ResponseInterface $response): LlmClientResponseInterface
    {
        try {
            $data = $response->toArray();
        } catch (\Throwable $exception) {
            throw new LlmClientException('JinaReader LLM response error: '.$exception->getMessage(), previous: $exception);
        }

        $content = $data['choices'][0]['message']['content'] ?? '';

        $extraction = $this->extractJsonFromText($content);

        return new LlmClientResponse($data, $extraction);
    }

    private function extractJsonFromText(string $text): string
    {
        // First, try to extract JSON from markdown code blocks (```json ... ```)
        if (preg_match('/```json\s*\n(.*?)\n```/s', $text, $matches)) {
            return trim($matches[1]);
        }

        // Try to extract from generic code blocks (``` ... ```)
        if (preg_match('/```\s*\n(.*?)\n```/s', $text, $matches)) {
            $content = trim($matches[1]);
            // Verify it's JSON by checking if it starts with { or [
            if (str_starts_with($content, '{') || str_starts_with($content, '[')) {
                return $content;
            }
        }

        // Try to find JSON object or array in the text
        if (preg_match('/(\{.*\}|\[.*\])/s', $text, $matches)) {
            return trim($matches[1]);
        }

        // If no JSON structure found, return the original text
        return trim($text);
    }
}
