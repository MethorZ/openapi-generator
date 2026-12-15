# MethorZ OpenAPI Generator

**Automatic OpenAPI 3.0 specification generator from routes and DTOs**

[![CI](https://github.com/MethorZ/openapi-generator/actions/workflows/ci.yml/badge.svg)](https://github.com/MethorZ/openapi-generator/actions/workflows/ci.yml)
[![codecov](https://codecov.io/gh/MethorZ/openapi-generator/graph/badge.svg)](https://codecov.io/gh/MethorZ/openapi-generator)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%209-brightgreen.svg)](https://phpstan.org/)
[![PHP Version](https://img.shields.io/badge/php-~8.4.28%20%7C%7C%20~8.5.13%20%7C%7C%20~8.6.0-blue)](https://php.net)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

Automatically generates OpenAPI specifications by analyzing your application's routes and Data Transfer Objects (DTOs). Perfect for Mezzio, Laminas, and any PSR-15 application.

---

## ✨ Features

- 🚀 **Automatic Generation**: Scans routes and DTOs to generate complete OpenAPI specs
- 📝 **DTO Analysis**: Extracts request/response schemas from PHP DTOs with property promotion
- ✅ **Validation Integration**: Reads Symfony Validator attributes for schema constraints
- 🎯 **Handler Detection**: Automatically finds request and response DTOs in handlers
- 📦 **Multiple Formats**: Generates both YAML and JSON outputs
- 🔧 **Zero Configuration**: Works out-of-the-box with sensible defaults
- 🎨 **Customizable**: Configure via application config
- 🔗 **Nested DTOs**: Automatically generates schemas for nested DTO references
- 📚 **Collections**: Supports typed arrays with `@param array<Type>` PHPDoc
- 🎲 **Enums**: Full support for backed and unit enums (PHP 8.1+)
- 🔀 **Union Types**: Generates `oneOf` schemas for union types (PHP 8.0+)
- ⚡ **Performance**: Schema caching for efficient generation

---

## 📋 Requirements

This package requires PHP 8.4 (>= 8.4.28), PHP 8.5 (>= 8.5.13) or PHP 8.6 and uses the following runtime dependencies:

| Package | Purpose | Framework Required? |
|---------|---------|---------------------|
| `psr/container` | PSR-11 Container Interface | ❌ No |
| `symfony/console` | CLI command handling | ❌ No (standalone utility) |
| `symfony/yaml` | YAML file parsing/writing | ❌ No (standalone utility) |

Optional: `symfony/validator` is needed in your application when your DTOs use `#[Assert\...]` attributes (it is listed under `suggest`). The generator only reads the attributes and instantiates their constraint classes.

> **Note**: The Symfony packages used are **standalone utility libraries**, not framework components. They work independently without the Symfony framework and are used by many non-Symfony projects (Composer, PHPStan, PHPUnit, etc.).

---

## 📦 Installation

```bash
composer require methorz/openapi-generator
```

---

## 🚀 Quick Start

### 1. **Register the Command**

Add to your application's command configuration:

```php
// config/autoload/dependencies.global.php
use MethorZ\OpenApi\Command\GenerateOpenApiCommand;

return [
    'dependencies' => [
        'factories' => [
            GenerateOpenApiCommand::class => function ($container) {
                return new GenerateOpenApiCommand($container);
            },
        ],
    ],
];
```

### 2. **Generate Specification**

```bash
php bin/console openapi:generate
```

This will create:
- `docs/openapi.yaml` - YAML format
- `docs/openapi.json` - JSON format

Both paths are relative to the working directory. Change them with `--output` (`-o`), or with `outputPath` in a configuration file.

### Command Options

| Option | Purpose | Default |
|--------|---------|---------|
| `config` (argument) | Path to a YAML configuration file | none (built-in defaults) |
| `--output`, `-o` | Output path of the YAML specification | `outputPath` of the configuration file, else `docs/openapi.yaml` |
| `--json`, `-j` / `--no-json` | Also write (or skip) the JSON file | `generateJson` of the configuration file, else on |
| `--title`, `-t` | API title | `info.title` of the configuration file |
| `--api-version` | API version | `info.version` of the configuration file |
| `--dto-path` | Directory scanned for DTOs, repeatable | `dtoPaths` of the configuration file, else `src` |

The JSON file is written next to the specification file: the extension is replaced by `.json` (`api.yml` gives `api.json`) or appended when there is none (`api` gives `api.json`). It never overwrites the YAML file.

The command exits with a non-zero code when a file cannot be written or when the schema of a DTO cannot be generated. Every failing DTO is reported before the command ends.

> The API version option is `--api-version` and has no shortcut: `-v` and `-V` belong to the console application (`--verbose`, `--version`).

---

## 📖 Usage

### **Basic Configuration**

The command takes an optional YAML configuration file as argument:

```yaml
# config/openapi.yaml
info:
  title: My API
  version: 1.0.0
```

```bash
php bin/console openapi:generate config/openapi.yaml
```

### **Example Handler**

The generator automatically analyzes your handlers. It reads the `__invoke()` method only: the request DTO is the first parameter that is neither a `ServerRequestInterface` nor a scalar, the response DTO is the return type. Other methods, such as `handle()`, are not analyzed.

```php
namespace App\Handler;

use App\Request\CreateItemRequest;
use App\Response\ItemResponse;
use Psr\Http\Message\ServerRequestInterface;

final class CreateItemHandler
{
    public function __invoke(
        ServerRequestInterface $request,
        CreateItemRequest $dto // ← Request DTO detected
    ): ItemResponse {           // ← Response DTO detected
        // Handler logic...
    }
}
```

### **Example Request DTO**

```php
namespace App\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateItemRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(min: 3, max: 100)]
        public string $name,

        #[Assert\NotBlank]
        #[Assert\Length(min: 10, max: 500)]
        public string $description,

        #[Assert\Email]
        public string $email,
    ) {}
}
```

**Generated Schema**:
```yaml
components:
  schemas:
    CreateItemRequest:
      type: object
      required:
        - name
        - description
        - email
      properties:
        name:
          type: string
          minLength: 3
          maxLength: 100
        description:
          type: string
          minLength: 10
          maxLength: 500
        email:
          type: string
          format: email
```

A promoted constructor parameter that is not nullable and has no default value is listed under `required` as well, with or without `#[Assert\NotBlank]`.

---

## 📋 Supported Validation Attributes

The generator extracts constraints from Symfony Validator attributes:

| Attribute | OpenAPI Property |
|-----------|------------------|
| `@Assert\NotBlank` | `required: true` |
| Constructor parameter that is not nullable and has no default | `required: true` |
| `@Assert\Length(min, max)` | `minLength`, `maxLength` |
| `@Assert\Range(min, max)` | `minimum`, `maximum` |
| `@Assert\Email` | `format: email` |
| `@Assert\Url` | `format: uri` |
| `@Assert\Uuid` | `format: uuid` |

---

## 🚀 Advanced Features

### **Enum Support**

Generates enum schemas from PHP 8.1+ backed enums:

```php
enum StatusEnum: string
{
    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case ARCHIVED = 'archived';
}

final readonly class CreateItemRequest
{
    public function __construct(
        public StatusEnum $status,
    ) {}
}
```

**Generated Schema**:
```yaml
CreateItemRequest:
  type: object
  properties:
    status:
      type: string
      enum: ['draft', 'active', 'archived']
```

### **Nested DTOs**

Automatically generates schemas for nested DTO objects. Every `$ref` in the specification resolves to a schema in `components/schemas`, also for DTOs that are only used as nested property or collection item. `DateTimeInterface` implementations (`DateTimeImmutable`, `DateTime`) are `type: string` with `format: date-time`, not references.

```php
final readonly class AddressDto
{
    public function __construct(
        #[Assert\NotBlank]
        public string $street,

        #[Assert\NotBlank]
        public string $city,

        public ?string $country = null,
    ) {}
}

final readonly class CreateUserRequest
{
    public function __construct(
        public string $name,
        public AddressDto $address,              // ← Nested DTO
        public ?AddressDto $billingAddress = null, // ← Nullable nested DTO
    ) {}
}
```

**Generated Schema**:
```yaml
CreateUserRequest:
  type: object
  required: ['name', 'address']
  properties:
    name:
      type: string
    address:
      $ref: '#/components/schemas/AddressDto'
    billingAddress:
      $ref: '#/components/schemas/AddressDto'
      nullable: true

AddressDto:
  type: object
  required: ['street', 'city']
  properties:
    street:
      type: string
    city:
      type: string
    country:
      type: string
      nullable: true
```

Schemas are named after the short class name. When two DTOs share a short
name (`App\Shipping\AddressDto` and `App\Billing\AddressDto`), the first
one generated keeps `AddressDto` and the other is named after its fully
qualified class name with dots (`App.Billing.AddressDto`), so neither schema
overwrites the other. A global-namespace class whose name is already taken
gets a numeric suffix (`AddressDto_2`).

### **Typed Collections**

Supports typed arrays using `@param` PHPDoc annotations of the constructor in the notations `array<Type>`, `array<int, Type>`, `list<Type>` and `Type[]`. A class name without namespace is resolved in the namespace of the DTO; use the fully qualified name for classes from other namespaces (imports are not resolved):

```php
/**
 * @param array<int, AddressDto> $addresses
 * @param string[] $tags
 */
final readonly class CreateOrderRequest
{
    public function __construct(
        public string $orderId,
        public array $addresses,
        public array $tags,
    ) {}
}
```

**Generated Schema**:
```yaml
CreateOrderRequest:
  type: object
  properties:
    orderId:
      type: string
    addresses:
      type: array
      items:
        $ref: '#/components/schemas/AddressDto'
    tags:
      type: array
      items:
        type: string
```

### **Union Types**

Generates `oneOf` schemas for union types:

```php
final readonly class FlexibleRequest
{
    public function __construct(
        public string|int $identifier,  // ← Union type
    ) {}
}
```

**Generated Schema**:
```yaml
FlexibleRequest:
  type: object
  properties:
    identifier:
      oneOf:
        - type: string
        - type: integer
```

---

## 🎯 Features

### **Route Detection**

Scans your application's route configuration:

```php
// config/autoload/routes.global.php
return [
    'routes' => [
        [
            'path' => '/api/v1/items',
            'middleware' => [CreateItemHandler::class],
            'allowed_methods' => ['POST'],
        ],
    ],
];
```

### **Automatic Operation Generation**

Creates OpenAPI operations with:
- HTTP method (GET, POST, PUT, DELETE, etc.)
- Path parameters (extracted from `{id}` patterns)
- Query parameters (the properties of the request DTO of a GET handler)
- Request body (for POST/PUT/PATCH)
- Response schemas
- Summary and a unique operationId (when a handler serves several methods or paths, the HTTP method is appended: `thingGet`, `thingPost`)
- Tags (from module namespace)

### **Path Parameters**

Automatically detects and types path parameters:

```php
'/api/v1/items/{id}' → parameter: id (format: uuid)
'/api/v1/users/{userId}' → parameter: userId (type: integer)
'/api/v1/items/{slug:[a-z-]+}' → path /api/v1/items/{slug}, parameter: slug (pattern: ^(?:[a-z-]+)$)
```

A route regex is removed from the path key and becomes the `pattern` of the parameter.

---

## 📂 Generated Output

### **OpenAPI Structure**

```yaml
openapi: 3.0.0
info:
  title: My API
  version: 1.0.0
  description: Automatically generated from routes and DTOs
servers:
  - url: http://localhost:8080
    description: Local development
paths:
  /api/v1/items:
    post:
      operationId: createItem
      summary: create item
      tags:
        - Items
      requestBody:
        required: true
        content:
          application/json:
            schema:
              $ref: '#/components/schemas/CreateItemRequest'
      responses:
        201:
          description: Success
          content:
            application/json:
              schema:
                $ref: '#/components/schemas/ItemResponse'
        400:
          description: Bad Request
        404:
          description: Not Found
components:
  schemas:
    CreateItemRequest:
      # ... schema definition
    ItemResponse:
      # ... schema definition
```

---

## 🔧 Configuration

### **Full Configuration Example**

```yaml
# config/openapi.yaml
info:
  title: My API
  version: 1.0.0
  description: API for managing items
servers:
  - url: https://api.example.com
    description: Production
  - url: http://localhost:8080
    description: Development
outputPath: public/openapi.yaml   # default: docs/openapi.yaml
generateJson: true                # default: true
dtoPaths:                         # default: [src]
  - src/Request
  - src/Response
```

`dtoPaths` lists the directories scanned for `*Request.php` and `*Response.php` files. Relative paths are relative to the working directory. DTOs used by a route handler are always included, wherever they are located.

---

## 📊 Integration with Swagger UI

View your generated OpenAPI specification:

```bash
# Install Swagger UI
composer require swagger-api/swagger-ui

# Access at:
http://localhost:8080/swagger-ui
```

Or use online tools:
- [Swagger Editor](https://editor.swagger.io)
- [ReDoc](https://redocly.github.io/redoc/)

---

## 🧪 Testing

```bash
# Run all tests
composer test

# Run with coverage
composer test:coverage

# Code style check
composer cs-check

# Fix code style
composer cs-fix

# Static analysis
composer analyze

# All quality checks
composer quality
```

---

## 🤝 Contributing

Contributions are welcome! Please:

1. Fork the repository
2. Create a feature branch
3. Write tests for new features
4. Ensure all quality checks pass (`composer quality`)
5. Submit a pull request

---

## 📄 License

MIT License. See [LICENSE](LICENSE) for details.

---

## 🔗 Related Packages

This package is part of the MethorZ HTTP middleware ecosystem:

| Package | Description |
|---------|-------------|
| **[methorz/http-dto](https://github.com/methorz/http-dto)** | Automatic HTTP ↔ DTO conversion with validation |
| **[methorz/http-problem-details](https://github.com/methorz/http-problem-details)** | RFC 7807 error handling middleware |
| **[methorz/http-cache-middleware](https://github.com/methorz/http-cache-middleware)** | HTTP caching with ETag support |
| **[methorz/http-request-logger](https://github.com/methorz/http-request-logger)** | Structured logging with request tracking |
| **[methorz/openapi-generator](https://github.com/methorz/openapi-generator)** | Automatic OpenAPI spec generation (this package) |

These packages work together seamlessly in PSR-15 applications.

---

## 🙏 Acknowledgments

Built with:
- [Symfony Console](https://symfony.com/doc/current/components/console.html)
- [Symfony YAML](https://symfony.com/doc/current/components/yaml.html)
- [Symfony Validator](https://symfony.com/doc/current/validation.html)

---

## 📞 Support

- **Issues**: [GitHub Issues](https://github.com/methorz/openapi-generator/issues)
- **Discussions**: [GitHub Discussions](https://github.com/methorz/openapi-generator/discussions)

---

## 🔗 Links

- [Changelog](CHANGELOG.md)
- [Contributing](CONTRIBUTING.md)
- [Security](SECURITY.md)

---

Made with ❤️ by [Thorsten Merz](https://github.com/methorz)

