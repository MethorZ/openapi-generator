<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Generator;

use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;

/**
 * Generates OpenAPI schemas from DTO classes
 *
 * Coordinates schema generation by delegating responsibilities to:
 * - TypeResolver: Converts PHP types to OpenAPI types
 * - ConstraintExtractor: Extracts validation constraints
 *
 * Supports:
 * - Basic PHP types (string, int, float, bool, array)
 * - Nested DTOs (references other DTO classes and generates their schemas as well)
 * - Dates (DateTimeInterface implementations become string/date-time)
 * - Required properties derived from the constructor signature
 * - Collections with typed items (array<Type>)
 * - Enums (backed enums with string/int values)
 * - Nullable types (?Type)
 * - Union types (Type1|Type2)
 * - Symfony Validator constraints
 */
final class DtoSchemaGenerator
{
    private readonly TypeResolver $typeResolver;
    private readonly ConstraintExtractor $constraintExtractor;

    /**
     * @var array<string, array<string, mixed>> Schema cache
     */
    private array $schemaCache = [];

    /**
     * @var array<int, string> Processing stack for circular reference detection
     */
    private array $processingStack = [];

    /**
     * @var array<string, string> Schema name per canonical class name
     */
    private array $schemaNames = [];

    /**
     * @var array<string, true> Schema names already assigned
     */
    private array $usedSchemaNames = [];

    public function __construct(?TypeResolver $typeResolver = null, ?ConstraintExtractor $constraintExtractor = null)
    {
        $this->typeResolver = $typeResolver ?? new TypeResolver();
        $this->constraintExtractor = $constraintExtractor ?? new ConstraintExtractor();
    }

    /**
     * Generate OpenAPI schema from DTO class
     *
     * @return array<string, mixed>
     */
    public function generate(string $dtoClass): array
    {
        if (!class_exists($dtoClass)) {
            return [];
        }

        // Check cache first
        if (isset($this->schemaCache[$dtoClass])) {
            return $this->schemaCache[$dtoClass];
        }

        // Detect circular references
        if (in_array($dtoClass, $this->processingStack, true)) {
            // Return a reference instead of the full schema
            return ['$ref' => '#/components/schemas/' . $this->getSchemaName($dtoClass)];
        }

        // Add to processing stack
        $this->processingStack[] = $dtoClass;

        try {
            $schema = $this->buildSchema($dtoClass);
        } finally {
            // Also on failure: a class left on the stack would turn into a $ref on the next attempt
            array_pop($this->processingStack);
        }

        // Cache the result
        $this->schemaCache[$dtoClass] = $schema;

        return $schema;
    }

