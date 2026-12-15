<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Command;

use MethorZ\OpenApi\Analyzer\HandlerAnalyzer;
use MethorZ\OpenApi\Config\OpenApiConfig;
use MethorZ\OpenApi\Generator\DtoFinder;
use MethorZ\OpenApi\Generator\DtoSchemaGenerator;
use MethorZ\OpenApi\Generator\RouteScanner;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function array_filter;
use function array_values;
use function count;
use function end;
use function explode;
use function is_array;
use function is_bool;
use function is_dir;
use function is_string;
use function sprintf;

/**
 * Generates OpenAPI specification from routes and DTOs
 *
 * Output path, JSON generation and DTO directories come from the command options,
 * then from the configuration file, then from the built-in defaults of OpenApiConfig.
 * Relative paths are relative to the working directory.
 */
final class GenerateOpenApiCommand extends Command
{
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly DtoFinder $dtoFinder = new DtoFinder(),
        private readonly SpecFileWriter $specFileWriter = new SpecFileWriter(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('openapi:generate')
            ->setDescription('Generates OpenAPI specification automatically from routes and DTOs')
            ->addArgument(
                'config',
                InputArgument::OPTIONAL,
                'Path to OpenAPI configuration file (YAML)',
            )
            ->addOption(
                'output',
                'o',
                InputOption::VALUE_REQUIRED,
                'Output path for OpenAPI specification '
                . '(default: outputPath of the configuration file, else docs/openapi.yaml)',
            )
            ->addOption(
                'json',
                'j',
                InputOption::VALUE_NONE | InputOption::VALUE_NEGATABLE,
                'Also generate JSON output; --no-json skips it '
                . '(default: generateJson of the configuration file, else on)',
            )
            ->addOption(
                'title',
                't',
                InputOption::VALUE_REQUIRED,
                'API title',
            )
            // No shortcut: -v and -V belong to the console application (--verbose, --version)
            ->addOption(
                'api-version',
                null,
                InputOption::VALUE_REQUIRED,
                'API version',
            )
            ->addOption(
                'dto-path',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Directory scanned for *Request.php and *Response.php DTOs '
                . '(repeatable; default: dtoPaths of the configuration file, else src)',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<info>Starting OpenAPI generation...</info>');
        $output->writeln('');

        $openapiConfig = $this->resolveConfig($input);

        // Get application config from container
        $config = $this->container->get('config');

        if (!is_array($config)) {
            $output->writeln('<error>Could not load application config</error>');

            return Command::FAILURE;
        }

        // Initialize generators
        $handlerAnalyzer = new HandlerAnalyzer();
        $schemaGenerator = new DtoSchemaGenerator();
        $routeScanner = new RouteScanner($config, $handlerAnalyzer, $schemaGenerator);

        // Step 1: Scan routes (registers the schemas of the request and response DTOs of every route)
        $output->writeln('<info>Scanning routes from configuration...</info>');
        $paths = $routeScanner->scanRoutes();
        $output->writeln(sprintf('<comment>   Found %d unique paths</comment>', count($paths)));

        // Step 2: Generate schemas for the DTOs found on disk (nested DTOs are registered along the way)
        $output->writeln('<info>Scanning DTOs...</info>');
        $failedDtos = $this->generateDtoSchemas($openapiConfig->dtoPaths, $schemaGenerator, $output);
        $schemas = $schemaGenerator->getAllSchemas();
        $output->writeln(sprintf('<comment>   Generated %d schemas</comment>', count($schemas)));

        // Step 3: Build OpenAPI spec
        $output->writeln('<info>Building OpenAPI specification...</info>');

        $openApiSpec = $openapiConfig->buildSpecification($paths, $schemas);

        // Step 4: Write output files
        $output->writeln('<info>Writing output files...</info>');

        try {
            $writtenFiles = $this->specFileWriter->write(
                $openApiSpec,
                $openapiConfig->outputPath,
                $openapiConfig->generateJson,
            );
        } catch (Throwable $e) {
            $output->writeln(sprintf('<error>   Failed to write files: %s</error>', $e->getMessage()));

            return Command::FAILURE;
        }

        foreach ($writtenFiles as $writtenFile) {
            $output->writeln(sprintf('<comment>   Wrote %s</comment>', $writtenFile));
        }

        $output->writeln('');

        if ($failedDtos > 0) {
            $output->writeln(sprintf(
                '<error>OpenAPI specification written, but %d DTO schema(s) could not be generated.</error>',
                $failedDtos,
            ));

            return Command::FAILURE;
        }

        $output->writeln('<info>OpenAPI specification generated successfully!</info>');

        return Command::SUCCESS;
    }

    /**
     * Load the configuration file and apply the command options on top of it
     */
    private function resolveConfig(InputInterface $input): OpenApiConfig
    {
        $configFile = $input->getArgument('config');
        $openapiConfig = $configFile !== null && is_string($configFile)
            ? OpenApiConfig::fromYamlFile($configFile)
            : OpenApiConfig::default();

        // Options default to null so that the configuration file is used when they are not given
        $title = $input->getOption('title');
        $version = $input->getOption('api-version');
        $outputPath = $input->getOption('output');
        $json = $input->getOption('json');
        $dtoPaths = $input->getOption('dto-path');

        return $openapiConfig->withOverrides(
            title: is_string($title) ? $title : null,
            version: is_string($version) ? $version : null,
            outputPath: is_string($outputPath) && $outputPath !== '' ? $outputPath : null,
            generateJson: is_bool($json) ? $json : null,
            dtoPaths: is_array($dtoPaths) ? array_values(array_filter($dtoPaths, is_string(...))) : [],
        );
    }

    /**
     * Generate the schemas of all DTOs found in the given directories
     *
     * Reports every failing DTO and keeps going.
     *
     * @param array<int, string> $directories
     * @return int Number of DTOs whose schema could not be generated
     */
    private function generateDtoSchemas(
        array $directories,
        DtoSchemaGenerator $schemaGenerator,
        OutputInterface $output,
    ): int {
        $failed = 0;

        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                $output->writeln(sprintf('<comment>   DTO path not found: %s</comment>', $directory));
            }
        }

        foreach ($this->dtoFinder->find($directories) as $dtoClass) {
            try {
                $schemaGenerator->generate($dtoClass);
            } catch (Throwable $e) {
                $failed += 1;
                $output->writeln(sprintf(
                    '<error>   Failed to generate schema for %s: %s</error>',
                    $this->getShortClassName($dtoClass),
                    $e->getMessage(),
                ));
            }
        }

        return $failed;
    }

    private function getShortClassName(string $fullClassName): string
    {
        $parts = explode('\\', $fullClassName);

        return end($parts);
    }
}
