<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Tests\Fixtures\Scan;

use DateTimeImmutable;
use MethorZ\OpenApi\Tests\Fixtures\AddressDto;

/**
 * Request DTO with a nested DTO, a date and an optional field
 */
final readonly class CreateThingRequest
{
    public function __construct(
        public string $name,
        public AddressDto $address,
        public DateTimeImmutable $at,
        public ?string $note = null,
        public int $priority = 0,
    ) {
    }
}