    /**
     * @param class-string $dtoClass
     * @return array<string, mixed>
     */
    private function buildSchema(string $dtoClass): array
    {
        $reflection = new ReflectionClass($dtoClass);
        $properties = [];
        $required = [];

        // Get properties from class properties
        foreach ($reflection->getProperties() as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $propertySchema = $this->extractPropertySchema($property);
            $properties[$property->getName()] = $propertySchema['schema'];

            if ($propertySchema['required']) {
                $required[] = $property->getName();
            }
        }

        $schema = [
            'type' => 'object',
            'properties' => $properties,
        ];

        if (!empty($required)) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * Get schema name from DTO class
     *
     * The first class with a given short name gets the short name. A later
     * class with the same short name gets its fully qualified name with dots
     * as separators, so the two schemas never overwrite each other. A name
     * still taken (a global-namespace class has no namespace) gets "_2", "_3", ...
     */
    public function getSchemaName(string $dtoClass): string
    {
        $canonical = $this->canonicalClassName($dtoClass);

        if (isset($this->schemaNames[$canonical])) {
            return $this->schemaNames[$canonical];
        }

        $parts = explode('\\', $canonical);
        $name = end($parts);

        if (isset($this->usedSchemaNames[$name])) {
            $name = str_replace('\\', '.', $canonical);
        }

        // A global-namespace class has no namespace to tell it apart
        $base = $name;

        for ($suffix = 2; isset($this->usedSchemaNames[$name]); $suffix += 1) {
            $name = $base . '_' . $suffix;
        }

        $this->schemaNames[$canonical] = $name;
        $this->usedSchemaNames[$name] = true;

        return $name;
    }

    private function canonicalClassName(string $dtoClass): string
    {
        $className = ltrim($dtoClass, '\\');

        if (class_exists($className) || interface_exists($className) || enum_exists($className)) {
            return (new ReflectionClass($className))->getName();
        }

        return $className;
    }

    /**
     * Extract schema for a single property
     *
     * @return array{schema: array<string, mixed>, required: bool}
     */
    private function extractPropertySchema(ReflectionProperty $property): array
    {
        $required = false;
        $nullable = false;
        $schema = [];

        // Extract from PHP type
        $type = $property->getType();

        if ($type instanceof ReflectionNamedType) {
            $phpType = $type->getName();
            $nullable = $type->allowsNull();

            // Handle different type categories
            if (enum_exists($phpType)) {
                // Enum type
                $schema = $this->typeResolver->generateEnumSchema($phpType);
            } elseif ($this->typeResolver->isDateTimeType($phpType)) {
                $schema = $this->typeResolver->generateDateTimeSchema();
            } elseif (class_exists($phpType)) {
                // Nested DTO or other class
                $schema = $this->generateNestedDtoSchema($phpType);
            } elseif ($phpType === 'array') {
                // Array - check PHPDoc for item type
                $schema = $this->typeResolver->generateArraySchema(
                    $property,
                    fn (string $class) => $this->registerSchema($class),
                );
            } else {
                // Scalar type
                $schema['type'] = $this->typeResolver->mapPhpTypeToOpenApi($phpType);

                // Check for UUID format
                if ($phpType === 'string' && $this->constraintExtractor->hasUuidConstraint($property)) {
                    $schema['format'] = 'uuid';
                }
            }
        } elseif ($type instanceof ReflectionUnionType) {
            // Union type - generate oneOf
            $schema = $this->typeResolver->generateUnionTypeSchema(
                $type,
                fn (string $class) => $this->registerSchema($class),
            );
            $nullable = $type->allowsNull();
        }

        // Extract from Symfony Validator attributes
        $this->constraintExtractor->applyConstraints($property, $schema, $required);

        // A promoted constructor parameter without default value must be sent
        $required = $required || $this->isRequiredByConstructor($property);

        // Set nullable flag (for all types including refs)
        if ($nullable) {
            $schema['nullable'] = true;
        }

        return [
            'schema' => $schema,
            'required' => $required && !$nullable,
        ];
    }

    /**
     * Check if the property is a promoted constructor parameter that is neither nullable nor has a default value
     */
    private function isRequiredByConstructor(ReflectionProperty $property): bool
    {
        $constructor = $property->getDeclaringClass()->getConstructor();

        if ($constructor === null) {
            return false;
        }

        foreach ($constructor->getParameters() as $parameter) {
            if ($parameter->getName() === $property->getName()) {
                return $parameter->isPromoted() && !$parameter->isDefaultValueAvailable() && !$parameter->allowsNull();
            }
        }

        return false;
    }

    /**
     * Generate schema for nested DTO
     *
     * @param class-string $dtoClass
     * @return array<string, mixed>
     */
    private function generateNestedDtoSchema(string $dtoClass): array
    {
        // Generate reference to the nested DTO
        return [
            '$ref' => '#/components/schemas/' . $this->registerSchema($dtoClass),
        ];
    }

    /**
     * Generate the schema of a DTO (if not done yet) and return its schema name
     *
     * Every $ref to the returned name resolves in getAllSchemas(), whether the
     * DTO is a request or response DTO of a route or nested in another DTO.
     */
    public function registerSchema(string $dtoClass): string
    {
        $this->generate($dtoClass);

        return $this->getSchemaName($dtoClass);
    }

    /**
     * Get all generated schemas (for components/schemas section)
     *
     * @return array<string, array<string, mixed>>
     */
    public function getAllSchemas(): array
    {
        $result = [];

        foreach ($this->schemaCache as $dtoClass => $schema) {
            $schemaName = $this->getSchemaName($dtoClass);
            $result[$schemaName] = $schema;
        }

        return $result;
    }

    /**
     * Reset schema cache (useful for testing)
     */
    public function clearCache(): void
    {
        $this->schemaCache = [];
        $this->processingStack = [];
        $this->schemaNames = [];
        $this->usedSchemaNames = [];
    }
}
