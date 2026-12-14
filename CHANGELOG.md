# Changelog

All notable changes to `methorz/openapi-generator` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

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
