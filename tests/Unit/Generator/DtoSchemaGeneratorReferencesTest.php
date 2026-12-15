<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Tests\Unit\Generator;

use MethorZ\OpenApi\Generator\DtoSchemaGenerator;
use MethorZ\OpenApi\Tests\Fixtures\Scan\CreateThingRequest;
use MethorZ\OpenApi\Tests\Fixtures\Scan\ThingResponse;
use MethorZ\OpenApi\Tests\Fixtures\ScanBroken\BrokenRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Exception\MissingOptionsException;

final class DtoSchemaGeneratorReferencesTest extends TestCase
{
    private DtoSchemaGenerator $generator;

    protected function setUp(): void
    {
        $this->generator = new DtoSchemaGenerator();
    }

    public function testNestedDtoSchemaIsRegisteredWithTheParent(): void
    {
        $this->generator->generate(CreateThingRequest::class);

        $schemas = $this->generator->getAllSchemas();

        $this->assertArrayHasKey('CreateThingRequest', $schemas);
        $this->assertArrayHasKey('AddressDto', $schemas);
    }

    public function testCollectionItemSchemaIsRegisteredWithTheParent(): void
    {
        $this->generator->generate(ThingResponse::class);

        $this->assertArrayHasKey('AddressDto', $this->generator->getAllSchemas());
    }

    public function testDateTimeClassesAreDateTimeStringsNotReferences(): void
    {
        $request = $this->generator->generate(CreateThingRequest::class);
        $response = $this->generator->generate(ThingResponse::class);

        /** @var array<string, array<string, mixed>> $requestProperties */
        $requestProperties = $request['properties'];
        /** @var array<string, array<string, mixed>> $responseProperties */
        $responseProperties = $response['properties'];

        $this->assertSame(['type' => 'string', 'format' => 'date-time'], $requestProperties['at']);
        $this->assertSame(['type' => 'string', 'format' => 'date-time'], $responseProperties['createdAt']);
        $this->assertSame(
            ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'date-time']],
            $responseProperties['history'],
        );
        $this->assertArrayNotHasKey('DateTimeImmutable', $this->generator->getAllSchemas());
        $this->assertArrayNotHasKey('DateTimeInterface', $this->generator->getAllSchemas());
    }

    public function testRequiredListFollowsConstructorSignature(): void
    {
        $schema = $this->generator->generate(CreateThingRequest::class);

        // note is nullable and priority has a default: both optional
        $this->assertSame(['name', 'address', 'at'], $schema['required']);
    }

    public function testListAndShortArrayDocblocksResolveItemTypes(): void
    {
        $schema = $this->generator->generate(ThingResponse::class);

        /** @var array<string, array<string, mixed>> $properties */
        $properties = $schema['properties'];

        $this->assertSame(
            ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/AddressDto']],
            $properties['addresses'],
        );
        $this->assertSame(['type' => 'array', 'items' => ['type' => 'string']], $properties['labels']);
    }

    public function testFailedGenerationFailsAgainInsteadOfReturningAReference(): void
    {
        $firstFailure = null;

        try {
            $this->generator->generate(BrokenRequest::class);
        } catch (MissingOptionsException $exception) {
            $firstFailure = $exception;
        }

        // A class left on the processing stack would make the next attempt return a $ref instead of failing
        $this->assertInstanceOf(MissingOptionsException::class, $firstFailure);
        $this->expectException(MissingOptionsException::class);

        $this->generator->generate(BrokenRequest::class);
    }
}
