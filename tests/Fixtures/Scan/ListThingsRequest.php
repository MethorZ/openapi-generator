<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Tests\Fixtures\Scan;

/**
 * Request DTO of a GET handler: its properties are query parameters
 */
final readonly class ListThingsRequest
{
    public function __construct(
        public string $search,
        public int $page = 1,
        public ?string $sort = null,
    ) {
    }
}
