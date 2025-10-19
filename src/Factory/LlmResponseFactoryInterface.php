<?php

namespace LlmHtmlExtractor\SymfonyBundle\Factory;

use LlmHtmlExtractor\SymfonyBundle\Client\LlmClientResponseInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

interface LlmResponseFactoryInterface
{
    public function create(ResponseInterface $response): LlmClientResponseInterface;
}
