<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Command;

use ErrorException;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

use function dirname;
use function file_put_contents;
use function is_dir;
use function json_encode;
use function mkdir;
use function pathinfo;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function strlen;
use function substr;

/**
 * Writes the OpenAPI specification as YAML and optionally as JSON
 *
 * Every failure (directory not creatable, file not writable, spec not encodable)
 * is an exception that names the cause.
 */
final readonly class SpecFileWriter
{
    /**
     * @param array<string, mixed> $spec
     * @return array<int, string> Paths of the written files
     * @throws RuntimeException
     */
    public function write(array $spec, string $outputPath, bool $withJson): array
    {
        $this->writeFile($outputPath, Yaml::dump($spec, 20, 2));
        $written = [$outputPath];

        if ($withJson) {
            $jsonPath = $this->jsonPathFor($outputPath);
            $this->writeFile(
                $jsonPath,
                json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            );
            $written[] = $jsonPath;
        }

        return $written;
    }

    /**
     * Path of the JSON file next to the specification file
     *
     * Replaces the extension (.yaml, .yml, ...) or appends .json when there is none.
     * The result never equals the specification path, so the YAML is not overwritten.
     */
    private function jsonPathFor(string $outputPath): string
    {
        $info = pathinfo($outputPath);
        $extension = $info['extension'] ?? '';
        $withoutExtension = $extension !== '' && $info['filename'] !== ''
            ? substr($outputPath, 0, -(strlen($extension) + 1))
            : $outputPath;
        $jsonPath = $withoutExtension . '.json';

        return $jsonPath === $outputPath ? $outputPath . '.json' : $jsonPath;
    }

    /**
     * Write a file, creating its directory, and fail with the reason when that is not possible
     *
     * @throws RuntimeException
     */
    private function writeFile(string $path, string $contents): void
    {
        // The filesystem functions report the reason as a PHP warning
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            $directory = dirname($path);

            if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new RuntimeException(sprintf('Could not create directory %s', $directory));
            }

            if (file_put_contents($path, $contents) === false) {
                throw new RuntimeException(sprintf('Could not write %s', $path));
            }
        } catch (ErrorException $e) {
            throw new RuntimeException(sprintf('Could not write %s: %s', $path, $e->getMessage()), 0, $e);
        } finally {
            restore_error_handler();
        }
    }
}
