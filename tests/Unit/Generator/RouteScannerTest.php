<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Tests\Unit\Generator;

use MethorZ\OpenApi\Analyzer\HandlerAnalyzer;
use MethorZ\OpenApi\Generator\DtoSchemaGenerator;
use MethorZ\OpenApi\Generator\RouteScanner;
use MethorZ\OpenApi\Tests\Fixtures\Scan\ListThingsHandler;
use MethorZ\OpenApi\Tests\Fixtures\Scan\ThingHandler;
use PHPUnit\Framework\TestCase;

final class RouteScannerTest extends TestCase
{
    private DtoSchemaGenerator $schemaGenerator;

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $paths;

    protected function setUp(): void
    {
        $this->schemaGenerator = new DtoSchemaGenerator();
        $scanner = new RouteScanner(
            [
                'routes' => [
                    [
                        'path' => '/things',
                        'allowed_methods' => ['POST'],
                        'middleware' => [ThingHandler::class],
                    ],
                    [
                        'path' => '/things/{id:\d+}',
                        'allowed_methods' => ['GET', 'PUT'],
                        'middleware' => [ThingHandler::class],
                    ],
                    [
                        'path' => '/things/{slug:[a-z]{2,5}}/children',
                        'allowed_methods' => ['PUT'],
                        'middleware' => [ThingHandler::class],
                    ],
                    [
                        'path' => '/things/search',
                        'allowed_methods' => ['GET'],
                        'middleware' => [ListThingsHandler::class],
                    ],
                ],
            ],
            new HandlerAnalyzer(),
            $this->schemaGenerator,
        );

        $this->paths = $scanner->scanRoutes();
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(string $path, string $method): array
    {
        $this->assertArrayHasKey($path, $this->paths);
        $this->assertArrayHasKey($method, $this->paths[$path]);

        /** @var array<string, mixed> $operation */
        $operation = $this->paths[$path][$method];

        return $operation;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parameters(string $path, string $method): array
    {
        /** @var array<int, array<string, mixed>> $parameters */
        $parameters = $this->operation($path, $method)['parameters'];

        return $parameters;
    }

    public function testOperationIdsAreUniqueAcrossMethodsAndPaths(): void
    {
        $ids = [];

        foreach ($this->paths as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $operationId = $this->operation($path, $method)['operationId'];
                $this->assertIsString($operationId);
                $ids[] = $operationId;
            }
        }

        $this->assertCount(5, $ids);
        $this->assertSame($ids, array_values(array_unique($ids)));
    }

    public function testOperationIdOfAnUnsharedHandlerIsUnchanged(): void
    {
        $this->assertSame('listThings', $this->operation('/things/search', 'get')['operationId']);
    }

    public function testSharedHandlerGetsMethodQualifiedOperationIds(): void
    {
        $this->assertSame('thingPost', $this->operation('/things', 'post')['operationId']);
        $this->assertSame('thingGet', $this->operation('/things/{id}', 'get')['operationId']);
    }

    public function testRouteRegexIsStrippedFromPathKeys(): void
    {
        $this->assertSame(
            ['/things', '/things/{id}', '/things/{slug}/children', '/things/search'],
            array_keys($this->paths),
        );
    }

    public function testRouteRegexBecomesParameterPattern(): void
    {
        $parameters = $this->parameters('/things/{slug}/children', 'put');

        $this->assertSame(
            [
                'name' => 'slug',
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string', 'pattern' => '^(?:[a-z]{2,5})$'],
            ],
            $parameters[0],
        );
    }

    public function testParameterWithRegexIsNotGivenANameBasedFormat(): void
    {
        $parameters = $this->parameters('/things/{id}', 'put');

        $this->assertSame(['type' => 'string', 'pattern' => '^(?:\\d+)$'], $parameters[0]['schema'] ?? null);
    }

    public function testGetHandlerRequestDtoBecomesQueryParameters(): void
    {
        $operation = $this->operation('/things/search', 'get');

        $this->assertArrayNotHasKey('requestBody', $operation);
        $this->assertSame(
            [
                ['name' => 'search', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string']],
                ['name' => 'page', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'integer']],
                [
                    'name' => 'sort',
                    'in' => 'query',
                    'required' => false,
                    'schema' => ['type' => 'string', 'nullable' => true],
                ],
            ],
            $this->parameters('/things/search', 'get'),
        );
    }

    public function testRouteDtoSchemasAreRegistered(): void
    {
        $schemas = $this->schemaGenerator->getAllSchemas();

        $this->assertArrayHasKey('CreateThingRequest', $schemas);
        $this->assertArrayHasKey('ThingResponse', $schemas);
        $this->assertArrayHasKey('AddressDto', $schemas);
    }
}
