<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Generator;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function array_unique;
use function array_values;
use function file_get_contents;
use function is_dir;
use function preg_match;
use function sort;
use function str_ends_with;

/**
 * Finds DTO classes by file name: *Request.php and *Response.php below the given directories
 *
 * Namespace and class name are read from the file contents, the class must be autoloadable.
 */
final readonly class DtoFinder
{
    /**
     * Find all DTO classes in the given directories
     *
     * @param array<int, string> $directories
     * @return array<int, string> Sorted, so that the generated specification is reproducible
     */
    public function find(array $directories): array
    {
        $dtoClasses = [];

        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory),
            );

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $filename = $file->getFilename();

                // Look for Request and Response files
                if (!str_ends_with($filename, 'Request.php') && !str_ends_with($filename, 'Response.php')) {
                    continue;
                }

                $className = $this->extractClassNameFromFile($file->getPathname());

                if ($className && class_exists($className)) {
                    $dtoClasses[] = $className;
                }
            }
        }

        $dtoClasses = array_values(array_unique($dtoClasses));
        sort($dtoClasses);

        return $dtoClasses;
    }

    /**
     * Extract fully qualified class name from PHP file
     */
    private function extractClassNameFromFile(string $filePath): ?string
    {
        $content = file_get_contents($filePath);

        if ($content === false) {
            return null;
        }

        // Extract namespace
        if (!preg_match('/namespace\s+([^;]+);/', $content, $namespaceMatch)) {
            return null;
        }

        $namespace = $namespaceMatch[1];

        // Extract class name
        if (!preg_match('/class\s+(\w+)/', $content, $classMatch)) {
            return null;
        }

        return $namespace . '\\' . $classMatch[1];
    }
}
