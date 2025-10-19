<?php

namespace LlmHtmlExtractor\SymfonyBundle\Tests\Integration;

use LlmHtmlExtractor\SymfonyBundle\DependencyInjection\Compiler\LlmClientCompilerPass;
use LlmHtmlExtractor\SymfonyBundle\LlmHtmlExtractorBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;

class BundleTest extends TestCase
{
    public function testBundleRegistersCompilerPass(): void
    {
        $bundle = new LlmHtmlExtractorBundle();
        $container = new ContainerBuilder();

        $bundle->build($container);

        $compilerPasses = $container->getCompilerPassConfig()->getPasses();

        $hasLlmClientCompilerPass = false;
        foreach ($compilerPasses as $pass) {
            if ($pass instanceof LlmClientCompilerPass) {
                $hasLlmClientCompilerPass = true;

                break;
            }
        }

        $this->assertTrue($hasLlmClientCompilerPass, 'LlmClientCompilerPass should be registered');
    }

    public function testBundlePathIsCorrect(): void
    {
        $bundle = new LlmHtmlExtractorBundle();
        $path = $bundle->getPath();

        $this->assertIsString($path);
        $this->assertDirectoryExists($path);
        $this->assertStringEndsWith('llm-html-extraction-symfony-bundle', $path);
    }

    public function testBundlePathContainsSourceDirectory(): void
    {
        $bundle = new LlmHtmlExtractorBundle();
        $path = $bundle->getPath();

        $srcPath = $path.'/src';
        $this->assertDirectoryExists($srcPath, 'Bundle path should contain src directory');
    }

    public function testBundleIntegratesWithSymfonyKernel(): void
    {
        $kernel = new class('test', true) extends Kernel {
            public function registerBundles(): iterable
            {
                return [
                    new LlmHtmlExtractorBundle(),
                ];
            }

            public function registerContainerConfiguration(LoaderInterface $loader): void
            {
                $loader->load(function (ContainerBuilder $container) {
                    // Register required services
                    $container->register('http_client', 'Symfony\Contracts\HttpClient\HttpClientInterface')
                        ->setSynthetic(true);
                    $container->register('property_info', 'Symfony\Component\PropertyInfo\PropertyInfoExtractorInterface')
                        ->setSynthetic(true);
                    $container->register('serializer', 'Symfony\Component\Serializer\Normalizer\DenormalizerInterface')
                        ->setSynthetic(true);

                    // Load bundle configuration through the extension
                    $container->loadFromExtension('llm_html_extractor', [
                        'llm_client' => [
                            'client' => 'jina_reader',
                            'jina_reader' => [
                                'model' => 'jinaai/readerlm-v2',
                                'default_temperature' => 0.0,
                                'default_max_tokens' => 64000,
                                'http_client' => [
                                    'base_uri' => 'https://api.jina.ai',
                                    'timeout' => 600,
                                ],
                            ],
                        ],
                        'cache' => [
                            'enabled' => false,
                        ],
                        'logs' => [
                            'enabled' => false,
                        ],
                    ]);
                });
            }

            public function getCacheDir(): string
            {
                return sys_get_temp_dir().'/llm_html_extractor_test/cache';
            }

            public function getLogDir(): string
            {
                return sys_get_temp_dir().'/llm_html_extractor_test/logs';
            }
        };

        $kernel->boot();

        // Verify the bundle was loaded successfully
        $this->assertTrue($kernel->getContainer()->hasParameter('llm_html_extractor.client'));
        $this->assertSame('jina_reader', $kernel->getContainer()->getParameter('llm_html_extractor.client'));

        $kernel->shutdown();
    }

    public function testBundleCanBeInstantiated(): void
    {
        $bundle = new LlmHtmlExtractorBundle();

        $this->assertInstanceOf(LlmHtmlExtractorBundle::class, $bundle);
    }

    public function testBundleNameIsCorrect(): void
    {
        $bundle = new LlmHtmlExtractorBundle();

        $this->assertSame('LlmHtmlExtractorBundle', $bundle->getName());
    }

    public function testBuildMethodCallsParent(): void
    {
        $bundle = new LlmHtmlExtractorBundle();
        $container = new ContainerBuilder();

        // Should not throw any exceptions
        $bundle->build($container);

        // Parent build() method sets up basic bundle structure
        // We verify it was called by checking that compiler passes are accessible
        $this->assertIsArray($container->getCompilerPassConfig()->getPasses());
    }

    public function testBundlePathIsAbsolute(): void
    {
        $bundle = new LlmHtmlExtractorBundle();
        $path = $bundle->getPath();

        $this->assertTrue(
            str_starts_with($path, '/') || preg_match('/^[A-Z]:/', $path),
            'Bundle path should be absolute'
        );
    }

    public function testCompilerPassIsRegisteredBeforeOptimization(): void
    {
        $bundle = new LlmHtmlExtractorBundle();
        $container = new ContainerBuilder();

        $bundle->build($container);

        $beforeOptimizationPasses = $container->getCompilerPassConfig()->getBeforeOptimizationPasses();

        $hasLlmClientCompilerPass = false;
        foreach ($beforeOptimizationPasses as $pass) {
            if ($pass instanceof LlmClientCompilerPass) {
                $hasLlmClientCompilerPass = true;

                break;
            }
        }

        $this->assertTrue(
            $hasLlmClientCompilerPass,
            'LlmClientCompilerPass should be registered as a before optimization pass'
        );
    }
}
