<?php

namespace LlmHtmlExtractor\SymfonyBundle\Client;

interface LlmClientInterface
{
    /**
     * @param array<LlmMessage>    $messages
     * @param array<string, mixed> $options
     *
     * @throws LlmClientException
     */
    public function generate(array $messages, array $options = []): LlmClientResponseInterface;
}
