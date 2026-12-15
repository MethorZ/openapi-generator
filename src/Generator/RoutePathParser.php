<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Generator;

use function in_array;
use function str_contains;
use function str_ends_with;
use function strlen;
use function strpos;
use function substr;
use function trim;

/**
 * Turns FastRoute paths into OpenAPI path templates and path parameters
 */
final readonly class RoutePathParser
{
    /**
     * Split a route path into its OpenAPI path template and its parameters
     *
     * Understands FastRoute placeholders {name} and {name:regex}, including
     * regexes that contain braces such as {id:\d{1,3}}.
     *
     * @return array{path: string, parameters: array<int, array{name: string, pattern: string|null}>}
     */
    public function parse(string $path): array
    {
        $template = '';
        $parameters = [];
        $length = strlen($path);

        for ($position = 0; $position < $length; $position += 1) {
            if ($path[$position] !== '{') {
                $template .= $path[$position];

                continue;
            }

            $depth = 1;
            $end = $position + 1;

            while ($end < $length) {
                $depth += match ($path[$end]) {
                    '{' => 1,
                    '}' => -1,
                    default => 0,
                };

                if ($depth === 0) {
                    break;
                }

                $end += 1;
            }

            if ($depth !== 0) {
                // Unbalanced braces: not a placeholder, keep the rest as it is
                return ['path' => $template . substr($path, $position), 'parameters' => $parameters];
            }

            $placeholder = substr($path, $position + 1, $end - $position - 1);
            $colon = strpos($placeholder, ':');
            $name = trim($colon === false ? $placeholder : substr($placeholder, 0, $colon));
            $pattern = $colon === false ? '' : substr($placeholder, $colon + 1);

            $template .= '{' . $name . '}';
            $parameters[] = ['name' => $name, 'pattern' => $pattern === '' ? null : $pattern];
            $position = $end;
        }

        return ['path' => $template, 'parameters' => $parameters];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function pathParameters(string $path): array
    {
        $parameters = [];

        foreach ($this->parse($path)['parameters'] as $parameter) {
            $paramName = $parameter['name'];
            $type = 'string';
            $format = null;

            // Infer type from name
            if (in_array($paramName, ['id', 'uuid'], true)) {
                $format = 'uuid';
            } elseif (str_contains($paramName, '_id') || str_ends_with($paramName, 'Id')) {
                $type = 'integer';
            }

            $schema = ['type' => $type];

            if ($parameter['pattern'] !== null && $type === 'string') {
                // The route regex describes the value better than the parameter name does
                $schema['pattern'] = '^(?:' . $parameter['pattern'] . ')$';
                $format = null;
            }

            if ($format) {
                $schema['format'] = $format;
            }

            $parameters[] = [
                'name' => $paramName,
                'in' => 'path',
                'required' => true,
                'schema' => $schema,
            ];
        }

        return $parameters;
    }
}
