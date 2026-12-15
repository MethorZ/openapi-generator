<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Tests\Unit\Command;

use MethorZ\OpenApi\Command\GenerateOpenApiCommand;
use MethorZ\OpenApi\Tests\Fixtures\Scan\ThingHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Yaml\Yaml;

final class GenerateOpenApiCommandTest extends TestCase
{
    private const string SCAN_DIR = __DIR__ . '/../../Fixtures/Scan';
    private const string BROKEN_SCAN_DIR = __DIR__ . '/../../Fixtures/ScanBroken';

    private string $workDir;

    protected function setUp(): void
    {
        $this->workDir = sys_get_temp_dir() . '/openapi-generator-' . bin2hex(random_bytes(6));
        mkdir($this->workDir);
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->workDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($this->workDir);
    }

    private function createContainerStub(): ContainerInterface
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturn([]);

        return $container;
    }

    /**
     * Run the command through a real console application, as bin/console does
     *
     * @param array<string, mixed> $input
     */
    private function runCommand(array $input): ApplicationTester
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturn([
            'routes' => [
                [
                    'path' => '/things',
                    'allowed_methods' => ['POST'],
                    'middleware' => [ThingHandler::class],
                ],
            ],
        ]);

        $application = new Application();
        $application->setAutoExit(false);
        $application->addCommand(new GenerateOpenApiCommand($container));

        $tester = new ApplicationTester($application);
        $tester->run(['command' => 'openapi:generate'] + $input);

        return $tester;
    }

    /**
     * @return array<string, mixed>
     */
    private function readYaml(string $path): array
    {
        $this->assertFileExists($path);

        /** @var array<string, mixed> $spec */
        $spec = Yaml::parseFile($path);

        return $spec;
    }

    /**
     * @param array<string, mixed> $spec
     * @return array<string, array<string, mixed>>
     */
    private function schemasOf(array $spec): array
    {
        $components = $spec['components'] ?? [];
        $this->assertIsArray($components);
        $schemas = $components['schemas'] ?? [];
        $this->assertIsArray($schemas);

        /** @var array<string, array<string, mixed>> $schemas */
        return $schemas;
    }

    /**
     * @return array<int, string>
     */
    private function collectReferences(mixed $node): array
    {
        $references = [];

        if (!is_array($node)) {
            return $references;
        }

        foreach ($node as $key => $value) {
            if ($key === '$ref' && is_string($value)) {
                $references[] = $value;

                continue;
            }

            $references = [...$references, ...$this->collectReferences($value)];
        }

        return $references;
    }

    public function testCommandIsConfigured(): void
    {
        $command = new GenerateOpenApiCommand($this->createContainerStub());

        $this->assertSame('openapi:generate', $command->getName());
        $this->assertNotEmpty($command->getDescription());
    }

    public function testCommandHasConfigArgument(): void
    {
        $command = new GenerateOpenApiCommand($this->createContainerStub());
        $definition = $command->getDefinition();

        $this->assertTrue($definition->hasArgument('config'));
    }

    public function testCommandHasOutputOption(): void
    {
        $command = new GenerateOpenApiCommand($this->createContainerStub());
        $definition = $command->getDefinition();

        $this->assertTrue($definition->hasOption('output'));
    }

    public function testCommandCanBeAddedToApplication(): void
    {
        $application = new Application();
        $command = new GenerateOpenApiCommand($this->createContainerStub());

        $application->addCommand($command);

        $this->assertTrue($application->has('openapi:generate'));
    }

    public function testCommandHasName(): void
    {
        $command = new GenerateOpenApiCommand($this->createContainerStub());

        $this->assertSame('openapi:generate', $command->getName());
    }

    public function testRunsThroughConsoleApplicationWithVerboseAndVersionOptions(): void
    {
        $output = $this->workDir . '/spec.yaml';

        $tester = $this->runCommand([
            '--output' => $output,
            '--dto-path' => [self::SCAN_DIR],
            '--api-version' => '2.5.0',
            '--title' => 'Things API',
            '-v' => true,
        ]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertStringContainsString('generated successfully', $tester->getDisplay());
        $spec = $this->readYaml($output);
        $this->assertSame(['title' => 'Things API', 'version' => '2.5.0'], [
            'title' => is_array($spec['info']) ? ($spec['info']['title'] ?? null) : null,
            'version' => is_array($spec['info']) ? ($spec['info']['version'] ?? null) : null,
        ]);
    }

    public function testCommandOutputHasNoEmoji(): void
    {
        $tester = $this->runCommand([
            '--output' => $this->workDir . '/spec.yaml',
            '--dto-path' => [self::SCAN_DIR],
        ]);

        $this->assertSame(1, preg_match('/^[\x00-\x7F]*$/', $tester->getDisplay()), $tester->getDisplay());
    }

    public function testGeneratedSpecHasNoDanglingReferences(): void
    {
        $output = $this->workDir . '/spec.yaml';

        $tester = $this->runCommand(['--output' => $output, '--dto-path' => [self::SCAN_DIR]]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $spec = $this->readYaml($output);
        $schemas = $this->schemasOf($spec);

        $this->assertArrayHasKey('AddressDto', $schemas);

        $references = $this->collectReferences($spec);
        $this->assertNotEmpty($references);

        foreach ($references as $reference) {
            $this->assertArrayHasKey(substr($reference, strlen('#/components/schemas/')), $schemas, $reference);
        }
    }

    public function testRequiredListIsDerivedFromConstructor(): void
    {
        $output = $this->workDir . '/spec.yaml';

        $this->runCommand(['--output' => $output, '--dto-path' => [self::SCAN_DIR]]);

        $schemas = $this->schemasOf($this->readYaml($output));

        $this->assertSame(['name', 'address', 'at'], $schemas['CreateThingRequest']['required']);
    }

    public function testConfigFileOutputPathScanPathsAndJsonSettingAreHonored(): void
    {
        $configFile = $this->workDir . '/openapi.yaml';
        $output = $this->workDir . '/out/from-config.yaml';
        file_put_contents($configFile, Yaml::dump([
            'info' => ['title' => 'Configured', 'version' => '3.0.0'],
            'outputPath' => $output,
            'generateJson' => false,
            'dtoPaths' => [self::SCAN_DIR],
        ]));

        $tester = $this->runCommand(['config' => $configFile]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertArrayHasKey('CreateThingRequest', $this->schemasOf($this->readYaml($output)));
        $this->assertFileDoesNotExist($this->workDir . '/out/from-config.json');
    }

    public function testOutputOptionOverridesConfigFile(): void
    {
        $configFile = $this->workDir . '/openapi.yaml';
        $fromConfig = $this->workDir . '/from-config.yaml';
        $fromOption = $this->workDir . '/from-option.yaml';
        file_put_contents($configFile, Yaml::dump(['outputPath' => $fromConfig, 'dtoPaths' => [self::SCAN_DIR]]));

        $this->runCommand(['config' => $configFile, '--output' => $fromOption]);

        $this->assertFileExists($fromOption);
        $this->assertFileDoesNotExist($fromConfig);
    }

    public function testNoJsonOptionOverridesConfigDefault(): void
    {
        $output = $this->workDir . '/spec.yaml';

        $this->runCommand(['--output' => $output, '--dto-path' => [self::SCAN_DIR], '--no-json' => true]);

        $this->assertFileExists($output);
        $this->assertFileDoesNotExist($this->workDir . '/spec.json');
    }

    public function testJsonOptionOverridesConfigFile(): void
    {
        $configFile = $this->workDir . '/openapi.yaml';
        file_put_contents($configFile, Yaml::dump(['generateJson' => false, 'dtoPaths' => [self::SCAN_DIR]]));
        $output = $this->workDir . '/spec.yaml';

        $this->runCommand(['config' => $configFile, '--output' => $output, '--json' => true]);

        $this->assertFileExists($this->workDir . '/spec.json');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function outputPathProvider(): array
    {
        return [
            'yaml' => ['spec.yaml', 'spec.json'],
            'yml' => ['spec.yml', 'spec.json'],
            'no extension' => ['spec', 'spec.json'],
            'json output' => ['spec.json', 'spec.json.json'],
        ];
    }

    #[DataProvider('outputPathProvider')]
    public function testJsonFileNeverOverwritesTheSpecFile(string $outputName, string $jsonName): void
    {
        $output = $this->workDir . '/' . $outputName;

        $tester = $this->runCommand(['--output' => $output, '--dto-path' => [self::SCAN_DIR]]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertStringStartsWith('openapi:', (string) file_get_contents($output));
        $this->assertStringStartsWith('{', (string) file_get_contents($this->workDir . '/' . $jsonName));
    }

    public function testWriteFailureFailsTheRun(): void
    {
        $blocker = $this->workDir . '/blocker';
        file_put_contents($blocker, 'a file, not a directory');

        $tester = $this->runCommand([
            '--output' => $blocker . '/spec.yaml',
            '--dto-path' => [self::SCAN_DIR],
        ]);

        $this->assertNotSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Failed to write', $tester->getDisplay());
        $this->assertStringNotContainsString('generated successfully', $tester->getDisplay());
    }

    public function testSchemaFailureFailsTheRunButReportsAllDtos(): void
    {
        $output = $this->workDir . '/spec.yaml';

        $tester = $this->runCommand([
            '--output' => $output,
            '--dto-path' => [self::BROKEN_SCAN_DIR, self::SCAN_DIR],
        ]);

        $this->assertNotSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Failed to generate schema for BrokenRequest', $tester->getDisplay());
        $this->assertStringNotContainsString('generated successfully', $tester->getDisplay());
        $this->assertArrayHasKey('CreateThingRequest', $this->schemasOf($this->readYaml($output)));
    }
}
