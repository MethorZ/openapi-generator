<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Tests\Fixtures\ScanBroken;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * DTO whose schema cannot be generated: Length needs min or max
 */
final readonly class BrokenRequest
{
    public function __construct(
        #[Assert\Length]
        public string $name,
    ) {
    }
}
