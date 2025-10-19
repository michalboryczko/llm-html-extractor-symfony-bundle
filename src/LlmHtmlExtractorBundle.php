<?php

namespace LlmHtmlExtractor\SymfonyBundle;

use LlmHtmlExtractor\SymfonyBundle\DependencyInjection\Compiler\LlmClientCompilerPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class LlmHtmlExtractorBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new LlmClientCompilerPass());
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
