<?php

namespace LlmHtmlExtractor\SymfonyBundle\Client;

use LlmHtmlExtractor\SymfonyBundle\Factory\LlmResponseFactoryInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class JinaReaderLlmClient implements LlmClientInterface
{
    private const SUPPORTED_MODELS = [
        'jinaai/readerlm-v2',
        'jinaai/readerlm-v1.5',
    ];

    public function __construct(
        private HttpClientInterface $httpClient,
        private LlmResponseFactoryInterface $responseFactory,
        private string $model = 'jinaai/readerlm-v2',
        private float $defaultTemperature = 0.0,
        private int $defaultMaxTokens = 64000,
    ) {
        if (!in_array($this->model, self::SUPPORTED_MODELS, true)) {
            throw new \InvalidArgumentException(sprintf('Model "%s" is not supported. Supported models are: %s', $this->model, implode(', ', self::SUPPORTED_MODELS)));
        }
    }

    /**
     * @param array<LlmMessage>    $messages
     * @param array<string, mixed> $options
     */
    public function generate(array $messages, array $options = []): LlmClientResponseInterface
    {
        if (empty($messages)) {
            throw new LlmClientException('Messages array cannot be empty');
        }

        $serializedMessages = array_map(fn (LlmMessage $message) => [
            'role' => $message->role,
            'content' => $message->content,
        ], $messages);

        $response = $this->httpClient->request('POST', 'openai/v1/chat/completions', [
            'json' => [
                'model' => $this->model,
                'messages' => $serializedMessages,
                'max_tokens' => $options['max_tokens'] ?? $this->defaultMaxTokens,
                'temperature' => $options['temperature'] ?? $this->defaultTemperature,
            ],
        ]);

        return $this->responseFactory->create($response);
    }
}
