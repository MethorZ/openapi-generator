<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Config;

use RuntimeException;
use Symfony\Component\Yaml\Yaml;

use function array_filter;
use function array_values;
use function file_exists;
use function file_get_contents;
use function is_array;
use function is_file;
use function is_string;

/**
 * OpenAPI generator configuration
 *
 * Supports:
 * - Info section (title, version, description)
 * - Server definitions
 * - Security schemes
 * - Global tags
 * - Output paths
 * - Directories scanned for request and response DTOs
 *
 * Can be loaded from array or YAML file.
 */
final readonly class OpenApiConfig
{
    private const string DEFAULT_OUTPUT_PATH = 'docs/openapi.yaml';

    /**
     * @param array<string, mixed> $info
     * @param array<int, array<string, mixed>> $servers
     * @param array<string, mixed> $securitySchemes
     * @param array<int, array<string, string>> $tags
     * @param array<string> $security
     * @param array<int, string> $dtoPaths Directories scanned for *Request.php and *Response.php files
     */
    public function __construct(
        public array $info = [],
        public array $servers = [],
        public array $securitySchemes = [],
        public array $tags = [],
        public array $security = [],
        public string $outputPath = self::DEFAULT_OUTPUT_PATH,
        public bool $generateJson = true,
        public array $dtoPaths = ['src'],
    ) {
    }

    /**
     * Create from array configuration
     *
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        /** @var array<string, mixed> $info */
        $info = is_array($config['info'] ?? null) ? $config['info'] : [];

        /** @var array<int, array<string, mixed>> $servers */
        $servers = is_array($config['servers'] ?? null) ? $config['servers'] : [];

        /** @var array<string, mixed> $securitySchemes */
        $securitySchemes = is_array($config['securitySchemes'] ?? null) ? $config['securitySchemes'] : [];

        /** @var array<int, array<string, string>> $tags */
        $tags = is_array($config['tags'] ?? null) ? $config['tags'] : [];

        /** @var array<string> $security */
        $security = is_array($config['security'] ?? null) ? $config['security'] : [];

        return new self(
            info: $info,
            servers: $servers,
            securitySchemes: $securitySchemes,
            tags: $tags,
            security: $security,
            outputPath: is_string($config['outputPath'] ?? null) ? $config['outputPath'] : self::DEFAULT_OUTPUT_PATH,
            generateJson: self::generateJsonFrom($config['generateJson'] ?? null),
            dtoPaths: self::dtoPathsFrom($config['dtoPaths'] ?? null),
        );
    }

    private static function generateJsonFrom(mixed $value): bool
    {
        return is_bool($value) ? $value : true;
    }

    /**
     * @return array<int, string>
     */
    private static function dtoPathsFrom(mixed $value): array
    {
        if (!is_array($value)) {
            return ['src'];
        }

        return array_values(array_filter(
            $value,
            static fn (mixed $path): bool => is_string($path) && $path !== '',
        ));
    }

    /**
     * Create from YAML file
     */
    public static function fromYamlFile(string $path): self
    {
        if (! file_exists($path) || ! is_file($path)) {
            throw new RuntimeException("Config file not found: {$path}");
        }

        $content = file_get_contents($path);

        if ($content === false) {
            throw new RuntimeException("Failed to read config file: {$path}");
        }

        $config = Yaml::parse($content);

        if (! is_array($config)) {
            throw new RuntimeException("Invalid config file format: {$path}");
        }

        return self::fromArray($config);
    }

    /**
     * Get default configuration
     */
    public static function default(): self
    {
        return new self(
            info: [
                'title' => 'API Documentation',
                'version' => '1.0.0',
                'description' => 'Generated API documentation',
            ],
            servers: [
                ['url' => 'http://localhost:8080', 'description' => 'Local development'],
            ],
        );
    }

    /**
     * Copy of this configuration with the given values replaced
     *
     * A null (or empty) argument keeps the current value.
     *
     * @param array<int, string> $dtoPaths
     */
    public function withOverrides(
        ?string $title = null,
        ?string $version = null,
        ?string $outputPath = null,
        ?bool $generateJson = null,
        array $dtoPaths = [],
    ): self {
        $info = $this->info;

        if ($title !== null) {
            $info['title'] = $title;
        }

        if ($version !== null) {
            $info['version'] = $version;
        }

        return new self(
            info: $info,
            servers: $this->servers,
            securitySchemes: $this->securitySchemes,
            tags: $this->tags,
            security: $this->security,
            outputPath: $outputPath ?? $this->outputPath,
            generateJson: $generateJson ?? $this->generateJson,
            dtoPaths: $dtoPaths !== [] ? $dtoPaths : $this->dtoPaths,
        );
    }

    /**
     * Build the OpenAPI document from this configuration and the generated paths and schemas
     *
     * @param array<string, array<string, mixed>> $paths
     * @param array<string, array<string, mixed>> $schemas
     * @return array<string, mixed>
     */
    public function buildSpecification(array $paths, array $schemas): array
    {
        $components = ['schemas' => $schemas];

        if (! empty($this->securitySchemes)) {
            $components['securitySchemes'] = $this->securitySchemes;
        }

        $specification = [
            'openapi' => '3.0.0',
            'info' => $this->info,
            'servers' => $this->servers,
            'paths' => $paths,
            'components' => $components,
        ];

        // Global security and tags only when configured
        if (! empty($this->security)) {
            $specification['security'] = $this->security;
        }

        if (! empty($this->tags)) {
            $specification['tags'] = $this->tags;
        }

        return $specification;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'info' => $this->info,
            'servers' => $this->servers,
            'securitySchemes' => $this->securitySchemes,
            'tags' => $this->tags,
            'security' => $this->security,
            'outputPath' => $this->outputPath,
            'generateJson' => $this->generateJson,
            'dtoPaths' => $this->dtoPaths,
        ];
    }
}
