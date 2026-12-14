<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Tests\Fixtures\Billing;

/**
 * Shares its short name with Fixtures\AddressDto to cover schema name collisions
 */
final readonly class AddressDto
{
    public function __construct(
        public string $iban,
    ) {
    }
}
