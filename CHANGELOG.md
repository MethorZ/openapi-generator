# Changelog

All notable changes to `methorz/openapi-generator` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.0.1] - 2026-12-15

### Changed

- Copyright holder in LICENSE is now MethorZ.

## [2.0.0] - 2026-12-15

Major release: the `--version` option is renamed `--api-version`. See [UPGRADE.md](UPGRADE.md).

### Added
- `dtoPaths` configuration key and `--dto-path` option: the directories scanned for `*Request.php` and `*Response.php` DTOs (default `src`, relative to the working directory).
- `--no-json` option to skip the JSON file.
- Query parameters: the properties of the request DTO of a GET handler become query parameters of the operation.
- `list<Type>` and `Type[]` `@param` notations for typed collections, besides `array<Type>`.
- `suggest` entry for `symfony/validator`, which is needed for DTOs that use Symfony Validator attributes.

### Changed
- **BREAKING:** the `--version` option is now `--api-version`, and the `-v` shortcut is gone. `--version`/`-v` clashed with the options of the console application, so `openapi:generate` could not be run from any `Symfony\Component\Console\Application` (`An option with shortcut "v" already exists`).
- `--output` and `--json` no longer have a built-in default of their own: when they are not given, `outputPath` and `generateJson` of the configuration file are used, then `docs/openapi.yaml` and JSON on. Before, the configuration file values were ignored.
- Properties that are promoted constructor parameters without default value and not nullable are listed under `required`, with or without `#[Assert\NotBlank]`.
- Operation ids of a handler that serves several methods or paths are made unique by appending the HTTP method (`thingGet`, `thingPost`), then a numeric suffix if needed. Unshared ids are unchanged.
- The DTO scan is sorted, so the generated specification is reproducible.
- Command output no longer contains emojis.
- `HandlerAnalyzer` is documented as analyzing the `__invoke()` method only.

### Fixed
- `$ref` to DTOs that were not generated: schemas of nested DTOs and collection items are generated with their parent, and the DTOs of the routes are generated even when they are outside the scanned directories.
- `DateTimeInterface` implementations were references to a schema that does not exist; they are now `type: string`, `format: date-time`.
- Route regexes (`{id:\d+}`) were kept in the path keys, which are not valid path templates. The path is `{id}` and the regex is the `pattern` of the path parameter.
- The JSON file overwrote the YAML file when the output path did not end in `.yaml` (`.yml`, no extension).
- Write failures (directory not creatable, file not writable, JSON not encodable) were ignored and the command exited with 0. The command now names the cause and exits with a non-zero code. A DTO whose schema cannot be generated also makes the run fail, after all DTOs are reported.
- `@param` item types matched a longer parameter name that starts with the property name (`$item` matched `$items`).
- A DTO whose schema generation failed stayed on the processing stack and turned into a `$ref` on the next attempt.

### Planned
- Configurable output customization
- Additional Symfony Validator attributes
- OpenAPI security scheme generation
- Request/response examples generation

## [1.2.0] - 2026-12-14

### Fixed
- DTOs with the same short class name no longer overwrite each other's schema in `components/schemas`. The first DTO keeps the short name; a later one with the same short name gets its fully qualified class name with dots (`App.Billing.AddressDto`), and every `$ref` to it uses that name. A global-namespace class whose name is already taken gets a numeric suffix (`AddressDto_2`). A leading backslash in a class name no longer creates a separate schema name.
- A short class name in an `@param array<Type>` tag resolves in the DTO's namespace first, so a loaded global class with the same short name no longer replaces it.

### Changed
- PHP requirement raised to `~8.4.28 || ~8.5.13 || ~8.6.0` (8.4.28 and 8.5.13 are security releases). PHP 8.6 is now supported.
- Updated dependencies: symfony/console ^7.4.23 || ^8.1.11, symfony/yaml ^7.4.23 || ^8.1.11; development: symfony/validator ^7.4.23 || ^8.1.11, phpunit/phpunit ^13.5, phpstan/phpstan ^2.4, slevomat/coding-standard ^8.32, squizlabs/php_codesniffer ^4.0.4.
- CI tests PHP 8.4.28, 8.5.13 and 8.6.0.

## [1.1.0] - 2026-10-22

### Changed
- PHP requirement raised to `~8.4.27 || ~8.5.12` (releases patched for php2shell: CVE-2026-109618, CVE-2026-109619). PHP 8.2 and 8.3 are no longer supported.
- Updated dependencies: symfony/console ^7.4 || ^8.1, symfony/yaml ^7.4 || ^8.1; development: symfony/validator ^7.4 || ^8.1, phpunit/phpunit ^13.4, phpstan/phpstan ^2.3, phpstan/phpstan-strict-rules ^2.1, slevomat/coding-standard ^8.31, squizlabs/php_codesniffer ^4.0.1.
- CI now tests PHP 8.4.27 and 8.5.12.

## [1.0.0] - 2025-12-01

First stable release.

### Changed
- PHP 8.2 is supported: the development dependency accepts PHPUnit 11 as well as PHPUnit 12.
- Standardised the PHP version constraint and removed boilerplate from `composer.json`.
- Code quality fixes across the generators; regenerated the PHPStan baseline.

### Fixed
- `RouteScanner::scanRoutes()` return type annotation.

### Removed
- Union type test that behaved differently across PHP versions.

## [0.2.0] - 2024-11-26

### Added - Phase 2: Core Enhancements
- **Enum Support**: Full support for PHP 8.1+ backed and unit enums in schemas
- **Nested DTO Support**: Automatic schema generation for nested DTO references with `$ref`
- **Collection Support**: Typed arrays with PHPDoc `@param array<Type>` annotations
- **Union Type Support**: Generates `oneOf` schemas for PHP 8.0+ union types
- **Nullable Handling**: Improved nullable type detection and schema generation
- **Circular Reference Detection**: Prevents infinite loops when analyzing DTOs
- **Schema Caching**: Performance optimization with schema caching and `getAllSchemas()` method
- **Class Resolution**: Smart namespace resolution for short class names in PHPDoc

### Improved
- Enhanced PHPDoc parsing for constructor parameters (property promotion support)
- Better type detection for nested DTOs, enums, and collections
- More robust schema generation with fallback handling

### Testing
- Added 8 new comprehensive tests for enhanced features (23 tests total, 95 assertions)
- Test fixtures for enums, nested DTOs, and complex scenarios
- 100% test pass rate maintained

## [0.1.0] - 2024-11-25

### Added - Phase 1: Quality Foundation
- Initial release with core functionality
- OpenAPI 3.0 specification generation
- Automatic route scanning from application configuration
- DTO schema generation with reflection-based analysis
- Symfony Validator attribute support:
  - NotBlank (required fields)
  - Length (min/max string length)
  - Range (min/max numeric values)
  - Email (email format)
  - Url (URL format)
  - Uuid (UUID format)
- Handler analysis for automatic request/response DTO detection
- Console command for specification generation (`generate:openapi`)
- YAML and JSON output formats
- PHPStan Level 9 type safety
- Initial test suite (15 tests, 54 assertions)
- PSR-12 coding standards
- Complete documentation (README, CONTRIBUTING, SECURITY)
- GitHub Actions CI/CD workflow
- PHP 8.2+ support
