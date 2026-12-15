<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Tests\Fixtures\Scan;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Handler that serves several HTTP methods
 */
final class ThingHandler
{
    public function __invoke(ServerRequestInterface $request, CreateThingRequest $dto): ThingResponse
    {
        throw new \RuntimeException('Not implemented');
    }
}
