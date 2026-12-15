<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Generator;

use MethorZ\OpenApi\Analyzer\HandlerAnalyzer;

/**
 * Scans application routes and generates OpenAPI paths
 *
 * Route regexes are removed from the path keys: "/items/{id:\d+}" becomes
 * "/items/{id}" and the regex becomes the "pattern" of the path parameter.
 * Handler and request DTO are read from the handler's __invoke() method only.
 */
final readonly class RouteScanner
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private array $config,
        private HandlerAnalyzer $handlerAnalyzer,
        private DtoSchemaGenerator $schemaGenerator,
        private RoutePathParser $pathParser = new RoutePathParser(),
    ) {
    }

    /**
     * Scan all routes and generate OpenAPI paths
     *
     * @return array<string, array<string, mixed>>
     */
    public function scanRoutes(): array
    {
        /** @var array<int, array<string, mixed>> $routes */
        $routes = $this->config['routes'] ?? [];

        /** @var array<string, array<string, mixed>> $paths */
        $paths = [];

        /** @var array<string, mixed> $route */
        foreach ($routes as $route) {
            $pathValue = $route['path'] ?? null;

            if (!is_string($pathValue) || $pathValue === '') {
                continue;
            }

            $operations = $this->generateOperations($route);

            if (!empty($operations)) {
                $pathKey = $this->pathParser->parse($pathValue)['path'];

                if (!isset($paths[$pathKey])) {
                    $paths[$pathKey] = [];
                }

                $paths[$pathKey] = array_merge($paths[$pathKey], $operations);
            }
        }

        return $this->makeOperationIdsUnique($paths);
    }

    /**
     * Make every operationId unique within the document
     *
     * A handler that serves several methods or paths yields the same id for each
     * operation. Those ids get the HTTP method appended (thingGet, thingPost);
     * ids that still collide get a numeric suffix. Unshared ids stay unchanged.
     *
     * @param array<string, array<string, mixed>> $paths
     * @return array<string, array<string, mixed>>
     */
    private function makeOperationIdsUnique(array $paths): array
    {
        $counts = [];

        foreach ($paths as $operations) {
            foreach ($operations as $operation) {
                $operationId = $this->operationIdOf($operation);
                $counts[$operationId] = ($counts[$operationId] ?? 0) + 1;
            }
        }

        $used = [];

        foreach ($paths as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $operationId = $this->operationIdOf($operation);

                if ($counts[$operationId] > 1) {
                    $operationId .= ucfirst($method);
                }

                $candidate = $operationId;

                for ($suffix = 2; isset($used[$candidate]); $suffix += 1) {
                    $candidate = $operationId . '_' . $suffix;
                }

                $used[$candidate] = true;

                if (is_array($operation)) {
                    $operation['operationId'] = $candidate;
                    $paths[$path][$method] = $operation;
                }
            }
        }

        return $paths;
    }

    private function operationIdOf(mixed $operation): string
    {
        if (is_array($operation) && is_string($operation['operationId'] ?? null)) {
            return $operation['operationId'];
        }

        return '';
    }

    /**
     * @param array<string, mixed> $route
     * @return array<string, array<string, mixed>>
     */
    private function generateOperations(array $route): array
    {
        $handlerClass = $this->extractHandlerClass($route);

        if (!$handlerClass || !class_exists($handlerClass)) {
            return [];
        }

        // Analyze handler to extract DTOs
        $handlerInfo = $this->handlerAnalyzer->analyze($handlerClass);

        $operations = [];
        /** @var array<int, string> $methods */
        $methods = $route['allowed_methods'] ?? [];

        foreach ($methods as $httpMethod) {
            $operation = $this->generateOperation($handlerClass, $httpMethod, $route, $handlerInfo);

            if ($operation) {
                $methodName = strtolower($httpMethod);
                $operations[$methodName] = $operation;
            }
        }

        return $operations;
    }

    /**
     * @param array<string, mixed> $route
     */
    private function extractHandlerClass(array $route): ?string
    {
        $middleware = $route['middleware'] ?? [];

        // Handler is typically the last middleware (or only item)
        if (empty($middleware)) {
            return null;
        }

        $handler = is_array($middleware) ? end($middleware) : $middleware;

        if (is_string($handler) && class_exists($handler)) {
            return $handler;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $route
     * @param array{requestDto: string|null, responseDto: string|null} $handlerInfo
     * @return array<string, mixed>
     */
    private function generateOperation(
        string $handlerClass,
        string $httpMethod,
        array $route,
        array $handlerInfo,
    ): array {
        $tag = $this->extractTag($handlerClass);
        $summary = $this->generateSummary($handlerClass, $httpMethod);
        $operationId = $this->generateOperationId($handlerClass);

        $pathValue = $route['path'] ?? '';
        $path = is_string($pathValue) ? $pathValue : '';
        $parameters = $this->pathParser->pathParameters($path);

        // A GET request has no body: the request DTO's properties are query parameters
        if ($handlerInfo['requestDto'] && $httpMethod === 'GET') {
            $parameters = [...$parameters, ...$this->generateQueryParameters($handlerInfo['requestDto'])];
        }

        $operation = [
            'operationId' => $operationId,
            'summary' => $summary,
            'tags' => [$tag],
        ];

        // Add parameters
        if (!empty($parameters)) {
            $operation['parameters'] = $parameters;
        }

        // Add request body (for POST, PUT, PATCH)
        if ($handlerInfo['requestDto'] && in_array($httpMethod, ['POST', 'PUT', 'PATCH'], true)) {
            $operation['requestBody'] = $this->generateRequestBody($handlerInfo['requestDto']);
        }

        // Always add responses
        if ($handlerInfo['responseDto']) {
            $operation['responses'] = $this->generateResponses($handlerInfo['responseDto'], $httpMethod);
        } else {
            // Default responses if no DTO
            $operation['responses'] = $this->generateDefaultResponses($httpMethod);
        }

        return $operation;
    }

    private function extractTag(string $handlerClass): string
    {
        // Extract module from namespace: Item\Application\Handler\GetItemHandler → Items
        $parts = explode('\\', $handlerClass);

        foreach ($parts as $part) {
            if (!in_array($part, ['Application', 'Handler', 'Command'], true)) {
                // Found module name - pluralize it
                return $part . 's';
            }
        }

        return 'API';
    }

    // phpcs:ignore SlevomatCodingStandard.Functions.UnusedParameter.UnusedParameter -- Reserved for future
    private function generateSummary(string $handlerClass, string $_httpMethod): string
    {
        $className = class_basename($handlerClass);
        $className = str_replace('Handler', '', $className);

        // Split camel case: GetItem → ["Get", "Item"]
        $words = preg_split('/(?=[A-Z])/', $className, -1, PREG_SPLIT_NO_EMPTY);

        if ($words === false) {
            return 'Operation';
        }

        return implode(' ', array_map('strtolower', $words));
    }

    private function generateOperationId(string $handlerClass): string
    {
        $className = class_basename($handlerClass);
        $className = str_replace('Handler', '', $className);

        return lcfirst($className);
    }

    /**
     * Turn the properties of a request DTO into query parameters
     *
     * @return array<int, array<string, mixed>>
     */
    private function generateQueryParameters(string $requestDtoClass): array
    {
        $schema = $this->schemaGenerator->generate($requestDtoClass);
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];

        $parameters = [];

        foreach ($properties as $name => $propertySchema) {
            $parameters[] = [
                'name' => (string) $name,
                'in' => 'query',
                'required' => in_array($name, $required, true),
                'schema' => $propertySchema,
            ];
        }

        return $parameters;
    }

    /**
     * @return array<string, mixed>
     */
    private function generateRequestBody(string $requestDtoClass): array
    {
        $schemaName = $this->schemaGenerator->registerSchema($requestDtoClass);

        return [
            'required' => true,
            'content' => [
                'application/json' => [
                    'schema' => [
                        '$ref' => "#/components/schemas/{$schemaName}",
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<int|string, array<string, mixed>>
     */
    private function generateResponses(string $responseDtoClass, string $httpMethod): array
    {
        // Determine success status code based on method
        $successCode = match ($httpMethod) {
            'POST' => 201,
            'DELETE' => 204,
            default => 200,
        };

        $responses = [];

        // Success response
        if ($successCode === 204) {
            $responses[$successCode] = [
                'description' => 'No Content',
            ];
        } else {
            $schemaName = $this->schemaGenerator->registerSchema($responseDtoClass);
            $responses[$successCode] = [
                'description' => 'Success',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            '$ref' => "#/components/schemas/{$schemaName}",
                        ],
                    ],
                ],
            ];
        }

        // Common error responses
        $responses[400] = [
            'description' => 'Bad Request',
        ];

        $responses[404] = [
            'description' => 'Not Found',
        ];

        return $responses;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function generateDefaultResponses(string $httpMethod): array
    {
        $successCode = match ($httpMethod) {
            'POST' => 201,
            'DELETE' => 204,
            default => 200,
        };

        return [
            $successCode => ['description' => 'Success'],
            400 => ['description' => 'Bad Request'],
            404 => ['description' => 'Not Found'],
        ];
    }
}

/**
 * Helper function to get class basename
 */
if (!function_exists('class_basename')) {
    function class_basename(string $class): string
    {
        return basename(str_replace('\\', '/', $class));
    }
}
