<?php

declare(strict_types=1);

namespace MethorZ\OpenApi\Tests\Fixtures\Scan;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Handler with a request DTO that is read from the query string
 */
final class ListThingsHandler
{
    public function __invoke(ServerRequestInterface $request, ListThingsRequest $dto): ThingResponse
    {
        throw new \RuntimeException('Not implemented');
    }
}
