<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Tests\Fixtures\Scan;

use DateTimeInterface;

/**
 * Response DTO with typed collections in list<T> and T[] notation
 */
final readonly class ThingResponse
{
    /**
     * @param list<\MethorZ\OpenApi\Tests\Fixtures\AddressDto> $addresses
     * @param string[] $labels
     * @param list<DateTimeInterface> $history
     */
    public function __construct(
        public string $id,
        public DateTimeInterface $createdAt,
        public array $addresses,
        public array $labels,
        public array $history,
    ) {
    }
}
