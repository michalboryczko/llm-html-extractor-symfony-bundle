<?php

namespace LlmHtmlExtractor\SymfonyBundle\Client;

use Psr\Log\LoggerInterface;

final readonly class LoggingLlmClient implements LlmClientInterface
{
    public function __construct(
        private LlmClientInterface $inner,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<LlmMessage>    $messages
     * @param array<string, mixed> $options
     */
    public function generate(array $messages, array $options = []): LlmClientResponseInterface
    {
        $this->log('LLM request started', [
            'messages' => array_map(fn (LlmMessage $message) => [
                'role' => $message->role,
                'content' => $message->content,
            ], $messages),
            'options' => $options,
        ]);

        $response = $this->inner->generate($messages, $options);
        $this->log('LLM Response: generated successfully', $response->getRaw());

        return $response;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function log(string $message, array $context = []): void
    {
        $this->logger->info($message);
        $this->logger->debug($message, $context);
    }
}
