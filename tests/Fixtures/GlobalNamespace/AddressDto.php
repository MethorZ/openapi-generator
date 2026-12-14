<?php

declare(strict_types=1);

// phpcs:disable PSR1.Classes.ClassDeclaration.MissingNamespace, Squiz.Classes.ClassFileName.NoMatch

/**
 * DTO fixture in the global namespace, sharing its short name with a namespaced fixture
 */
final readonly class AddressDto
{
    public function __construct(
        public string $postcode,
    ) {
    }
}
